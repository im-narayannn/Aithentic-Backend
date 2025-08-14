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
        Schema::create('Page', function (Blueprint $table) {
            $table->increments('PageId');
            $table->string('PageName', 50)->unique('page_name');
            $table->string('PageDescription')->nullable();
            $table->enum('PageStatus', ['Active', 'Inactive', 'Deleted'])->default('Active');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Page');
    }
};
