<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_tokens', function (Blueprint $collection) {
            $collection->string('user_id');
            $collection->string('token_hash',100)->unique();
            $collection->timestamps();
            $collection->timestamp('expires_at')->nullable();
            $collection->index(['user_id', 'token_hash']);
        });

       Schema::create('password_reset_tokens', function (Blueprint $collection) {
           
            $collection->integer('user_id');
            $collection->string('token')->unique();
            $collection->timestamp('expires_at')->nullable();
            $collection->timestamps();
            $collection->index('expires_at');
           
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_tokens');
        Schema::dropIfExists('password_reset_tokens');
    }
};
