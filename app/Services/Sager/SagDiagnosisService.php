<?php

namespace App\Services\Sager;

use App\Models\Sager;

class SagDiagnosisService
{
    public function diagnose(Sager $sag): array
    {
        $issues = [];
        $score = 100;

        /* =========================================================================
         * 1. CRITICAL STRUCTURAL CHECKS (-35% each)
         * ========================================================================= */

        // Missing Case Number
        if (empty($sag->sagsnr)) {
            $issues[] = [
                'type' => 'critical',
                'message' => 'Sagen mangler et sagsnummer.',
            ];
            $score -= 35;
        }

        // Missing Debitor Relation (null-safe)
        $debitorRelation = $sag->relationLoaded('debitor') ? $sag->debitor : $sag->debitor()->get();
        if ($debitorRelation?->isEmpty() ?? true) {
            $issues[] = [
                'type' => 'critical',
                'message' => 'Sagen er ikke tilknyttet nogen debitor.',
            ];
            $score -= 35;
        }

        // Missing Kreditor Relation (null-safe)
        $kreditorRelation = $sag->relationLoaded('kreditor') ? $sag->kreditor : $sag->kreditor()->get();
        if ($kreditorRelation?->isEmpty() ?? true) {
            $issues[] = [
                'type' => 'critical',
                'message' => 'Sagen er ikke tilknyttet nogen kreditor.',
            ];
            $score -= 35;
        }

        /* =========================================================================
         * 2. OPERATIONAL & RELATIONSHIP WARNINGS
         * ========================================================================= */

        $isAfsluttet = $this->isAfsluttet($sag);

        // Status Relation Checks (kun for aktive sager)
        if (! $isAfsluttet) {
            $statusRelation = $sag->relationLoaded('status') ? $sag->status : $sag->status()->get();

            if ($statusRelation instanceof \Illuminate\Support\Collection) {
                $statusCount = $statusRelation->count();

                if ($statusCount === 0) {
                    $issues[] = [
                        'type' => 'warning',
                        'message' => 'Sagen har ingen aktiv status-markering.',
                    ];
                    $score -= 10;
                } elseif ($statusCount > 1) {
                    $issues[] = [
                        'type' => 'warning',
                        'message' => 'Sagen har flere samtidige statusser tilknyttet (skal konsolideres).',
                    ];
                    $score -= 10;
                }
            } elseif (! $statusRelation) {
                $issues[] = [
                    'type' => 'warning',
                    'message' => 'Sagen har ingen aktiv status-markering.',
                ];
                $score -= 10;
            }
        }

        // Missing Sagsbehandler (null-safe)
        $sagsbehandlerRelation = $sag->relationLoaded('sagsbehandler')
            ? $sag->sagsbehandler
            : $sag->sagsbehandler()->get();

        if ($sagsbehandlerRelation?->isEmpty() ?? true) {
            $issues[] = [
                'type' => 'warning',
                'message' => 'Sagen mangler en tildelt sagsbehandler.',
            ];
            $score -= 10;
        }

        // Closure Consistency Check (afslutning vs. $sag->afsluttet) (null-safe)
        $afslutningRelation = $sag->relationLoaded('afslutning')
            ? $sag->afslutning
            : $sag->afslutning()->get();

        if ($this->hasValidClosureDate($sag) && ($afslutningRelation?->isEmpty() ?? true)) {
            $issues[] = [
                'type' => 'warning',
                'message' => 'Sagen er markeret som afsluttet, men mangler en afslutningsårsag.',
            ];
            $score -= 10;
        }

        // Inactive/Stale Case Check (null-safe)
        $dialogsRelation = $sag->relationLoaded('dialogs') ? $sag->dialogs : $sag->dialogs()->get();
        $dokumenterRelation = $sag->relationLoaded('dokumenter') ? $sag->dokumenter : $sag->dokumenter()->get();

        $hasNoDialogs = $dialogsRelation?->isEmpty() ?? true;
        $hasNoDokumenter = $dokumenterRelation?->isEmpty() ?? true;

        if (! $isAfsluttet && $hasNoDialogs && $hasNoDokumenter) {
            $issues[] = [
                'type' => 'warning',
                'message' => 'Aktiv sag uden registrerede dialoger eller dokumenter.',
            ];
            $score -= 5;
        }

        // Ensure score doesn't drop below 0
        $score = max(0, min(100, $score));

        return [
            'sag' => $sag,
            'score' => $score,
            'healthy' => $score >= 90,
            'issues' => $issues,
        ];
    }

    public function scan(): array
    {
        return Sager::with([
            'debitor',
            'kreditor',
            'sagsbehandler',
            'status',
            'afslutning',
            'dialogs',
            'dokumenter',
        ])
        ->get()
        ->map(fn ($sag) => $this->diagnose($sag))
        ->toArray();
    }

    protected function hasValidClosureDate(Sager $sag): bool
    {
        if (empty($sag->afsluttet)) {
            return false;
        }

        $dateStr = (string) $sag->afsluttet;

        return ! str_starts_with($dateStr, '1970-01-01')
            && ! str_starts_with($dateStr, '0000-00-00');
    }

    protected function isAfsluttet(Sager $sag): bool
    {
        if ($this->hasValidClosureDate($sag)) {
            return true;
        }

        $afslutningRelation = $sag->relationLoaded('afslutning')
            ? $sag->afslutning
            : $sag->afslutning()->get();

        return (bool) ($afslutningRelation?->isNotEmpty() ?? false);
    }
}