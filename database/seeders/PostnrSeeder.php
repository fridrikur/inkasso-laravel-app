<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PostnrSeeder extends Seeder
{
    public function run(): void
    {
        $postnumre = $this->fetchFromDawa();

        if (empty($postnumre)) {
            Log::warning('PostnrSeeder: DAWA returnerede ingen data, bruger fallback-liste.');
            $postnumre = $this->fallbackPostnumre();
        }

        foreach (array_chunk($postnumre, 250) as $chunk) {
            try {
                DB::table('postnr')->upsert(
                    $chunk,
                    ['postnr'],
                    ['by']
                );
            } catch (\Throwable $e) {
                Log::warning('PostnrSeeder upsert fejlede, bruger insertOrIgnore: ' . $e->getMessage());
                DB::table('postnr')->insertOrIgnore($chunk);
            }
        }

        Cache::forget('postnr.index');
    }

    protected function fetchFromDawa(): array
    {
        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->get('https://api.dataforsyningen.dk/postnumre');

            if (! $response->successful()) {
                Log::warning('PostnrSeeder DAWA HTTP-fejl: ' . $response->status());
                return [];
            }

            $rows = [];
            foreach ($response->json() ?? [] as $item) {
                $nr = trim((string) ($item['nr'] ?? ''));
                $navn = trim((string) ($item['navn'] ?? ''));

                if ($nr !== '' && $navn !== '') {
                    $rows[$nr] = [
                        'postnr' => (int) $nr,
                        'by'     => $navn,
                    ];
                }
            }

            return array_values($rows);
        } catch (\Throwable $e) {
            Log::error('PostnrSeeder DAWA exception: ' . $e->getMessage());
            return [];
        }
    }

    protected function fallbackPostnumre(): array
    {
        return [
            ['postnr' => 1050, 'by' => 'København K'],
            ['postnr' => 4690, 'by' => 'Haslev'],
            ['postnr' => 5000, 'by' => 'Odense C'],
            ['postnr' => 6400, 'by' => 'Sønderborg'],
            ['postnr' => 7100, 'by' => 'Vejle'],
            ['postnr' => 8000, 'by' => 'Aarhus C'],
            ['postnr' => 9000, 'by' => 'Aalborg'],
        ];
    }
}