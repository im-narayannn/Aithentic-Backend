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
        Schema::create('ClientMessageContract', function (Blueprint $table) {
            $table->increments('ClientMessageContractId');
            $table->unsignedInteger('ClientMessageId')->index('ClientMessageContract_clientmessage_id');
            $table->unsignedInteger('ContractId')->index('contract_id');
            $table->enum('Status', ['Active', 'Deleted']);
            $table->enum('MessageType', ['General', 'CancelRequest'])->nullable()->default('General');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ClientMessageContract');
    }
};
