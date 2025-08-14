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
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PastDueRenewalAssets implements FromArray, WithStyles, WithMapping, ShouldAutoSize, WithEvents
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
     * @var \NumberFormatter
     */
    public $formatter;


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
            'E3:R3' => ['borders' => ['right' => ['borderStyle' => Border::BORDER_THICK], 'bottom' => ['borderStyle' => Border::BORDER_THICK]]],
            'E2:R2' => ['borders' => ['top' => ['borderStyle' => Border::BORDER_THICK], 'right' => ['borderStyle' => Border::BORDER_THICK]]],
            'A3:D3' => ['borders' => ['bottom' => ['borderStyle' => Border::BORDER_THICK], 'top' => ['borderStyle' => Border::BORDER_THICK]]],
            'E2:E3' => ['borders' => ['left' => ['borderStyle' => Border::BORDER_THICK]]],
            'A1' => ['font' => ['size' => 16]],
            '2' => ['font' => ['bold' => true]],
            '3' => ['font' => ['bold' => true, 'size' => 11]],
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
                    'Past Due Renewals'
                ],
                [
                    '', '', '', '', ...$this->heading['PastDueRenewalAsset']
                ],
                [
                   ...$this->heading['AssetsReportDataheading'], '', ...$this->heading['AssetsDataheading'], ...$this->heading['AssetsDataheading'], ...$this->heading['AssetsDataheading'], ...$this->heading['AssetsDataheading'], ...$this->heading['AssetsDataheading'], ...$this->heading['AssetsDataheading'], ...$this->heading['AssetsDataheading']
                ],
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
                // Set the row height for the fifth row to 30
                $event->sheet->getRowDimension(1)->setRowHeight(30);
                
                // Set the title of the sheet to 'Assets YTD and Forecast Data'
                $event->sheet->setTitle('Past Due Renewals');
            },
        ];
    }
}
