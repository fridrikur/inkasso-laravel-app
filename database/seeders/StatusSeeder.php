<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StatusSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('status')) {
            return;
        }

        $now = now()->toDateTimeString();

        $statuses = [
            [
                'id'          => 1,
                'tekst'       => 'I gang',
                'forkortelse' => 'I',
                'created_at'  => null,
                'updated_at'  => null,
            ],
            [
                'id'          => 2,
                'tekst'       => 'Dialog',
                'forkortelse' => 'D',
                'created_at'  => null,
                'updated_at'  => null,
            ],
            [
                'id'          => 3,
                'tekst'       => 'Skal rykkes',
                'forkortelse' => 'S',
                'created_at'  => null,
                'updated_at'  => null,
            ],
            [
                'id'          => 4,
                'tekst'       => 'Betalingsaftale',
                'forkortelse' => 'B',
                'created_at'  => null,
                'updated_at'  => null,
            ],
            [
                'id'          => 5,
                'tekst'       => 'Misligholder betalingsaftale',
                'forkortelse' => 'M',
                'created_at'  => null,
                'updated_at'  => null,
            ],
            [
                'id'          => 6,
                'tekst'       => 'Bil skal retur',
                'forkortelse' => 'BR',
                'created_at'  => null,
                'updated_at'  => null,
            ],
            [
                'id'          => 7,
                'tekst'       => 'Mulig svindel',
                'forkortelse' => 'MS',
                'created_at'  => null,
                'updated_at'  => null,
            ],
            [
                'id'          => 8,
                'tekst'       => 'Under behandling',
                'forkortelse' => 'UB',
                'created_at'  => '2026-12-22 17:26:13',
                'updated_at'  => '2026-12-22 17:26:13',
            ],
            [
                'id'          => 9,
                'tekst'       => 'Afventer debitor',
                'forkortelse' => 'AD',
                'created_at'  => '2026-12-22 17:26:13',
                'updated_at'  => '2026-12-22 17:26:13',
            ],
            [
                'id'          => 10,
                'tekst'       => 'Betalingsaftale indgået',
                'forkortelse' => 'BA',
                'created_at'  => '2026-12-22 17:26:13',
                'updated_at'  => '2026-12-22 17:26:13',
            ],
            [
                'id'          => 11,
                'tekst'       => 'Sendt til inkasso',
                'forkortelse' => 'SI',
                'created_at'  => '2026-12-22 17:26:13',
                'updated_at'  => '2026-12-22 17:26:13',
            ],
        ];

        $hasCreatedAt = Schema::hasColumn('status', 'created_at');
        $hasUpdatedAt = Schema::hasColumn('status', 'updated_at');

        $rows = array_map(function (array $row) use ($hasCreatedAt, $hasUpdatedAt, $now): array {
            if (! $hasCreatedAt) {
                unset($row['created_at']);
            } elseif ($row['created_at'] === null && $row['id'] >= 8) {
                $row['created_at'] = $now;
            }

            if (! $hasUpdatedAt) {
                unset($row['updated_at']);
            } elseif ($row['updated_at'] === null && $row['id'] >= 8) {
                $row['updated_at'] = $now;
            }

            return $row;
        }, $statuses);

        $updateColumns = ['tekst', 'forkortelse'];
        if ($hasUpdatedAt) {
            $updateColumns[] = 'updated_at';
        }

        DB::table('status')->upsert($rows, ['id'], $updateColumns);
    }
}