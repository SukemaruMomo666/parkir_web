<x-layouts.app activeNav="dashboard">
    @php
        $user = Auth::user();
        $name = trim($user?->name ?? 'Driver');
        $parts = explode(' ', $name);
        $firstName = $parts[0] ?? 'Driver';
        $primaryVehicle = ($vehicles ?? collect())->first();
    @endphp

    <!-- GREETING & ARCHITECTURAL HEADER -->
    <div class="relative flex flex-col md:flex-row md:items-center justify-between pb-2 mb-2">
        <div class="relative z-10">
            <h1 class="text-3xl sm:text-4xl font-extrabold text-slate-900 tracking-tight">
                Good morning, {{ $firstName }}.
            </h1>
            <p class="text-slate-500 text-sm sm:text-base mt-1">
                Here's what's happening with your parking today.
            </p>
        </div>

        <div class="hidden md:block absolute -top-4 right-0 h-24 w-auto pointer-events-none select-none opacity-90">
            <img src="{{ asset('images/dashboard-skyline.png') }}" alt="Parking Skyline" class="h-full w-auto object-contain" />
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">
        <!-- LEFT COLUMN -->
        <div class="lg:col-span-7 xl:col-span-8 space-y-6">
            @if(! empty($hasActiveParking) && isset($activeSession) && $activeSession)
                <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-blue-700 via-blue-600 to-sky-500 p-6 sm:p-7 text-white shadow-xl shadow-blue-500/10">
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/20 text-white text-[10px] font-extrabold uppercase tracking-wider mb-3">
                        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                        <span>Currently Parked</span>
                    </div>

                    <h2 class="text-2xl sm:text-3xl font-black text-white tracking-tight mb-0.5">
                        {{ $activeSession->location?->name ?? 'Active Location' }}
                    </h2>
                    <p class="text-xs sm:text-sm text-blue-100 mb-5">
                        {{ $activeSession->location?->city ?? '-' }} · Session {{ $activeSession->session_code }}
                    </p>

                    <div class="bg-white rounded-2xl p-5 sm:p-6 text-slate-800 shadow-xl">
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 pb-5 border-b border-slate-100">
                            <div>
                                <span class="text-[11px] text-slate-400 font-medium block">Vehicle</span>
                                <span class="text-xs sm:text-sm font-bold text-slate-900">{{ $activeSession->plate_number }}</span>
                            </div>
                            <div>
                                <span class="text-[11px] text-slate-400 font-medium block">Entry</span>
                                <span class="text-xs sm:text-sm font-bold text-slate-900">{{ $activeSession->entered_at?->setTimezone('Asia/Jakarta')->format('H:i') }} WIB</span>
                            </div>
                            <div>
                                <span class="text-[11px] text-slate-400 font-medium block">Duration</span>
                                <span class="text-xs sm:text-sm font-bold text-slate-900">{{ (int) ($estimate['duration_minutes'] ?? 0) }} mins</span>
                            </div>
                            <div>
                                <span class="text-[11px] text-slate-400 font-medium block">Slot</span>
                                <span class="text-xs sm:text-sm font-bold text-slate-900">{{ $activeSession->parkingSlot?->slot_code ?? ($activeSession->parkingArea?->name ?? 'Open Area') }}</span>
                            </div>
                        </div>

                        <div class="pt-5 flex items-center justify-between">
                            <div>
                                <span class="text-[11px] font-semibold text-slate-400 block">Estimated Fee (Live)</span>
                                <span class="text-2xl font-black text-blue-600">Rp {{ number_format((int) ($estimate['estimated_fee'] ?? 0), 0, ',', '.') }}</span>
                            </div>
                            <a href="/payment?type=session&ref={{ $activeSession->session_code }}" class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs sm:text-sm shadow-md">
                                Pay Fee →
                            </a>
                        </div>
                    </div>
                </div>
            @else
                <div class="rounded-3xl bg-white border border-slate-200 p-6 sm:p-7 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-xs">
                    <div>
                        <div class="text-xs font-bold uppercase tracking-wider text-blue-600 mb-1">No Active Parking Session</div>
                        <h2 class="text-xl font-black text-slate-900">Ready for your next trip?</h2>
                        <p class="text-xs text-slate-500 mt-1">Search operational parking locations or pre-book a guaranteed slot.</p>
                    </div>
                    <div class="flex gap-2">
                        <a href="/search" class="px-4 py-2.5 rounded-xl bg-blue-600 text-white text-xs font-bold">Find Parking</a>
                        <a href="/reservations" class="px-4 py-2.5 rounded-xl bg-slate-100 text-slate-800 text-xs font-bold">Reserve</a>
                    </div>
                </div>
            @endif

            <!-- QUICK ACTIONS -->
            <div>
                <h3 class="text-sm font-bold text-slate-900 mb-3">Quick Actions</h3>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4">
                    <a href="/search" class="p-4 rounded-2xl bg-blue-50 border-2 border-blue-400 text-center flex flex-col items-center justify-center gap-2">
                        <span class="text-xs font-bold text-blue-700">Find Parking</span>
                    </a>
                    <a href="/parking-map" class="p-4 rounded-2xl bg-white border border-slate-200 text-center flex flex-col items-center justify-center gap-2">
                        <span class="text-xs font-bold text-slate-800">Parking Map</span>
                    </a>
                    <a href="/reservations" class="p-4 rounded-2xl bg-white border border-slate-200 text-center flex flex-col items-center justify-center gap-2">
                        <span class="text-xs font-bold text-slate-800">Reservations</span>
                    </a>
                    <a href="/vehicles" class="p-4 rounded-2xl bg-white border border-slate-200 text-center flex flex-col items-center justify-center gap-2">
                        <span class="text-xs font-bold text-slate-800">My Vehicles</span>
                    </a>
                </div>
            </div>

            <!-- PARKING NEAR YOU -->
            <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm p-6">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-sm font-bold text-slate-900">Operational Parking Locations</h3>
                    <a href="/search" class="text-xs font-semibold text-blue-600 hover:text-blue-700">View all</a>
                </div>
                <div class="space-y-3">
                    @forelse(($nearbyLocations ?? []) as $loc)
                        <a href="/location-detail?id={{ $loc['id'] }}" class="flex items-center justify-between p-3 rounded-2xl hover:bg-slate-50 border border-slate-100 transition-all">
                            <div class="flex items-center gap-3.5">
                                <img src="{{ $loc['photo_url'] ?? asset('images/mall-xyz.jpg') }}" alt="{{ $loc['name'] }}" class="w-14 h-12 rounded-xl object-cover" />
                                <div>
                                    <h4 class="text-sm font-bold text-slate-900">{{ $loc['name'] }}</h4>
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        {{ $loc['city'] }} · <span class="text-emerald-600 font-semibold">{{ $loc['available_slots'] }} slots available</span>
                                    </div>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-bold text-slate-900">{{ $loc['formatted_starting_rate'] }}</div>
                                <div class="text-[10px] text-slate-400">per hour</div>
                            </div>
                        </a>
                    @empty
                        <p class="text-xs text-slate-500">No operational parking locations registered yet.</p>
                    @endforelse
                </div>
            </div>

            <!-- STATS STRIP -->
            <div class="bg-gradient-to-r from-blue-50/80 via-slate-50 to-indigo-50/60 rounded-2xl p-4 sm:p-5 border border-blue-100/80 flex items-center justify-between">
                <div class="flex items-center gap-8 divide-x divide-slate-200/80">
                    <div>
                        <div class="text-lg font-black text-slate-900">{{ (int) ($stats['locations_count'] ?? 0) }}</div>
                        <div class="text-[10px] font-semibold text-slate-500">Operational Locations</div>
                    </div>
                    <div class="pl-8">
                        <div class="text-lg font-black text-slate-900">{{ (int) ($stats['active_sessions_count'] ?? 0) }}</div>
                        <div class="text-[10px] font-semibold text-slate-500">Active Sessions</div>
                    </div>
                    <div class="pl-8">
                        <div class="text-lg font-black text-slate-900">{{ (int) ($stats['users_count'] ?? 0) }}</div>
                        <div class="text-[10px] font-semibold text-slate-500">Registered Users</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT COLUMN -->
        <div class="lg:col-span-5 xl:col-span-4 space-y-6">
            <!-- UPCOMING RESERVATION WIDGET -->
            <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm p-6">
                <div class="flex items-center justify-between text-xs font-bold text-slate-900 mb-3">
                    <span>Upcoming Reservation</span>
                    <a href="/reservations" class="text-blue-600 hover:underline">Manage</a>
                </div>
                @if(isset($upcomingReservation) && $upcomingReservation)
                    <div class="p-3.5 rounded-2xl bg-blue-50/60 border border-blue-100 space-y-1.5 text-xs">
                        <div class="font-bold text-slate-900">{{ $upcomingReservation->reservation_code }} · {{ $upcomingReservation->location?->name ?? 'Location' }}</div>
                        <div class="text-slate-600">{{ $upcomingReservation->plate_number }} · {{ $upcomingReservation->scheduled_start_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</div>
                        <div class="flex items-center justify-between pt-1">
                            <span class="px-2 py-0.5 rounded bg-blue-100 text-blue-700 font-bold uppercase text-[10px]">{{ $upcomingReservation->status?->value ?? $upcomingReservation->status }}</span>
                            @if(! $upcomingReservation->isPaid())
                                <a href="/payment?type=reservation&ref={{ $upcomingReservation->reservation_code }}" class="font-bold text-blue-600 hover:underline">Pay Now →</a>
                            @else
                                <a href="/reservations" class="font-bold text-emerald-600 hover:underline">View QR →</a>
                            @endif
                        </div>
                    </div>
                @else
                    <p class="text-xs text-slate-500 mb-3">No upcoming reservation. Pre-book a parking slot ahead of arrival.</p>
                    <a href="/reservations" class="inline-flex px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50">Explore Reservations →</a>
                @endif
            </div>

            <!-- YOUR VEHICLES -->
            <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm p-6">
                <div class="flex items-center justify-between mb-4">
                    <span class="text-xs font-bold text-slate-900">Your Vehicles</span>
                    <a href="/vehicles" class="text-xs font-semibold text-blue-600 hover:text-blue-700">Manage</a>
                </div>
                @if($primaryVehicle)
                    <div class="flex items-center justify-between p-3.5 rounded-2xl bg-slate-50/70 border border-slate-100">
                        <div>
                            <h5 class="text-sm font-bold text-slate-900">{{ trim(($primaryVehicle->brand ?? '') . ' ' . ($primaryVehicle->model ?? '')) ?: 'Vehicle' }}</h5>
                            <span class="text-xs text-slate-500 font-mono">{{ $primaryVehicle->plate_number }}</span>
                        </div>
                        <span class="text-[10px] font-extrabold uppercase px-2 py-0.5 rounded bg-blue-50 text-blue-600 border border-blue-100">
                            {{ $primaryVehicle->is_default ? 'DEFAULT' : strtoupper((string) $primaryVehicle->vehicle_type) }}
                        </span>
                    </div>
                @else
                    <p class="text-xs text-slate-500">No vehicles registered yet. <a href="/vehicles" class="text-blue-600 font-bold underline">Add vehicle</a></p>
                @endif
            </div>

            <!-- RECENT ALERTS -->
            <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm p-6">
                <div class="flex items-center justify-between mb-4">
                    <span class="text-xs font-bold text-slate-900">Recent Alerts</span>
                    <a href="/notifications" class="text-xs font-semibold text-blue-600 hover:text-blue-700">View all</a>
                </div>
                <div class="space-y-3">
                    @forelse(($alerts ?? collect()) as $alert)
                        <div class="text-xs">
                            <div class="font-bold text-slate-900">{{ $alert->title }}</div>
                            <p class="text-[11px] text-slate-500">{{ $alert->message }}</p>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500">No notifications yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
