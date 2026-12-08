<?php

namespace App\Services\Anpr;

use App\Services\Anpr\Providers\HttpExternalAnprProvider;
use App\Services\IoT\Anpr\Contracts\AnprProviderInterface;
use App\Services\IoT\Anpr\SimulatedAnprProvider;
use InvalidArgumentException;

final class AnprProviderManager
{
    public function __construct(
        protected SimulatedAnprProvider $mockProvider,
        protected HttpExternalAnprProvider $externalProvider,
    ) {}

    public function driver(?string $name = null): AnprProviderInterface
    {
        $resolved = strtolower(trim((string) ($name ?: config('anpr.default_provider', 'mock'))));

        return match ($resolved) {
            'mock', 'simulated' => $this->mockProvider,
            'http_external', 'external' => $this->externalProvider,
            default => throw new InvalidArgumentException("Unsupported ANPR provider [{$resolved}]."),
        };
    }
}
