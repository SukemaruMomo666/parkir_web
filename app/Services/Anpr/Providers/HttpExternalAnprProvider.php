<?php

namespace App\Services\Anpr\Providers;

use App\Services\IoT\Anpr\Contracts\AnprProviderInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Pluggable adapter for external HTTP/Cloud ANPR recognition services.
 */
final class HttpExternalAnprProvider implements AnprProviderInterface
{
    public function providerName(): string
    {
        return 'http_external';
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function analyzeCapture(array $capture): array
    {
        $endpoint = trim((string) config('anpr.external_endpoint', ''));
        if ($endpoint === '') {
            throw new RuntimeException('External ANPR provider endpoint is not configured.');
        }

        $timeout = max(1, (int) config('anpr.external_timeout_seconds', 8));
        $apiKey = trim((string) config('anpr.external_api_key', ''));

        $request = Http::timeout($timeout)->acceptJson();
        if ($apiKey !== '') {
            $request = $request->withToken($apiKey);
        }

        $disk = (string) ($capture['image_disk'] ?? config('anpr.storage_disk', 'local'));
        $path = (string) ($capture['image_path'] ?? '');

        if ($path !== '' && Storage::disk($disk)->exists($path)) {
            $contents = Storage::disk($disk)->get($path);
            $response = $request
                ->attach('image', $contents, basename($path))
                ->post($endpoint, [
                    'capture_uuid' => $capture['capture_uuid'] ?? null,
                    'location_id' => $capture['location_id'] ?? null,
                    'gate_id' => $capture['gate_id'] ?? null,
                ]);
        } else {
            $response = $request->post($endpoint, [
                'capture_uuid' => $capture['capture_uuid'] ?? null,
                'location_id' => $capture['location_id'] ?? null,
                'gate_id' => $capture['gate_id'] ?? null,
            ]);
        }

        if (! $response->successful()) {
            throw new RuntimeException("External ANPR service returned HTTP {$response->status()}.");
        }

        $json = $response->json() ?? [];
        $plate = isset($json['plate_number']) ? trim((string) $json['plate_number']) : null;
        if ($plate === '') {
            $plate = null;
        }

        $confidence = isset($json['confidence_score']) && is_numeric($json['confidence_score'])
            ? max(0.0, min(100.0, round((float) $json['confidence_score'], 2)))
            : null;

        return [
            'provider' => $this->providerName(),
            'simulated' => false,
            'plate_number' => $plate,
            'confidence_score' => $confidence,
            'vehicle_type' => strtolower(trim((string) ($json['vehicle_type'] ?? 'car'))),
            'outcome' => $plate !== null ? 'recognized' : 'no_plate',
            'raw_payload' => is_array($json) ? $json : [],
        ];
    }
}
