<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_reactions', function (Blueprint $collection): void {
            $collection->string('message_id');
            $collection->string('user_id');
            $collection->string('emoji');
            $collection->timestamps();
          //  $collection->unique(['message_id', 'user_id', 'emoji'], 'message_reaction_unique');
            $collection->index(['message_id', 'emoji'], 'message_reactions_message_emoji');
        });

        Schema::create('saved_messages', function (Blueprint $collection): void {
            $collection->string('message_id');
            $collection->string('user_id');
            $collection->timestamps();
            $collection->unique(['message_id', 'user_id'], 'saved_message_unique');
        });

        Schema::create('pinned_messages', function (Blueprint $collection): void {
            $collection->string('channel_id');
            $collection->string('message_id');
            $collection->string('user_id');
            $collection->timestamps();
            $collection->unique(['channel_id', 'message_id'], 'pinned_message_unique');
        });

        Schema::create('channel_read_positions', function (Blueprint $collection): void {
            $collection->string('channel_id');
            $collection->string('user_id');
            $collection->string('last_read_message_id')->nullable();
            $collection->dateTime('read_at');
            $collection->timestamps();
            $collection->unique(['channel_id', 'user_id'], 'channel_read_position_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_read_positions');
        Schema::dropIfExists('pinned_messages');
        Schema::dropIfExists('saved_messages');
        Schema::dropIfExists('message_reactions');
    }
};
