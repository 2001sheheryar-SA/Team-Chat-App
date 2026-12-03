<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $collection) {

            $collection->timestamps();
            $collection->timestamp('deleted_at')->nullable();
           
            $collection->index('created_by');

        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
       
    }
};
