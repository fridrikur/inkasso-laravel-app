<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Artisan;
use Database\Seeders\DropdownDataSeeder;

class ImportSystemCommand extends Command
{
    protected $signature = 'import:system {--user=} {--kreditor=} {--konsulent=} {--sagsbehandler=} {--debitor=} {--sager=}';
    protected $description = 'Kører komplet system-import af alle SQL-filer i baggrunden';

    public function handle()
    {
        $statusFile = storage_path('app/system_import_status.json');
        
        File::put($statusFile, json_encode(['status' => 'running', 'progress' => 5, 'message' => 'Starter system-import...']));

        $tasks = [
            'Kreditorer'     => ['cmd' => 'import:kreditorer',     'opt' => $this->option('kreditor')],
            'Brugere'        => ['cmd' => 'import:users',         'opt' => $this->option('user')],
            'Sagsbehandlere' => ['cmd' => 'import:sagsbehandlere', 'opt' => $this->option('sagsbehandler')],
            'Debitorer'      => ['cmd' => 'import:debitorer',      'opt' => $this->option('debitor')],
            'Sager'          => ['cmd' => 'import:sager',          'opt' => $this->option('sager')],
        ];

        $outputLog = [];
        $total = count($tasks);
        $current = 0;

        foreach ($tasks as $name => $task) {
            $current++;
            $progress = 5 + (int) (($current / $total) * 80);
            
            if ($task['opt']) {
                $filePath = storage_path($task['opt']);
                File::put($statusFile, json_encode(['status' => 'running', 'progress' => $progress, 'message' => "Importerer {$name}..."]));

                if (file_exists($filePath)) {
                    try {
                        $exitCode = Artisan::call($task['cmd'], ['file' => $filePath]);
                        
                        if ($exitCode === 0) {
                            $outputLog[] = "✅ {$name}: Fuldført";
                            $this->info("{$name}: Fuldført"); // 🟢 Viser succes i konsollen med det samme
                        } else {
                            $outputLog[] = "❌ {$name}: Fejlede med kode {$exitCode}";
                            $this->error("{$name}: Fejlede med kode {$exitCode}"); // 🟢 Viser fejl i konsollen
                        }
                    } catch (\Throwable $e) {
                        $outputLog[] = "❌ {$name} exception: " . $e->getMessage();
                        
                        // 🟢 Tving selve fejlen og fejlkoden ud i konsollen med det samme
                        $this->error("Fejl i {$name}: " . $e->getMessage());
                        $this->line($e->getTraceAsString()); 
                    }
                } else {
                    $outputLog[] = "⚠️ {$name}: Fil ikke fundet ({$filePath})";
                }
            }
        }

        File::put($statusFile, json_encode(['status' => 'running', 'progress' => 90, 'message' => 'Kører dropdown seeder...']));
        try {
            (new DropdownDataSeeder())->run();
            $outputLog[] = "✅ Dropdown data: Fuldført";
        } catch (\Throwable $e) {
            $outputLog[] = "❌ Dropdown data fejl: " . $e->getMessage();
            \Illuminate\Support\Facades\Log::error("System import Dropdown seeder fejl: " . $e->getMessage());
        }

        // Sæt altid status til completed, så progress-baren når 100%
        File::put($statusFile, json_encode([
            'status' => 'completed', 
            'progress' => 100, 
            'message' => 'System-import fuldført succesfuldt!',
            'log' => $outputLog
        ]));

        return 0;
    }
}