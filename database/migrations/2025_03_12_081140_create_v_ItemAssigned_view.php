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
        DB::statement("CREATE VIEW `v_ItemAssigned` AS
        SELECT `ia`.`ItemAssignedId`,
        CASE
            WHEN `ia`.`UserId` IS NULL THEN (`ia`.`FirstName` || ' ' || `ia`.`LastName`)
            ELSE (`u`.`FirstName` || ' ' || `u`.`LastName`)
        END AS `AssignedName`,
        CASE
            WHEN `ia`.`UserId` IS NULL THEN `ia`.`AssignedEmail`
            ELSE `u`.`Email`
        END AS `AssignedEmail`,
        CASE
            WHEN `ia`.`UserId` IS NULL THEN `ia`.`AssignedEmployeeId`
            ELSE `u`.`EmployeeId`
        END AS `AssignedEmployeeId`,
        CASE
            WHEN `ia`.`UserId` IS NULL THEN 'EXT'
            ELSE 'INT'
        END AS `EmpType`,
        `ia`.`UserId`, `ia`.`ClientId`
        FROM `ItemAssigned` `ia`
        LEFT JOIN `User` `u` ON (`ia`.`UserId` = `u`.`UserId`)");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("DROP VIEW IF EXISTS `v_ItemAssigned`");
    }
};
