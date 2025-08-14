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
        DB::statement("CREATE VIEW `v_ItemTech` AS
        SELECT `item`.`ItemTechId`,`item`.`ClientId`,`item`.`BrandProductId`,`item`.`BrandId`,`b`.`BrandName`,
        `item`.`TechTypesId`,`tt`.`TechType`,`item`.`TechGroupId`,`tg`.`GroupName`,`item`.`AssetId`,
        `item`.`PurchaseOrderNo`,`item`.`ItemTechStatus`,`item`.`PurchaseDt`,`item`.`WarrantyEndDt`,
        `item`.`LifeCycleStatusId`,`sta`.`LifeCycleStatusName`,`item`.`StatusChangeDt`,`item`.`Comment`,
        `item`.`AddressBookId`,`item`.`DepartmentId`,`dept`.`DepartmentName`,`item`.`ItemAssignedId`,
        `assign`.`AssignedName`,`item`.`SupplierId`,`item`.`SupportPartnerId`,`item`.`CostCenter`,
        `item`.`CreatedBy`,`item`.`UpdatedBy`,`item`.`CreatedAt`,`item`.`UpdatedAt`,`assign`.`UserId`
        AS `ItemAssignedUserId`
        FROM (
            (
                (
                    (
                        (
                            (
                                (
                                    SELECT `it`.`ItemTechId`,`it`.`ClientId`,`it`.`BrandProductId`,`it`.`BrandId`,
                                    `it`.`ItemTechStatus`,`it`.`TechTypesId`,`it`.`TechGroupId`,`it`.`AssetId`,
                                    `it`.`PurchaseOrderNo`,`it`.`PurchaseDt`,`it`.`WarrantyEndDt`,
                                    `it`.`LifeCycleStatusId`,`it`.`StatusChangeDt`,`it`.`AddressBookId`,
                                    `it`.`DepartmentId`,`it`.`ItemAssignedId`,`it`.`Comment`,`it`.`SupplierId`,
                                    `it`.`SupportPartnerId`,`it`.`CostCenter`,`it`.`CreatedBy`,`it`.`UpdatedBy`,
                                    `it`.`CreatedAt`,`it`.`UpdatedAt`
                                    FROM `ItemTech` `it`
                                ) `item`
                                JOIN `Brand` `b` ON (`b`.`BrandId` = `item`.`BrandId`)
                            )
                            JOIN `TechTypes` `tt` ON (`tt`.`TechTypesId` = `item`.`TechTypesId`)
                        )
                        JOIN `TechGroup` `tg` ON (`tg`.`TechGroupId` = `item`.`TechGroupId`)
                    )
                    JOIN `LifeCycleStatus` `sta`
                        ON (`sta`.`LifeCycleStatusId` = `item`.`LifeCycleStatusId` AND `sta`.`TechTypesId` = `item`.`TechTypesId`)
                )
                JOIN `Department` `dept` ON (`dept`.`DepartmentId` = `item`.`DepartmentId`)
            )
            JOIN `v_ItemAssigned` `assign` ON (`assign`.`ItemAssignedId` = `item`.`ItemAssignedId`)
        )");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("DROP VIEW IF EXISTS `v_ItemTech`");
    }
};
