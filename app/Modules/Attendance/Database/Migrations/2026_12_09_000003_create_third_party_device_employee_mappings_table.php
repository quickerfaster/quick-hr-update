<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('third_party_device_employee_mappings')) {
            return;
        }
        Schema::create('third_party_device_employee_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('third_party_device_id')->constrained('third_party_devices', indexName: 'tpdem_device_fk')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees', indexName: 'tpdem_employee_fk')->cascadeOnDelete();
            $table->string('device_user_id');              // The PIN/ID stored on the device
            $table->string('device_card_number')->nullable(); // RFID card if used
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['third_party_device_id', 'device_user_id'], 'tpdem_device_user_unique');
            $table->index('employee_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('third_party_device_employee_mappings');
    }
};
