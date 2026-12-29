<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

class UploadReportsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'order_report' => ['nullable', 'file', 'mimes:xlsx,xls', 'max:51200'],
            'income_report' => ['nullable', 'file', 'mimes:xlsx,xls', 'max:51200'],
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->hasFile('order_report') && ! $this->hasFile('income_report')) {
                $validator->errors()->add('order_report', 'Select at least one report to upload.');
            }
        });
    }

    protected function passedValidation(): void
    {
        foreach ([
            'order_report' => [
                'sheet' => 'orders',
                'headerRow' => 1,
                'requiredColumns' => [
                    ['No. Pesanan'],
                    ['Nama Produk'],
                    ['Jumlah'],
                    ['Harga Setelah Diskon'],
                ],
                'optionalColumns' => ['Nama Variasi'],
            ],
            'income_report' => [
                'sheet' => 'Penghasilan',
                'headerRow' => 3,
                'requiredColumns' => [
                    ['No. Pesanan'],
                    ['Nama Produk'],
                    ['Harga Satuan', 'Harga Produk'],
                    ['Total Penghasilan'],
                    ['Lihat berdasarkan'],
                ],
                'optionalColumns' => ['Nama Variasi'],
            ],
        ] as $field => $definition) {
            if (! $this->hasFile($field)) {
                continue;
            }

            $reportLabel = $field === 'order_report' ? 'Order Report' : 'Income Report';

            try {
                $reader = IOFactory::createReaderForFile($this->file($field)->getRealPath());
                $reader->setReadDataOnly(true);
                $reader->setLoadSheetsOnly([$definition['sheet']]);
                $spreadsheet = $reader->load($this->file($field)->getRealPath());
                $sheet = $spreadsheet->getSheetByName($definition['sheet']);

                if ($sheet === null) {
                    $this->failedValidationMessage($field, "{$reportLabel}: sheet `{$definition['sheet']}` was not found. Make sure the selected file matches the expected report format.");
                }

                $headers = array_map(
                    static fn (mixed $value): string => trim((string) $value),
                    $sheet->toArray(null, true, true, false)[$definition['headerRow'] - 1] ?? [],
                );

                $missing = array_values(array_filter(
                    $definition['requiredColumns'],
                    static fn (array $alternatives): bool => array_intersect($alternatives, $headers) === [],
                ));
                if ($missing !== []) {
                    $missingLabels = array_map(
                        static fn (array $alternatives): string => implode(' or ', $alternatives),
                        $missing,
                    );

                    $this->failedValidationMessage($field, "{$reportLabel}: required columns were not found: ".implode(', ', $missingLabels).'.');
                }
            } catch (Throwable) {
                $this->failedValidationMessage($field, "{$reportLabel}: the file could not be read as a valid Excel report.");
            }
        }
    }

    private function failedValidationMessage(string $field, string $message): never
    {
        $this->getValidatorInstance()->errors()->add($field, $message);
        throw new ValidationException($this->getValidatorInstance());
    }
}
