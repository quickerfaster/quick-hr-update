<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kiosk_devices', function (Blueprint $table) {
            $table->decimal('face_match_threshold', 3, 2)->default(0.65)->after('allowed_clock_methods');
            $table->integer('sync_interval_minutes')->default(15)->after('face_match_threshold');
            $table->boolean('kiosk_mode')->default(true)->after('sync_interval_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('kiosk_devices', function (Blueprint $table) {
            $table->dropColumn(['face_match_threshold', 'sync_interval_minutes', 'kiosk_mode']);
        });
    }
};