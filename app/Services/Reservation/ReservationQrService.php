<?php

namespace App\Services\Reservation;

use App\Enums\ReservationStatus;
use App\Models\Reservation;

final class ReservationQrService
{
    public const PAYLOAD_PREFIX = 'nusapark://reservation/';

    public function generateSignedToken(): string
    {
        $nonce = bin2hex(random_bytes(16));
        $secret = (string) config('reservation.qr_hmac_secret', 'nusapark-reservation-secret-key');
        $sig = substr(hash_hmac('sha256', 'reservation:' . $nonce, $secret), 0, 24);

        return $nonce . '.' . $sig;
    }

    public function buildPayload(string $token): string
    {
        return self::PAYLOAD_PREFIX . $token;
    }

    public function isReservationQr(string $rawInput): bool
    {
        return str_starts_with(trim($rawInput), self::PAYLOAD_PREFIX);
    }

    public function extractToken(string $rawInput): string
    {
        $trimmed = trim($rawInput);
        if (str_starts_with($trimmed, self::PAYLOAD_PREFIX)) {
            return substr($trimmed, strlen(self::PAYLOAD_PREFIX));
        }

        return $trimmed;
    }

    public function verifyTokenSignature(string $token): bool
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return false;
        }

        [$nonce, $sig] = $parts;
        if (! ctype_xdigit($nonce) || strlen($nonce) < 16 || ! ctype_xdigit($sig)) {
            return false;
        }

        $secret = (string) config('reservation.qr_hmac_secret', 'nusapark-reservation-secret-key');
        $expected = substr(hash_hmac('sha256', 'reservation:' . $nonce, $secret), 0, 24);

        return hash_equals($expected, $sig);
    }

    /**
     * Validate a reservation QR token/payload strictly on backend.
     *
     * @return array{valid: bool, reason_code: string, message: string, reservation: ?Reservation}
     */
    public function validateToken(string $rawInput, ?int $expectedLocationId = null): array
    {
        $trimmed = trim($rawInput);
        if (str_starts_with($trimmed, 'nusapark://ticket/')) {
            return [
                'valid' => false,
                'reason_code' => 'WRONG_QR_TYPE',
                'message' => 'Active parking ticket QR cannot be used as a reservation check-in QR.',
                'reservation' => null,
            ];
        }

        $token = $this->extractToken($trimmed);
        if ($token === '' || ! $this->verifyTokenSignature($token)) {
            return [
                'valid' => false,
                'reason_code' => 'INVALID_RESERVATION_QR',
                'message' => 'Reservation QR token is malformed or failed signature verification.',
                'reservation' => null,
            ];
        }

        $reservation = Reservation::withoutVendorScope()
            ->with(['location', 'parkingArea', 'parkingSlot', 'vehicle', 'user'])
            ->where('qr_token', $token)
            ->first();

        if (! $reservation) {
            return [
                'valid' => false,
                'reason_code' => 'RESERVATION_NOT_FOUND',
                'message' => 'Reservation could not be found for the scanned QR token.',
                'reservation' => null,
            ];
        }

        if ($expectedLocationId !== null && (int) $reservation->location_id !== $expectedLocationId) {
            return [
                'valid' => false,
                'reason_code' => 'WRONG_LOCATION',
                'message' => 'This reservation QR belongs to a different parking location.',
                'reservation' => $reservation,
            ];
        }

        if ($reservation->qr_cancelled_at !== null || $reservation->status === ReservationStatus::Cancelled) {
            return [
                'valid' => false,
                'reason_code' => 'RESERVATION_CANCELLED',
                'message' => 'This reservation QR has been cancelled.',
                'reservation' => $reservation,
            ];
        }

        if ($reservation->qr_used_at !== null || in_array($reservation->status, [ReservationStatus::CheckedIn, ReservationStatus::Completed], true)) {
            return [
                'valid' => false,
                'reason_code' => 'RESERVATION_QR_ALREADY_USED',
                'message' => 'This reservation QR has already been redeemed and cannot be reused.',
                'reservation' => $reservation,
            ];
        }

        if ($reservation->status === ReservationStatus::Expired || ($reservation->qr_expires_at && $reservation->qr_expires_at->isPast())) {
            return [
                'valid' => false,
                'reason_code' => 'RESERVATION_QR_EXPIRED',
                'message' => 'This reservation QR has expired.',
                'reservation' => $reservation,
            ];
        }

        if ($reservation->status === ReservationStatus::NoShow) {
            return [
                'valid' => false,
                'reason_code' => 'RESERVATION_NO_SHOW',
                'message' => 'This reservation was marked as no-show.',
                'reservation' => $reservation,
            ];
        }

        if ($reservation->status !== ReservationStatus::Confirmed || ! $reservation->isPaid()) {
            return [
                'valid' => false,
                'reason_code' => 'RESERVATION_NOT_CONFIRMED',
                'message' => 'Reservation payment is not yet confirmed.',
                'reservation' => $reservation,
            ];
        }

        return [
            'valid' => true,
            'reason_code' => 'VALID',
            'message' => 'Reservation QR verified.',
            'reservation' => $reservation,
        ];
    }
}
