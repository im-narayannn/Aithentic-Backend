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

class DownloadTemplate implements WithHeadings, WithTitle, FromArray {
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
     *  This used to setup required params.
     *
     * @param $year
     * @param $month
     * @param $heading
     * @param $data
     */
    public function  __construct($year, $month, $heading, $data, $record) {
        $this->year = $year;
        $this->month = $month;
        $this->heading = $heading;
        $this->data = $data;
        $this->record = $record;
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
    public function array(): array {
        try {
            if (\sizeof($this->data) > 0) {
                return $this->data;
            } else {
                return [];
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @return string
     */
    public function title(): string {
        return SHEET_NAME;
    }
}
