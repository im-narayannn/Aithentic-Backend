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
        Schema::create('CancellationRequest', function (Blueprint $table) {
            $table->integer('CancellationRequestId', true);
            $table->unsignedInteger('ClientId')->index('cancellationrequest_fk0');
            $table->text('ReasonsToLeave');
            $table->string('ReplacePlatform', 100)->nullable();
            $table->tinyInteger('ChancesOfReturn');
            $table->text('Feedback')->nullable();
            $table->text('AdminActionReason')->nullable();
            $table->enum('Status', ['Pending', 'Approved', 'Declined'])->nullable();
            $table->boolean('IsRead')->nullable()->default(false);
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('CancellationRequest');
    }
};
