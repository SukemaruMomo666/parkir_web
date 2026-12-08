<?php

namespace App\Services\Parking;

use App\Models\Location;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use Carbon\Carbon;
use Carbon\CarbonInterface;

final class ParkingPricingEngine
{
    /**
     * Select the highest-priority active ParkingRate for a location/area/vehicle at entry time.
     * Priority:
     * 1. Area-specific active rate matching vehicle_type & applicable_days & effective window
     * 2. Location-wide active rate matching vehicle_type & applicable_days & effective window
     * 3. Any active rate for that location (fallback if vehicle_type not separated)
     */
    public function selectApplicableRate(
        Location $location,
        string $vehicleType,
        ?int $parkingAreaId,
        ?CarbonInterface $at = null,
    ): ?ParkingRate {
        $tz = $location->timezone ?: 'Asia/Jakarta';
        $reference = Carbon::instance($at ?? now())->setTimezone($tz);
        $dayName = strtolower($reference->format('D')); // mon, tue, wed, thu, fri, sat, sun
        $fullDayName = strtolower($reference->format('l'));

        $candidates = ParkingRate::withoutVendorScope()
            ->where('location_id', $location->id)
            ->where('is_active', true)
            ->where(function ($q) use ($reference) {
                $utcRef = $reference->copy()->utc();
                $q->whereNull('effective_from')->orWhere('effective_from', '<=', $utcRef);
            })
            ->where(function ($q) use ($reference) {
                $utcRef = $reference->copy()->utc();
                $q->whereNull('effective_until')->orWhere('effective_until', '>=', $utcRef);
            })
            ->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        $matchesDay = function (ParkingRate $rate) use ($dayName, $fullDayName): bool {
            $days = $rate->applicable_days;
            if (! is_array($days) || empty($days)) {
                return true;
            }
            $normalized = array_map(fn ($d) => strtolower(trim((string) $d)), $days);

            return in_array($dayName, $normalized, true) || in_array($fullDayName, $normalized, true);
        };

        $filtered = $candidates->filter($matchesDay);
        if ($filtered->isEmpty()) {
            $filtered = $candidates;
        }

        $normalizedType = strtolower(trim($vehicleType));

        $score = function (ParkingRate $rate) use ($parkingAreaId, $normalizedType): int {
            $pts = 0;
            if ($parkingAreaId !== null && (int) $rate->parking_area_id === $parkingAreaId) {
                $pts += 100;
            } elseif ($rate->parking_area_id === null) {
                $pts += 50;
            } else {
                // Specific to a different parking area
                return -1;
            }

            if (strtolower((string) $rate->vehicle_type) === $normalizedType) {
                $pts += 20;
            }

            return $pts;
        };

        return $filtered
            ->filter(fn (ParkingRate $rate) => $score($rate) >= 0)
            ->sortByDesc(fn (ParkingRate $rate) => [$score($rate), $rate->id])
            ->first();
    }

    /**
     * Live estimation for an active session (distinct from final settlement).
     */
    public function estimate(ParkingSession $session, ?CarbonInterface $asOf = null): array
    {
        $snapshot = is_array($session->rate_snapshot_json) ? $session->rate_snapshot_json : [];
        $tz = $session->location?->timezone ?? ($snapshot['timezone'] ?? 'Asia/Jakarta');
        $ref = $asOf ?? now();

        $calc = $this->calculateFromSnapshot(
            $snapshot,
            $session->entered_at ?? $ref,
            $ref,
            $tz
        );

        $discount = (int) ($session->discount_amount ?? 0);
        $estimatedTotal = max(0, $calc['calculated_fee'] - $discount);

        return array_merge($calc, [
            'is_final' => false,
            'session_id' => $session->id,
            'session_code' => $session->session_code,
            'entered_at' => $session->entered_at?->toIso8601String(),
            'estimated_at' => Carbon::instance($ref)->toIso8601String(),
            'discount_amount' => $discount,
            'estimated_fee' => $estimatedTotal,
            'currency' => config('payments.currency', 'IDR'),
        ]);
    }

