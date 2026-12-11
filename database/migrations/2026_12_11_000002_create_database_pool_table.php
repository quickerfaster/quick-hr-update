<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('database_pool', function (Blueprint $table) {
            $table->id();
            $table->string('database_name')->unique();
            $table->string('status')->default('available'); // available, assigned, failed
            $table->foreignId('company_id')->nullable()->constrained('companies');
            $table->timestamp('assigned_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('database_pool');
    }
};
