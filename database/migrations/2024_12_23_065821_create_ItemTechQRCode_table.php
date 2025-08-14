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
        Schema::create('ItemTechQRCode', function (Blueprint $table) {
            $table->increments('ItemTechQRCodeId');
            $table->unsignedInteger('ItemTechId')->index('ItemTechQRCode_itemtechid');
            $table->text('QRCode');
            $table->text('QRCodeUrl');
            $table->unsignedInteger('DownloadCnt')->default(0);
            $table->unsignedInteger('PrintCnt')->default(0);
            $table->enum('IsPublic', ['True', 'False'])->default('False')->comment('1-True,2-False');
            $table->unsignedInteger('CreatedBy');
            $table->unsignedInteger('UpdatedBy');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active');
            $table->string('FileFormat', 5);
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->nullable()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ItemTechQRCode');
    }
};
