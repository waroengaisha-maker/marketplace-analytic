<?php

namespace App\Jobs;

use App\Events\ImportStatusUpdated;
use App\Models\ReportImportOperation;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ImportReportsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 1;

    public int $uniqueFor = 3600;

    public function __construct(
        public readonly int $operationId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->operationId;
    }

    public function handle(
        \App\Services\OrderReportImporter $orders,
        \App\Services\IncomeReportImporter $income,
    ): void {
        $operation = ReportImportOperation::query()->findOrFail($this->operationId);

        if ($operation->status === 'completed') {
            return;
        }

        $operation->update(['status' => 'processing', 'error_message' => null]);
        $operation->refresh();
        $this->broadcastStatus($operation);

        try {
            $result = DB::transaction(function () use ($operation, $orders, $income): array {
                $result = ['orders' => 0, 'income' => 0];
                foreach ([['order', $operation->order_path, $orders], ['income', $operation->income_path, $income]] as [$file, $path, $importer]) {
                    if (! $path) continue;
                    $operation->update(['current_file' => $file, 'current_phase' => 'importing']);
                    $this->broadcastStatus($operation->refresh());
                    $result[$file === 'order' ? 'orders' : 'income'] = $importer->import(Storage::disk('local')->path($path), $operation->user_id);
                    $operation->update(['current_phase' => 'imported']);
                    $this->broadcastStatus($operation->refresh());
                }
                return $result;
            });

            $orderDates = $operation->order_path ? $orders->dateRange() : ['from' => null, 'to' => null];
            $incomeDates = $operation->income_path ? $income->dateRange() : ['from' => null, 'to' => null];

            $operation->update([
                'status' => 'completed',
                'orders' => $result['orders'],
                'income' => $result['income'],
                'order_date_from' => $orderDates['from'], 'order_date_to' => $orderDates['to'],
                'income_date_from' => $incomeDates['from'], 'income_date_to' => $incomeDates['to'],
            ]);
            $operation->refresh();
            $this->broadcastStatus($operation);
        } catch (Throwable $exception) {
            report($exception);

            $operation->update([
                'status' => 'failed',
                'error_message' => 'The report import failed. Please try again or contact an administrator.',
            ]);
            $operation->refresh();
            $this->broadcastStatus($operation);

            throw $exception;
        } finally {
            $this->deleteFiles($operation);
        }
    }

    public function failed(Throwable $exception): void
    {
        $operation = ReportImportOperation::query()->find($this->operationId);

        if ($operation === null || $operation->status === 'completed') {
            return;
        }

        report($exception);

        $operation->update([
            'status' => 'failed',
            'error_message' => 'The report import failed. Please try again or contact an administrator.',
        ]);
        $operation->refresh();

        $this->broadcastStatus($operation);
        $this->deleteFiles($operation);
    }

    private function broadcastStatus(ReportImportOperation $operation): void
    {
        try {
            ImportStatusUpdated::dispatch($operation);
        } catch (BroadcastException $exception) {
            report($exception);
        }
    }

    private function deleteFiles(ReportImportOperation $operation): void
    {
        $paths = array_filter([$operation->order_path, $operation->income_path]);

        if ($paths === []) {
            return;
        }

        try {
            Storage::disk('local')->delete(array_values($paths));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
