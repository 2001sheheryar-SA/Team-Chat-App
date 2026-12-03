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
        Schema::create('teams', function (Blueprint $collection): void {
            $collection->string('company_id');
            $collection->string('creator_id');
            $collection->string('name');
            $collection->string('description')->nullable();
            $collection->array('user_ids');
            $collection->dateTime('deleted_at')->nullable();
            $collection->timestamps();

            $collection->index('company_id');
            
            $collection->index(['company_id', 'creator_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teams');
    }
};
