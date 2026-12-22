<?php

namespace App\Http\Controllers\sager;

use App\Http\Controllers\Controller;
use App\Models\Debitorer;
use App\Models\ImportMappingTemplate;
use App\Models\ImportSession;
use App\Models\Kreditorer;
use App\Models\KTR;
use App\Models\Sager;
use App\Services\BelobService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportExecuteController extends Controller
{
    public function __construct(
        private readonly BelobService $belobService
    ) {}

    /**
     * TRIN 1: Vis mapping-siden med total antal sager til loading-indikatoren
     */
    public function previewMapping(Kreditorer $kreditor, Request $request)
    {
        if (! $kreditor->allowsCaseImport()) {
            return redirect()->back()
                ->with('error', "Sagsimport er ikke tilladt for {$kreditor->navn}.");
        }

        $filePath = $this->resolveUploadedFilePath($request);

        if (! $filePath || ! Storage::exists($filePath)) {
            return redirect()->route('sager.import.form', $kreditor)
                ->with('error', 'Filen til import kunne ikke findes.');
        }

        $fullPath = Storage::path($filePath);
        [$headers, $dataRows] = $this->loadHeadersAndRows($fullPath);
        $totalRows = count($dataRows);

        if (empty($headers) || $totalRows === 0) {
            Storage::delete($filePath);

            return redirect()->route('sager.import.form', $kreditor)
                ->with('error', 'Filen indeholder ingen overskrifter eller sagsrækker.');
        }

        $templates = ImportMappingTemplate::where('kreditor_id', $kreditor->id)
            ->orWhereNull('kreditor_id')
            ->get();

        return view('sager.import.mapping', [
            'kreditor'        => $kreditor,
            'filePath'        => $filePath,
            'duplicateAction' => $request->input('duplicate_action', 'keep'),
            'headers'         => $headers,
            'totalRows'       => $totalRows,
            'autoMapping'     => $this->mapHeadersToColumns($headers),
            'templates'       => $templates,
        ]);
    }

    /**
     * TRIN 2: Kør den faktiske import ud fra Admin's kolonne-parring
     */
    public function run(Kreditorer $kreditor, Request $request)
    {
        if (! $kreditor->allowsCaseImport()) {
            return redirect()->back()
                ->with('error', "Sagsimport er ikke tilladt for {$kreditor->navn}.");
        }

        $filePath = $request->input('file_path');
        $duplicateAction = $request->input('duplicate_action', 'keep'); // keep, replace, skip
        $userMapping = $request->input('mapping', []); // [col_index => field_name]

        if (! $filePath || ! Storage::exists($filePath)) {
            return redirect()->route('sager.import.form', $kreditor)
                ->with('error', 'Filen til import kunne ikke findes.');
        }

        if (! in_array('sagsnr', $userMapping, true)) {
            return redirect()->back()
                ->with('error', 'Du skal vælge hvilken kolonne der indeholder Sagsnummer / Kontraktnr.');
        }

        $this->saveTemplateIfRequested($kreditor, $request, $userMapping);

        $fullPath = Storage::path($filePath);
        [$headers, $dataRows] = $this->loadHeadersAndRows($fullPath);

        $session = ImportSession::create([
            'kreditor_id' => $kreditor->id,
            'file_path'   => $filePath,
            'inserted'    => 0,
            'failed'      => 0,
        ]);

        $stats = [
            'inserted' => 0,
            'updated'  => 0,
            'skipped'  => 0,
        ];
        $failedRows = [];

        DB::beginTransaction();

        try {
            foreach ($dataRows as $rowIndex => $row) {
                $this->processImportRow(
                    kreditor: $kreditor,
                    session: $session,
                    headers: $headers,
                    row: $row,
                    rowNumber: $rowIndex + 2,
                    userMapping: $userMapping,
                    duplicateAction: $duplicateAction,
                    stats: $stats,
                    failedRows: $failedRows
                );
            }

            $session->update([
                'inserted' => $stats['inserted'],
                'failed'   => count($failedRows),
                'status'   => 'completed',
                'meta'     => array_merge($session->meta ?? [], [
                    'failed_rows'   => $failedRows,
                    'skipped_count' => $stats['skipped'],
                    'updated_count' => $stats['updated'],
                ]),
            ]);

            DB::commit();

            $session->refresh();
            $session->load('kreditor');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Import execute error: ' . $e->getMessage());

            $session->update([
                'status' => 'failed',
            ]);

            return redirect()->route('sager.import.form', $kreditor)
                ->with('error', 'Der opstod en fejl under importen: ' . $e->getMessage());
        }

        return view('sager.import.completed', [
            'kreditor'     => $kreditor,
            'session'      => $session,
            'inserted'     => $stats['inserted'],
            'updated'      => $stats['updated'],
            'skippedCount' => $stats['skipped'],
            'failedRows'   => $failedRows,
        ]);
    }

    public function rollback(ImportSession $session)
    {
        if ($session->status === 'rolled_back') {
            return redirect()->back()->with('error', 'Denne import er allerede rullet tilbage.');
        }

        DB::beginTransaction();

        try {
            if (method_exists($session, 'sager')) {
                foreach ($session->sager as $sag) {
                    if (method_exists($sag, 'kreditor')) {
                        $sag->kreditor()->detach();
                    }
                    if (method_exists($sag, 'importSessions')) {
                        $sag->importSessions()->detach();
                    }
                    if (method_exists($sag, 'debitor')) {
                        $sag->debitor()->detach();
                    }

                    $sag->delete();
                }
            }

            $session->update([
                'status' => 'rolled_back',
            ]);

            DB::commit();

            return redirect()->route('sager.import.log')
                ->with('success', "Import session #{$session->id} blev rullet tilbage, og de tilknyttede sager er blevet slettet.");
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Rollback error for session #{$session->id}: " . $e->getMessage());

            return redirect()->back()
                ->with('error', 'Der opstod en fejl under tilbagerulning: ' . $e->getMessage());
        }
    }

    public function retrySession(ImportSession $session)
    {
        if (! $session->file_path || ! Storage::exists($session->file_path)) {
            Log::warning("Retry session #{$session->id}: fil ikke fundet", [
                'file_path' => $session->file_path,
            ]);

            return redirect()->route('sager.import.session', $session)
                ->with('error', 'Den oprindelige importfil findes desværre ikke længere på serveren.');
        }

        $fullPath = Storage::path($session->file_path);
        [$headers, $dataRows] = $this->loadHeadersAndRows($fullPath);
        $totalRows = count($dataRows);

        if (empty($headers) || $totalRows === 0) {
            return redirect()->route('sager.import.session', $session)
                ->with('error', 'Oprindelig fil indeholder ingen gyldige rækker.');
        }

        $templates = ImportMappingTemplate::where('kreditor_id', $session->kreditor_id)
            ->orWhereNull('kreditor_id')
            ->get();

        return view('sager.import.mapping', [
            'kreditor'        => $session->kreditor,
            'filePath'        => $session->file_path,
            'duplicateAction' => 'replace',
            'headers'         => $headers,
            'totalRows'       => $totalRows,
            'autoMapping'     => $this->mapHeadersToColumns($headers),
            'templates'       => $templates,
        ]);
    }

    public function updateTemplate(Request $request, ImportMappingTemplate $template)
    {
        $request->validate([
            'navn'    => 'required|string|max:255',
            'mapping' => 'required|array',
        ]);

        $template->update([
            'navn'    => $request->input('navn'),
            'mapping' => array_flip(array_filter($request->input('mapping'))),
        ]);

        return redirect()->back()->with('success', 'Skabelonen blev opdateret succesfuldt.');
    }

    public function destroyTemplate(ImportMappingTemplate $template)
    {
        $template->delete();

        return redirect()->back()->with('success', 'Skabelonen er blevet slettet.');
    }

    /* =========================================================================
     * PRIVATE HJÆLPEMETODER
     * ========================================================================= */

    private function resolveUploadedFilePath(Request $request): ?string
    {
        $filePath = $request->input('file_path');

        if ($request->hasFile('file')) {
            $uploaded = $request->file('file');
            $filename = Str::slug(pathinfo($uploaded->getClientOriginalName(), PATHINFO_FILENAME))
                . '-' . time() . '.' . $uploaded->getClientOriginalExtension();
            $filePath = $uploaded->storeAs('temp-imports', $filename);
        }

        return $filePath;
    }

    private function processImportRow(
        Kreditorer $kreditor,
        ImportSession $session,
        array $headers,
        array $row,
        int $rowNumber,
        array $userMapping,
        string $duplicateAction,
        array &$stats,
        array &$failedRows
    ): void {
        $mappedData = [];
        $extraCsvData = [];

        foreach ($row as $colIndex => $cellValue) {
            $cellValueTrimmed = trim((string) $cellValue);
            $fieldName = $userMapping[$colIndex] ?? null;

            if (! empty($fieldName)) {
                $mappedData[$fieldName] = $cellValueTrimmed;
            } else {
                $headerName = $headers[$colIndex] ?? null;
                if ($headerName && $cellValueTrimmed !== '') {
                    $extraCsvData[$headerName] = $cellValueTrimmed;
                }
            }
        }

        $sagsnr = $mappedData['sagsnr'] ?? null;
        if ($sagsnr) {
            $sagsnr = preg_replace('/\.0+$/', '', (string) $sagsnr);
            $mappedData['sagsnr'] = $sagsnr;
        }

        if (empty($sagsnr)) {
            $failedRows[] = [
                'row'    => $rowNumber,
                'sagsnr' => '-',
                'reason' => 'Sagsnummer mangler i rækken',
            ];

            return;
        }

        $maerke = trim((string) ($mappedData['aktiv'] ?? ''));
        $model  = trim((string) ($mappedData['model'] ?? ''));
        $regNr  = trim((string) ($mappedData['reg_nr'] ?? ''));

        $bilTekst = trim(implode(' ', array_filter([$maerke, $model])));
        $regTekst = $regNr !== ''
            ? 'Reg.' . preg_replace('/^reg\.?\s*/i', '', $regNr)
            : '';

        if ($bilTekst !== '' && $regTekst !== '') {
            $mappedData['aktiv'] = "{$bilTekst}, {$regTekst}";
        } elseif ($bilTekst !== '') {
            $mappedData['aktiv'] = $bilTekst;
        } elseif ($regTekst !== '') {
            $mappedData['aktiv'] = $regTekst;
        }

        $amountFields = [
            'hovedstol',
            'restgaeld_kreditor',
            'n_mdlydelse',
            'renter',
            'gebyr',
            'indbetalt',
        ];

        foreach ($amountFields as $field) {
            if (array_key_exists($field, $mappedData) && $mappedData[$field] !== '') {
                $mappedData[$field] = $this->stripKrFromAmount($mappedData[$field]);
            }
        }

        $sagFields = [
            'sagsnr', 'hovedstol', 'restgaeld_kreditor', 'n_mdlydelse', 'renter',
            'gebyr', 'indbetalt', 'stelnr', 'fakturanr', 'modtaget', 'kort_bemaerkning', 'aktiv',
        ];

        if (array_key_exists('restgaeld_kreditor', $mappedData) && $mappedData['restgaeld_kreditor'] !== '') {
            $rawBalance = trim((string) $mappedData['restgaeld_kreditor']);

            $cleanedForCheck = preg_replace('/^(kr\.?|dkk)\s*/iu', '', $rawBalance);
            $cleanedForCheck = str_replace(["\xc2\xa0", ' '], '', (string) $cleanedForCheck);

            if (! preg_match('/^-?\d{1,3}(?:[.,]\d{3})*(?:[.,]\d+)?$|^-?\d+(?:[.,]\d+)?$/', $cleanedForCheck)) {
                $failedRows[] = [
                    'row'    => $rowNumber,
                    'sagsnr' => $sagsnr,
                    'reason' => "Ugyldig Udestående Balance ('{$rawBalance}') — skal være et tal",
                ];

                return;
            }
        }

        $sagData = array_intersect_key($mappedData, array_flip($sagFields));
        $this->formatNumericFields($sagData);

        $sagData['modtaget'] = $sagData['modtaget'] ?? now();

        $existingSag = Sager::where('sagsnr', $sagsnr)->first();
        $sag = null;
        $actionLabel = 'Oprettet';

        if ($existingSag) {
            if ($duplicateAction === 'skip') {
                $stats['skipped']++;

                return;
            }

            if ($duplicateAction === 'replace') {
                $existingSag->update($sagData);

                if (method_exists($existingSag, 'importSessions')) {
                    $existingSag->importSessions()->syncWithoutDetaching([$session->id]);
                }

                $sag = $existingSag;
                $actionLabel = 'Opdateret';
                $stats['updated']++;
            }
        }

        if (! $sag) {
            $sag = Sager::create($sagData);

            if (method_exists($sag, 'kreditor')) {
                $sag->kreditor()->syncWithoutDetaching([$kreditor->id]);
            }

            if (method_exists($sag, 'importSessions')) {
                $sag->importSessions()->syncWithoutDetaching([$session->id]);
            }

            $actionLabel = 'Oprettet';
            $stats['inserted']++;
        }

        $this->handleDebitorImport($sag, $mappedData, 'debitor', 'hoveddebitor');
        $this->handleDebitorImport($sag, $mappedData, 'meddebitor', 'meddebitor');

        $ktrValue = $mappedData['ktr'] ?? null;

        if ($ktrValue === null || trim((string) $ktrValue) === '') {
            foreach ($extraCsvData as $headerKey => $extraVal) {
                $normalizedKey = mb_strtolower(trim((string) $headerKey));
                if (in_array($normalizedKey, ['lånetype', 'låne type', 'laanetyp', 'laane type', 'produktnavn'], true) && trim((string) $extraVal) !== '') {
                    $ktrValue = trim((string) $extraVal);
                    break;
                }
            }
        }

        $ktrLabel = null;
        if ($ktrValue !== null && trim((string) $ktrValue) !== '') {
            $ktrLabel = $this->handleKtrImport($sag, (string) $ktrValue);
        }

        // 1. Klientinformation: kun ekstra CSV-data (ikke bogholderi)
        $this->createKlientinfoImportBubble($sag, $session, $extraCsvData);

        // 2. Historik: kun import-metadata + kort bemærkning (ingen dobbelt dump)
        $historikSummary = ! empty($mappedData['kort_bemaerkning'])
            ? "Bemærkning: {$mappedData['kort_bemaerkning']}"
            : null;

        $this->recordImportHistory(
            sag: $sag,
            kreditor: $kreditor,
            session: $session,
            actionLabel: $actionLabel,
            ktrLabel: $ktrLabel,
            klientSummary: $historikSummary
        );
    }

    private function formatNumericFields(array &$data): void
    {
        $fields = [
            'hovedstol',
            'restgaeld_kreditor',
            'n_mdlydelse',
            'renter',
            'gebyr',
            'indbetalt',
        ];

        $this->belobService->parseArrayFields($data, $fields, nullWhenEmpty: true, decimals: 2);
    }

    private function createKlientinfoImportBubble(Sager $sag, ImportSession $session, array $extraCsvData): ?string
    {
        if (empty($extraCsvData)) {
            return null;
        }

        $monthlyLines = [];
        $handledKeys = [];

        for ($i = 1; $i <= 10; $i++) {
            $dateKey = "Restance_Beløb_md_{$i}";
            $amountKey = "Restance_md_{$i}";

            $rawDate = $extraCsvData[$dateKey] ?? null;
            $rawAmount = $extraCsvData[$amountKey] ?? null;

            if ($rawDate !== null && trim((string) $rawDate) !== '') {
                $handledKeys[] = $dateKey;
            }
            if ($rawAmount !== null && trim((string) $rawAmount) !== '') {
                $handledKeys[] = $amountKey;
            }

            $hasDate = $rawDate !== null && trim((string) $rawDate) !== '';
            $hasAmount = $rawAmount !== null && trim((string) $rawAmount) !== '';

            if ($hasDate || $hasAmount) {
                $amountText = $hasAmount
                    ? $this->belobService->format($rawAmount) . ' kr.'
                    : '—';

                $dateText = $hasDate
                    ? ' (Dato: ' . trim((string) $rawDate) . ')'
                    : '';

                $monthlyLines[] = " • Md. {$i}: {$amountText}{$dateText}";
            }
        }

        $paragraf10 = null;
        if (! empty($extraCsvData['Seneste_paragraf_10'])) {
            $paragraf10 = trim((string) $extraCsvData['Seneste_paragraf_10']);
            $handledKeys[] = 'Seneste_paragraf_10';
        }

        $remainingData = array_diff_key($extraCsvData, array_flip($handledKeys));

        $sessionMarker = "[import_session:{$session->id}]";
        $bubbleText = "📊 EKSTRA IMPORT-OPLYSNINGER FRA CSV:\n";
        $bubbleText .= "----------------------------------------\n";

        if (! empty($monthlyLines)) {
            $bubbleText .= "📅 Restanceoversigt pr. måned:\n";
            $bubbleText .= implode("\n", $monthlyLines) . "\n\n";
        }

        if ($paragraf10 !== null && $paragraf10 !== '') {
            $bubbleText .= "📌 Seneste paragraf 10: {$paragraf10}\n\n";
        }

        foreach ($remainingData as $columnHeader => $value) {
            $prettyLabel = Str::headline($columnHeader);
            $bubbleText .= "• {$prettyLabel}: {$value}\n";
        }

        $bubbleText .= "\n{$sessionMarker}";
        $trimmedText = trim($bubbleText);

        try {
            $dialog = $sag->dialogs()->firstOrCreate([
                'type' => 'klientinformation',
            ]);

            $alreadyExists = $dialog->messages()
                ->where(function ($query) use ($sessionMarker, $trimmedText) {
                    $query->where('tekst', 'like', "%{$sessionMarker}%")
                        ->orWhere('tekst', $trimmedText);
                })
                ->exists();

            if (! $alreadyExists) {
                $dialog->messages()->create([
                    'sender_id' => auth()->id() ?? 1,
                    'tekst'     => $trimmedText,
                    'dato'      => now(),
                ]);
            }

            return $trimmedText;
        } catch (\Exception $e) {
            Log::error("Kunne ikke oprette klientinformation import-boble for sag #{$sag->sagsnr}: " . $e->getMessage());

            return null;
        }
    }

    private function recordImportHistory(
        Sager $sag,
        Kreditorer $kreditor,
        ImportSession $session,
        string $actionLabel,
        ?string $ktrLabel,
        ?string $klientSummary
    ): void {
        $sessionMarker = "[import_session:{$session->id}:{$actionLabel}]";
        $lines = [
            "📥 IMPORT-HISTORIK ({$actionLabel}):",
            "----------------------------------------",
            "• Session: #{$session->id}",
            "• Kreditor: {$kreditor->navn}",
        ];

        if ($ktrLabel) {
            $lines[] = "• Kontrakttype: {$ktrLabel}";
        }

        if ($klientSummary) {
            $lines[] = "";
            $lines[] = $klientSummary;
        }

        $lines[] = "";
        $lines[] = $sessionMarker;

        $messageText = trim(implode("\n", $lines));

        try {
            $dialog = $sag->dialogs()->firstOrCreate([
                'type' => 'historik',
            ]);

            $alreadyExists = $dialog->messages()
                ->where(function ($query) use ($sessionMarker, $session, $actionLabel) {
                    $query->where('tekst', 'like', "%{$sessionMarker}%")
                        ->orWhere(function ($q) use ($session, $actionLabel) {
                            $q->where('tekst', 'like', "%Session: #{$session->id}%")
                                ->where('tekst', 'like', "%IMPORT-HISTORIK ({$actionLabel})%");
                        });
                })
                ->exists();

            if (! $alreadyExists) {
                $dialog->messages()->create([
                    'sender_id' => auth()->id() ?? 1,
                    'tekst'     => $messageText,
                    'dato'      => now(),
                ]);
            }
        } catch (\Exception $e) {
            Log::error("Kunne ikke oprette historik-boble for sag #{$sag->sagsnr}: " . $e->getMessage());
        }
    }

    private function handleDebitorImport(Sager $sag, array $mappedData, string $prefix, string $rolle): void
    {
        try {
            $cpr = $mappedData["{$prefix}_cpr"] ?? null;
            $navn = $mappedData["{$prefix}_navn"] ?? null;

            if (empty($cpr) && empty($navn)) {
                return;
            }

            if ($cpr) {
                $cpr = preg_replace('/\.0+$/', '', trim((string) $cpr));
                if (strlen($cpr) === 9) {
                    $cpr = '0' . $cpr;
                }
            }

            $debitorData = array_filter([
                'pnr'     => $cpr,
                'navn'    => $navn,
                'adresse' => $mappedData["{$prefix}_adresse"] ?? null,
                'postnr'  => ! empty($mappedData["{$prefix}_postnr"]) ? preg_replace('/\.0+$/', '', trim((string) $mappedData["{$prefix}_postnr"])) : null,
                'by'      => $mappedData["{$prefix}_by"] ?? null,
                'email'   => $mappedData["{$prefix}_email"] ?? null,
                'tlf'     => ! empty($mappedData["{$prefix}_tlf"]) ? preg_replace('/\.0+$/', '', trim((string) $mappedData["{$prefix}_tlf"])) : null,
                'mobil'   => ! empty($mappedData["{$prefix}_mobil"]) ? preg_replace('/\.0+$/', '', trim((string) $mappedData["{$prefix}_mobil"])) : null,
            ], fn ($val) => $val !== null && $val !== '');

            if (empty($debitorData) || ! class_exists(Debitorer::class)) {
                return;
            }

            $debitor = null;
            if (! empty($cpr)) {
                $debitor = Debitorer::where('pnr', $cpr)->first();
            }
            if (! $debitor && ! empty($navn)) {
                $debitor = Debitorer::where('navn', $navn)->first();
            }

            if ($debitor) {
                $debitor->update($debitorData);
            } else {
                $debitor = Debitorer::create($debitorData);
            }

            if ($debitor && method_exists($sag, 'debitor')) {
                $pivotData = [];
                if (Schema::hasColumn('sager_debitor', 'rolle')) {
                    $pivotData['rolle'] = $rolle;
                }
                $sag->debitor()->syncWithoutDetaching([$debitor->id => $pivotData]);
            }
        } catch (\Exception $e) {
            Log::error("Fejl i handleDebitorImport ({$prefix}) for sag #{$sag->sagsnr}: " . $e->getMessage());
        }
    }

    /**
     * Returnerer [headers, dataRows] for både Excel (.xlsx) og CSV.
     *
     * @return array{0: array, 1: array}
     */
    private function loadHeadersAndRows(string $fullPath): array
    {
        $handle = fopen($fullPath, 'rb');
        $fileHeader = fread($handle, 4);
        fclose($handle);

        if ($fileHeader === "PK\x03\x04") {
            $spreadsheet = IOFactory::load($fullPath);
            $worksheet = $spreadsheet->getActiveSheet();
            $allRows = $worksheet->toArray(null, true, true, false);
            $headers = ! empty($allRows) ? array_shift($allRows) : [];
            $rows = array_filter(
                $allRows,
                fn ($row) => ! empty(array_filter($row, fn ($cell) => $cell !== null && trim((string) $cell) !== ''))
            );

            return [$headers, array_values($rows)];
        }

        $delimiter = $this->detectDelimiter($fullPath);
        $file = fopen($fullPath, 'r');
        $headers = fgetcsv($file, 2048, $delimiter) ?: [];
        $rows = [];

        while (($data = fgetcsv($file, 2048, $delimiter)) !== false) {
            if (! empty(array_filter($data, fn ($cell) => trim((string) $cell) !== ''))) {
                $rows[] = $data;
            }
        }

        fclose($file);

        return [$headers, $rows];
    }

    private function detectDelimiter(string $filePath): string
    {
        $handle = fopen($filePath, 'r');
        $firstLine = fgets($handle);
        fclose($handle);

        return (! $firstLine || substr_count($firstLine, ';') >= substr_count($firstLine, ',')) ? ';' : ',';
    }

    private function mapHeadersToColumns(array $headers): array
    {
        $mapping = [];
        $knownAliases = [
            'sagsnr'          => ['sagsnr', 'sagsnummer', 'kontraktnr', 'kontraktnummer', 'sag_id', 'sags nr', 'sags nr.', 'kundenr'],
            'ktr'             => [
                'kontrakttype',
                'kontrakt type',
                'lånetype',
                'laanetyp',
                'låne type',
                'laane type',
                'låne_type',
                'laane_type',
                'lane_type',
                'produktnavn',
                'ktr',
                'kontrakttype:',
                'kontrakttype_navn',
            ],
            'aktiv'           => ['aktiv', 'mærke', 'maerke', 'bil mærke', 'bil_mærke', 'bil mærke', 'genstand'],
            'model'           => ['model', 'bilmodel', 'bil_model', 'bil model'],
            'reg_nr'          => ['regnr', 'reg nr.', 'reg. nr.', 'reg nr', 'reg.nr.', 'reg_nr', 'registreringsnummer', 'nummerplade'],
            'kort_bemaerkning'=> ['bemærkninger', 'bemaerkninger', 'kort_bemaerkning', 'bemærkning', 'bemaerkning', 'bemærkninger:'],
            'n_mdlydelse'     => ['installment', 'ydelse', 'afdrag', 'n_mdlydelse'],
            'renter'          => ['renter', 'rente'],
            'gebyr'           => ['gebyr', 'gebyrer', 'omkostninger'],
            'indbetalt'       => ['indbetalt', 'afdraget'],
            'stelnr'          => ['stelnr', 'stelnummer', 'vin'],
            'fakturanr'       => ['fakturanr', 'fakturanummer'],
            'debitor_cpr'     => ['cpr_hoveddebitor', 'debitor_cpr', 'cpr', 'cvr', 'cpr/cvr'],
            'debitor_navn'    => ['navn_hoveddebitor', 'debitor_navn', 'debitor', 'navn'],
            'debitor_adresse' => ['adresse_hoveddebitor', 'debitor_adresse', 'adresse'],
            'debitor_by'      => ['by_hoveddebitor', 'debitor_by', 'by'],
            'debitor_postnr'  => ['postnummer_hoveddebitor', 'postnr_hoveddebitor', 'debitor_postnr', 'postnr', 'postnummer'],
            'debitor_tlf'     => ['tlf_hoveddebitor', 'debitor_tlf', 'telefon', 'tlf'],
            'debitor_mobil'   => ['mobil_hoveddebitor', 'debitor_mobil', 'mobil'],
            'debitor_email'   => ['mailadr_hoveddebitor', 'debitor_email', 'email', 'mail'],
            'meddebitor_cpr'  => ['cpr_meddebitor', 'meddebitor_cpr'],
            'meddebitor_navn' => ['navn_meddebitor', 'meddebitor_navn'],
            'hovedstol'       => [
                'hovedstol',
                'total_restance',
                'total restance',
                'gældspost',
                'gaeldspost',
                'beløb',
                'belob',
                'krav',
            ],
            'restgaeld_kreditor' => [
                'restgaeld_kreditor',
                'restgæld kreditor',
                'restgæld_kreditor',
                'restgaeld kreditor',
                'kreditor restgæld',
                'kreditor_restgaeld',
                'restgæld hos kreditor',
                'restgaeld hos kreditor',
                'udestående_balance',
                'udestående balance',
                'balance',
                'saldo',
                'udestående',
                'udestaaende',
            ],
        ];

        foreach ($headers as $index => $header) {
            $normalized = mb_strtolower(trim((string) $header));
            foreach ($knownAliases as $dbField => $aliases) {
                if (in_array($normalized, $aliases, true) && ! isset($mapping[$dbField])) {
                    $mapping[$dbField] = $index;
                }
            }
        }

        return $mapping;
    }

    private function saveTemplateIfRequested(Kreditorer $kreditor, Request $request, array $userMapping): void
    {
        $flippedMapping = array_flip(array_filter($userMapping));

        if ($request->boolean('update_existing_template') && $request->filled('existing_template_id')) {
            $template = ImportMappingTemplate::where('id', $request->input('existing_template_id'))
                ->where(function ($query) use ($kreditor) {
                    $query->where('kreditor_id', $kreditor->id)
                        ->orWhereNull('kreditor_id');
                })
                ->first();

            if ($template) {
                $updateData = ['mapping' => $flippedMapping];
                if ($request->filled('template_name')) {
                    $updateData['navn'] = $request->input('template_name');
                }
                $template->update($updateData);
            }

            return;
        }

        if ($request->boolean('save_template') && $request->filled('template_name')) {
            ImportMappingTemplate::create([
                'kreditor_id' => $kreditor->id,
                'navn'        => $request->input('template_name'),
                'mapping'     => $flippedMapping,
            ]);
        }
    }

    private function stripKrFromAmount(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        // Fjerner foranstillet eller efterstillet "kr" / "kr." (inkl. mellemrum og non-breaking space)
        $cleaned = preg_replace('/^(?:kr\.?\s*)+|(?:[\s\xc2\xa0]*kr\.?)+$/iu', '', $trimmed);

        return trim((string) $cleaned);
    }

    private function handleKtrImport(Sager $sag, ?string $ktrValue): ?string
    {
        if ($ktrValue === null || trim($ktrValue) === '') {
            return null;
        }

        try {
            $ktr = $this->findOrCreateKtr($ktrValue);

            if ($ktr && method_exists($sag, 'ktr')) {
                $sag->ktr()->syncWithoutDetaching([$ktr->id]);
            }

            return $ktr?->tekst ?? trim($ktrValue);
        } catch (\Exception $e) {
            Log::error("Fejl i handleKtrImport for sag #{$sag->sagsnr}: " . $e->getMessage());

            return null;
        }
    }

    private function findOrCreateKtr(string $loanType): ?KTR
    {
        $clean = trim($loanType);
        if ($clean === '') {
            return null;
        }

        $lower = mb_strtolower($clean);
        $compact = preg_replace('/[\s\-_.]+/u', '', $lower);

        // 1. Direkte opslag på eksisterende tekst eller forkortelse
        $ktr = KTR::query()
            ->whereRaw('LOWER(tekst) = ?', [$lower])
            ->orWhereRaw('LOWER(forkortelse) = ?', [$lower])
            ->first();

        if ($ktr) {
            return $ktr;
        }

        // 2. Normaliseret opslag (uden mellemrum, bindestreger eller punktummer)
        $ktr = KTR::query()
            ->whereRaw("LOWER(REPLACE(REPLACE(REPLACE(COALESCE(tekst, ''), ' ', ''), '-', ''), '.', '')) = ?", [$compact])
            ->orWhereRaw("LOWER(REPLACE(REPLACE(REPLACE(COALESCE(forkortelse, ''), ' ', ''), '-', ''), '.', '')) = ?", [$compact])
            ->first();

        if ($ktr) {
            return $ktr;
        }

        // 3. Eksplicit mapping til eksisterende KTR-rækker
        $mapToExistingText = [
            'financial lease'     => 'Leasingaftale',
            'finansiell leasing'  => 'Leasingaftale',
            'privatleasing'       => 'Privatleasing',
            'flex privat brugte'  => 'Privatleasing',
            'erhverv flexleasing' => 'Erhverv Flexleasing',
            'flex'                => 'Erhverv Flexleasing',
            'loan'                => 'Blancolån',
            'loan with safe'      => 'Blancolån',
            'loan mc with safe'   => 'Blancolån',
        ];

        if (isset($mapToExistingText[$lower])) {
            $mapped = KTR::query()
                ->whereRaw('LOWER(tekst) = ?', [mb_strtolower($mapToExistingText[$lower])])
                ->orWhereRaw('LOWER(forkortelse) = ?', [mb_strtolower($mapToExistingText[$lower])])
                ->first();

            if ($mapped) {
                return $mapped;
            }
        }

        // 4. Fallback til eksisterende "Standard KTR" frem for at oprette ny række
        return KTR::query()->whereRaw('LOWER(tekst) = ?', ['standard ktr'])->first();
    }
}