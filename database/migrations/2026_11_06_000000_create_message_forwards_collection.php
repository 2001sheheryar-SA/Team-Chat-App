<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_forwards', function (Blueprint $collection): void {
            $collection->string('message_id');
            $collection->string('channel_id');
            $collection->string('forwarded_by');
            $collection->string('recipient_user_id');
            $collection->timestamps();
            $collection->unique(
                ['message_id', 'channel_id', 'forwarded_by', 'recipient_user_id'],
                'message_forward_unique'
            );
            $collection->index(['recipient_user_id', 'created_at'], 'message_forward_recipient');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_forwards');
    }
};
