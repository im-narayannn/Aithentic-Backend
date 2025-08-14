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
        Schema::create('ClientMessagePublic', function (Blueprint $table) {
            $table->integer('ClientMessagePublicId', true);
            $table->integer('UserId');
            $table->unsignedInteger('ClientMessageLinkId')->nullable()->index('clientmessagepublic_clientmessagelink');
            $table->unsignedInteger('ClientMessageId')->index('clientmessagepublic_clientmessage');
            $table->enum('InboxOrSent', ['Inbox', 'Sent']);
            $table->boolean('IsDeleted')->default(false)->comment('0->Not Deleted, 1->Deleted');
            $table->boolean('IsFlaged')->default(false)->comment('0->Not Flagged, 1->Flagged');
            $table->boolean('IsRead')->default(false)->comment('0->Unread, 1->Read');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('0->Active, 1->Inactive, 2->Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ClientMessagePublic');
    }
};
