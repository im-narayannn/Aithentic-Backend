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
        Schema::create('ItemAssigned', function (Blueprint $table) {
            $table->increments('ItemAssignedId');
            $table->string('FirstName')->nullable();
            $table->string('LastName')->nullable();
            $table->string('AssignedEmail')->nullable();
            $table->string('AssignedEmployeeId')->nullable();
            $table->unsignedInteger('UserId')->nullable()->index('itemassigned_fk0');
            $table->unsignedInteger('ClientId')->index('itemassigned_fk1')->comment('AssignedTo Added by');
            $table->enum('ItemAssignedStatus', ['Active', 'Inactive', 'Deleted'])->nullable()->default('Active')->comment('1-Active,2-Inactive,3-Deleted');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ItemAssigned');
    }
};
