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
        Schema::create('UserInviteEmails', function (Blueprint $table) {
            $table->increments('UserInviteEmailId');
            $table->unsignedInteger('CompanyRoleId')->index('userinviteemails_companyrole');
            $table->string('MailType', 50)->nullable();
            $table->enum('UserType', ['TeamMember', 'Partner'])->nullable();
            $table->unsignedInteger('ContractId')->nullable();
            $table->string('Email')->index('UserInviteEmails_email');
            $table->string('Token');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent()->index('UserInviteEmails_createdat');
            $table->timestamp('UpdatedAt')->nullable();
            $table->timestamp('DeletedAt')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('UserInviteEmails');
    }
};
