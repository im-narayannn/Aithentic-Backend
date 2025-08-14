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
        Schema::create('RefreshTokens', function (Blueprint $table) {
            $table->increments('Id');
            $table->unsignedInteger('UserId')->index('fk_userid');
            $table->string('Token', 1000);
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Active, 2-Inactive, 3-Deleted');
            $table->string('DeviceId', 100)->nullable();
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('RefreshTokens');
    }
};
