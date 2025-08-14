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
        Schema::create('ClientMessage', function (Blueprint $table) {
            $table->increments('ClientMessageId');
            $table->unsignedInteger('ClientId')->index('clientmessage_client');
            $table->unsignedInteger('UserId')->index('clientmessage_user');
            $table->string('ClientMessageSubject', 1000);
            $table->text('ClientMessageDetail');
            $table->unsignedTinyInteger('IsPublic')->default(0)->comment('0-Private,1-Public');
            $table->tinyInteger('IsFlag')->default(0);
            $table->enum('ClientMessageStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Active,2-Inactive,3-Deleted');
            $table->unsignedInteger('ParentClientMessageId')->nullable()->index('clientmessage_clientmessage');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ClientMessage');
    }
};
