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
        Schema::create('SuspendSubscriptionRequest', function (Blueprint $table) {
            $table->increments('SuspendSubscriptionRequestId');
            $table->timestamp('SuspendRequestStartDate');
            $table->timestamp('SuspendRequestEndDate');
            $table->text('SuspendRequestDescription');
            $table->unsignedInteger('SubscriptionId')->index('suspendsubscriptionrequest_fk1');
            $table->unsignedInteger('SuspendRequestCount');
            $table->enum('Status', ['Suspended', 'SuspendRequested', 'SuspendRequestWithdrawn', 'Cancelled', 'CancellationRequested', 'CancellationRequestWithdrawn', 'SuspendReactivated', 'CancelReactivated'])->default('Suspended')->comment('1-Suspended,2-SuspendRequested,3-SuspendRequestWithdrawn,4-Cancelled,5-CancellationRequested,6-CancellationRequestWithdrawn.7-SuspendReactivated,8-CancelReactivated');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('SuspendSubscriptionRequest');
    }
};
