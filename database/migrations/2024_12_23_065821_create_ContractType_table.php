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
        Schema::create('ContractType', function (Blueprint $table) {
            $table->increments('ContractTypeId');
            $table->unsignedInteger('ClientId')->default(0)->index('ContractType_clientid');
            $table->string('TypeName', 50)->default('')->unique('typename');
            $table->unsignedInteger('ClientRoleIdFrom')->index('contracttype_clientrole1');
            $table->unsignedInteger('ClientRoleIdTo')->index('contracttype_clientrole2');
            $table->string('TypeDescription', 100)->default('')->index('typedescription');
            $table->unsignedInteger('LanguageId')->default(1)->index('contracttype_fk1');
            $table->enum('ContractTypeStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->date('ExpireDt')->default('9999-01-01');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContractType');
    }
};
