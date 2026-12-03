<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channels', function (Blueprint $collection): void {
            $collection->string('company_id');
            $collection->string('team_id')->nullable();
            $collection->string('creator_id');
            $collection->string('name')->nullable();
            $collection->string('type');
            $collection->string('description')->nullable();
            $collection->string('direct_key')->nullable();
            $collection->string('message_permission')->default('everyone');
            $collection->array('allowed_sender_ids')->default([]);
            $collection->dateTime('deleted_at')->nullable();
            $collection->timestamps();

            $collection->index('company_id');
            $collection->index(['company_id', 'direct_key'], 'channels_company_direct_key');
            $collection->index(['team_id', 'type', 'deleted_at'], 'channels_team_type_deleted');
            $collection->index('creator_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channels');
    }
};
