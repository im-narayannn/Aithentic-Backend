<?php

namespace Database\Factories;

use App\Models\Address\AddressBook;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class AddressBookFactory extends Factory
{
    protected $model = AddressBook::class;

    public function definition()
    {
        return [
            'LocationTypeId' => null,
            'BuildingName' => $this->faker->company,
            'BuildingNo' => $this->faker->buildingNumber,
            'Floor' => $this->faker->numberBetween(1, 20),
            'Room' => $this->faker->randomNumber(3, true),
            'StreetAddress1' => $this->faker->streetAddress,
            'StreetAddress2' => $this->faker->secondaryAddress,
            'City' => $this->faker->city,
            'State' => $this->faker->state,
            'Zip' => $this->faker->postcode,
            'Country' => $this->faker->country,
            'LocationReference' => null,
            'UserId' => $this->faker->numberBetween(1, 100),
            'CountryIso' => null,
            'Email' => null,
            'PhoneNumber' => null,
            'CostCenter' => null,
            'DeletedAt' => null,
        ];
    }

    public function withLocationTypeId($locationTypeId)
    {
        return $this->state([
            'LocationTypeId' => $locationTypeId,
        ]);
    }

    public function withUserId($userId)
    {
        return $this->state([
            'UserId' => $userId,
        ]);
    }

    public function withLocationReference($locationReference)
    {
        return $this->state([
            'LocationReference' => $locationReference,
        ]);
    }
}
