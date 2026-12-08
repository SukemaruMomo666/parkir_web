<?php

namespace App\Http\Controllers;

use App\Enums\ParkingSessionStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\TransactionStatus;
use App\Exceptions\DomainConflictException;
use App\Models\ParkingSession;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Reservation;
use App\Models\Transaction;
use App\Services\Parking\ParkingPricingEngine;
use App\Services\Parking\TransactionWebPresenter;
use App\Services\Payment\Adapters\SandboxPaymentGatewayAdapter;
use App\Services\Payment\ParkingPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(
        protected ParkingPaymentService $paymentService,
        protected ParkingPricingEngine $pricingEngine,
    ) {}

    /**
     * Display the payment page (Page 15) backed by real DB parking sessions & payments.
     */
    public function index(Request $request): View
    {
        $user = Auth::user();
        $type = $request->query('type', 'session');
        $reference = $request->query('ref');
        $statusOverride = $request->query('status');
        $selectedMethod = $request->query('method', 'qris');

        if ($type === 'reservation') {
            $resQuery = Reservation::ownedByDriver($user)
                ->with(['location', 'parkingArea', 'parkingSlot', 'vehicle', 'transactions.paymentMethod', 'transactions.payments']);

            if ($reference) {
                $resQuery->where('reservation_code', $reference);
            } else {
                $resQuery->latest('id');
            }

            $reservation = $resQuery->first();

            if (! $reservation) {
                return view('payment', [
                    'payable' => null,
                    'error' => 'No matching reservation found for your account.',
                    'paymentState' => 'not_found',
                    'methods' => [],
                    'selectedMethod' => $selectedMethod,
                    'transaction' => null,
                ]);
            }

            $tz = $reservation->location?->timezone ?? 'Asia/Jakarta';
            $startLocal = ($reservation->scheduled_start_at ?? now())->copy()->setTimezone($tz);
            $endLocal = ($reservation->scheduled_end_at ?? now())->copy()->setTimezone($tz);
            $durationMins = (int) floor($startLocal->diffInSeconds($endLocal) / 60);
            $totalAmount = (int) $reservation->total_amount;

            $payable = [
                'exists' => true,
                'type' => 'reservation',
                'reservation_id' => $reservation->id,
                'reference' => $reservation->reservation_code,
                'back_url' => '/reservations',
                'back_label' => 'Back to Reservations',
                'facility' => [
                    'id' => (string) $reservation->location_id,
                    'name' => $reservation->location?->name ?? 'Parking Location',
                    'address' => trim(($reservation->location?->address ?? '') . ', ' . ($reservation->location?->city ?? ''), ', '),
                    'zone' => trim(($reservation->parkingArea?->name ?? 'Reserved Area') . ($reservation->parkingSlot ? ' · Bay ' . $reservation->parkingSlot->slot_code : '')),
                ],
                'vehicle' => [
                    'plate' => $reservation->plate_number,
                    'name' => $reservation->vehicle ? trim(($reservation->vehicle->brand ?? '') . ' ' . ($reservation->vehicle->model ?? '')) : 'Registered Vehicle',
                ],
                'entry_time' => $startLocal->format('d M Y, H:i') . ' WIB',
                'duration' => TransactionWebPresenter::formatDuration($durationMins),
                'schedule' => $startLocal->format('d M Y, H:i') . ' - ' . $endLocal->format('H:i'),
                'rates' => [
                    'base' => (int) $reservation->parking_fee,
                    'hourly' => 0,
                    'parking_fee' => (int) $reservation->parking_fee,
                    'reservation_fee' => (int) $reservation->reservation_fee,
                    'service' => 0,
                    'discount' => 0,
                    'total' => $totalAmount,
                ],
                'formatted_total' => TransactionWebPresenter::formatIdr($totalAmount),
            ];

            $methods = $this->getAvailablePaymentMethods($reservation->vendor_id);
            $latestTx = $reservation->transactions->sortByDesc('id')->first();
            $latestPayment = $latestTx?->payments?->sortByDesc('id')->first();

            $paymentState = $statusOverride ?: 'initial';
            if ($paymentState === 'success') {
                $paymentState = 'successful';
            }

            if ($reservation->isPaid() && $paymentState !== 'successful') {
                $paymentState = 'already_paid';
            } elseif (! $statusOverride && $latestPayment && $latestPayment->status->isPending()) {
                $paymentState = 'awaiting_payment';
            }

            $transaction = null;
            if ($latestTx && in_array($paymentState, ['awaiting_payment', 'successful', 'already_paid'], true)) {
                $transaction = [
                    'transaction_id' => $latestTx->transaction_reference,
                    'payment_reference' => $latestPayment?->payment_reference,
                    'receipt_ref' => $latestTx->transaction_reference,
                    'type' => 'reservation',
                    'reference' => $reservation->reservation_code,
                    'method' => $latestTx->paymentMethod?->code ?? $selectedMethod,
                    'amount' => (int) $latestTx->gross_amount,
                    'formatted_amount' => TransactionWebPresenter::formatIdr($latestTx->gross_amount),
                    'status' => $latestTx->status === TransactionStatus::Paid ? 'successful' : $latestTx->status->value,
                    'paid_timestamp_formatted' => ($latestTx->paid_at ?? now())->copy()->setTimezone($tz)->format('d M Y, H:i') . ' WIB',
                    'merchant_name' => 'NusaPark — ' . $payable['facility']['name'],
                ];
            }

            return view('payment', [
                'payable' => $payable,
                'methods' => $methods,
                'selectedMethod' => $selectedMethod,
                'paymentState' => $paymentState,
                'transaction' => $transaction,
                'error' => null,
            ]);
        }

        $sessionQuery = ParkingSession::ownedByDriver($user)
            ->with(['location', 'parkingArea', 'parkingSlot', 'vehicle', 'transactions.payments']);

        if ($reference) {
            $sessionQuery->where('session_code', $reference);
        } else {
            $sessionQuery->whereIn('status', ParkingSessionStatus::activeValues())->latest('entered_at');
        }

        $session = $sessionQuery->first();

        if (! $session) {
            return view('payment', [
                'payable' => null,
                'error' => 'No active or matching parking session found for your account.',
                'paymentState' => 'not_found',
                'methods' => [],
                'selectedMethod' => $selectedMethod,
                'transaction' => null,
            ]);
        }

        $calc = $this->pricingEngine->calculateFinal($session, now());
        $totalAmount = $session->isPaid() && $session->total_fee > 0
            ? (int) $session->total_fee
            : (int) $calc['total_fee'];

        $snapshot = is_array($session->rate_snapshot_json) ? $session->rate_snapshot_json : [];
        $baseFee = (int) ($snapshot['base_fee'] ?? $totalAmount);
        $progressiveFee = max(0, $totalAmount - $baseFee);

        $tz = $session->location?->timezone ?? 'Asia/Jakarta';
        $enteredLocal = ($session->entered_at ?? now())->copy()->setTimezone($tz);

        $payable = [
            'exists' => true,
            'type' => 'session',
            'session_id' => $session->id,
            'reference' => $session->session_code,
            'back_url' => '/active-parking',
            'back_label' => 'Back to Active Parking',
            'facility' => [
                'id' => (string) $session->location_id,
                'name' => $session->location?->name ?? 'Parking Location',
                'address' => trim(($session->location?->address ?? '') . ', ' . ($session->location?->city ?? ''), ', '),
                'zone' => trim(($session->parkingArea?->name ?? 'Main Area') . ($session->parkingSlot ? ' · Bay ' . $session->parkingSlot->slot_code : '')),
            ],
            'vehicle' => [
                'plate' => $session->plate_number,
                'name' => $session->vehicle ? trim(($session->vehicle->brand ?? '') . ' ' . ($session->vehicle->model ?? '')) : 'Guest Vehicle',
            ],
            'entry_time' => $enteredLocal->format('d M Y, H:i') . ' WIB',
            'duration' => TransactionWebPresenter::formatDuration((int) $calc['duration_minutes']),
            'schedule' => $enteredLocal->format('d M Y, H:i'),
            'rates' => [
                'base' => min($baseFee, $totalAmount),
                'hourly' => $progressiveFee,
                'parking_fee' => $totalAmount,
                'reservation_fee' => 0,
                'service' => 0,
                'discount' => (int) ($session->discount_amount ?? 0),
                'total' => $totalAmount,
            ],
            'formatted_total' => TransactionWebPresenter::formatIdr($totalAmount),
        ];

        $methods = $this->getAvailablePaymentMethods($session->vendor_id);

        $latestTx = $session->transactions->sortByDesc('id')->first();
        $latestPayment = $latestTx?->payments?->sortByDesc('id')->first();

        $paymentState = $statusOverride ?: 'initial';
        if ($paymentState === 'success') {
            $paymentState = 'successful';
        }

        if ($session->isPaid() && $paymentState !== 'successful') {
            $paymentState = 'already_paid';
        } elseif (! $statusOverride && $latestPayment && $latestPayment->status->isPending()) {
            $paymentState = 'awaiting_payment';
        }

        $transaction = null;
        if ($latestTx && in_array($paymentState, ['awaiting_payment', 'successful', 'already_paid'], true)) {
            $transaction = [
                'transaction_id' => $latestTx->transaction_reference,
                'payment_reference' => $latestPayment?->payment_reference,
                'receipt_ref' => $latestTx->transaction_reference,
                'type' => 'session',
                'reference' => $session->session_code,
                'method' => $latestTx->paymentMethod?->code ?? $selectedMethod,
                'amount' => (int) $latestTx->gross_amount,
                'formatted_amount' => TransactionWebPresenter::formatIdr($latestTx->gross_amount),
                'status' => $latestTx->status === TransactionStatus::Paid ? 'successful' : $latestTx->status->value,
                'paid_timestamp_formatted' => ($latestTx->paid_at ?? now())->copy()->setTimezone($tz)->format('d M Y, H:i') . ' WIB',
                'merchant_name' => 'NusaPark — ' . $payable['facility']['name'],
            ];
        }

        return view('payment', [
            'payable' => $payable,
            'methods' => $methods,
            'selectedMethod' => $selectedMethod,
            'paymentState' => $paymentState,
            'transaction' => $transaction,
            'error' => null,
        ]);
    }

    /**
     * Initiate payment attempt in DB using ParkingPaymentService.
     */
    public function process(Request $request): JsonResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'type' => 'required|string|in:session,reservation',
            'reference' => 'required|string',
            'method' => 'required|string',
        ]);

        if ($validated['type'] === 'reservation') {
            $reservation = Reservation::ownedByDriver($user)
                ->where('reservation_code', $validated['reference'])
                ->first();

            if (! $reservation) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payable reservation not found or unauthorized.',
                ], 404);
            }

            try {
                $result = $this->paymentService->initiateReservationPayment($user, $reservation, [
                    'payment_method_code' => $validated['method'],
                    'gateway_provider' => 'sandbox',
                ]);
            } catch (DomainConflictException $e) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 409);
            }

            return response()->json([
                'success' => true,
                'status' => 'awaiting_payment',
                'payment_reference' => $result['payment']->payment_reference,
                'transaction' => [
                    'transaction_id' => $result['transaction']->transaction_reference,
                    'payment_reference' => $result['payment']->payment_reference,
                    'amount' => $result['payment']->amount,
                    'formatted_amount' => TransactionWebPresenter::formatIdr($result['payment']->amount),
                    'qr_payload' => $result['payment']->qr_payload,
                ],
            ]);
        }

        $session = ParkingSession::ownedByDriver($user)
            ->where('session_code', $validated['reference'])
            ->first();

        if (! $session) {
            return response()->json([
                'success' => false,
                'message' => 'Payable parking session not found or unauthorized.',
            ], 404);
        }

        try {
            $result = $this->paymentService->initiatePayment($user, $session, [
                'payment_method_code' => $validated['method'],
                'gateway_provider' => 'sandbox',
            ]);
        } catch (DomainConflictException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 409);
        }

        return response()->json([
            'success' => true,
            'status' => 'awaiting_payment',
            'payment_reference' => $result['payment']->payment_reference,
            'transaction' => [
                'transaction_id' => $result['transaction']->transaction_reference,
                'payment_reference' => $result['payment']->payment_reference,
                'amount' => $result['payment']->amount,
                'formatted_amount' => TransactionWebPresenter::formatIdr($result['payment']->amount),
                'qr_payload' => $result['payment']->qr_payload,
            ],
        ]);
    }

    /**
     * Check authoritative DB payment status (strictly owned by authenticated driver).
     */
    public function status(string $transactionId): JsonResponse
    {
        $user = Auth::user();

        $transaction = Transaction::ownedByDriver($user)
            ->with('payments')
            ->where('transaction_reference', $transactionId)
            ->first();

        if (! $transaction) {
            return response()->json([
                'success' => false,
                'status' => 'not_found',
                'message' => 'Transaction not found.',
            ], 404);
        }

        $latestPayment = $transaction->payments->sortByDesc('id')->first();
        $uiStatus = match (true) {
            $transaction->status === TransactionStatus::Paid => 'successful',
            $latestPayment?->status === PaymentStatus::Expired || $transaction->status === TransactionStatus::Expired => 'expired',
            $latestPayment?->status === PaymentStatus::Failed || $transaction->status === TransactionStatus::Failed => 'failed',
            default => 'awaiting_payment',
        };

        return response()->json([
            'success' => true,
            'status' => $uiStatus,
            'transaction_reference' => $transaction->transaction_reference,
            'verified_by_webhook' => (bool) ($latestPayment?->verified_by_webhook ?? false),
        ]);
    }

    /**
     * Sandbox adapter trigger: generates a real HMAC-signed webhook and dispatches
     * through ParkingPaymentService::handleWebhook() so server-side webhook security applies.
     */
    public function simulate(Request $request): JsonResponse
    {
        if (! config('payments.gateways.sandbox.is_sandbox', false)) {
            return response()->json(['success' => false, 'message' => 'Sandbox simulation is disabled in production.'], 403);
        }

        $user = Auth::user();
        $transactionRef = (string) $request->input('transaction_id');
        $action = (string) $request->input('action', 'pay');

        $transaction = Transaction::ownedByDriver($user)
            ->with('payments')
            ->where('transaction_reference', $transactionRef)
            ->first();

        if (! $transaction) {
            return response()->json(['success' => false, 'message' => 'Transaction not found.'], 404);
        }

        $payment = $transaction->payments->sortByDesc('id')->first();
        if (! $payment) {
            return response()->json(['success' => false, 'message' => 'Payment attempt record not found.'], 404);
        }

        $payload = [
            'event_id' => 'sbx-evt-' . Str::uuid()->toString(),
            'payment_reference' => $payment->payment_reference,
            'external_payment_id' => $payment->external_payment_id,
            'vendor_id' => $payment->vendor_id,
            'amount' => $payment->amount,
            'status' => $action === 'fail' ? 'failed' : 'paid',
            'failure_reason' => $action === 'fail' ? 'Declined in sandbox simulation.' : null,
        ];

        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);
        $adapter = new SandboxPaymentGatewayAdapter('sandbox');
        $signature = $adapter->signPayload($rawBody);

        $result = $this->paymentService->handleWebhook('sandbox', $rawBody, $payload, $signature, [
            'x-nusapark-signature' => [$signature],
        ]);

        return response()->json([
            'success' => $result['http_status'] === 200,
            'status' => $action === 'fail' ? 'failed' : 'successful',
            'message' => $result['message'],
        ], $result['http_status']);
    }

    private function getAvailablePaymentMethods(?int $vendorId): array
    {
        $dbMethods = PaymentMethod::withoutVendorScope()
            ->where(function ($q) use ($vendorId) {
                $q->whereNull('vendor_id');
                if ($vendorId !== null) {
                    $q->orWhere('vendor_id', $vendorId);
                }
            })
            ->orderBy('id')
            ->get()
            ->unique('code');

        if ($dbMethods->isEmpty()) {
            return [
                [
                    'id' => 'qris',
                    'name' => 'QRIS Instant Pay',
                    'badge' => 'Sandbox Ready',
                    'badge_type' => 'success',
                    'description' => 'Instant QR code verified via NusaPark sandbox webhook.',
                    'available' => true,
                ],
            ];
        }

        return $dbMethods->map(function (PaymentMethod $m) {
            $isSupported = (bool) $m->is_active && in_array($m->code, ['qris', 'nfc_card', 'auto_pay', 'cash'], true);

            return [
                'id' => $m->code,
                'name' => $m->name,
                'badge' => $isSupported ? 'Instant' : 'Unavailable',
                'badge_type' => $isSupported ? 'success' : 'warning',
                'description' => $m->processing_type === 'on_site'
                    ? 'Tap prepaid card at the exit barrier reader.'
                    : "Cashless payment via {$m->name} ({$m->provider}).",
                'available' => $isSupported,
                'unavailable_reason' => $isSupported ? null : 'This gateway channel is currently disabled at this location.',
            ];
        })->values()->all();
    }
}
