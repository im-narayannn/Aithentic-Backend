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
        Schema::create('ContractTerm', function (Blueprint $table) {
            $table->increments('ContractTermId');
            $table->string('ContractTermName', 50)->default('');
            $table->string('DocumentLink')->default('');
            $table->string('DocumentBucketKey')->default('');
            $table->string('DocumentOriginalName')->default('');
            $table->unsignedInteger('ClientId')->default(1);
            $table->unsignedInteger('LanguageId')->default(1);
            $table->enum('ContractTermStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContractTerm');
    }
};
