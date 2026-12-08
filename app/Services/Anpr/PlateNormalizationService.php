<?php

namespace App\Services\Anpr;

final class PlateNormalizationService
{
    /**
     * Normalize a recognized plate string without mutating ambiguous characters or destroying the raw value.
     *
     * @return array{
     *   raw_plate: ?string,
     *   normalized_plate: ?string,
     *   plate_key: ?string,
     *   pattern_valid: bool,
     *   region: string
     * }
     */
    public function normalize(?string $rawPlate, ?string $region = null): array
    {
        $regionCode = strtoupper(trim((string) ($region ?: config('anpr.plate_validation.region', 'ID'))));
        $trimmedRaw = $rawPlate !== null ? trim($rawPlate) : null;
        if ($trimmedRaw === '') {
            $trimmedRaw = null;
        }

        if ($trimmedRaw === null) {
            return [
                'raw_plate' => null,
                'normalized_plate' => null,
                'plate_key' => null,
                'pattern_valid' => false,
                'region' => $regionCode,
            ];
        }

        // Collapse excess whitespace and unify uppercase; preserve non-alphanumeric noise so invalid reads fail validation
        $upperCollapsed = strtoupper((string) preg_replace('/\s+/', ' ', $trimmedRaw));
        $normalized = $upperCollapsed;
        $plateKey = null;

        // Only apply spacing normalization when candidate contains clean plate characters (letters, digits, spaces, hyphens)
        if (preg_match('/^[A-Z0-9\s\-]+$/', $upperCollapsed) === 1) {
            $stripped = strtoupper((string) preg_replace('/[\s\-]+/', '', $upperCollapsed));
            $plateKey = $stripped !== '' ? $stripped : null;

            if ($regionCode === 'ID' && $plateKey !== null && preg_match('/^([A-Z]{1,2})([0-9]{1,4})([A-Z]{1,3})?$/', $plateKey, $m) === 1) {
                $normalized = trim($m[1] . ' ' . $m[2] . (! empty($m[3]) ? ' ' . $m[3] : ''));
            } else {
                $normalized = $upperCollapsed;
            }
        }

        $pattern = config("anpr.plate_validation.patterns.{$regionCode}")
            ?? config('anpr.plate_validation.patterns.GENERIC', '/^[A-Z0-9\s\-]{3,16}$/');

        $patternValid = $normalized !== null
            && $plateKey !== null
            && preg_match($pattern, $normalized) === 1;

        return [
            'raw_plate' => $trimmedRaw,
            'normalized_plate' => $normalized,
            'plate_key' => $plateKey,
            'pattern_valid' => $patternValid,
            'region' => $regionCode,
        ];
    }
}
