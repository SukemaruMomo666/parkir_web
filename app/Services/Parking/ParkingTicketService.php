<?php

namespace App\Services\Parking;

use App\Models\ParkingSession;
use App\Models\ParkingTicket;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class ParkingTicketService
{
    /**
     * Issue a single active 1-to-1 parking ticket with an opaque HMAC-signed QR token (zero PII).
     */
    public function issueForSession(ParkingSession $session): ParkingTicket
    {
        $existing = ParkingTicket::withoutVendorScope()
            ->where('parking_session_id', $session->id)
            ->first();

        if ($existing) {
            return $existing;
        }

        $ticketCode = $this->generateUniqueTicketCode();
        $qrToken = $this->generateSignedQrToken();
        $now = now();

        return ParkingTicket::withoutVendorScope()->create([
            'vendor_id' => $session->vendor_id,
            'location_id' => $session->location_id,
            'parking_session_id' => $session->id,
            'ticket_code' => $ticketCode,
            'qr_token' => $qrToken,
            'qr_payload' => 'nusapark://ticket/' . $qrToken,
            'barcode_value' => $ticketCode,
            'status' => 'active',
            'issued_at' => $now,
        ]);
    }

    /**
     * Validate a QR token or URI payload against HMAC integrity, DB state, lifecycle, and caller authorization.
     *
     * @return array{valid: bool, reason_code: string, message: string, ticket: ?ParkingTicket, session: ?ParkingSession}
     */
    public function validateToken(string $rawInput, ?User $actor = null): array
    {
        $token = $this->extractToken($rawInput);

        if ($token === '' || ! $this->verifyTokenSignature($token)) {
            return [
                'valid' => false,
                'reason_code' => 'INVALID_TOKEN_SIGNATURE',
                'message' => 'Ticket QR token is malformed or failed signature verification.',
                'ticket' => null,
                'session' => null,
            ];
        }

        $ticket = ParkingTicket::withoutVendorScope()
            ->with([
                'parkingSession.location',
                'parkingSession.parkingArea',
                'parkingSession.parkingSlot',
                'parkingSession.entryGate',
                'parkingSession.exitGate',
                'parkingSession.vehicle',
                'parkingSession.transactions',
            ])
            ->where('qr_token', $token)
            ->first();

        if (! $ticket || ! $ticket->parkingSession) {
            return [
                'valid' => false,
                'reason_code' => 'TICKET_NOT_FOUND',
                'message' => 'Parking ticket could not be found in the database.',
                'ticket' => null,
                'session' => null,
            ];
        }

        $session = $ticket->parkingSession;

        if ($actor !== null) {
            Gate::forUser($actor)->authorize('view', $session);
        }

        if ($ticket->isCancelled()) {
            return [
                'valid' => false,
                'reason_code' => 'TICKET_CANCELLED',
                'message' => 'This parking ticket has been cancelled.',
                'ticket' => $ticket,
                'session' => $session,
            ];
        }

        if ($ticket->isUsed()) {
            return [
                'valid' => false,
                'reason_code' => 'TICKET_ALREADY_USED',
                'message' => 'This parking ticket has already been used for exit and cannot be reused.',
                'ticket' => $ticket,
                'session' => $session,
            ];
        }

        if ($ticket->expires_at && $ticket->expires_at->isPast()) {
            return [
                'valid' => false,
                'reason_code' => 'TICKET_EXPIRED',
                'message' => 'This parking ticket has expired.',
                'ticket' => $ticket,
                'session' => $session,
            ];
        }

        if (! $ticket->isActive()) {
            return [
                'valid' => false,
                'reason_code' => 'TICKET_INACTIVE',
                'message' => 'This parking ticket is not active.',
                'ticket' => $ticket,
                'session' => $session,
            ];
        }

        if ($session->status->isTerminal()) {
            return [
                'valid' => false,
                'reason_code' => 'SESSION_CLOSED',
                'message' => 'The associated parking session is already closed.',
                'ticket' => $ticket,
                'session' => $session,
            ];
        }

        return [
            'valid' => true,
            'reason_code' => 'VALID',
            'message' => 'Parking ticket is valid and active.',
            'ticket' => $ticket,
            'session' => $session,
        ];
    }

    public function markUsed(ParkingTicket $ticket): ParkingTicket
    {
        $now = now();
        $ticket->update([
            'status' => 'used',
            'scanned_at' => $ticket->scanned_at ?? $now,
            'used_at' => $now,
        ]);

        return $ticket->fresh();
    }

    public function cancel(ParkingTicket $ticket): ParkingTicket
    {
        $ticket->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
        ]);

        return $ticket->fresh();
    }

    public function extractToken(string $rawInput): string
    {
        $trimmed = trim($rawInput);
        if (str_starts_with($trimmed, 'nusapark://ticket/')) {
            return substr($trimmed, strlen('nusapark://ticket/'));
        }

        return $trimmed;
    }

    public function generateSignedQrToken(): string
    {
        $nonce = bin2hex(random_bytes(16));
        $secret = (string) config('payments.ticket_hmac_secret', 'nusapark-ticket-secret-key');
        $sig = substr(hash_hmac('sha256', $nonce, $secret), 0, 24);

        return $nonce . '.' . $sig;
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

        $secret = (string) config('payments.ticket_hmac_secret', 'nusapark-ticket-secret-key');
        $expected = substr(hash_hmac('sha256', $nonce, $secret), 0, 24);

        return hash_equals($expected, $sig);
    }

    private function generateUniqueTicketCode(): string
    {
        do {
            $code = 'TKT-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
        } while (ParkingTicket::withoutVendorScope()->where('ticket_code', $code)->exists());

        return $code;
    }
}
