<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('team_members', function (Blueprint $collection): void {
            $collection->string('team_id');
            $collection->string('user_id');
            $collection->string('role')->nullable();
            $collection->string('added_by')->nullable();
            $collection->string('joined_by')->nullable();
            $collection->dateTime('joined_date')->nullable();
            $collection->dateTime('left_at')->nullable();
            $collection->timestamps();

        
            $collection->index('added_by');
            $collection->index('joined_by');
            $collection->index('joined_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('team_members');
    }
};
