<?php

namespace Database\Seeders;

use App\Models\Clients\ClientRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\User\User;
class CreateClientData extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = DB::connection('mysql')
            ->table('ClientRole')
            ->select('ClientRoleName', 'ClientRoleDescription')
            ->get();

        foreach ($roles as $role) {
            ClientRole::create((array) $role);
        }

        $clientData = DB::connection('mysql')
            ->table('Client')
            ->where('ClientId', 1)
            ->get();

        foreach ($clientData as $value) {
            DB::table('Client')->insert((array) $value);
        }

        $users = DB::connection('mysql')
            ->table('User')
            ->whereIn('UserId', [1])
            ->orWhere('Email', 'smartassetcreation@aithentic.com')
            ->Where('Email', User::SCHEDULER_EMAIL)
            ->get();

        foreach ($users as $user) {
            $userId = $user->UserId;

            // Insert user data
            DB::table('User')->insert((array) $user);

            // Fetch and insert related UserClientLink records
            $userClientLinks = DB::connection('mysql')
                ->table('UserClientLink')
                ->where('UserId', $userId)
                ->first();

            DB::table('UserClientLink')->insert((array) $userClientLinks);

            $userRolesLink = DB::connection('mysql')
                ->table('UserRoleLink')
                ->where('UserId', $userId)
                ->first();
                
            DB::table('UserRoleLink')->insert((array) $userRolesLink);
        }

        $userRoles = DB::connection('mysql')
            ->table('UserRole')
            ->where('UserRoleStatus', 'Active')
            ->get();

        foreach ($userRoles as $value) {
            DB::table('UserRole')->insert((array) $value);
        }

        $departments = DB::connection('mysql')
            ->table('Department')
            ->where('ClientId', 1)
            ->get();

        foreach ($departments as $value) {
            DB::table('Department')->insert((array) $value);
        }

        $subscription = DB::connection('mysql')
            ->table('Subscription')
            ->where('ClientId', 1)
            ->get();

        foreach ($subscription as $value) {
            DB::table('Subscription')->insert((array) $value);
        }
    }
}
