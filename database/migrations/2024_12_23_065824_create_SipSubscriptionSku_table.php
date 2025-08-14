<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSipSubscriptionSkuTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('SipSubscriptionSku', function (Blueprint $table) {
            $table->id('SubscriptionSkuId')->unsigned(); // Auto-increment, primary key
            $table->string('Id', 200)->nullable();
            $table->unsignedInteger('ClientId')->nullable();
            $table->unsignedInteger('BrandProductId')->nullable();
            $table->unsignedInteger('ApiId')->nullable();
            $table->unsignedInteger('WorkerId')->nullable();
            $table->string('AppliesTo', 20)->nullable();
            $table->string('SkuId', 100)->nullable();
            $table->string('SkuPartNumber', 100); // Not nullable
            $table->unsignedInteger('ConsumedUnits')->nullable();
            $table->string('CapabilityStatus', 10)->nullable();
            $table->string('Status', 20)->nullable();
            $table->string('CreatedBy', 20)->nullable();
            $table->timestamp('CreatedAt')->nullable();
            $table->string('ModifiedBy', 20)->nullable();
            $table->timestamp('ModifiedAt')->nullable();
            $table->string('DeletedBy', 20)->nullable();
            $table->timestamp('DeletedAt')->nullable();
            $table->unsignedInteger('ItemTechId'); // Not nullable
            $table->string('check_sum', 255)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('SipSubscriptionSku');
    }
}
