<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Explore Parking Locations - NusaPark</title>
    <meta name="description" content="Discover connected NusaPark parking locations across cities and destinations in Indonesia.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white text-slate-800 font-sans antialiased selection:bg-blue-600 selection:text-white min-h-screen flex flex-col">
    @php
        $items = collect($locationsData ?? []);
        $citiesList = collect($cities ?? []);
        $totalLocations = (int) ($searchMeta['total'] ?? $items->count());
        $totalSlots = (int) $items->sum(fn ($i) => (int) ($i['availability']['managed_slots'] ?? $i['total_capacity'] ?? 0));
    @endphp

    <x-navbar active="locations" />

    <main class="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-4 pb-20">
        <!-- HERO BANNER -->
        <section class="rounded-[2.5rem] bg-gradient-to-r from-[#0C2444] via-[#0E356A] to-[#1D5EAF] text-white shadow-2xl relative overflow-hidden min-h-[260px] flex items-center">
            <div class="w-full lg:w-[60%] p-8 sm:p-12 z-10 space-y-4">
                <div class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-white/10 border border-white/15 text-blue-200 text-xs font-semibold">
                    Parking Locations
                </div>
                <h1 class="text-3xl sm:text-4xl lg:text-[42px] font-black tracking-tight text-white leading-tight">
                    Explore Parking Locations
                </h1>
                <p class="text-slate-300 text-sm sm:text-base max-w-lg leading-relaxed">
                    Discover connected NusaPark parking locations with live slot counts and transparent tariffs.
                </p>
                <div class="flex flex-wrap items-center gap-6 sm:gap-10 pt-2">
                    <div>
                        <div class="text-xl font-black text-white">{{ $totalLocations }}</div>
                        <div class="text-xs text-slate-300">Locations</div>
                    </div>
                    <div>
                        <div class="text-xl font-black text-white">{{ number_format($totalSlots) }}</div>
                        <div class="text-xs text-slate-300">Managed Slots</div>
                    </div>
                    <div>
                        <div class="text-xl font-black text-white">{{ $citiesList->count() }}</div>
                        <div class="text-xs text-slate-300">Cities</div>
                    </div>
                </div>
            </div>
        </section>

        <!-- SEARCH & FILTER BAR -->
        <form method="GET" action="/locations" class="bg-white rounded-3xl p-5 border border-slate-100 shadow-[0_12px_40px_rgba(0,0,0,0.07)] -mt-8 relative z-20 space-y-4 mb-8">
            <div class="flex flex-col sm:flex-row items-center gap-3">
                <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search mall, building, street, or city..." class="flex-1 w-full px-4 py-3 rounded-2xl bg-slate-50 border border-slate-200 text-sm text-slate-800" />
                <select name="city" class="px-4 py-3 rounded-2xl bg-slate-50 border border-slate-200 text-sm font-semibold text-slate-700">
                    <option value="all">All Cities</option>
                    @foreach($citiesList as $cityName)
                        <option value="{{ $cityName }}" {{ ($filters['city'] ?? '') === $cityName ? 'selected' : '' }}>{{ $cityName }}</option>
                    @endforeach
                </select>
                <select name="sort" class="px-4 py-3 rounded-2xl bg-slate-50 border border-slate-200 text-sm font-semibold text-slate-700">
                    <option value="name_asc" {{ ($filters['sort'] ?? 'name_asc') === 'name_asc' ? 'selected' : '' }}>Sort: Name A–Z</option>
                    <option value="available" {{ ($filters['sort'] ?? '') === 'available' ? 'selected' : '' }}>Most Available</option>
                    <option value="lowest_price" {{ ($filters['sort'] ?? '') === 'lowest_price' ? 'selected' : '' }}>Lowest Price</option>
                </select>
                <button type="submit" class="px-6 py-3 rounded-2xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs shadow-sm">
                    Filter
                </button>
            </div>
        </form>

        <!-- SECTION TITLE -->
        <div class="flex items-center justify-between border-b border-slate-100 pb-4 mb-8">
            <div>
                <h2 class="text-2xl font-black text-slate-900 tracking-tight">{{ $items->count() }} Parking Location(s)</h2>
                <p class="text-xs text-slate-500 mt-0.5">Updated via polling at {{ \Carbon\Carbon::parse($updatedAt ?? now())->setTimezone('Asia/Jakarta')->format('d M Y, H:i:s') }} WIB</p>
            </div>
        </div>

        <!-- 3-COLUMN CARDS GRID -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6" id="locationsContainer">
            @forelse($items as $loc)
                @php
                    $avail = (int) ($loc['available_slots'] ?? 0);
                    $badgeClass = $avail > 5 ? 'bg-emerald-50 text-emerald-700' : ($avail > 0 ? 'bg-amber-50 text-amber-700' : 'bg-rose-50 text-rose-700');
                @endphp
                <div class="loc-card bg-white rounded-3xl border border-slate-200/90 shadow-sm hover:shadow-xl hover:border-blue-300 transition-all duration-300 overflow-hidden flex flex-col justify-between group">
                    <div>
                        <div class="relative w-full aspect-[16/10] overflow-hidden bg-slate-100">
                            <img src="{{ $loc['photo_url'] ?? asset('images/mall-xyz.jpg') }}" alt="{{ $loc['name'] }}" class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105" />
                            @if($loc['supports_reservation'])
                                <div class="absolute top-3.5 left-3.5 px-3 py-1 rounded-full bg-blue-600 text-[11px] font-bold text-white shadow-md">
                                    Reservation Ready
                                </div>
                            @endif
                        </div>

                        <div class="p-5 space-y-3">
                            <div>
                                <h3 class="text-lg font-bold text-slate-900 group-hover:text-blue-600 transition-colors">{{ $loc['name'] }}</h3>
                                <p class="text-xs text-slate-500 mt-0.5">{{ $loc['address'] }}, {{ $loc['city'] }}</p>
                                <div class="flex items-center gap-2 text-xs text-slate-500 mt-1">
                                    <span class="{{ $loc['is_open_now'] ? 'text-emerald-600 font-semibold' : 'text-amber-600 font-semibold' }}">
                                        {{ $loc['is_open_now'] ? 'Open now' : 'Closed now' }} · {{ $loc['operating_hours'] }}
                                    </span>
                                </div>
                            </div>

                            <div>
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg {{ $badgeClass }} text-xs font-semibold">
                                    {{ $avail }} slots available
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-3 pt-3 border-t border-slate-100 text-xs">
                                <div>
                                    <span class="text-slate-400 block">Starting Tariff</span>
                                    <span class="font-extrabold text-slate-800 text-sm">{{ $loc['formatted_starting_rate'] }}<span class="text-xs font-normal text-slate-400">/hr</span></span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block">Facilities</span>
                                    <span class="font-semibold text-slate-700">{{ implode(', ', array_slice($loc['facilities'] ?? [], 0, 2)) ?: 'Standard' }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="p-5 pt-0 grid grid-cols-2 gap-2.5">
                        <a href="/location-detail?id={{ $loc['id'] }}" class="text-center py-2.5 px-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs shadow-sm transition-all flex items-center justify-center">
                            View Parking →
                        </a>
                        @if($loc['supports_reservation'])
                            <a href="/reservations?location_id={{ $loc['id'] }}" class="text-center py-2.5 px-3 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs border border-slate-200 transition-all flex items-center justify-center">
                                Reserve Slot
                            </a>
                        @else
                            <span class="text-center py-2.5 px-3 rounded-xl bg-slate-50 text-slate-400 font-semibold text-xs border border-slate-200 flex items-center justify-center">
                                Walk-In Only
                            </span>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full bg-slate-50 rounded-3xl p-10 text-center border border-slate-200">
                    <h3 class="text-lg font-bold text-slate-900">No Operational Locations Available</h3>
                    <p class="text-sm text-slate-500 mt-1">No parking locations match your criteria right now.</p>
                </div>
            @endforelse
        </div>
    </main>

    <x-footer />
</body>
</html>
