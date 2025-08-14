<?php

namespace App\Console\Commands\ITPerformance;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use NumberFormatter;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/*
    |--------------------------------------------------------------------------
    | This class used to collect and create collection of data
    |--------------------------------------------------------------------------
    |
    | Export ITPerformance data
*/

class SupplierLocationBudgetCheck implements FromArray, WithStyles, WithMapping, ShouldAutoSize, WithEvents
{
    /**
     * @var array
     */
    public $heading = [];

    /**
     * @var array
     */
    public  $data = [];

    /**
     *  This used to setup required params.
     *
     * @param $heading
     * @param $data
     */
    public function  __construct($heading, $data)
    {
        $this->heading = $heading;
        $this->data = $data;
        $this->formatter = new \NumberFormatter(US_CURRENCY_FORMAT,  \NumberFormatter::CURRENCY);
        $this->formatter->setSymbol(\NumberFormatter::CURRENCY_SYMBOL, '');
    }

    /**
     * @return mixed
     */
    public function styles(Worksheet $sheet)
    {
        return [
            // Style the first row as bold text.
            '2' => ['borders' => ['top' => ['borderStyle' => Border::BORDER_THICK]]],
            '10' => ['borders' => ['bottom' => ['borderStyle' => Border::BORDER_THICK]]],
            'B2:B10' => ['borders' => ['right' => ['borderStyle' => Border::BORDER_THICK], 'bottom' => ['borderStyle' => Border::BORDER_THICK]]],
            'F13' => ['borders' => ['right' => ['borderStyle' => Border::BORDER_THICK], 'bottom' => ['borderStyle' => Border::BORDER_THICK]]],
            'A1' => ['font' => ['size' => 16]],
            'A12' => ['font' => ['size' => 16]],
            '13' => ['font' => ['size' => 14], 'borders' => ['top' => ['borderStyle' => Border::BORDER_THICK], 'bottom' => ['borderStyle' => Border::BORDER_THICK]], 'alignment' => ['vertical' => 'center']],
        ];
    }

    /**
     * @return array
     */
    public function map($query): array
    {
        try {
            return [
                [
                    __('message.data_quality')
                ],
                [
                    '',
                    __('message.total_qty'),
                ],
                [
                    __('message.no_data', ['name' => 'supplier']),
                    $this->data['noSupplier'] > 0 ? $this->data['noSupplier'] : '0',
                ],
                [
                    __('message.no_data', ['name' => 'location']),
                    $this->data['noLocation'] > 0 ? $this->data['noLocation'] : '0',
                ],
                [
                    __('message.no_data', ['name' => 'budget payment value']),
                    $this->data['noBudget'] > 0 ? $this->data['noBudget'] : '0',
                ],
                [
                    __('message.no_data', ['name' => 'supplier and budget payment value']),
                    $this->data['noBudgetAndSupplier'] > 0 ? $this->data['noBudgetAndSupplier'] : '0',
                ],
                [
                    __('message.no_data', ['name' => 'supplier and location value']),
                    $this->data['nolocationAndSupplier'] > 0 ? $this->data['nolocationAndSupplier'] : '0',
                ],
                [
                    __('message.no_data', ['name' => 'location and budget payment value']),
                    $this->data['noBudgetAndLocation'] > 0 ? $this->data['noBudgetAndLocation'] : '0',
                ],
                [
                    __('message.no_data', ['name' => 'supplier, location and budget payment value']),
                    $this->data['noBudgetAndLocationAndSupplier'] > 0 ? $this->data['noBudgetAndLocationAndSupplier'] : '0',
                ],
                [
                    __('message.total_assets'),
                    $this->data['totalAssets'] > 0 ? $this->data['totalAssets'] : '0'
                ],
                [],
                [
                    __('message.budget_by', ['name' => $this->data['CompanyName'], 'reportname' => 'Supplier and Location'])
                ],
                $this->heading['SupplierLocationCheck'],
                ...$this->data['Data']
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * @return array
     */
    public function array(): array
    {
        try {
            return [1]; // return not empty array in order to fill the mapping method data, since we are designing page and data
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $event->sheet->getRowDimension(1)->setRowHeight(30);
                $event->sheet->getRowDimension(12)->setRowHeight(30);
                $event->sheet->getRowDimension(13)->setRowHeight(50);
                $event->sheet->setTitle('Supplier Spend By Location');
            },
        ];
    }
}
