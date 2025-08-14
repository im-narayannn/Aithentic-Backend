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
        Schema::create('ContextPageLog', function (Blueprint $table) {
            $table->increments('ContextPageLogId');
            $table->unsignedInteger('PageSectionLinkId')->nullable()->index('k_contextpagelog_pagesectionlinkid');
            $table->unsignedInteger('ClientId')->nullable()->index('ContextPageLog_clientid');
            $table->unsignedInteger('ClientRoleId')->default(1)->index('k_contextpagelog_clientroleid');
            $table->text('ContextContent')->nullable();
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->nullable();
            $table->unsignedInteger('CreatedBy')->nullable()->index('createdby');
            $table->unsignedInteger('UpdatedBy')->nullable()->index('updatedby');
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->nullable()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContextPageLog');
    }
};
