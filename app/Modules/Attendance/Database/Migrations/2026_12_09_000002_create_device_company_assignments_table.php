<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('device_company_assignments')) {
            return;
        }
        Schema::create('device_company_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('third_party_device_id')->constrained('third_party_devices', indexName: 'dca_device_fk')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies', indexName: 'dca_company_fk')->cascadeOnDelete();
            $table->string('pin_range_start')->nullable(); // e.g., '1000' — Company A gets PINs 1000-1999
            $table->string('pin_range_end')->nullable();   // e.g., '1999'
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['third_party_device_id', 'company_id'], 'dca_device_company_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_company_assignments');
    }
};
