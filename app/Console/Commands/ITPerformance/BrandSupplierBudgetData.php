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

class BrandSupplierBudgetData implements FromArray, WithStyles, WithMapping, ShouldAutoSize, WithEvents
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
    *
    * Applies specific styles to the cells in a worksheet.
    * @param Worksheet $sheet The worksheet to apply styles to.
    * @return array An array containing the style configurations for the cells.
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
    *
    * Maps the data to an array structure representing a report.
    * @return array An array representing the mapped report data.
    * @throws \Exception If an exception occurs during the mapping process.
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
                    __('message.no_data', ['name' => 'brand']),
                    $this->data['noBrand'] > 0 ? $this->data['noBrand'] : '0',
                ],
                [
                    __('message.no_data', ['name' => 'supplier']),
                    $this->data['noSupplier'] > 0 ? $this->data['noSupplier'] : '0',
                ],
                [
                    __('message.no_data', ['name' => 'budget payment value']),
                    $this->data['noBudget'] > 0 ? $this->data['noBudget'] : '0',
                ],
                [
                    __('message.no_data', ['name' => 'brand and budget payment value']),
                    $this->data['noBudgetAndBrand'] > 0 ? $this->data['noBudgetAndBrand'] : '0',
                ],
                [
                    __('message.no_data', ['name' => 'brand and supplier value']),
                    $this->data['noBrandAndSupplier'] > 0 ? $this->data['noBrandAndSupplier'] : '0',
                ],
                [
                    __('message.no_data', ['name' => 'supplier and budget payment value']),
                    $this->data['noBudgetAndSupplier'] > 0 ? $this->data['noBudgetAndSupplier'] : '0',
                ],
                [
                    __('message.no_data', ['name' => 'brand, supplier and budget payment value']),
                    $this->data['noBudgetAndBrandAndSupplier'] > 0 ? $this->data['noBudgetAndBrandAndSupplier'] : '0',
                ],
                [
                    __('message.total_assets'),
                    $this->data['totalAssets'] > 0 ? $this->data['totalAssets'] : '0'
                ],
                [],
                [
                    __('message.budget_by', ['name' => $this->data['CompanyName'], 'reportname' => 'Brand and Supplier'])
                ],
                $this->heading[BRAND_SUPPLIER_BUDGET_CHECK],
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

    /**
    **
    * Registers event listeners for specific events during the creation of a spreadsheet.
    * @return array An array containing the event listener configuration.
    */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $event->sheet->getRowDimension(1)->setRowHeight(30);
                $event->sheet->getRowDimension(12)->setRowHeight(30);
                $event->sheet->getRowDimension(13)->setRowHeight(50);
                $event->sheet->setTitle('Brand Spend By Supplier');
            },
        ];
    }
}
