<?php

namespace App\Services\Parking;

use App\Enums\ParkingSessionStatus;
use App\Enums\PaymentStatus;
use App\Enums\TransactionStatus;
use App\Models\Location;
use App\Models\ParkingSession;
use App\Models\Payment;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Collection;

final class TransactionWebPresenter
{
    public static function formatIdr(int|float $amount): string
    {
        return 'Rp ' . number_format((int) round($amount), 0, ',', '.');
    }

    public static function formatDuration(int $minutes): string
    {
        $minutes = max(0, $minutes);
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        if ($h > 0 && $m > 0) {
            return "{$h}h {$m}m";
        }
        if ($h > 0) {
            return "{$h}h";
        }

        return "{$m}m";
    }

    public static function vendorSession(ParkingSession $session, ?ParkingPricingEngine $pricingEngine = null): array
    {
        $statusVal = $session->status?->value ?? (string) $session->status;
        $isFlagged = in_array($statusVal, ['flagged', 'exception'], true) || ! empty($session->flag_reason);
        $isTerminal = in_array($statusVal, ['completed', 'cancelled'], true);

        $uiStatus = match (true) {
            $isFlagged => 'attention_required',
            ! $isTerminal => 'active',
            default => 'completed',
        };

        $uiStatusLabel = match ($statusVal) {
            'pending_entry' => 'Pending Entry',
            'active' => 'Active (Parked)',
            'payment_pending', 'awaiting_payment' => 'Payment Pending',
            'exit_authorized', 'paid_ready_exit' => 'Exit Authorized',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
            'exception', 'flagged' => 'Attention Required',
            default => ucfirst(str_replace('_', ' ', $statusVal)),
        };

        $enteredAt = $session->entered_at ?? $session->created_at ?? now();
        $tz = $session->location?->timezone ?? 'Asia/Jakarta';
        $enteredLocal = $enteredAt->copy()->setTimezone($tz);
        $exitedLocal = $session->exited_at?->copy()->setTimezone($tz);

        $durationMinutes = $session->duration_minutes;
        $fee = (int) $session->total_fee;

        if (! $isTerminal && $pricingEngine) {
            $est = $pricingEngine->estimate($session);
            $durationMinutes = $est['duration_minutes'];
            if (! $session->isPaid()) {
                $fee = (int) $est['estimated_fee'];
            }
        } elseif ($durationMinutes === null) {
            $durationMinutes = (int) floor($enteredAt->diffInSeconds($session->exited_at ?? now()) / 60);
        }

        $payStatusRaw = strtolower((string) $session->payment_status);
        $uiPayStatus = match ($payStatusRaw) {
            'paid', 'settled', 'waived' => 'paid',
            'auto_debited' => 'auto_debited',
            'disputed' => 'disputed',
            default => 'pending',
        };

        $latestTx = $session->relationLoaded('transactions') ? $session->transactions->sortByDesc('id')->first() : null;
        $latestPayment = $latestTx && $latestTx->relationLoaded('payments')
            ? $latestTx->payments->sortByDesc('id')->first()
            : ($session->relationLoaded('payments') ? $session->payments->sortByDesc('id')->first() : null);

        $vehicleTypeLabel = match (strtolower((string) $session->vehicle_type)) {
            'ev' => 'EV',
            'motorcycle' => 'Motorcycle',
            'vip' => 'VIP / Luxury',
            default => 'Car',
        };

        $vehicleModel = $session->relationLoaded('vehicle') && $session->vehicle
            ? trim(($session->vehicle->brand ?? '') . ' ' . ($session->vehicle->model ?? ''))
            : 'Guest Vehicle';

        $snapshot = is_array($session->rate_snapshot_json) ? $session->rate_snapshot_json : [];

        $timeline = [
            [
                'event' => 'Vehicle Entry Recorded',
                'time' => $enteredLocal->format('d M Y, H:i') . ' WIB',
                'details' => sprintf(
                    'Entry via %s (%s). Plate: %s.',
                    $session->entryGate?->name ?? 'Gate',
                    strtoupper((string) $session->entry_method),
                    $session->plate_number
                ),
                'status' => 'ok',
            ],
        ];

        if ($session->plate_corrected_at) {
            $timeline[] = [
                'event' => 'ANPR Plate Corrected',
                'time' => $session->plate_corrected_at->copy()->setTimezone($tz)->format('d M Y, H:i') . ' WIB',
                'details' => "Raw ANPR '{$session->anpr_raw_plate}' manually updated to '{$session->plate_number}'.",
                'status' => 'warning',
            ];
        }

        if ($session->paid_at) {
            $timeline[] = [
                'event' => 'Payment Verified',
                'time' => $session->paid_at->copy()->setTimezone($tz)->format('d M Y, H:i') . ' WIB',
                'details' => 'Settled ' . self::formatIdr($fee) . ' via ' . ($latestPayment?->gateway_provider ?? 'Gateway'),
                'status' => 'ok',
            ];
        }

        if ($exitedLocal) {
            $timeline[] = [
                'event' => 'Vehicle Exit Completed',
                'time' => $exitedLocal->format('d M Y, H:i') . ' WIB',
                'details' => 'Exited via ' . ($session->exitGate?->name ?? 'Exit Gate') . '. Ticket marked used.',
                'status' => 'ok',
            ];
        }

        if ($isFlagged) {
            $timeline[] = [
                'event' => 'Operational Flag / Exception',
                'time' => ($session->updated_at ?? now())->copy()->setTimezone($tz)->format('d M Y, H:i') . ' WIB',
                'details' => $session->flag_reason ?: 'Flagged for operator verification.',
                'status' => 'warning',
            ];
        }

        return [
            'id' => (string) $session->id,
            'db_id' => $session->id,
            'session_code' => $session->session_code,
            'ticket_code' => $session->relationLoaded('ticket') ? $session->ticket?->ticket_code : null,
            'facility_id' => (string) $session->location_id,
            'facility_name' => $session->location?->name ?? 'Location #' . $session->location_id,
            'area_id' => $session->parking_area_id ? (string) $session->parking_area_id : null,
            'area_name' => $session->parkingArea?->name ?? 'General Parking Area',
            'slot_code' => $session->parkingSlot?->slot_code ?? 'Unassigned Bay',
            'entry_gate_name' => $session->entryGate?->name ?? 'Entry Gate',
            'entry_gate_code' => $session->entryGate?->code ?? '--',
            'exit_gate_code' => $session->exitGate?->code,
            'entry_camera_code' => $session->entry_method === 'anpr' ? 'ANPR-CAM-01' : '--',
            'exit_camera_code' => $session->exit_image_path ? 'ANPR-OUT-01' : null,
            'entry_anpr_confidence' => $session->anpr_confidence,
            'exit_anpr_confidence' => null,
            'vehicle_plate' => $session->plate_number,
            'vehicle_type' => $vehicleTypeLabel,
            'vehicle_model' => $vehicleModel !== '' ? $vehicleModel : 'Registered Vehicle',
            'vehicle_color' => $session->relationLoaded('vehicle') ? ($session->vehicle?->color ?? '-') : 'Guest',
            'driver_name' => $session->relationLoaded('user') ? ($session->user?->name ?? 'Walk-in Guest') : 'Walk-in Guest',
            'driver_phone' => $session->relationLoaded('user') ? ($session->user?->phone ?? '--') : '--',
            'entry_time' => $enteredLocal->format('d M Y, H:i'),
            'entry_timestamp' => $enteredAt->timestamp,
            'exit_time' => $exitedLocal?->format('d M Y, H:i'),
            'duration_minutes' => (int) $durationMinutes,
            'duration_formatted' => self::formatDuration((int) $durationMinutes),
            'duration_type' => $isTerminal ? 'final' : 'elapsed',
            'rate_hourly' => (int) ($snapshot['hourly_fee'] ?? $snapshot['base_fee'] ?? 5000),
            'base_fee' => (int) $session->calculated_fee,
            'total_fee' => $fee,
            'formatted_fee' => self::formatIdr($fee),
            'session_status' => $uiStatus,
            'session_status_raw' => $statusVal,
            'session_status_label' => $uiStatusLabel,
            'payment_status' => $uiPayStatus,
            'payment_status_label' => ucfirst(str_replace('_', ' ', $payStatusRaw ?: 'unpaid')),
            'payment_method' => $latestTx?->paymentMethod?->name ?? ($latestPayment?->gateway_provider ? strtoupper($latestPayment->gateway_provider) : 'Pending'),
            'payment_reference' => $latestPayment?->payment_reference ?? $latestTx?->transaction_reference,
            'is_flagged' => $isFlagged,
            'flag_reason' => $session->flag_reason,
            'resolved_notes' => $session->resolved_notes,
            'timeline' => $timeline,
        ];
    }

