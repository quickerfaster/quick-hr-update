<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kiosk_devices', function (Blueprint $table) {
            $table->id();
            $table->string('activation_code', 20)->unique();
            $table->boolean('activation_code_used')->default(false);
            $table->string('api_token', 80)->nullable()->unique();
            $table->foreignId('company_id')->nullable()->constrained('companies')->onDelete('cascade');
            $table->foreignId('location_id')->nullable()->constrained('locations')->onDelete('set null');
            $table->string('device_id')->nullable();
            $table->string('device_name')->nullable();
            $table->string('device_model')->nullable();
            $table->string('status')->default('pending'); // pending, active, suspended, decommissioned
            $table->boolean('require_geofence')->default(false);
            $table->decimal('geofence_latitude', 10, 8)->nullable();
            $table->decimal('geofence_longitude', 11, 8)->nullable();
            $table->integer('geofence_radius_meters')->default(100);
            $table->json('allowed_clock_methods')->nullable(); // ["face","pin"]
            $table->integer('config_version')->default(1);
            $table->timestamp('last_seen_at')->nullable();
            $table->string('app_version')->nullable();
            $table->integer('battery_pct')->nullable();
            $table->integer('storage_free_mb')->nullable();
            $table->timestamps();

            $table->index('company_id');
            $table->index('status');
            $table->index('activation_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kiosk_devices');
    }
};
