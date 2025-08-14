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
        Schema::create('CancellationRequestLogs', function (Blueprint $table) {
            $table->integer('CancellationRequestLogId', true);
            $table->integer('CancellationRequestId');
            $table->unsignedInteger('ClientId')->nullable();
            $table->text('ReasonsToLeave');
            $table->text('ReplacePlatform')->nullable();
            $table->integer('ChancesOfReturn');
            $table->text('Feedback')->nullable();
            $table->text('AdminActionReason')->nullable();
            $table->enum('Status', ['Pending', 'Approved', 'Declined'])->nullable();
            $table->integer('CreatedBy');
            $table->integer('UpdatedBy');
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->nullable()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('CancellationRequestLogs');
    }
};
