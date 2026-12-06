<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ip_login_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('expected_ip', 45);
            $table->string('attempted_ip', 45);
            $table->string('user_agent')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();

            $table->index(['seen_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_login_alerts');
    }
};