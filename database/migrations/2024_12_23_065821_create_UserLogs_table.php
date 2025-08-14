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
        Schema::create('UserLogs', function (Blueprint $table) {
            $table->increments('UserLogId');
            $table->unsignedInteger('UserId')->index('userid_fk2');
            $table->string('FirstName')->nullable();
            $table->string('LastName')->nullable();
            $table->string('CountryCode')->nullable();
            $table->string('Email', 150);
            $table->string('Password')->nullable();
            $table->char('MobileNo', 15)->nullable();
            $table->enum('UserStatus', ['All', 'Active', 'Inactive', 'Invited', 'Cancelled', 'Suspend', 'Deleted'])->default('Inactive')->comment('1-All,2-Active,3-Inactive,4-Invited,5-Cancelled,6->Suspend,7->Deleted');
            $table->string('Position')->nullable();
            $table->unsignedInteger('LanguageId')->default(1)->index('userlanguage_fk1');
            $table->unsignedInteger('TimeZoneId')->default(1)->index('usertimezone_fk1');
            $table->unsignedInteger('CurrencyId')->nullable()->default(1)->index('usercurrency_fk1');
            $table->unsignedInteger('DateFormatId')->nullable()->default(1)->index('userdateformat_fk1');
            $table->string('ProfilePic')->nullable();
            $table->string('CountryIso')->nullable();
            $table->integer('ClientDeptLinkId')->nullable();
            $table->integer('LocationTypeId')->nullable();
            $table->string('EmployeeId');
            $table->dateTime('LastLogin')->nullable();
            $table->string('IsAccountCreated')->default('0');
            $table->integer('UserType')->nullable()->comment('1=>partner,2=>TeamMember');
            $table->unsignedTinyInteger('LinkExpire')->default(0);
            $table->timestamp('CreatedAt')->nullable();
            $table->timestamp('UpdatedAt')->nullable();
            $table->timestamp('DeletedAt')->nullable();
            $table->timestamp('LinkDate')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('UserLogs');
    }
};
