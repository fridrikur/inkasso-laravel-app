<?php

namespace App\Services;

class BelobService
{
    /**
     * Konverterer et beløb (int, float, dansk streng "1.751,00" / "1751,00" eller engelsk "1751.00")
     * sikkert til float uden tusindtalspunktum- eller komma-fejl.
     */
    public function parse(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_int($value) || is_float($value)) {
            return is_finite($value) ? (float) $value : 0.0;
        }

        if (!is_string($value)) {
            return 0.0;
        }

        // Fjern valuta ("kr.", "DKK", "$"), almindelige mellemrum og non-breaking spaces
        $clean = preg_replace('/[^\d,.\-]/u', '', trim($value));
        if ($clean === null || $clean === '' || $clean === '-' || $clean === ',') {
            return 0.0;
        }

        // 1. Dansk format med komma: komma er decimaltegn, punktum er tusindtal
        // Eksempel: "1.751,00" -> "1751.00", "1751,00" -> "1751.00", "1.200,50" -> "1200.50"
        if (str_contains($clean, ',')) {
            $normalized = str_replace('.', '', $clean);
            $normalized = str_replace(',', '.', $normalized);

            return is_numeric($normalized) ? (float) $normalized : 0.0;
        }

        // 2. Flere punktummer uden komma: f.eks. "1.234.567" -> tusindtalspunktummer fjernes
        if (substr_count($clean, '.') > 1) {
            $normalized = str_replace('.', '', $clean);

            return is_numeric($normalized) ? (float) $normalized : 0.0;
        }

        // 3. Ét punktum uden komma:
        // - Hvis der er præcis 3 cifre efter punktummet og heltallet ikke er "0" (f.eks. "1.751" eller "31.250"),
        //   behandles punktummet som tusindtal.
        // - Ellers (f.eks. "1751.00" eller "1.2000") behandles det som decimalpunktum.
        if (str_contains($clean, '.')) {
            [$intPart, $decPart] = explode('.', $clean, 2);
            $intDigits = ltrim($intPart, '-');

            if (strlen($decPart) === 3 && ctype_digit($decPart) && $intDigits !== '' && $intDigits !== '0') {
                $combined = $intPart . $decPart;

                return is_numeric($combined) ? (float) $combined : 0.0;
            }

            return is_numeric($clean) ? (float) $clean : 0.0;
        }

        return is_numeric($clean) ? (float) $clean : 0.0;
    }

    /**
     * Formaterer et beløb til dansk format med tusindtalspunktum og komma: 1.751,00
     */
    public function format(mixed $value, int $decimals = 2): string
    {
        return number_format($this->parse($value), $decimals, ',', '.');
    }

    /**
     * Parser udvalgte felter i et array til float (eller null hvis tom værdi).
     */
    public function parseArrayFields(array &$data, array $fields, bool $nullWhenEmpty = true): void
    {
        foreach ($fields as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }

            $raw = $data[$field];
            if ($nullWhenEmpty && ($raw === null || (is_string($raw) && trim($raw) === ''))) {
                $data[$field] = null;
                continue;
            }

            $data[$field] = $this->parse($raw);
        }
    }
}