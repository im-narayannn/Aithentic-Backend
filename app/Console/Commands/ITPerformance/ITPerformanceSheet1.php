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

class ITPerformanceSheet1 implements FromArray, WithStyles, WithMapping, ShouldAutoSize, WithEvents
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
            '8' => ['borders' => ['top' => ['borderStyle' => Border::BORDER_THICK]]],
            '10' => ['borders' => ['bottom' => ['borderStyle' => Border::BORDER_THICK]]],
            '11' => ['borders' => ['top' => ['borderStyle' => Border::BORDER_THICK]]],
            '12' => ['borders' => ['top' => ['borderStyle' => Border::BORDER_THICK]]],
            '14' => ['borders' => ['bottom' => ['borderStyle' => Border::BORDER_THICK]]],
            '17' => ['font' => ['size' => 14], 'borders' => ['top' => ['borderStyle' => Border::BORDER_THICK], 'bottom' => ['borderStyle' => Border::BORDER_THICK]], 'alignment' => ['vertical' => 'center']],
            'A7' => ['font' => ['size' => 16]],
            'A16' => ['font' => ['size' => 16]],
            'A18' => ['font' => ['bold' => true]],
            'B1' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']]],
            'B3' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']], 'alignment' => ['horizontal' => 'right']],
            'B5' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']]],
            // 'B8' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']]],
            'B9' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']]],
            'B10' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']]],
            'B13' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']]],
            'B14' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']]],
            'C1' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']], 'alignment' => ['horizontal' => 'right']],
            'C3' => ['font' => ['color' => ['argb' => '006100']]],
            'C5' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']], 'alignment' => ['horizontal' => 'right']],
            // 'C8' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']]],
            'C9' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']]],
            'C10' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']]],
            'C13' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']]],
            'C14' => ['font' => ['color' => ['argb' => '006100']], 'fill' => ['fillType'   => Fill::FILL_SOLID, 'startColor' => ['argb' => 'c6efce']]],
            'E17' => ['borders' => ['right' => ['borderStyle' => Border::BORDER_THICK]]],
            'A8:A10' => ['borders' => ['left' => ['borderStyle' => Border::BORDER_THICK], 'bottom' => ['borderStyle' => Border::BORDER_THICK]]],
            'C8:C10' => ['borders' => ['right' => ['borderStyle' => Border::BORDER_THICK], 'bottom' => ['borderStyle' => Border::BORDER_THICK]]],
            'C12:C14' => ['borders' => ['right' => ['borderStyle' => Border::BORDER_THICK], 'bottom' => ['borderStyle' => Border::BORDER_THICK]]]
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
                    __('message.values'),
                    __('message.usd_currency'),
                    THOUSANDS,
                ],
                [],
                [
                    __('message.revenue'),
                    !$this->data['Revenue'] ? '' : $this->formatter->formatCurrency($this->data['Revenue'], __('message.usd_currency'))
                ],
                [],
                [
                    __('message.industry_avg'),
                    $this->data['Industry']->IndustryName,
                    !$this->data['Industry']->SpendPercentageIT  ? '' : $this->data['Industry']->SpendPercentageIT . '%'
                ],
                [],
                [
                    __('message.data_quality')
                ],
                [
                    '',
                    __('message.total_qty'),
                    __('message.total_cost'),
                ],
                [
                    __('message.active_assets'),
                    !$this->data['DataQuality']->ActiveAssetsOutFYCount ? '0' : $this->data['DataQuality']->ActiveAssetsOutFYCount,
                    !$this->data['DataQuality']->ActiveAssetsOutFYSum ? '0' : $this->data['DataQuality']->ActiveAssetsOutFYSum,
                ],
                [
                    __('message.inactive_assets'),
                    !$this->data['DataQuality']->InactiveAssetsInFYCount ? '0' : $this->data['DataQuality']->InactiveAssetsInFYCount,
                    !$this->data['DataQuality']->InactiveAssetsInFYSum ? '0' : $this->data['DataQuality']->InactiveAssetsInFYSum,
                ],
                [],
                [
                    '',
                    __('message.total_qty'),
                    __('message.total_cost'),
                ],
                [
                    __('message.budget_assets'),
                    !$this->data['DataQuality']->ActiveAssetsWithBudgetQTY ? '0' : $this->data['DataQuality']->ActiveAssetsWithBudgetQTY,
                    !$this->data['DataQuality']->ActiveAssetsWithBudgetSum ? '0' : $this->data['DataQuality']->ActiveAssetsWithBudgetSum
                ],
                [
                    __('message.non_budget_assets'),
                    !$this->data['DataQuality']->ActiveAssetsWithoutBudgetQTY ? '0' : $this->data['DataQuality']->ActiveAssetsWithoutBudgetQTY,
                    null,
                ],
                [],
                [
                    __('message.financial_year_spends')
                ],
                $this->heading,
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
                $event->sheet->getRowDimension(7)->setRowHeight(30);
                $event->sheet->getRowDimension(16)->setRowHeight(30);
                $event->sheet->getRowDimension(17)->setRowHeight(50);
            },
        ];
    }
}
