<?php

namespace Database\Factories;

use App\Models\Company\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

class CompanyFactory extends Factory
{
    protected $model = Company::class;

    public function definition()
    {
        return [
            'CompanyName' => $this->faker->company,
            'ClientID' => $this->faker->unique()->randomNumber(9, true),
            'CompanyStatus' => Company::ACTIVE,
        ];
    }

    public function withClientID($clientId)
    {
        return $this->state([
            'ClientID' => $clientId,
        ]);
    }
}
