<?php

namespace App\Services\Payment;

use App\Services\Payment\Adapters\SandboxPaymentGatewayAdapter;
use App\Services\Payment\Contracts\PaymentGatewayInterface;
use InvalidArgumentException;

final class PaymentGatewayManager
{
    public function driver(?string $provider = null): PaymentGatewayInterface
    {
        $name = strtolower(trim((string) ($provider ?: config('payments.default_gateway', 'sandbox'))));
        $config = config("payments.gateways.{$name}");

        if (! is_array($config)) {
            if ($name === 'sandbox') {
                return new SandboxPaymentGatewayAdapter('sandbox');
            }

            throw new InvalidArgumentException("Unsupported payment gateway provider [{$name}].");
        }

        $driver = $config['driver'] ?? 'sandbox';

        return match ($driver) {
            'sandbox' => new SandboxPaymentGatewayAdapter(
                $name,
                isset($config['webhook_secret']) ? (string) $config['webhook_secret'] : null,
            ),
            default => throw new InvalidArgumentException("Unsupported gateway driver [{$driver}]."),
        };
    }
}
