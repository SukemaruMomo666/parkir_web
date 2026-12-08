<x-layouts.app activeNav="reservations">
    @php
        $user = Auth::user();
        $dateDefault = now()->format('Y-m-d');
        $activeLoc = $selectedLocation ?? ($locations ?? collect())->first();
        $activeAreas = $activeLoc?->parkingAreas ?? collect();
        $activeSlots = $activeLoc?->parkingSlots ?? collect();
        $summary = $availability['summary'] ?? [];
        $updatedFormatted = \Carbon\Carbon::parse($updatedAt ?? now())->setTimezone($activeLoc?->timezone ?: 'Asia/Jakarta')->format('d M Y, H:i:s');
    @endphp

    @if(session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-semibold mb-4">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="p-4 rounded-2xl bg-red-50 border border-red-200 text-red-800 text-xs font-semibold mb-4">
            @foreach($errors->all() as $err)
                <div>{{ $err }}</div>
            @endforeach
        </div>
    @endif

    <div class="w-full space-y-6">
        <!-- HEADER BANNER -->
        <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-blue-50/90 via-slate-50 to-indigo-50/60 border border-blue-100/80 p-6 sm:p-8 flex flex-col md:flex-row md:items-center justify-between gap-6 shadow-xs">
            <div class="relative z-10 max-w-md">
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-50 border border-blue-200 text-blue-600 text-xs font-semibold mb-3">
                    <span>Reserve Parking</span>
                </div>
                <h1 class="text-3xl sm:text-4xl font-black text-slate-900 tracking-tight mb-1">
                    {{ $activeLoc?->name ?? 'NusaPark Parking' }}
                </h1>
                <p class="text-xs sm:text-sm text-slate-500">
                    {{ $activeLoc?->city ?? 'Indonesia' }} · {{ (int) ($summary['available_slots'] ?? 0) }} slots currently available
                </p>
            </div>

            <div class="relative z-10 flex items-center gap-4">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span>Polling Sync: {{ $updatedFormatted }}</span>
                </span>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">
            <!-- LEFT: BOOKING FORM + MY RESERVATIONS -->
            <div class="lg:col-span-7 xl:col-span-8 space-y-6">
                <div class="bg-white rounded-3xl border border-slate-200/90 shadow-sm p-6 sm:p-8 space-y-5">
                    <div>
                        <h2 class="text-lg sm:text-xl font-bold text-slate-900">Book Parking Spot or Area Capacity</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Choose your location, optional specific slot, arrival schedule, and registered vehicle.</p>
                    </div>

                    <form id="reservationSubmitForm" method="POST" action="{{ route('reservations.store') }}" class="space-y-4">
                        @csrf
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Parking Location</label>
                                <select name="location_id" onchange="window.location='/reservations?location_id=' + this.value" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm font-semibold text-slate-800">
                                    @forelse(($locations ?? collect()) as $loc)
                                        <option value="{{ $loc->id }}" {{ $activeLoc && $activeLoc->id === $loc->id ? 'selected' : '' }}>
                                            {{ $loc->name }} ({{ $loc->city }})
                                        </option>
                                    @empty
                                        <option value="">No operational locations</option>
                                    @endforelse
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Parking Area</label>
                                <select name="parking_area_id" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm font-semibold text-slate-800">
                                    <option value="">Auto-select matching active area</option>
                                    @foreach($activeAreas as $area)
                                        <option value="{{ $area->id }}">{{ $area->name }} ({{ strtoupper((string) $area->vehicle_category) }})</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Booking Mode / Specific Slot</label>
                                <select name="parking_slot_id" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm font-semibold text-slate-800">
                                    <option value="">Area Capacity Reservation (Any available slot)</option>
                                    @foreach($activeSlots as $slot)
                                        @if(in_array($slot->occupancy_status, ['available', 'reserved'], true))
                                            <option value="{{ $slot->id }}">{{ $slot->slot_code }} ({{ strtoupper((string) $slot->vehicle_type) }} · {{ ucfirst((string) $slot->occupancy_status) }})</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Vehicle</label>
                                <select name="vehicle_id" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm font-semibold text-slate-800" required>
                                    @forelse(($vehicles ?? collect()) as $veh)
                                        <option value="{{ $veh->id }}">{{ $veh->plate_number }} — {{ trim(($veh->brand ?? '') . ' ' . ($veh->model ?? '')) ?: $veh->vehicle_type }}</option>
                                    @empty
                                        <option value="">Register a vehicle first</option>
                                    @endforelse
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Date</label>
                                <input type="date" name="scheduled_date" value="{{ old('scheduled_date', $dateDefault) }}" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm font-semibold text-slate-800" required />
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Arrival Time</label>
                                <input type="time" name="arrival_time" value="{{ old('arrival_time', '11:00') }}" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm font-semibold text-slate-800" required />
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Duration (Hours)</label>
                                <select name="duration_hours" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm font-semibold text-slate-800">
                                    @foreach([1, 2, 3, 4, 6, 8, 12] as $h)
                                        <option value="{{ $h }}" {{ (int) old('duration_hours', 2) === $h ? 'selected' : '' }}>{{ $h }} hour(s)</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <button type="submit" class="w-full py-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm shadow-md transition-all">
                            Confirm & Book Reservation
                        </button>
                    </form>
                </div>

                @if(isset($reservations) && $reservations->isNotEmpty())
                    <div class="bg-white rounded-3xl border border-slate-200/90 shadow-sm p-6 space-y-4">
                        <h3 class="text-sm font-bold text-slate-900">Your Upcoming & Past Reservations</h3>
                        <div class="divide-y divide-slate-100 text-xs space-y-3">
                            @foreach($reservations as $rsv)
                                @php
                                    $stVal = $rsv->status?->value ?? (string) $rsv->status;
                                @endphp
                                <div class="pt-3 first:pt-0 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div class="space-y-1">
                                        <div class="font-bold text-slate-900">
                                            {{ $rsv->reservation_code }} · {{ $rsv->location?->name ?? 'Location' }}
                                            @if($rsv->parkingSlot)
                                                <span class="text-blue-600">(Slot {{ $rsv->parkingSlot->slot_code }})</span>
                                            @endif
                                        </div>
                                        <div class="text-slate-500">
                                            {{ $rsv->plate_number }} · {{ $rsv->scheduled_start_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i') }} – {{ $rsv->scheduled_end_at?->setTimezone('Asia/Jakarta')->format('H:i') }} WIB
                                        </div>
                                        @if($rsv->status === \App\Enums\ReservationStatus::Confirmed && $rsv->qr_payload)
                                            <div class="font-mono text-[11px] bg-emerald-50 text-emerald-800 px-2.5 py-1 rounded-lg inline-block">
                                                Check-in QR: {{ $rsv->qr_payload }}
                                            </div>
                                        @endif
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                                        <div class="text-right mr-2">
                                            <div class="font-bold text-slate-900">Rp {{ number_format((int) $rsv->total_amount, 0, ',', '.') }}</div>
                                            <span class="text-[10px] font-bold uppercase text-blue-600">{{ $stVal }} ({{ $rsv->payment_status }})</span>
                                        </div>
                                        @if($rsv->status->isAwaitingPayment() && ! $rsv->isPaid() && $rsv->total_amount > 0)
                                            <a href="/payment?type=reservation&ref={{ $rsv->reservation_code }}" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white font-bold text-xs">
                                                Pay Now
                                            </a>
                                        @endif
                                        @if($rsv->status->isCancellable())
                                            <form method="POST" action="{{ route('reservations.cancel', $rsv->id) }}" class="inline">
                                                @csrf
                                                <input type="hidden" name="cancellation_reason" value="Cancelled by driver." />
                                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 font-bold text-xs">
                                                    Cancel
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <!-- RIGHT SUMMARY -->
            <div class="lg:col-span-5 xl:col-span-4 space-y-6">
                <div class="bg-white rounded-3xl border border-slate-200/90 shadow-sm p-6 space-y-4">
                    <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider pb-3 border-b border-slate-100">Location Policies</h3>
                    <ul class="space-y-2 text-xs text-slate-600">
                        <li>• Payment timeout: {{ config('reservation.payment_timeout_minutes', 15) }} minutes from booking</li>
                        <li>• Early check-in window: {{ config('reservation.early_checkin_minutes', 30) }} minutes before schedule</li>
                        <li>• Late check-in grace: {{ config('reservation.late_checkin_grace_minutes', 30) }} minutes after start</li>
                        <li>• Cancellation cutoff: {{ config('reservation.cancellation_cutoff_minutes', 60) }} minutes before start</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
