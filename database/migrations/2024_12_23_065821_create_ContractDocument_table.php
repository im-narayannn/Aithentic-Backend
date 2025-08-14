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
        Schema::create('ContractDocument', function (Blueprint $table) {
            $table->increments('ContractDocumentId');
            $table->string('DocumentLink')->default('');
            $table->string('DocumentBucketKey')->default('');
            $table->string('DocumentOriginalName')->default('');
            $table->unsignedInteger('ContractId');
            $table->unsignedInteger('ContractTermId')->index('contractdocument_contractterm');
            $table->enum('ContractDocumentStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['ContractId', 'ContractTermId'], 'ContractDocument_contractid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContractDocument');
    }
};
