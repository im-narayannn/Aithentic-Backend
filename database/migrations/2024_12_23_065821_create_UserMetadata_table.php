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
        Schema::create('UserMetadata', function (Blueprint $table) {
            $table->increments('UserMetadataId');
            $table->unsignedInteger('UserId')->default(0)->index('usermetadata_fk0');
            $table->unsignedTinyInteger('EnableMobile')->default(1);
            $table->unsignedTinyInteger('EnableEmail')->default(1);
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('UserMetadata');
    }
};
