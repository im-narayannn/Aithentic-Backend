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
        Schema::table('User', function (Blueprint $table) {
            $table->foreign(['CurrencyId'], 'UserCurrency_fk0')->references(['CurrencyId'])->on('Currency')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['DateFormatId'], 'UserDateFormat_fk0')->references(['DateFormatId'])->on('DateFormat')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['LanguageId'], 'UserLanguage_fk0')->references(['LanguageId'])->on('Language')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TimeZoneId'], 'UserTimeZone_fk0')->references(['TimeZoneId'])->on('TimeZone')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('User', function (Blueprint $table) {
            $table->dropForeign('UserCurrency_fk0');
            $table->dropForeign('UserDateFormat_fk0');
            $table->dropForeign('UserLanguage_fk0');
            $table->dropForeign('UserTimeZone_fk0');
        });
    }
};
