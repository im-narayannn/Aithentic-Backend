<?php

namespace Database\Factories;

use App\Models\Clients\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

class ClientFactory extends Factory
{
    protected $model = Client::class;

    public function definition()
    {
        return [
            'RoleId' => 1,
            'ProfileComplete' => 1,
            'AssetIdConfig' => 1,
            'EmployeeIdConfig' => 1,
            'LocationIdConfig' => 1,
            'TimeZoneId' => 1,
            'HardwareProductLifeYears' => 4,
            'ClientStatus' => Client::ACTIVE,
        ];
    }
}
