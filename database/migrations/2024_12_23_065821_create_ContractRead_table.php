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
        Schema::create('ContractRead', function (Blueprint $table) {
            $table->increments('Id');
            $table->unsignedInteger('ContractId');
            $table->unsignedInteger('UserId');

            $table->unique(['ContractId', 'UserId'], 'ContractRead_contractid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContractRead');
    }
};
