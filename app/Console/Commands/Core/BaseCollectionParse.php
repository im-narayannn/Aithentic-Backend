<?php

namespace App\Console\Commands\Core;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/*
    |--------------------------------------------------------------------------
    | This class used to collect and create collection of data
    |--------------------------------------------------------------------------
    |
    | When dealing large data multiple sheets will get create
    | By Month and export data on each sheet
*/

class BaseCollectionParse implements WithHeadings, WithTitle, FromArray
{
    /**
     * @var string
     */
    public $year = '';

    /**
     * @var string
     */
    public $month = '';

    /**
     * @var array
     */
    public $heading = [];

    /**
     * @var array
     */
    public  $data = [];

    /**
     * @var int
     */
    public $record = 0;

    /**
     * @var string
     */
    public $sheetName;

    /**
     *  This used to setup required params.
     *
     * @param $year
     * @param $month
     * @param $heading
     * @param $data
     */
    public function  __construct($year, $month, $heading, $data, $record, $sheetName = null)
    {
        $this->year = $year;
        $this->month = $month;
        $this->heading = $heading;
        $this->data = $data;
        $this->record = $record;
        $this->sheetName = $sheetName;
    }

    /**
     * @return array
     */
    public function headings() : array {
        return $this->heading;
    }

    /**
     * @return array
     */
    public function array(): array
    {
        try {
            if (\sizeof($this->data) > 0) {
                // sheets data
                // return ($this->month > 1)
                //     ? array_slice($this->data, (RECORDS_COUNT*($this->month - 1)) + 1, $this->record)
                //     : array_slice($this->data, 0, $this->record);

                // now, no need of sheets
                return $this->data;
            } else {
                return [];
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * @return string
     */
    public function title(): string
    {
        return $this->sheetName ?? SHEET_NAME;
    }
}