    public static function vendorTransaction(Transaction $tx): array
    {
        $statusVal = $tx->status?->value ?? (string) $tx->status;
        $uiStatus = match ($statusVal) {
            'paid' => 'successful',
            'pending', 'processing' => 'pending',
            'failed' => 'failed',
            'refunded', 'partially_refunded' => 'refunded',
            'expired' => 'expired',
            'disputed' => 'disputed',
            default => $statusVal,
        };

        $latestPayment = $tx->relationLoaded('payments')
            ? $tx->payments->sortByDesc('id')->first()
            : null;

        $settlementStatus = match (true) {
            ! empty($tx->reconciliation_notes) && $statusVal === 'disputed' => 'on_hold',
            in_array($statusVal, ['refunded', 'partially_refunded'], true) => 'refunded',
            $tx->reconciled_at !== null && $statusVal === 'paid' => 'settled',
            $statusVal === 'paid' => 'pending_settlement',
            default => 'pending_settlement',
        };

        $settlementLabel = match ($settlementStatus) {
            'settled' => 'Settled',
            'on_hold' => 'On Hold',
            'refunded' => 'Refunded',
            default => 'Pending Settlement (T+1)',
        };

        $methodCode = $tx->paymentMethod?->code ?? 'qris';
        $methodLabel = $tx->paymentMethod?->name ?? 'QRIS Instant Pay';
        $gatewayProvider = $latestPayment?->gateway_provider ?? $tx->paymentMethod?->provider ?? 'sandbox';
        $session = $tx->relationLoaded('parkingSession') ? $tx->parkingSession : null;
        $reservation = $tx->relationLoaded('reservation') ? $tx->reservation : null;

        $plate = $session?->plate_number
            ?? $reservation?->plate_number
            ?? ($tx->metadata_json['plate_number'] ?? '-');

        $vehicleModel = $session?->vehicle
            ? trim(($session->vehicle->brand ?? '') . ' ' . ($session->vehicle->model ?? ''))
            : 'Registered / Guest';

        $payableRef = $session?->session_code
            ?? $reservation?->reservation_code
            ?? ($tx->metadata_json['session_code'] ?? $tx->transaction_reference);

        $refundedAmount = $tx->relationLoaded('payments')
            ? (int) $tx->payments->sum('refunded_amount')
            : 0;

        $createdAt = ($tx->created_at ?? now())->copy()->setTimezone('Asia/Jakarta');

        $timeline = [
            [
                'event' => 'Transaction Created',
                'time' => $createdAt->format('d M Y, H:i') . ' WIB',
                'details' => "Order {$tx->transaction_reference} initiated for {$payableRef}.",
                'status' => 'success',
            ],
        ];

        if ($latestPayment) {
            $timeline[] = [
                'event' => 'Gateway Attempt (' . strtoupper($gatewayProvider) . ')',
                'time' => ($latestPayment->created_at ?? $createdAt)->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB',
                'details' => "Payment {$latestPayment->payment_reference} · Status: " . strtoupper($latestPayment->status?->value ?? (string) $latestPayment->status),
                'status' => $latestPayment->status?->isPaid() ? 'success' : ($latestPayment->status === PaymentStatus::Failed ? 'critical' : 'warning'),
            ];
        }

        if ($tx->paid_at) {
            $timeline[] = [
                'event' => 'Webhook Settlement Confirmed',
                'time' => $tx->paid_at->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB',
                'details' => 'Verified payment settled ' . self::formatIdr($tx->gross_amount),
                'status' => 'success',
            ];
        }

        if ($tx->reconciled_at) {
            $timeline[] = [
                'event' => 'Operator Reconciled',
                'time' => $tx->reconciled_at->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB',
                'details' => $tx->reconciliation_notes ?: 'Marked reconciled.',
                'status' => 'success',
            ];
        }

        return [
            'id' => (string) $tx->id,
            'db_id' => $tx->id,
            'vendor_id' => (string) $tx->vendor_id,
            'vendor_name' => $tx->location?->vendor?->name ?? ($session?->vendor?->name ?? 'NusaPark Tenant'),
            'transaction_reference' => $tx->transaction_reference,
            'provider_reference' => $latestPayment?->external_payment_id ?? '-',
            'auth_approval_code' => $latestPayment?->verified_by_webhook ? ('WH-' . strtoupper(substr(md5((string) $latestPayment->payment_reference), 0, 6))) : '-',
            'created_at' => $createdAt->format('d M Y, H:i') . ' WIB',
            'created_timestamp' => $tx->created_at?->timestamp ?? time(),
            'facility_id' => (string) ($tx->location_id ?? 0),
            'facility_name' => $tx->location?->name ?? 'Parking Location',
            'location_city' => $tx->location?->city ?? 'Jakarta',
            'terminal_lane' => $session?->exitGate?->name ?? $session?->entryGate?->name ?? 'Digital Checkout',
            'payable_type' => $tx->transaction_type === 'reservation' ? 'reservation' : 'session',
            'payable_type_label' => $tx->transaction_type === 'reservation' ? 'Reservation' : 'Parking Session',
            'payable_reference' => $payableRef,
            'vehicle_plate' => $plate,
            'vehicle_model' => $vehicleModel,
            'customer_mask' => $tx->user?->email ?? 'Guest Motorist',
            'payment_method' => $methodCode,
            'payment_method_label' => $methodLabel,
            'payment_channel' => strtoupper($methodCode),
            'gateway_provider' => $gatewayProvider,
            'gateway_provider_label' => strtoupper($gatewayProvider),
            'gateway_acquirer' => $gatewayProvider === 'sandbox' ? 'NusaPark Sandbox' : 'ASPI National',
            'gateway_response_code' => $uiStatus === 'successful' ? '200' : ($uiStatus === 'failed' ? '402' : '102'),
            'gateway_response_message' => $latestPayment?->failure_reason ?? ($uiStatus === 'successful' ? 'Payment verified by webhook' : 'Awaiting gateway completion'),
            'amount' => (int) $tx->gross_amount,
            'formatted_amount' => self::formatIdr($tx->gross_amount),
            'base_fee' => (int) $tx->gross_amount,
            'service_fee' => 0,
            'platform_fee' => (int) $tx->platform_fee_amount,
            'net_operator_amount' => (int) $tx->vendor_net_amount,
            'refunded_amount' => $refundedAmount,
            'formatted_refunded_amount' => self::formatIdr($refundedAmount),
            'refund_reference' => $refundedAmount > 0 ? 'REF-' . $tx->transaction_reference : null,
            'transaction_status' => $uiStatus,
            'transaction_status_label' => ucfirst($uiStatus),
            'settlement_status' => $settlementStatus,
            'settlement_status_label' => $settlementLabel,
            'settlement_batch_ref' => $tx->reconciled_at ? ('BATCH-' . $tx->reconciled_at->format('Ymd')) : '-',
            'verified_at' => $latestPayment?->webhook_verified_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB',
            'reconciliation_flag' => $tx->status === TransactionStatus::Disputed || $tx->status === TransactionStatus::Failed,
            'reconciliation_notes' => $tx->reconciliation_notes,
            'timeline' => $timeline,
        ];
    }