    /**
     * Authoritative fee calculation (used for calculation endpoint, payment initiation, and exit).
     */
    public function calculateFinal(ParkingSession $session, CarbonInterface $exitTime): array
    {
        $snapshot = is_array($session->rate_snapshot_json) ? $session->rate_snapshot_json : [];
        $tz = $session->location?->timezone ?? ($snapshot['timezone'] ?? 'Asia/Jakarta');

        $calc = $this->calculateFromSnapshot(
            $snapshot,
            $session->entered_at ?? $exitTime,
            $exitTime,
            $tz
        );

        $discount = (int) ($session->discount_amount ?? 0);
        $totalFee = max(0, $calc['calculated_fee'] - $discount);

        return array_merge($calc, [
            'is_final' => true,
            'session_id' => $session->id,
            'session_code' => $session->session_code,
            'entered_at' => $session->entered_at?->toIso8601String(),
            'calculated_at' => Carbon::instance($exitTime)->toIso8601String(),
            'discount_amount' => $discount,
            'total_fee' => $totalFee,
            'currency' => config('payments.currency', 'IDR'),
        ]);
    }

    /**
     * Deterministic calculation using ONLY the immutable rate snapshot captured at entry.
     * Supports flat, hourly, progressive, and daily pricing models, grace period, ceil rounding,
     * daily max cap, and cross-day midnight boundaries in location timezone.
     */
    public function calculateFromSnapshot(
        array $snapshot,
        CarbonInterface $enteredAt,
        CarbonInterface $referenceTime,
        string $timezone = 'Asia/Jakarta',
    ): array {
        $start = Carbon::instance($enteredAt)->setTimezone($timezone);
        $end = Carbon::instance($referenceTime)->setTimezone($timezone);

        if ($end->lt($start)) {
            $end = $start->copy();
        }

        $totalMinutes = (int) floor($start->diffInSeconds($end) / 60);
        $graceMinutes = max(0, (int) ($snapshot['grace_period_minutes'] ?? 0));
        $baseDurationMinutes = max(1, (int) ($snapshot['base_duration_minutes'] ?? 60));
        $baseFee = max(0, (int) ($snapshot['base_fee'] ?? 0));
        $hourlyFee = max(0, (int) ($snapshot['hourly_fee'] ?? 0));
        $dailyMaxFee = isset($snapshot['daily_max_fee']) && $snapshot['daily_max_fee'] !== null
            ? max(0, (int) $snapshot['daily_max_fee'])
            : null;
        $pricingModel = strtolower((string) ($snapshot['pricing_model'] ?? 'hourly'));
        $rulesJson = is_array($snapshot['rules_json'] ?? null) ? $snapshot['rules_json'] : [];
        $rateName = (string) ($snapshot['name'] ?? 'Standard Tariff');

        $billableHours = $totalMinutes === 0 ? 0 : (int) ceil($totalMinutes / 60);

        if ($totalMinutes <= $graceMinutes) {
            return [
                'rate_name' => $rateName,
                'pricing_model' => $pricingModel,
                'timezone' => $timezone,
                'duration_minutes' => $totalMinutes,
                'billable_hours' => 0,
                'grace_period_minutes' => $graceMinutes,
                'within_grace_period' => true,
                'calendar_days_spanned' => 1,
                'daily_cap_applied' => false,
                'calculated_fee' => 0,
                'breakdown' => [
                    [
                        'label' => "Within {$graceMinutes}-minute grace period",
                        'minutes' => $totalMinutes,
                        'amount' => 0,
                    ],
                ],
            ];
        }

        $segments = $this->splitByCalendarDay($start, $end);
        $daysSpanned = count($segments);

        if ($pricingModel === 'flat') {
            $fee = $baseFee;
            $dailyCapApplied = false;
            if ($daysSpanned > 1 && ! empty($rulesJson['flat_per_day'])) {
                $fee = $baseFee * $daysSpanned;
            }
            if ($dailyMaxFee !== null && $dailyMaxFee > 0 && $daysSpanned === 1 && $fee > $dailyMaxFee) {
                $fee = $dailyMaxFee;
                $dailyCapApplied = true;
            }

            return [
                'rate_name' => $rateName,
                'pricing_model' => $pricingModel,
                'timezone' => $timezone,
                'duration_minutes' => $totalMinutes,
                'billable_hours' => max(1, $billableHours),
                'grace_period_minutes' => $graceMinutes,
                'within_grace_period' => false,
                'calendar_days_spanned' => $daysSpanned,
                'daily_cap_applied' => $dailyCapApplied,
                'calculated_fee' => $fee,
                'breakdown' => [
                    [
                        'label' => 'Flat tariff',
                        'date' => $start->toDateString(),
                        'minutes' => $totalMinutes,
                        'amount' => $fee,
                    ],
                ],
            ];
        }

        if ($pricingModel === 'daily') {
            $perDayRate = $dailyMaxFee && $dailyMaxFee > 0 ? $dailyMaxFee : $baseFee;
            $fee = $perDayRate * $daysSpanned;

            $breakdown = array_map(fn (array $seg) => [
                'date' => $seg['date'],
                'minutes' => $seg['minutes'],
                'hours' => (int) ceil($seg['minutes'] / 60),
                'cap_applied' => false,
                'amount' => $perDayRate,
            ], $segments);

            return [
                'rate_name' => $rateName,
                'pricing_model' => $pricingModel,
                'timezone' => $timezone,
                'duration_minutes' => $totalMinutes,
                'billable_hours' => max(1, $billableHours),
                'grace_period_minutes' => $graceMinutes,
                'within_grace_period' => false,
                'calendar_days_spanned' => $daysSpanned,
                'daily_cap_applied' => false,
                'calculated_fee' => $fee,
                'breakdown' => $breakdown,
            ];
        }

        // Hourly and Progressive models: calculate per calendar day segment in location timezone
        $totalFee = 0;
        $anyDailyCap = false;
        $breakdown = [];

        foreach ($segments as $index => $segment) {
            $segMinutes = $segment['minutes'];
            if ($segMinutes <= 0) {
                continue;
            }

            $segHours = (int) ceil($segMinutes / 60);
            $segFee = 0;

            if ($pricingModel === 'progressive') {
                // First block uses base_fee for base_duration_minutes, then progressive tiers / hourly_fee
                if ($index === 0) {
                    $segFee += $baseFee;
                    $extraMinutes = max(0, $segMinutes - $baseDurationMinutes);
                    $extraHours = $extraMinutes > 0 ? (int) ceil($extraMinutes / 60) : 0;
                    $segFee += $this->calculateProgressiveHours($extraHours, $hourlyFee, $rulesJson);
                } else {
                    $segFee += $this->calculateProgressiveHours($segHours, $hourlyFee, $rulesJson, $index > 0);
                }
            } else {
                // Hourly model:
                // If both base_fee and hourly_fee exist: first base_duration_minutes costs base_fee,
                // every additional started hour costs hourly_fee. If base_fee == 0, every hour costs hourly_fee.
                if ($index === 0 && $baseFee > 0) {
                    $segFee = $baseFee;
                    $extraMinutes = max(0, $segMinutes - $baseDurationMinutes);
                    if ($extraMinutes > 0) {
                        $extraHours = (int) ceil($extraMinutes / 60);
                        $ratePerHour = $hourlyFee > 0 ? $hourlyFee : $baseFee;
                        $segFee += $extraHours * $ratePerHour;
                    }
                } else {
                    $ratePerHour = $hourlyFee > 0 ? $hourlyFee : $baseFee;
                    $segFee = $segHours * $ratePerHour;
                }
            }

            $capApplied = false;
            if ($dailyMaxFee !== null && $dailyMaxFee > 0 && $segFee > $dailyMaxFee) {
                $segFee = $dailyMaxFee;
                $capApplied = true;
                $anyDailyCap = true;
            }

            $totalFee += $segFee;
            $breakdown[] = [
                'date' => $segment['date'],
                'minutes' => $segMinutes,
                'hours' => $segHours,
                'cap_applied' => $capApplied,
                'amount' => $segFee,
            ];
        }

        return [
            'rate_name' => $rateName,
            'pricing_model' => $pricingModel,
            'timezone' => $timezone,
            'duration_minutes' => $totalMinutes,
            'billable_hours' => max(1, $billableHours),
            'grace_period_minutes' => $graceMinutes,
            'within_grace_period' => false,
            'calendar_days_spanned' => $daysSpanned,
            'daily_cap_applied' => $anyDailyCap,
            'calculated_fee' => $totalFee,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Compute progressive fee for extra hours using optional tiers in rules_json or default step.
     */
    private function calculateProgressiveHours(
        int $hours,
        int $hourlyFee,
        array $rulesJson,
        bool $fullDayAfterMidnight = false,
    ): int {
        if ($hours <= 0) {
            return 0;
        }

        $tiers = is_array($rulesJson['tiers'] ?? null) ? $rulesJson['tiers'] : [];
        if (empty($tiers)) {
            $stepIncrement = max(0, (int) ($rulesJson['progressive_step'] ?? 0));
            $fee = 0;
            for ($h = 1; $h <= $hours; $h++) {
                $fee += $hourlyFee + ($stepIncrement > 0 ? ($h - 1) * $stepIncrement : 0);
            }

            return $fee;
        }

        // Tier format: [['from_hour' => 2, 'rate' => 6000], ['from_hour' => 4, 'rate' => 8000]]
        usort($tiers, fn ($a, $b) => ((int) ($a['from_hour'] ?? 0)) <=> ((int) ($b['from_hour'] ?? 0)));

        $fee = 0;
        for ($h = 1; $h <= $hours; $h++) {
            $hourIndex = $fullDayAfterMidnight ? $h : $h + 1;
            $appliedRate = $hourlyFee;
            foreach ($tiers as $tier) {
                $fromHour = (int) ($tier['from_hour'] ?? ($tier['after_hours'] ?? 1));
                if ($hourIndex >= $fromHour && isset($tier['rate'])) {
                    $appliedRate = max(0, (int) $tier['rate']);
                }
            }
            $fee += $appliedRate;
        }

        return $fee;
    }

    /**
     * Split an interval [start, end] across midnight calendar-day boundaries in location timezone.
     *
     * @return list<array{date: string, minutes: int}>
     */
    private function splitByCalendarDay(Carbon $start, Carbon $end): array
    {
        $segments = [];
        $cursor = $start->copy();

        while ($cursor->toDateString() < $end->toDateString()) {
            $nextMidnight = $cursor->copy()->addDay()->startOfDay();
            $seconds = max(0, $cursor->diffInSeconds($nextMidnight));
            $minutes = (int) ceil($seconds / 60);

            $segments[] = [
                'date' => $cursor->toDateString(),
                'minutes' => max(1, $minutes),
            ];

            $cursor = $nextMidnight;
        }

        $remainingSeconds = max(0, $cursor->diffInSeconds($end));
        $remainingMinutes = (int) ceil($remainingSeconds / 60);

        if (empty($segments) || $remainingMinutes > 0) {
            $segments[] = [
                'date' => $cursor->toDateString(),
                'minutes' => empty($segments) ? max(1, (int) floor($start->diffInSeconds($end) / 60)) : $remainingMinutes,
            ];
        }

        return $segments;
    }
}
