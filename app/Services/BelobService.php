<?php

namespace App\Services;

class BelobService
{
    /**
     * Konverterer et beløb (int, float, dansk streng "1.751,00" / "123.085,70" eller engelsk "1751.00")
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

        if (! is_string($value)) {
            return 0.0;
        }

        // Fjern valuta ("kr.", "DKK", "$"), almindelige mellemrum og non-breaking spaces
        $clean = preg_replace('/[^\d,.\-]/u', '', trim($value));
        if ($clean === null || $clean === '' || $clean === '-' || $clean === ',' || $clean === '.') {
            return 0.0;
        }

        $hasComma = str_contains($clean, ',');
        $hasDot = str_contains($clean, '.');

        // 1. Både komma og punktum: det sidste skilletegn er decimaltegn
        if ($hasComma && $hasDot) {
            $lastComma = strrpos($clean, ',');
            $lastDot = strrpos($clean, '.');

            if ($lastComma > $lastDot) {
                // Dansk format: "1.234,56" -> "1234.56"
                $normalized = str_replace('.', '', $clean);
                $normalized = str_replace(',', '.', $normalized);
            } else {
                // Engelsk format: "31,250.00" -> "31250.00"
                $normalized = str_replace(',', '', $clean);
            }

            return is_numeric($normalized) ? (float) $normalized : 0.0;
        }

        // 2. Kun komma (ingen punktum): typisk dansk decimaltegn ("1751,00" eller "1,25")
        if ($hasComma) {
            $parts = explode(',', $clean);
            if (count($parts) === 2 && strlen($parts[1]) !== 3) {
                $normalized = str_replace(',', '.', $clean);

                return is_numeric($normalized) ? (float) $normalized : 0.0;
            }

            $normalized = str_replace(',', '', $clean);

            return is_numeric($normalized) ? (float) $normalized : 0.0;
        }

        // 3. Flere punktummer uden komma: tusindtalspunktummer fjernes ("1.234.567")
        if (substr_count($clean, '.') > 1) {
            $normalized = str_replace('.', '', $clean);

            return is_numeric($normalized) ? (float) $normalized : 0.0;
        }

        // 4. Ét punktum uden komma:
        // Hvis der er præcis 3 cifre efter punktummet og heltallet ikke er "0" (f.eks. "31.250"), er det tusindtal.
        // Ellers (f.eks. "31250.00" eller "123085.7") er det decimalpunktum.
        if ($hasDot) {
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
     * Parser udvalgte felter i et array til float (eller formateret streng hvis $decimals angives).
     */
    public function parseArrayFields(
        array &$data,
        array $fields,
        bool $nullWhenEmpty = true,
        ?int $decimals = null
    ): void {
        foreach ($fields as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $raw = $data[$field];
            if ($nullWhenEmpty && ($raw === null || (is_string($raw) && trim($raw) === ''))) {
                $data[$field] = null;
                continue;
            }

            $parsed = $this->parse($raw);
            $data[$field] = $decimals !== null
                ? number_format($parsed, $decimals, '.', '')
                : $parsed;
        }
    }
}