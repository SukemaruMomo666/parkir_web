<?php

namespace App\Services\Auth;

use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ApiTokenService
{
    /**
     * Issue a high-entropy opaque API token stored as a SHA-256 hash.
     *
     * @param  list<string>  $abilities
     * @return array{access_token: PersonalAccessToken, plain_text_token: string}
     */
    public function issueToken(
        User $user,
        string $name,
        array $abilities = ['*'],
        string $clientType = 'api',
        ?string $deviceName = null,
        ?int $vendorId = null,
        ?int $ttlMinutes = null,
        ?string $ip = null
    ): array {
        $rawSecret = bin2hex(random_bytes(32));
        $hash = hash('sha256', $rawSecret);

        $configuredTtl = $ttlMinutes
            ?? config("nusapark_auth.token_ttl_minutes.{$clientType}")
            ?? config('nusapark_auth.token_ttl_minutes.default', 60 * 24 * 30);

        $token = $user->personalAccessTokens()->create([
            'vendor_id' => $vendorId,
            'name' => $name,
            'token' => $hash,
            'abilities' => $abilities,
            'client_type' => $clientType,
            'device_name' => $deviceName,
            'ip_address' => $ip,
            'expires_at' => $configuredTtl > 0 ? now()->addMinutes($configuredTtl) : null,
        ]);

        return [
            'access_token' => $token,
            'plain_text_token' => $token->id . '|' . $rawSecret,
        ];
    }

    /**
     * Find and verify a non-revoked, non-expired PersonalAccessToken.
     */
    public function findValidToken(string $plainTextToken): ?PersonalAccessToken
    {
        if (! str_contains($plainTextToken, '|')) {
            $hash = hash('sha256', $plainTextToken);
            $record = PersonalAccessToken::where('token', $hash)->first();

            return ($record && $record->isValid()) ? $record : null;
        }

        [$id, $secret] = explode('|', $plainTextToken, 2);
        if (! is_numeric($id) || $secret === '') {
            return null;
        }

        $record = PersonalAccessToken::find((int) $id);
        if (! $record || ! $record->isValid()) {
            return null;
        }

        if (! hash_equals($record->token, hash('sha256', $secret))) {
            return null;
        }

        return $record;
    }

    /**
     * Rotate an existing token inside a DB transaction.
     *
     * @return array{access_token: PersonalAccessToken, plain_text_token: string}
     */
    public function rotateToken(PersonalAccessToken $currentToken, ?string $ip = null): array
    {
        return DB::transaction(function () use ($currentToken, $ip): array {
            /** @var User $user */
            $user = $currentToken->tokenable;
            $abilities = $currentToken->abilities ?? ['*'];
            $name = $currentToken->name;
            $clientType = $currentToken->client_type;
            $deviceName = $currentToken->device_name;
            $vendorId = $currentToken->vendor_id;

            $currentToken->revoke();

            return $this->issueToken(
                user: $user,
                name: $name,
                abilities: $abilities,
                clientType: $clientType,
                deviceName: $deviceName,
                vendorId: $vendorId,
                ip: $ip
            );
        });
    }

    public function revokeToken(PersonalAccessToken $token): void
    {
        $token->revoke();
    }

    public function revokeAllForUser(User $user): int
    {
        return $user->personalAccessTokens()
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }
}
