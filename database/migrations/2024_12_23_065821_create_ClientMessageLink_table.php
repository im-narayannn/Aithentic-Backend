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
        Schema::create('ClientMessageLink', function (Blueprint $table) {
            $table->increments('ClientMessageLinkId');
            $table->unsignedInteger('ClientMessageId')->index('clientmessagelink_clientmessage');
            $table->unsignedInteger('ClientId')->index('clientmessagelink_client');
            $table->unsignedInteger('UserId')->index('clientmessagelink_user');
            $table->unsignedTinyInteger('IsPublic')->default(0)->comment('0-Private,1-Public');
            $table->unsignedTinyInteger('IsFlag')->default(0)->comment('0-No,1-Yes');
            $table->unsignedTinyInteger('IsRead')->default(0);
            $table->enum('ClientMessageLinkStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ClientMessageLink');
    }
};
