<?php

namespace App\Http\Controllers;

use App\Models\ParkingSession;
use App\Models\Reservation;
use App\Services\Parking\TransactionWebPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class HistoryController extends Controller
{
    /**
     * Display authenticated driver parking and payment history (Page 16) from real database records.
     */
    public function index(Request $request): View
    {
        $user = Auth::user();

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'type' => (string) $request->query('type', 'all'),
            'status' => (string) $request->query('status', 'all'),
            'date_from' => (string) $request->query('date_from', ''),
            'date_to' => (string) $request->query('date_to', ''),
            'sort' => (string) $request->query('sort', 'newest'),
            'page' => max(1, (int) $request->query('page', 1)),
            'per_page' => 5,
        ];

        $hasActiveFilters = $filters['search'] !== ''
            || $filters['type'] !== 'all'
            || $filters['status'] !== 'all'
            || $filters['date_from'] !== ''
            || $filters['date_to'] !== ''
            || $filters['sort'] !== 'newest';

        $sessions = ParkingSession::ownedByDriver($user)
            ->with(['location', 'parkingArea', 'parkingSlot', 'vehicle', 'transactions.paymentMethod', 'transactions.payments'])
            ->get();

        $reservations = Reservation::ownedByDriver($user)
            ->with(['location', 'parkingArea', 'vehicle', 'transactions.paymentMethod'])
            ->get();

        $allRecords = collect();

        foreach ($sessions as $s) {
            $latestTx = $s->transactions->sortByDesc('id')->first();
            $amount = (int) ($s->total_fee > 0 ? $s->total_fee : ($latestTx?->gross_amount ?? 0));
            $tz = $s->location?->timezone ?? 'Asia/Jakarta';
            $entered = ($s->entered_at ?? $s->created_at ?? now())->copy()->setTimezone($tz);
            $durationMinutes = $s->duration_minutes ?? (int) floor($entered->diffInSeconds(($s->exited_at ?? now())->copy()->setTimezone($tz)) / 60);
            $payStatus = $s->isPaid() ? 'paid' : (strtolower((string) $s->payment_status) === 'refunded' ? 'refunded' : 'unpaid');

            $allRecords->push([
                'id' => 'ses-' . $s->id,
                'db_id' => $s->id,
                'type' => 'session',
                'reference' => $s->session_code,
                'facility_name' => $s->location?->name ?? 'Parking Location',
                'facility_city' => $s->location?->city ?? 'Jakarta',
                'facility_zone' => $s->parkingArea?->name ?? ($s->parkingSlot?->slot_code ?? ''),
                'entry_time' => $entered->format('d M Y, H:i'),
                'date_key' => $entered->toDateString(),
                'timestamp' => $entered->timestamp,
                'duration' => TransactionWebPresenter::formatDuration($durationMinutes),
                'vehicle_plate' => $s->plate_number,
                'vehicle_name' => $s->vehicle ? trim(($s->vehicle->brand ?? '') . ' ' . ($s->vehicle->model ?? '')) : 'Registered Vehicle',
                'amount' => $amount,
                'formatted_amount' => TransactionWebPresenter::formatIdr($amount),
                'payment_method' => $latestTx?->paymentMethod?->name ?? 'QRIS Instant Pay',
                'status' => $s->status?->value ?? (string) $s->status,
                'payment_status' => $payStatus,
            ]);
        }

        foreach ($reservations as $r) {
            $latestTx = $r->transactions->sortByDesc('id')->first();
            $amount = (int) $r->total_amount;
            $tz = $r->location?->timezone ?? 'Asia/Jakarta';
            $scheduled = ($r->scheduled_start_at ?? $r->created_at ?? now())->copy()->setTimezone($tz);
            $rStatus = $r->status?->value ?? (string) $r->status;
            $payStatus = in_array($rStatus, ['confirmed', 'checked_in', 'completed'], true) ? 'paid' : 'unpaid';

            $allRecords->push([
                'id' => 'rsv-' . $r->id,
                'db_id' => $r->id,
                'type' => 'reservation',
                'reference' => $r->reservation_code,
                'facility_name' => $r->location?->name ?? 'Parking Location',
                'facility_city' => $r->location?->city ?? 'Jakarta',
                'facility_zone' => $r->parkingArea?->name ?? 'Reserved Slot',
                'entry_time' => $scheduled->format('d M Y, H:i'),
                'date_key' => $scheduled->toDateString(),
                'timestamp' => $scheduled->timestamp,
                'duration' => TransactionWebPresenter::formatDuration((int) floor($r->scheduled_start_at->diffInSeconds($r->scheduled_end_at) / 60)),
                'vehicle_plate' => $r->plate_number,
                'vehicle_name' => $r->vehicle ? trim(($r->vehicle->brand ?? '') . ' ' . ($r->vehicle->model ?? '')) : 'Registered Vehicle',
                'amount' => $amount,
                'formatted_amount' => TransactionWebPresenter::formatIdr($amount),
                'payment_method' => $latestTx?->paymentMethod?->name ?? 'Pre-Booking',
                'status' => $rStatus,
                'payment_status' => $payStatus,
            ]);
        }

        $paidTotal = (int) $allRecords->where('payment_status', 'paid')->sum('amount');

        $metrics = [
            'total_sessions' => $sessions->count(),
            'total_reservations' => $reservations->count(),
            'total_spent' => $paidTotal,
            'formatted_spent' => TransactionWebPresenter::formatIdr($paidTotal),
        ];

        $filtered = $allRecords->filter(function (array $rec) use ($filters) {
            if ($filters['type'] !== 'all' && $rec['type'] !== $filters['type']) {
                return false;
            }
            if ($filters['status'] !== 'all' && $rec['payment_status'] !== $filters['status']) {
                return false;
            }
            if ($filters['date_from'] !== '' && $rec['date_key'] < $filters['date_from']) {
                return false;
            }
            if ($filters['date_to'] !== '' && $rec['date_key'] > $filters['date_to']) {
                return false;
            }
            if ($filters['search'] !== '') {
                $needle = mb_strtolower($filters['search']);
                $haystack = mb_strtolower($rec['facility_name'] . ' ' . $rec['vehicle_plate'] . ' ' . $rec['reference']);
                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            return true;
        });

        $sorted = $filters['sort'] === 'oldest'
            ? $filtered->sortBy('timestamp')->values()
            : $filtered->sortByDesc('timestamp')->values();

        $total = $sorted->count();
        $perPage = $filters['per_page'];
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min($filters['page'], $lastPage);
        $paged = $sorted->forPage($currentPage, $perPage)->values()->all();

        return view('history', [
            'records' => $paged,
            'pagination' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'total' => $total,
                'per_page' => $perPage,
            ],
            'metrics' => $metrics,
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
        ]);
    }

    /**
     * Fetch receipt detail strictly for authenticated driver's own session or reservation.
     */
    public function receipt(string $id): JsonResponse
    {
        $user = Auth::user();

        $session = ParkingSession::ownedByDriver($user)
            ->with(['location', 'vehicle', 'transactions.paymentMethod'])
            ->where(function ($q) use ($id) {
                $q->where('session_code', $id);
                if (is_numeric($id)) {
                    $q->orWhere('id', (int) $id);
                }
            })
            ->first();

        if (! $session) {
            $cleanResId = str_starts_with($id, 'rsv-') ? substr($id, 4) : $id;
            $reservation = Reservation::ownedByDriver($user)
                ->with(['location', 'vehicle', 'transactions.paymentMethod'])
                ->where(function ($q) use ($id, $cleanResId) {
                    $q->where('reservation_code', $id);
                    if (is_numeric($cleanResId)) {
                        $q->orWhere('id', (int) $cleanResId);
                    }
                })
                ->first();

            if ($reservation) {
                $latestTx = $reservation->transactions->sortByDesc('id')->first();
                $amount = (int) $reservation->total_amount;

                return response()->json([
                    'success' => true,
                    'receipt' => [
                        'reference' => $reservation->reservation_code,
                        'transaction_reference' => $latestTx?->transaction_reference,
                        'facility_name' => $reservation->location?->name ?? 'Parking Location',
                        'vehicle_plate' => $reservation->plate_number,
                        'amount' => $amount,
                        'formatted_amount' => TransactionWebPresenter::formatIdr($amount),
                        'entry_time' => $reservation->scheduled_start_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i'),
                        'exit_time' => $reservation->scheduled_end_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i'),
                        'payment_method' => $latestTx?->paymentMethod?->name ?? 'QRIS Instant Pay',
                        'payment_status' => $reservation->payment_status ?? ($reservation->isPaid() ? 'paid' : 'unpaid'),
                    ],
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Receipt not found or unauthorized.',
            ], 404);
        }

        $latestTx = $session->transactions->sortByDesc('id')->first();
        $amount = (int) ($session->total_fee > 0 ? $session->total_fee : ($latestTx?->gross_amount ?? 0));

        return response()->json([
            'success' => true,
            'receipt' => [
                'reference' => $session->session_code,
                'transaction_reference' => $latestTx?->transaction_reference,
                'facility_name' => $session->location?->name ?? 'Parking Location',
                'vehicle_plate' => $session->plate_number,
                'amount' => $amount,
                'formatted_amount' => TransactionWebPresenter::formatIdr($amount),
                'entry_time' => $session->entered_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i'),
                'exit_time' => $session->exited_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i'),
                'payment_method' => $latestTx?->paymentMethod?->name ?? 'QRIS Instant Pay',
                'payment_status' => $session->payment_status,
            ],
        ]);
    }
}
