<?php

namespace App\Console\Commands\Base;

use App\Services\v8\Location;
use Illuminate\Support\Facades\Log;

class BaseLocation
{
    /**
     * @var object
     */
    public $request;

    /**
     * @var array
     */
    public $response=[];


    /**
     * @param $request
     * @return array
     */
    public function parse($request, $user)
    {
        try {
            $this->request = $request;
            if (isset($request->Filters)) {
                $this->request->Filters = (array)$request->Filters;
            }
            $this->request->UserId = $user->UserId;
            $filterData = (new Location)->getAction($this->request, 'getLocation');
            $this->response = [];
            foreach($filterData as $filter)
            {
                $filtervalue = [
                    'locationName' => $filter['LocationTypeName'] ?? '-',
                    'room' => $filter['Room'] ?? '-',
                    'floor' => $filter['Floor'] ?? '-',
                    'building name' => $filter['BuildingName'] ?? '-',
                    'address Line 1' => $filter['StreetAddress1'] ?? '-',
                    'address Line 2' => $filter['StreetAddress2'] ?? '-',
                    'city'         => $filter['City'] ?? '-',
                    'state'        => $filter['State'] ?? '-',
                    'zip code' => $filter['Zip'] ?? '-',
                    'country'      => $filter['Country'] ?? '-',
                    'technology_count' => $filter['TechnologyCount'] == 0 || $filter['TechnologyCount'] == '' ?  '0' : $filter['TechnologyCount'],
                    'status' => $filter['LocationTypeStatus'],
                ];
                array_push($this->response, $filtervalue);
            }
            return $this->response;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
