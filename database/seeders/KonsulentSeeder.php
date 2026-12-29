<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class KonsulentSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('konsulenters')) {
            return;
        }

        $hasLegacyId = Schema::hasColumn('konsulenters', 'legacy_id');
        $now = now();

        $konsulenter = [
            [
                'legacy_id' => 41,
                'navn'      => 'Carl Erik',
                'email'     => 'dkg@dkg-aps.dk',
            ],
            [
                'legacy_id' => 42,
                'navn'      => 'Per',
                'email'     => 'per@dkg-aps.dk',
            ],
            [
                'legacy_id' => 94,
                'navn'      => 'Majbrit',
                'email'     => 'konsulent_94@dkg.local',
            ],
            [
                'legacy_id' => 116,
                'navn'      => 'Annette',
                'email'     => 'sager@dkg-aps.dk',
            ],
            [
                'legacy_id' => 136,
                'navn'      => 'Forskellige DKG',
                'email'     => 'konsulent_136@dkg.local',
            ],
            [
                'legacy_id' => 141,
                'navn'      => 'Jonas',
                'email'     => 'jonas@dkg-aps.dk',
            ],
            [
                'legacy_id' => 389,
                'navn'      => 'Christina',
                'email'     => 'christina@dkg-aps.dk',
            ],
        ];

        foreach ($konsulenter as $row) {
            $existing = null;

            if ($hasLegacyId) {
                $existing = DB::table('konsulenters')
                    ->where('legacy_id', $row['legacy_id'])
                    ->first();
            }

            if (! $existing) {
                $existing = DB::table('konsulenters')
                    ->where('email', $row['email'])
                    ->orWhere('navn', $row['navn'])
                    ->first();
            }

            if ($existing) {
                $update = [
                    'navn'       => $row['navn'],
                    'email'      => $row['email'],
                    'updated_at' => $now,
                ];

                if ($hasLegacyId) {
                    $update['legacy_id'] = $row['legacy_id'];
                }

                DB::table('konsulenters')
                    ->where('id', $existing->id)
                    ->update($update);
            } else {
                $insert = [
                    'navn'       => $row['navn'],
                    'email'      => $row['email'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if ($hasLegacyId) {
                    $insert['legacy_id'] = $row['legacy_id'];
                }

                DB::table('konsulenters')->insert($insert);
            }
        }
    }
}