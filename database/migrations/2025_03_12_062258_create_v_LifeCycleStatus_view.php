<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement("CREATE VIEW `v_LifeCycleStatus` AS select `lc`.`LifeCycleStatusId` AS `LifeCycleStatusId`,`tt`.`TechTypesId` AS `TechTypesId`,`tt`.`TechType` AS `TechType`,`lc`.`ClientID` AS `ClientID`,`lc`.`LifeCycleStatusName` AS `LifeCycleStatusName`,`lc`.`LifeCycleDescription` AS `LifeCycleDescription`,`lc`.`LifeCycleStatus` AS `LifeCycleStatus` from (`LifeCycleStatus` `lc` join `TechTypes` `tt` on((`lc`.`TechTypesId` = `tt`.`TechTypesId`)))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("DROP VIEW IF EXISTS `v_LifeCycleStatus`");
    }
};
