<?php

namespace Database\Factories;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;
use Faker\Factory as FakerFactory;

class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition()
    {
        $dateFormatId = DB::table('DateFormat')
            ->inRandomOrder()
            ->value('DateFormatId');

        $faker = FakerFactory::create();

        return [
            'FirstName' => $faker->firstName,
            'LastName' => $faker->lastName,
            'Email' => $faker->unique()->safeEmail,
            'Password' => bcrypt('password'),
            'CountryCode' => $faker->countryCode,
            'MobileNo' => $faker->unique()->phoneNumber,
            'UserStatus' => User::ACTIVE,
            'Position' => $faker->jobTitle,
            'CountryIso' => $faker->countryISOAlpha3,
            'ClientDeptLinkId' => $faker->optional()->randomNumber(),
            'LocationTypeId' => $faker->optional()->randomNumber(),
            'EmployeeId' => $faker->unique()->randomNumber(),
            'DateFormatId' => $dateFormatId ?? 1,
            'CurrencyId' => 1,
            'LanguageId' => 1,
            'TimeZoneId' => 1,
            'LastLogin' => $faker->optional()->dateTime(),
            'IsAccountCreated' => 0,
            'UserType' => 0,
            'LinkExpire' => 0,
            'LinkDate' => now(),
        ];
    }

    public function withClientDeptLinkId($clientDeptLinkId)
    {
        return $this->state([
            'ClientDeptLinkId' => $clientDeptLinkId,
        ]);
    }

    public function withLocationTypeId($locationTypeId)
    {
        return $this->state([
            'LocationTypeId' => $locationTypeId,
        ]);
    }
}
