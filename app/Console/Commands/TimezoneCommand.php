<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\TimeZone;

class TimezoneCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:timezone';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'This command is used to insert all timezone in Timezone table';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $timezones = $this->timezone_list();
        $modified = [];
        $index = 0;
        foreach($timezones as $key => $timezone){
            $modified[++$index] =  array( 'format' => $timezone, 'value' =>$key);
        }
        foreach ($modified as $i => $m){
            TimeZone::create([
                'Name' => $m['format'],
                'TzValue' => $m['value']
            ]);
        }
    }

    /**
     * @algorithm (GMT-05:00) Eastern Time - New York
     * @return array
     */
    private function timezones()
    {
        $timezones = \DateTimeZone::listIdentifiers();
        $items = array();
        foreach($timezones as $timezoneId) {
            $timezone = new \DateTimeZone($timezoneId);
            $offsetInSeconds = $timezone->getOffset(new \DateTime());
            $items[$timezoneId] = $offsetInSeconds;
        }
        asort($items);
        array_walk ($items, function (&$offsetInSeconds, &$timezoneId) {
            $offsetPrefix = $offsetInSeconds < 0 ? '-' : '+';
            $offset = gmdate('H:i', abs($offsetInSeconds));
            $offset = "(GMT${offsetPrefix}${offset}) ".$timezoneId;
            $offsetInSeconds = $offset;
        });
        return $items;
    }

    private function timezone_list()
    {
        $json = file_get_contents(__DIR__.'/../../../data/timezone.json');
        return json_decode($json,true);
    }
}
