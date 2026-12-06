<?php
// database/migrations/2026_12_06_000001_create_ip_access_rules_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ip_access_rules', function (Blueprint $table) {
            $table->id();
            $table->string('ip_or_cidr', 64)->unique(); // f.eks. 80.160.0.1 eller 80.160.0.0/16
            $table->string('label')->nullable();        // f.eks. Kontor Sønderborg
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ip_access_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('denmark_only')->default(true);
            $table->boolean('whitelist_enabled')->default(false);
            $table->boolean('allow_local_ips')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_access_rules');
        Schema::dropIfExists('ip_access_settings');
    }
};