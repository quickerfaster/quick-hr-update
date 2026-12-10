<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('third_party_devices')) {
            return;
        }
        Schema::create('third_party_devices', function (Blueprint $table) {
            $table->id();
            $table->string('device_type');              // 'zkteco', 'hikvision', 'des'
            $table->string('device_serial')->unique();   // manufacturer serial number (globally unique)
            $table->string('device_model')->nullable();  // e.g., 'K40', 'DS-K1T331W'
            $table->string('device_name')->nullable();   // user-friendly label
            $table->string('protocol');                  // 'iclock', 'isapi', 'isup', 'zkteco_tcp'
            $table->string('api_key', 64)->unique();     // device→server auth token
            $table->foreignId('location_id')->nullable()->constrained('locations', indexName: 'tpd_location_fk')->nullOnDelete();
            $table->string('status')->default('pending'); // pending, active, suspended, decommissioned
            $table->string('firmware_version')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->json('config')->nullable();          // protocol-specific settings
            $table->timestamps();
            $table->softDeletes();

            $table->index('device_type');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('third_party_devices');
    }
};
