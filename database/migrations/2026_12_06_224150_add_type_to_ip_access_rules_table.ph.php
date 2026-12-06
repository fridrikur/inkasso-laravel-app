<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ip_access_rules', function (Blueprint $table) {
            if (! Schema::hasColumn('ip_access_rules', 'type')) {
                $table->string('type', 20)->default('whitelist')->index()->after('ip_or_cidr');
            }

            if (! Schema::hasColumn('ip_access_rules', 'user_id')) {
                $table->foreignId('user_id')
                    ->nullable()
                    ->after('label')
                    ->constrained('users')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ip_access_rules', function (Blueprint $table) {
            if (Schema::hasColumn('ip_access_rules', 'user_id')) {
                $table->dropConstrainedForeignId('user_id');
            }

            if (Schema::hasColumn('ip_access_rules', 'type')) {
                $table->dropColumn('type');
            }
        });
    }
};