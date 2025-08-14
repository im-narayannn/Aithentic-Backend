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

class ForecastAndYTDData implements FromArray, WithStyles, WithMapping, ShouldAutoSize, WithEvents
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
            '4' => ['borders' => ['bottom' => ['borderStyle' => Border::BORDER_THICK]]],
            '6' => ['borders' => ['top' => ['borderStyle' => Border::BORDER_THICK]]],
            '8' => ['borders' => ['bottom' => ['borderStyle' => Border::BORDER_THICK]]],
            'c2:c4' => ['borders' => ['right' => ['borderStyle' => Border::BORDER_THICK], 'bottom' => ['borderStyle' => Border::BORDER_THICK]]],
            'c6:c8' => ['borders' => ['right' => ['borderStyle' => Border::BORDER_THICK], 'bottom' => ['borderStyle' => Border::BORDER_THICK]]],
            'E11' => ['borders' => ['right' => ['borderStyle' => Border::BORDER_THICK], 'bottom' => ['borderStyle' => Border::BORDER_THICK]]],
            'A1' => ['font' => ['size' => 16]],
            'A10' => ['font' => ['size' => 16]],
            'A12' => ['font' => ['bold' => true]],
            '11' => ['font' => ['size' => 14], 'borders' => ['top' => ['borderStyle' => Border::BORDER_THICK], 'bottom' => ['borderStyle' => Border::BORDER_THICK]], 'alignment' => ['vertical' => 'center', 'horizontal' => 'center']],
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
                    '', ...$this->heading['AssetsDataheading']
                ],
                [
                    __('message.active_assets_outside_fy'),
                    $this->data['ActiveTechQTY'] > 0 ? $this->data['ActiveTechQTY'] : '0',
                    $this->data['ActiveTechSum'] > 0 ? $this->data['ActiveTechSum'] : '0',
                ],
                [
                    __('message.non_active_assets_outside_fy'),
                    $this->data['NonActiveTechQTY'] > 0 ? $this->data['NonActiveTechQTY'] : '0',
                    $this->data['NonActiveTechSum'] > 0 ? $this->data['NonActiveTechSum'] : '0',
                ],
                [],
                [
                    '', ...$this->heading['AssetsDataheading']
                ],
                [
                    __('message.active_tech_with_budget'),
                    $this->data['ActiveTechWithBudgetQTY'] > 0 ? $this->data['ActiveTechWithBudgetQTY'] : '0',
                    $this->data['ActiveTechWithBudgetSum'] > 0 ? $this->data['ActiveTechWithBudgetSum'] : '0',
                ],
                [
                    __('message.active_tech_without_budget'),
                    $this->data['ActiveTechWithoutBudgetQTY'] > 0 ? $this->data['ActiveTechWithoutBudgetQTY'] : '0',
                    $this->data['ActiveTechWithoutBudgetSum'] > 0 ? $this->data['ActiveTechWithoutBudgetSum'] : '0',
                ],
                [],
                [
                    __('message.financial_year_spend'),
                ],
                $this->heading['ForecastYTD'],
                [
                    __('message.totals'),
                    $this->data['totalFYYTD'] > 0 ? $this->data['totalFYYTD'] : '0',
                    $this->data['totalFYForecast'] > 0 ? $this->data['totalFYForecast'] : '0',
                    $this->data['totalFY'] > 0 ? $this->data['totalFY'] : '0',
                    $this->data['totalPercentage'] > 0 ? $this->data['totalPercentage'] : '',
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
                
                // Set the row height for the fourteenth row to 30
                $event->sheet->getRowDimension(10)->setRowHeight(30);
                
                // Set the row height for the fifteenth row to 50
                $event->sheet->getRowDimension(11)->setRowHeight(50);

                // single col alignment
                $event->sheet->getStyle('E')->getAlignment()->setHorizontal('right');
                $event->sheet->getStyle('E11')->getAlignment()->setHorizontal('center');
                
                // Set the title of the sheet to 'Assets YTD and Forecast Data'
                $event->sheet->setTitle('Fiscal Year Forecast');
            },
        ];
    }
}
