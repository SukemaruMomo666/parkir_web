<?php

namespace App\Services\IoT\Anpr\Contracts;

interface AnprProviderInterface
{
    public function providerName(): string;

    public function isSimulated(): bool;

    /**
     * Analyze vehicle plate capture payload from edge camera / ESP32-S3 OV5640.
     *
     * @param  array<string, mixed>  $capture
     * @return array{
     *   provider: string,
     *   simulated: bool,
     *   plate_number: ?string,
     *   confidence_score: ?float,
     *   vehicle_type: string,
     *   outcome: string,
     *   raw_payload: array<string, mixed>
     * }
     */
    public function analyzeCapture(array $capture): array;
}
