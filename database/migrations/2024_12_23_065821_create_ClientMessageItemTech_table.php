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
        Schema::create('ClientMessageItemTech', function (Blueprint $table) {
            $table->increments('ClientMessageItemTechId');
            $table->unsignedInteger('ClientMessageId')->index('ClientMessageItemTech_clientmessage_id');
            $table->unsignedInteger('ItemTechId')->index('itemtech_id');
            $table->enum('Status', ['Active', 'Deleted']);
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ClientMessageItemTech');
    }
};
