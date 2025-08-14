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
        Schema::create('SipIntegrationClient', function (Blueprint $table) {
            $table->increments('IntegrationClientId');
            $table->unsignedInteger('ClientId')->nullable()->index('fk1_sipintegrationclient');
            $table->unsignedInteger('BrandProductId')->nullable()->index('fk2_sipintegrationclient');
            $table->string('ProductTenantName', 200)->nullable();
            $table->string('ProductTenantId', 200);
            $table->string('Status', 20)->nullable();
            $table->timestamp('StatusUpdatedOn')->nullable();
            $table->string('ScheduleName', 50)->nullable();
            $table->string('OnDemandSchedule', 50)->nullable();
            $table->string('CreatedBy', 20)->nullable();
            $table->timestamp('CreatedAt')->nullable();
            $table->string('ModifiedBy', 20)->nullable();
            $table->timestamp('ModifiedAt')->nullable();
            $table->string('DeletedBy', 20)->nullable();
            $table->timestamp('DeletedAt')->nullable();
            $table->text('Token')->nullable();
            $table->unsignedInteger('ItemTechId')->nullable()->index('k_itemtechid');
            $table->string('OrganisationName', 100)->nullable();
            $table->timestamp('BillingStartDate')->nullable();

            $table->index(['ClientId', 'ProductTenantId'], 'k_clientid_producttenantid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('SipIntegrationClient');
    }
};
