<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('konsulenters')) {
            return;
        }

        if (! Schema::hasColumn('konsulenters', 'legacy_id')) {
            Schema::table('konsulenters', function (Blueprint $table) {
                $table->unsignedInteger('legacy_id')->nullable()->after('id');
                $table->unique('legacy_id', 'konsulenters_legacy_id_unique');
            });
        }

        $emailToLegacyId = [
            'dkg@dkg-aps.dk'         => 41,  // Carl Erik
            'per@dkg-aps.dk'         => 42,  // Per
            'konsulent_94@dkg.local'  => 94,  // Majbrit
            'sager@dkg-aps.dk'       => 116, // Annette
            'konsulent_136@dkg.local' => 136, // Forskellige DKG
            'jonas@dkg-aps.dk'       => 141, // Jonas (tjek evt. mod sager.konsulentid)
            'christina@dkg-aps.dk'   => 389, // Christina
        ];

        foreach ($emailToLegacyId as $email => $legacyId) {
            DB::table('konsulenters')
                ->where('email', $email)
                ->whereNull('legacy_id')
                ->update(['legacy_id' => $legacyId]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('konsulenters') || ! Schema::hasColumn('konsulenters', 'legacy_id')) {
            return;
        }

        Schema::table('konsulenters', function (Blueprint $table) {
            $table->dropUnique('konsulenters_legacy_id_unique');
            $table->dropColumn('legacy_id');
        });
    }
};