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
        Schema::create('ContextPage', function (Blueprint $table) {
            $table->increments('ContextPageId');
            $table->unsignedInteger('PageSectionLinkId');
            $table->unsignedInteger('ClientId')->nullable()->index('clientid_fk');
            $table->unsignedInteger('ClientRoleId')->default(1)->index('k_contextpage_clientroleid');
            $table->text('ContextContent');
            $table->enum('ContextPageStatus', ['Active', 'Inactive', 'Published', 'Deleted'])->default('Active');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrent();

            $table->unique(['PageSectionLinkId', 'ClientRoleId'], 'uk_contextpage_pagesectionlinkid_clientroleid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContextPage');
    }
};
