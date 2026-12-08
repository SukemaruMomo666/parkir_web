<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $location ? $location->name . ' - Connected Parking' : 'Location Not Found' }} - NusaPark</title>
    <meta name="description" content="View real-time availability, parking rates, floor maps, and amenities at NusaPark locations.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#F8FAFC] text-slate-800 font-sans antialiased selection:bg-blue-600 selection:text-white min-h-screen flex flex-col">

    <x-navbar active="locations" />

    <main class="flex-1 w-full pb-20">
        @if(! $location)
            <div class="max-w-3xl mx-auto px-4 py-16 text-center space-y-4">
                <h1 class="text-2xl font-black text-slate-900">No Operational Parking Location Found</h1>
                <p class="text-sm text-slate-500">There are currently no operational parking locations matching your query.</p>
                <a href="/locations" class="inline-flex px-6 py-3 rounded-xl bg-blue-600 text-white font-bold text-sm">Browse All Locations</a>
            </div>
        @else
            @php
                $summary = $availability['summary'] ?? [];
                $areas = collect($availability['areas'] ?? []);
                $pollingSeconds = (int) ($availability['polling_interval_seconds'] ?? config('reservation.polling_interval_seconds', 15));
                $updatedFormatted = \Carbon\Carbon::parse($updatedAt ?? now())->setTimezone($location->timezone ?: 'Asia/Jakarta')->format('d M Y, H:i:s');
            @endphp

            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-4 pb-2">
                <nav class="flex items-center gap-2 text-xs font-semibold text-slate-500">
                    <a href="/" class="hover:text-blue-600">Home</a>
                    <span class="text-slate-300">&gt;</span>
                    <a href="/locations" class="hover:text-blue-600">Locations</a>
                    <span class="text-slate-300">&gt;</span>
                    <span class="text-slate-900 font-bold">{{ $location->name }}</span>
                </nav>
            </div>

            <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                    <div class="lg:col-span-6 space-y-3">
                        <div class="relative rounded-3xl overflow-hidden shadow-sm border border-slate-200/90 bg-slate-900">
                            <img src="{{ $location->photoUrl() ?? asset('images/mall-xyz.jpg') }}" alt="{{ $location->name }}" class="w-full h-72 sm:h-80 object-cover" />
                        </div>
                    </div>

                    <div class="lg:col-span-6 flex flex-col justify-between space-y-5">
                        <div>
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/60 mb-2">
                                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                <span>{{ ucfirst($location->status) }} · {{ $location->operatingHoursLabel() }}</span>
                            </span>

                            <h1 class="text-3xl sm:text-4xl font-black text-slate-900 tracking-tight">{{ $location->name }}</h1>
                            <div class="text-xs text-slate-500 mt-2 font-medium">{{ $location->city }}{{ $location->province ? ', ' . $location->province : '' }} · Code {{ $location->code }}</div>

                            <div class="mt-4 pt-3 border-t border-slate-100 text-xs sm:text-sm text-slate-600 space-y-2">
                                <div class="font-medium text-slate-800">{{ $location->address }}</div>
                                @if($location->hasValidCoordinates())
                                    <a href="https://maps.google.com/?q={{ $location->latitude }},{{ $location->longitude }}" target="_blank" class="inline-flex text-xs font-bold text-blue-600 hover:underline">
                                        Get Directions →
                                    </a>
                                @endif
                            </div>
                        </div>

                        <div class="flex flex-wrap sm:flex-nowrap items-center gap-3 pt-4">
                            <a href="/active-parking" class="flex-1 min-w-[150px] py-3.5 px-6 rounded-2xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs sm:text-sm flex items-center justify-center gap-2 shadow-sm">
                                Start Parking
                            </a>
                            @if($location->supports_reservation)
                                <a href="/reservations?location_id={{ $location->id }}" class="py-3.5 px-6 rounded-2xl bg-white hover:bg-slate-50 border border-slate-200 text-slate-800 font-bold text-xs sm:text-sm flex items-center justify-center gap-2">
                                    Reserve Slot
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </section>

            <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                    <div class="lg:col-span-8 space-y-6">
                        <!-- LIVE AVAILABILITY CARD -->
                        <div class="bg-white rounded-3xl border border-slate-200/90 shadow-sm p-6">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-4 border-b border-slate-100">
                                <h2 class="text-base font-extrabold text-slate-900">Real-Time Availability (5 Slot States)</h2>
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/60">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                    <span>Polling synced: <span id="availUpdatedAt">{{ $updatedFormatted }}</span></span>
                                </span>
                            </div>

                            <div class="grid grid-cols-2 sm:grid-cols-5 gap-4 pt-6">
                                <div>
                                    <div class="text-xs font-bold text-slate-500 mb-1">Available</div>
                                    <div class="text-3xl font-black text-emerald-600" id="statAvailable">{{ (int) ($summary['available_slots'] ?? 0) }}</div>
                                </div>
                                <div>
                                    <div class="text-xs font-bold text-slate-500 mb-1">Occupied</div>
                                    <div class="text-3xl font-black text-slate-900" id="statOccupied">{{ (int) ($summary['occupied_slots'] ?? 0) }}</div>
                                </div>
                                <div>
                                    <div class="text-xs font-bold text-slate-500 mb-1">Reserved</div>
                                    <div class="text-3xl font-black text-blue-600" id="statReserved">{{ (int) ($summary['reserved_slots'] ?? 0) }}</div>
                                </div>
                                <div>
                                    <div class="text-xs font-bold text-slate-500 mb-1">Maintenance</div>
                                    <div class="text-3xl font-black text-amber-600" id="statMaintenance">{{ (int) ($summary['maintenance_slots'] ?? 0) }}</div>
                                </div>
                                <div>
                                    <div class="text-xs font-bold text-slate-500 mb-1">Disabled</div>
                                    <div class="text-3xl font-black text-slate-400" id="statDisabled">{{ (int) ($summary['disabled_slots'] ?? 0) }}</div>
                                </div>
                            </div>
                        </div>

                        <!-- AREAS & SLOTS BREAKDOWN -->
                        <div class="bg-white rounded-3xl border border-slate-200/90 shadow-sm p-6 space-y-5">
                            <h2 class="text-base font-extrabold text-slate-900">Parking Areas & Slots</h2>
                            @forelse($areas as $area)
                                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <div class="font-bold text-sm text-slate-900">{{ $area['name'] }} ({{ strtoupper((string) $area['vehicle_category']) }})</div>
                                            <div class="text-xs text-slate-500">Floor: {{ $area['floor_label'] ?? '-' }} · Bookable Capacity: {{ $area['bookable_capacity'] }}</div>
                                        </div>
                                        <span class="px-2.5 py-1 rounded-full text-xs font-bold {{ $area['status'] === 'active' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                                            {{ ucfirst((string) $area['status']) }}
                                        </span>
                                    </div>
                                    @if(!empty($area['slots']))
                                        <div class="grid grid-cols-3 sm:grid-cols-6 gap-2">
                                            @foreach($area['slots'] as $slot)
                                                @php
                                                    $st = strtolower((string) $slot['occupancy_status']);
                                                    $slotStyle = match($st) {
                                                        'available' => 'bg-white border-emerald-500 text-emerald-700',
                                                        'reserved' => 'bg-blue-50 border-blue-500 text-blue-700',
                                                        'occupied' => 'bg-slate-200 border-slate-300 text-slate-600',
                                                        'maintenance' => 'bg-amber-50 border-amber-400 text-amber-700',
                                                        default => 'bg-slate-100 border-slate-200 text-slate-400',
                                                    };
                                                @endphp
                                                <div class="rounded-xl border-2 p-2 text-center text-xs font-bold {{ $slotStyle }}" title="{{ ucfirst($st) }}">
                                                    <div>{{ $slot['slot_code'] }}</div>
                                                    <div class="text-[10px] font-medium uppercase">{{ $st }}</div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <p class="text-xs text-slate-500">No parking areas configured for this location yet.</p>
                            @endforelse
                        </div>
                    </div>

                    <div class="lg:col-span-4 space-y-6">
                        <div class="bg-white rounded-3xl border border-slate-200/90 shadow-sm p-6 space-y-4">
                            <h2 class="text-base font-extrabold text-slate-900 pb-3 border-b border-slate-100">Parking Rates</h2>
                            @forelse($rates as $rate)
                                <div class="space-y-1.5 pb-3 border-b border-slate-100 last:border-b-0 last:pb-0 text-xs">
                                    <div class="font-bold text-slate-900">{{ $rate->name }} ({{ ucfirst((string) $rate->vehicle_type) }})</div>
                                    <div class="flex justify-between text-slate-600">
                                        <span>Model</span>
                                        <span class="font-semibold text-slate-900">{{ ucfirst((string) $rate->pricing_model) }}</span>
                                    </div>
                                    <div class="flex justify-between text-slate-600">
                                        <span>Base ({{ (int) $rate->base_duration_minutes }} min)</span>
                                        <span class="font-bold text-slate-900">Rp {{ number_format((int) $rate->base_fee, 0, ',', '.') }}</span>
                                    </div>
                                    @if((int) $rate->hourly_fee > 0)
                                        <div class="flex justify-between text-slate-600">
                                            <span>Next Hour</span>
                                            <span class="font-bold text-slate-900">Rp {{ number_format((int) $rate->hourly_fee, 0, ',', '.') }}</span>
                                        </div>
                                    @endif
                                    @if((int) ($rate->reservation_fee ?? 0) > 0)
                                        <div class="flex justify-between text-slate-600">
                                            <span>Reservation Fee</span>
                                            <span class="font-bold text-blue-600">Rp {{ number_format((int) $rate->reservation_fee, 0, ',', '.') }}</span>
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <p class="text-xs text-slate-500">No active tariff rules configured.</p>
                            @endforelse
                        </div>

                        <div class="bg-white rounded-3xl border border-slate-200/90 shadow-sm p-6 space-y-3">
                            <h2 class="text-base font-extrabold text-slate-900 pb-3 border-b border-slate-100">Facilities</h2>
                            <div class="flex flex-wrap gap-2 text-xs font-semibold">
                                @if($location->supports_reservation)<span class="px-3 py-1 rounded-xl bg-blue-50 text-blue-700">Reservation</span>@endif
                                @if($location->supports_anpr)<span class="px-3 py-1 rounded-xl bg-emerald-50 text-emerald-700">ANPR Gate</span>@endif
                                @if($location->supports_ev_charging)<span class="px-3 py-1 rounded-xl bg-amber-50 text-amber-700">EV Charging</span>@endif
                                @if($location->is_24_hours)<span class="px-3 py-1 rounded-xl bg-slate-100 text-slate-700">24 Hours</span>@endif
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <script>
                setInterval(async () => {
                    try {
                        const res = await fetch('/api/public/parking/locations/{{ $location->id }}/availability', { headers: { 'Accept': 'application/json' } });
                        if (!res.ok) return;
                        const json = await res.json();
                        const s = json.data?.summary;
                        if (!s) return;
                        document.getElementById('statAvailable').textContent = s.available_slots ?? 0;
                        document.getElementById('statOccupied').textContent = s.occupied_slots ?? 0;
                        document.getElementById('statReserved').textContent = s.reserved_slots ?? 0;
                        document.getElementById('statMaintenance').textContent = s.maintenance_slots ?? 0;
                        document.getElementById('statDisabled').textContent = s.disabled_slots ?? 0;
                        document.getElementById('availUpdatedAt').textContent = new Date().toLocaleTimeString('id-ID') + ' WIB';
                    } catch (e) {}
                }, {{ $pollingSeconds }} * 1000);
            </script>
        @endif
    </main>

    <x-footer />
</body>
</html>
