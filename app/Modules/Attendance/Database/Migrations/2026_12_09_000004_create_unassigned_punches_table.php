<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('unassigned_punches')) {
            return;
        }
        Schema::create('unassigned_punches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('third_party_device_id')->constrained('third_party_devices', indexName: 'up_device_fk')->cascadeOnDelete();
            $table->string('device_user_pin');             // The unmapped PIN from the device
            $table->string('employee_number')->nullable();  // If device sends employee_number
            $table->string('event_type');                  // clock_in / clock_out
            $table->datetime('timestamp');
            $table->string('method')->default('biometric');
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->text('raw_payload')->nullable();       // Original device payload for debugging
            $table->string('status')->default('pending');  // pending, assigned, ignored
            $table->foreignId('assigned_employee_id')->nullable()->constrained('employees');
            $table->timestamp('assigned_at')->nullable();
            $table->timestamps();

            $table->index(['third_party_device_id', 'device_user_pin']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unassigned_punches');
    }
};
