<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $collection): void {
            $collection->string('channel_id');
            $collection->string('user_id');
            $collection->string('parent_id')->nullable();
            $collection->string('body')->nullable();
            $collection->array('attachments')->nullable();
            $collection->array('embeds')->nullable();
            $collection->array('mentions')->nullable();
            $collection->boolean('is_important')->nullable();
            $collection->boolean('is_forwarded')->nullable();
            $collection->string('forwarded_from_message_id')->nullable();
            $collection->string('forwarded_by')->nullable();
            $collection->array('recipient_user_ids')->nullable();
            $collection->dateTime('edited_at')->nullable();
            $collection->dateTime('deleted_at')->nullable();
            $collection->timestamps();
            $collection->index(['channel_id', '_id'], 'messages_channel_cursor');
            $collection->index(['channel_id', 'parent_id', '_id'], 'messages_thread_cursor');
            $collection->index(['channel_id', 'deleted_at', '_id'], 'messages_channel_deleted');
            $collection->index(['user_id', 'created_at'], 'messages_author_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
