<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('MetaDataAssetCreation', function (Blueprint $table) {
            $table->increments('MetaDataAssetCreationId');
            $table->unsignedInteger('ClientId')->nullable();
            $table->unsignedInteger('RequestCount')->nullable();
            $table->json('Data')->nullable();
            $table->json('Response')->nullable();
            $table->string('QueuePriority', 20)->nullable();
            $table->unsignedInteger('RequestRefId')->nullable();
            $table->enum('MetaDataAssetCreationStatus', ['Draft', 'Queueing', 'InProcess', 'Published', 'Pending', 'Uploaded', 'Validating', 'Validated'])
                  ->default('Draft')
                  ;
            $table->boolean('Validated')->nullable();
            $table->unsignedInteger('UpdatedBy')->nullable();
            $table->unsignedInteger('CreatedBy')->nullable();
            $table->timestamp('UpdatedAt')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->timestamp('CreatedAt')->nullable()->useCurrent();

            $table->foreign('ClientId', 'FK_MetaDataAssetCreation_Client')
                  ->references('ClientId')->on('Client');
        });
    }
 
    public function down()
    {
        Schema::dropIfExists('MetaDataAssetCreation');
    }
};
