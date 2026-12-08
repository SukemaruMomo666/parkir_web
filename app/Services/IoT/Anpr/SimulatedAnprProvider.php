<?php

namespace App\Services\IoT\Anpr;

use App\Services\IoT\Anpr\Contracts\AnprProviderInterface;

/**
 * Adapter explicitly marked as simulated for hardware/OCR development and automated testing.
 * Replace this binding when connecting a live ANPR inference engine.
 */
final class SimulatedAnprProvider implements AnprProviderInterface
{
    public function providerName(): string
    {
        return 'simulated';
    }

    public function isSimulated(): bool
    {
        return true;
    }

    public function analyzeCapture(array $capture): array
    {
        $rawPlate = isset($capture['plate_number']) ? trim((string) $capture['plate_number']) : null;
        if ($rawPlate === '') {
            $rawPlate = null;
        }

        $confidence = isset($capture['confidence_score']) && is_numeric($capture['confidence_score'])
            ? max(0.0, min(100.0, round((float) $capture['confidence_score'], 2)))
            : ($rawPlate !== null ? 0.0 : null);

        $outcome = match (true) {
            $rawPlate === null => 'no_plate',
            $confidence !== null && $confidence < (float) config('iot.gate_control.anpr_min_confidence', 85.0) => 'low_confidence',
            default => 'recognized',
        };

        return [
            'provider' => $this->providerName(),
            'simulated' => true,
            'plate_number' => $rawPlate,
            'confidence_score' => $confidence,
            'vehicle_type' => strtolower(trim((string) ($capture['vehicle_type'] ?? 'car'))),
            'outcome' => $outcome,
            'raw_payload' => $capture,
        ];
    }
}
