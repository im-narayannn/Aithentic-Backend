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
        Schema::create('ContractEmailCC', function (Blueprint $table) {
            $table->increments('ContractEmailCCId');
            $table->string('ContactName', 45)->nullable();
            $table->string('ContactEmail', 45)->nullable();
            $table->unsignedInteger('ContractId')->index('ContractEmailCC_contractid');
            $table->unsignedInteger('UserId')->nullable()->index('userid');
            $table->unsignedInteger('CompanyContactId')->nullable()->index('companycontactid');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->nullable()->default('Active')->comment('1->Active 2->Inactive 3->Deleted');
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContractEmailCC');
    }
};
