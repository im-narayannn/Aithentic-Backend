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
        Schema::create('Enquiry', function (Blueprint $table) {
            $table->increments('EnquiryId');
            $table->string('FirstName')->nullable();
            $table->string('LastName')->nullable();
            $table->string('CompanyName')->nullable();
            $table->unsignedInteger('RoleId')->nullable()->index('enquiry_fk0');
            $table->string('Problem')->nullable();
            $table->longText('DetailInfo')->nullable();
            $table->string('Email', 150)->unique();
            $table->enum('EnquiryStatus', ['Resolved', 'Unresolved'])->default('Unresolved')->comment('0-Resolved,1-Unresolved');
            $table->timestamp('CreatedAt')->nullable();
            $table->timestamp('UpdatedAt')->nullable();
            $table->timestamp('DeletedAt')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Enquiry');
    }
};
