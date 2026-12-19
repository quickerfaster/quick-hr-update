<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create impersonation_sessions table for login-as support.
     *
     * Records every support staff impersonation of a client user
     * for audit and compliance purposes. Stored in the MAIN database.
     */
    public function up(): void
    {
        Schema::create('impersonation_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_user_id')->constrained('users');
            $table->foreignId('target_user_id')->constrained('users');
            $table->foreignId('company_id')->nullable()->constrained('companies');
            $table->string('token', 64)->unique();
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('ended_at')->nullable();
            $table->json('pages_visited')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impersonation_sessions');
    }
};
