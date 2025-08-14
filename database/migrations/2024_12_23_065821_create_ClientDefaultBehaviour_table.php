<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ClientDefaultBehaviour', function (Blueprint $table) {
            $table->increments('Id');
            $table->unsignedInteger('ClientId')->nullable()->unique('ClientDefaultBehaviour_clientid');
            $table->tinyInteger('AutomaticDiscoveredAssets')->nullable()->default(1);
            $table->tinyInteger('MostLikelyProduct')->nullable()->default(1);
            $table->unsignedInteger('ItemAssignedId')->nullable()->index('itemassignedid');
            $table->unsignedInteger('AddressBookId')->nullable()->index('addressbookid');
            $table->unsignedInteger('DepartmentId')->nullable()->index('departmentid');
            $table->unsignedInteger('UpdatedBy')->nullable();
            $table->unsignedInteger('CreatedBy')->nullable();
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();

            $table->index(['ClientId'], 'clientid_2');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ClientDefaultBehaviour');
    }
};
