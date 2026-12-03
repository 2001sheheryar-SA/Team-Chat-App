<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    protected $connection = 'mongodb';

    public function up(): void
    {
        Schema::connection($this->connection)->create('polls', function (Blueprint $collection) {
            // Tenant / channel listing (most common query)
            $collection->index(['company_id' => 1, 'channel_id' => 1, 'status' => 1, 'created_at' => -1], 'polls_company_channel_status_idx');

            // "My polls"
            $collection->index(['company_id' => 1, 'sender_id' => 1, 'created_at' => -1], 'polls_company_sender_idx');

            // Scheduler lookups / recovery of missed jobs
            $collection->index(['status' => 1, 'start_at' => 1], 'polls_status_start_idx');
            $collection->index(['status' => 1, 'close_at' => 1], 'polls_status_close_idx');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('polls');
    }
};
