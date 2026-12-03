<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channel_members', function (Blueprint $collection): void {
            $collection->string('channel_id');
            $collection->string('added_by')->nullable();
            $collection->string('joined_by');
            $collection->dateTime('joined_date')->nullable();
            $collection->dateTime('deleted_at')->nullable();
            $collection->timestamps();

            $collection->index(['channel_id', 'deleted_at'], 'channel_members_channel_deleted');
            $collection->index(['channel_id', 'joined_by', 'deleted_at'], 'channel_members_identity_deleted');
            $collection->index(['joined_by', 'deleted_at'], 'channel_members_user_deleted');
            $collection->index('added_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_members');
    }
};
