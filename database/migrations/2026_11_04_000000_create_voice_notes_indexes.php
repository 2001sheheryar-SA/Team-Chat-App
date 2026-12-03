<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    protected $connection = 'mongodb';

    /**
     * MongoDB creates the collection on the first insert, so this migration only adds indexes.
     */
    public function up(): void
    {
        Schema::connection('mongodb')->table('voice_notes', function (Blueprint $collection) {
            // The voice note of a message (message list, delete with message).
            $collection->index('message_id');

            // Cleanup of pending notes.
            $collection->index(['status', 'created_at']);

            $collection->index('channel_id');
            $collection->index('uploader_id');
        });
    }

    public function down(): void
    {
        Schema::connection('mongodb')->drop('voice_notes');
    }
};
