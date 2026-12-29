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
            $importStartedAt = now();
            $result = DB::transaction(function () use ($operation, $orders, $income): array {
                return [
                    'orders' => $operation->order_path
                        ? $orders->import(Storage::disk('local')->path($operation->order_path), $operation->user_id)
                        : 0,
                    'income' => $operation->income_path
                        ? $income->import(Storage::disk('local')->path($operation->income_path), $operation->user_id)
                        : 0,
                ];
            });

            $orderDates = DB::table('marketplace_orders')->where('user_id', $operation->user_id)->where('created_at', '>=', $importStartedAt)->pluck('order_created_at')->filter();
            $incomeDates = DB::table('marketplace_income')->where('user_id', $operation->user_id)->where('created_at', '>=', $importStartedAt)->pluck('order_created_at')->filter();

            $operation->update([
                'status' => 'completed',
                'orders' => $result['orders'],
                'income' => $result['income'],
                'order_date_from' => $orderDates->min() ? substr((string) $orderDates->min(), 0, 10) : null,
                'order_date_to' => $orderDates->max() ? substr((string) $orderDates->max(), 0, 10) : null,
                'income_date_from' => $incomeDates->min() ? substr((string) $incomeDates->min(), 0, 10) : null,
                'income_date_to' => $incomeDates->max() ? substr((string) $incomeDates->max(), 0, 10) : null,
            ]);
            $operation->refresh();
            $this->broadcastStatus($operation);
        } catch (Throwable $exception) {
            report($exception);

            $operation->update([
                'status' => 'failed',
                'error_message' => 'Laporan gagal diproses. Silakan coba lagi atau hubungi administrator.',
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
            'error_message' => 'Laporan gagal diproses. Silakan coba lagi atau hubungi administrator.',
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
