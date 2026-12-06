<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('last_login_ip', 45)->nullable()->change();
            $table->string('expected_ip', 45)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Bevidst tom så eksisterende IP-data ikke risikerer type-konvertering ved rollback
    }
};