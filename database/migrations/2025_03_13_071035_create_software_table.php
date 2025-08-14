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
        Schema::create('software', function (Blueprint $table) {
            $table->bigInteger('ID', true);
            $table->integer('HARDWARE_ID')->index('hardware_id');
            $table->integer('NAME_ID')->index('name_id');
            $table->integer('PUBLISHER_ID')->index('publisher_id');
            $table->integer('VERSION_ID')->index('version_id');
            $table->mediumText('FOLDER')->nullable();
            $table->mediumText('COMMENTS')->nullable();
            $table->string('FILENAME')->nullable();
            $table->integer('FILESIZE')->nullable()->default(0);
            $table->integer('SOURCE')->nullable();
            $table->string('GUID')->nullable();
            $table->string('LANGUAGE')->nullable();
            $table->dateTime('INSTALLDATE')->nullable();
            $table->integer('BITSWIDTH')->nullable();
            $table->string('ARCHITECTURE')->nullable();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->index(['HARDWARE_ID', 'NAME_ID', 'VERSION_ID'], 'hardware_id_2');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('software');
    }
};
