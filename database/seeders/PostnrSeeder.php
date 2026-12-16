<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class PostnrSeeder extends Seeder
{
    public function run(): void
    {
        $postnumre = $this->fetchFromDawa();

        if (empty($postnumre)) {
            $this->command?->warn('DAWA returnerede ingen postnumre – falder tilbage på fallback-listen.');
            $postnumre = $this->fallbackPostnumre();
        }

        foreach (array_chunk($postnumre, 250) as $index => $chunk) {
            try {
                DB::table('postnr')->upsert(
                    $chunk,
                    ['postnr'],
                    ['by']
                );
            } catch (\Throwable $e) {
                $this->command?->error("upsert fejlede på chunk {$index}: " . $e->getMessage());
                $this->command?->warn('Prøver insertOrIgnore i stedet...');

                try {
                    DB::table('postnr')->insertOrIgnore($chunk);
                } catch (\Throwable $inner) {
                    $this->command?->error("insertOrIgnore fejlede også: " . $inner->getMessage());
                }
            }
        }

        Cache::forget('postnr.index');
        $this->command?->info('PostnrSeeder færdig. Antal rækker i postnr: ' . DB::table('postnr')->count());
    }

    protected function fetchFromDawa(): array
    {
        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->get('https://api.dataforsyningen.dk/postnumre');

            if (! $response->successful()) {
                $this->command?->error('DAWA HTTP-fejl: status ' . $response->status());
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
            $this->command?->error('DAWA fejl: ' . $e->getMessage());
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