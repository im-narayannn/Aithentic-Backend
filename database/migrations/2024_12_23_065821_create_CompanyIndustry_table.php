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
        Schema::create('CompanyIndustry', function (Blueprint $table) {
            $table->increments('CompanyIndustryId');
            $table->unsignedInteger('IndustryId')->nullable()->index('industryid');
            $table->unsignedInteger('CompanyId')->nullable()->index('CompanyIndustry_companyid');
            $table->date('Q1End')->nullable();
            $table->date('Q2End')->nullable();
            $table->date('Q3End')->nullable();
            $table->date('Q4End')->nullable();
            $table->date('Q1Start')->nullable();
            $table->date('Q2Start')->nullable();
            $table->date('Q3Start')->nullable();
            $table->date('Q4Start')->nullable();
            $table->unsignedInteger('RevenueCurrencyId')->nullable()->index('companyindustry_ibfk_1');
            $table->decimal('Revenue', 12)->nullable();
            $table->integer('Employees')->nullable();
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->nullable()->useCurrent();

            $table->unique(['CompanyId', 'Revenue'], 'companyid_2');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('CompanyIndustry');
    }
};
