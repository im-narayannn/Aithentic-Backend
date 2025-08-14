<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void {
        Schema::create('SuggestedMatchesMetaData', function (Blueprint $table) {
            $table->increments('Id');
            $table->unsignedInteger('ClientId');
            $table->enum('JobStatus', ['InProgress', 'Completed', 'Failed'])->default('InProgress');
            $table->string('ErrorMessage', 255)->nullable();
            $table->timestamp('LastRunAt')->nullable();
            $table->timestamp('ManuallyLastRunAt')->nullable();
            $table->unsignedInteger('CreatedBy')->default(1);
            $table->unsignedInteger('UpdatedBy')->default(1);
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->foreign('ClientId')->references('ClientId')->on('Client');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        Schema::dropIfExists('SuggestedMatchesMeta');
    }
};
