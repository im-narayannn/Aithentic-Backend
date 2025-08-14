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
        Schema::create('ItemTechDocumentLink', function (Blueprint $table) {
            $table->increments('ItemTechDocumentLinkId');
            $table->string('DocumentLink')->default('');
            $table->string('DocumentBucketKey')->default('');
            $table->string('DocumentOriginalName')->default('');
            $table->unsignedInteger('ItemTechId')->index('ItemTechDocumentLink_itemtechid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ItemTechDocumentLink');
    }
};