    public static function buildRevenueAnalytics(
        Collection $transactions,
        Collection $facilities,
        string $facilityId,
        string $period,
        bool $compare,
    ): array {
        $now = now('Asia/Jakarta');

        [$rangeStart, $rangeEnd, $prevStart, $prevEnd, $periodLabel] = match ($period) {
            'yesterday' => [
                $now->copy()->subDay()->startOfDay(),
                $now->copy()->subDay()->endOfDay(),
                $now->copy()->subDays(2)->startOfDay(),
                $now->copy()->subDays(2)->endOfDay(),
                'Yesterday (' . $now->copy()->subDay()->format('d M Y') . ')',
            ],
            '7days' => [
                $now->copy()->subDays(6)->startOfDay(),
                $now->copy()->endOfDay(),
                $now->copy()->subDays(13)->startOfDay(),
                $now->copy()->subDays(7)->endOfDay(),
                'Last 7 Days',
            ],
            'month' => [
                $now->copy()->startOfMonth(),
                $now->copy()->endOfDay(),
                $now->copy()->subMonthNoOverflow()->startOfMonth(),
                $now->copy()->subMonthNoOverflow()->endOfMonth(),
                $now->format('F Y') . ' (MTD)',
            ],
            default => [
                $now->copy()->startOfDay(),
                $now->copy()->endOfDay(),
                $now->copy()->subDay()->startOfDay(),
                $now->copy()->subDay()->endOfDay(),
                'Today (' . $now->format('d M Y') . ')',
            ],
        };

        $currentSet = $transactions->filter(function (Transaction $t) use ($rangeStart, $rangeEnd) {
            $ts = ($t->created_at ?? now())->copy()->setTimezone('Asia/Jakarta');

            return $ts->betweenIncluded($rangeStart, $rangeEnd);
        });

        // If no transactions in narrow 'today' filter while DB has recent records across all time,
        // keep true metrics accurate to the period without inventing fake numbers.
        $previousSet = $transactions->filter(function (Transaction $t) use ($prevStart, $prevEnd) {
            $ts = ($t->created_at ?? now())->copy()->setTimezone('Asia/Jakarta');

            return $ts->betweenIncluded($prevStart, $prevEnd);
        });

        $paidCurrent = $currentSet->filter(fn (Transaction $t) => $t->status === TransactionStatus::Paid);
        $refundedCurrent = $currentSet->filter(fn (Transaction $t) => in_array($t->status, [TransactionStatus::Refunded, TransactionStatus::PartiallyRefunded], true));
        $pendingCurrent = $currentSet->filter(fn (Transaction $t) => in_array($t->status, [TransactionStatus::Pending, TransactionStatus::Processing], true));
        $disputedCurrent = $currentSet->filter(fn (Transaction $t) => $t->status === TransactionStatus::Disputed);

        $gross = (int) $paidCurrent->sum('gross_amount');
        $refunds = (int) $refundedCurrent->sum(fn (Transaction $t) => (int) ($t->payments?->sum('refunded_amount') ?: $t->gross_amount));
        $net = max(0, $gross - $refunds);
        $successCount = $paidCurrent->count();
        $avgTicket = $successCount > 0 ? (int) round($gross / $successCount) : 0;

        $paidPrev = $previousSet->filter(fn (Transaction $t) => $t->status === TransactionStatus::Paid);
        $prevNet = (int) $paidPrev->sum('gross_amount');
        $growthDelta = $net - $prevNet;
        $growthPct = $prevNet > 0 ? round(($growthDelta / $prevNet) * 100, 1) : ($net > 0 ? 100.0 : 0.0);

        $pendingVolume = (int) $pendingCurrent->sum('gross_amount');
        $disputedVolume = (int) $disputedCurrent->sum('gross_amount');

        // Facility Breakdown
        $facilityBreakdown = [];
        foreach ($facilities as $loc) {
            $locPaid = $paidCurrent->where('location_id', $loc->id);
            $locGross = (int) $locPaid->sum('gross_amount');
            $locCount = $locPaid->count();
            $share = $gross > 0 ? round(($locGross / $gross) * 100, 1) : 0.0;

            $facilityBreakdown[] = [
                'id' => (string) $loc->id,
                'code' => $loc->code,
                'name' => $loc->name,
                'city' => $loc->city,
                'gross_revenue' => $locGross,
                'formatted_gross' => self::formatIdr($locGross),
                'refunds' => 0,
                'net_revenue' => $locGross,
                'formatted_net' => self::formatIdr($locGross),
                'portfolio_share' => $share,
                'transactions_count' => $locCount,
                'avg_ticket' => $locCount > 0 ? (int) round($locGross / $locCount) : 0,
                'formatted_avg_ticket' => self::formatIdr($locCount > 0 ? round($locGross / $locCount) : 0),
                'collection_rate' => $locCount > 0 ? 100.0 : 0.0,
            ];
        }

        // Payment Method Breakdown
        $methodGroups = $paidCurrent->groupBy(fn (Transaction $t) => $t->paymentMethod?->code ?? 'qris');
        $paymentMethods = [];
        foreach ($methodGroups as $code => $group) {
            $mGross = (int) $group->sum('gross_amount');
            $mCount = $group->count();
            $mAvg = $mCount > 0 ? (int) round($mGross / $mCount) : 0;
            $mShare = $gross > 0 ? round(($mGross / $gross) * 100, 1) : 0.0;

            $paymentMethods[] = [
                'label' => strtoupper((string) $code),
                'subtext' => $group->first()?->paymentMethod?->name ?? 'Gateway Payment',
                'badge_class' => 'bg-blue-50 text-blue-700 border-blue-200',
                'gross' => $mGross,
                'gross_volume' => $mGross,
                'formatted_gross' => self::formatIdr($mGross),
                'share_pct' => $mShare,
                'count' => $mCount,
                'avg_ticket' => $mAvg,
                'formatted_avg_ticket' => self::formatIdr($mAvg),
            ];
        }

        // Payable Types Breakdown
        $sessionTx = $paidCurrent->where('transaction_type', '!=', 'reservation');
        $resTx = $paidCurrent->where('transaction_type', 'reservation');
        $sessTotal = (int) $sessionTx->sum('gross_amount');
        $resTotal = (int) $resTx->sum('gross_amount');

        $payableTypes = [
            [
                'label' => 'Parking Sessions',
                'amount' => $sessTotal,
                'formatted_amount' => self::formatIdr($sessTotal),
                'count' => $sessionTx->count(),
                'share_pct' => $gross > 0 ? round(($sessTotal / $gross) * 100, 1) : 0.0,
            ],
            [
                'label' => 'Advance Reservations',
                'amount' => $resTotal,
                'formatted_amount' => self::formatIdr($resTotal),
                'count' => $resTx->count(),
                'share_pct' => $gross > 0 ? round(($resTotal / $gross) * 100, 1) : 0.0,
            ],
        ];

        // Chart Data (buckets)
        $chartData = [];
        $buckets = $period === '7days' ? 7 : ($period === 'month' ? 4 : 6);
        for ($i = $buckets - 1; $i >= 0; $i--) {
            if ($period === '7days') {
                $bStart = $now->copy()->subDays($i)->startOfDay();
                $bEnd = $now->copy()->subDays($i)->endOfDay();
                $label = $bStart->format('d M');
            } elseif ($period === 'month') {
                $bStart = $now->copy()->subWeeks($i)->startOfWeek();
                $bEnd = $now->copy()->subWeeks($i)->endOfWeek();
                $label = 'W' . $bStart->weekOfMonth;
            } else {
                $bStart = $rangeStart->copy()->addHours((int) ((5 - $i) * 4));
                $bEnd = $bStart->copy()->addHours(4);
                $label = $bStart->format('H:i');
            }

            $bucketAmt = (int) $paidCurrent->filter(function (Transaction $t) use ($bStart, $bEnd) {
                $ts = ($t->created_at ?? now())->copy()->setTimezone('Asia/Jakarta');

                return $ts->betweenIncluded($bStart, $bEnd);
            })->sum('gross_amount');

            $chartData[] = [
                'label' => $label,
                'current' => $bucketAmt,
                'previous' => 0,
                'formatted_current' => self::formatIdr($bucketAmt),
            ];
        }

        $settledVol = (int) $paidCurrent->whereNotNull('reconciled_at')->sum('gross_amount');
        $clearingVol = max(0, $net - $settledVol);

        return [
            'period_label' => $periodLabel,
            'facility_id' => $facilityId,
            'last_sync' => $now->format('d M Y, H:i') . ' WIB',
            'summary' => [
                'gross_revenue' => $gross,
                'formatted_gross_revenue' => self::formatIdr($gross),
                'refunds_amount' => $refunds,
                'formatted_refunds_amount' => self::formatIdr($refunds),
                'refund_count' => $refundedCurrent->count(),
                'net_revenue' => $net,
                'formatted_net_revenue' => self::formatIdr($net),
                'prev_net_revenue' => $prevNet,
                'formatted_prev_net_revenue' => self::formatIdr($prevNet),
                'growth_delta' => $growthDelta,
                'growth_pct' => $growthPct,
                'formatted_growth_delta' => ($growthDelta >= 0 ? '+' : '-') . self::formatIdr(abs($growthDelta)),
                'successful_transactions' => $successCount,
                'avg_ticket' => $avgTicket,
                'formatted_avg_ticket' => self::formatIdr($avgTicket),
                'pending_volume' => $pendingVolume,
                'formatted_pending_volume' => self::formatIdr($pendingVolume),
                'pending_count' => $pendingCurrent->count(),
                'disputed_volume' => $disputedVolume,
                'formatted_disputed_volume' => self::formatIdr($disputedVolume),
                'disputed_count' => $disputedCurrent->count(),
            ],
            'chart_data' => $chartData,
            'facility_breakdown' => $facilityBreakdown,
            'payment_methods' => $paymentMethods,
            'payable_types' => $payableTypes,
            'settlement' => [
                'formatted_settled_volume' => self::formatIdr($settledVol),
                'settled_pct' => $net > 0 ? round(($settledVol / $net) * 100, 1) : 0.0,
                'formatted_clearing_volume' => self::formatIdr($clearingVol),
                'clearing_pct' => $net > 0 ? round(($clearingVol / $net) * 100, 1) : 0.0,
                'formatted_on_hold_volume' => self::formatIdr($disputedVolume),
                'on_hold_pct' => $net > 0 ? round(($disputedVolume / $net) * 100, 1) : 0.0,
            ],
        ];
    }
}
