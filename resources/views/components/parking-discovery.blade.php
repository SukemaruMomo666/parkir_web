@props([
    'isAuthenticated' => false,
    'locationsData' => [],
    'cities' => [],
    'filters' => [],
    'defaultVehicle' => null,
    'updatedAt' => null,
])

@php
    $items = collect($locationsData);
    $firstItem = $items->first();
    $pollingSeconds = (int) config('reservation.polling_interval_seconds', 15);
    $updatedIso = $updatedAt ?? now()->toIso8601String();
@endphp

<!-- LEAFLET CSS & JS -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin=""/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>

<!-- SEARCH HERO BANNER -->
<section class="relative bg-gradient-to-r from-blue-50/50 via-slate-50/30 to-blue-50/60 pt-6 pb-20 overflow-hidden border-b border-slate-100">
    <svg width="0" height="0" class="absolute">
        <defs>
            <clipPath id="search-banner-curve" clipPathUnits="objectBoundingBox">
                <path d="M 0.22,0 C 0.12,0.16 0,0.32 0,0.50 C 0,0.68 0.08,0.82 0.25,0.91 C 0.42,0.98 0.65,1 1,1 L 1,0 Z" />
            </clipPath>
        </defs>
    </svg>

    <div class="hidden lg:block absolute top-0 right-0 bottom-0 w-[50%] xl:w-[48%] pointer-events-none">
        <div class="w-full h-full bg-slate-900 shadow-xl relative overflow-hidden" style="clip-path: url(#search-banner-curve);">
            <img src="{{ asset('images/parking-header.jpg') }}" alt="NusaPark Parking Facility" class="w-full h-full object-cover object-center scale-105" />
            <div class="absolute inset-0 bg-gradient-to-t from-slate-950/40 via-transparent to-transparent"></div>
        </div>
    </div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div class="max-w-xl">
            <div class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-blue-50 border border-blue-200/80 text-blue-600 text-xs font-semibold mb-3.5 shadow-sm">
                <svg class="w-3.5 h-3.5 text-blue-600" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"/>
                </svg>
                Find Parking
            </div>

            <h1 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold text-slate-900 tracking-tight leading-tight">
                Find Parking <span class="text-blue-600">Near You</span>
            </h1>

            <p class="mt-3 text-slate-500 text-sm sm:text-base leading-relaxed max-w-lg">
                Discover real-time parking slot availability, compare tariffs, and reserve your spot directly from NusaPark database.
            </p>

            @if($isAuthenticated && $defaultVehicle)
                <div class="mt-4 inline-flex items-center gap-2 bg-white/90 backdrop-blur-sm px-3.5 py-1.5 rounded-full border border-slate-200 text-xs shadow-sm">
                    <span class="text-slate-500">Parking for</span>
                    <span class="font-bold text-slate-800">{{ trim(($defaultVehicle->brand ?? '') . ' ' . ($defaultVehicle->model ?? '')) ?: 'Vehicle' }} · {{ $defaultVehicle->plate_number }}</span>
                    <a href="/vehicles" class="text-blue-600 hover:text-blue-700 font-semibold ml-1">Change</a>
                </div>
            @endif
        </div>
    </div>
</section>

<!-- FLOATING OMNIBOX / SEARCH & FILTER BAR -->
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 -mt-10 relative z-30 mb-8">
    <form method="GET" action="{{ $isAuthenticated ? '/app/search' : '/search' }}" id="searchFilterForm" class="bg-white rounded-3xl p-4 sm:p-5 border border-slate-100 shadow-[0_12px_40px_rgba(0,0,0,0.06)] space-y-4">
        <div class="flex flex-col sm:flex-row items-center gap-3">
            <div class="relative flex-1 w-full" id="searchInputWrapper">
                <div class="flex items-center gap-3 px-4 py-3 rounded-2xl bg-slate-50/80 border border-slate-200/90 focus-within:border-blue-500 focus-within:bg-white focus-within:ring-2 focus-within:ring-blue-500/10 transition-all">
                    <svg class="w-5 h-5 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" name="q" id="searchInput" value="{{ $filters['q'] ?? '' }}" placeholder="Search location name, address, or city..." class="w-full bg-transparent text-sm text-slate-800 placeholder-slate-400 focus:outline-none" autocomplete="off" />
                </div>
            </div>

            <input type="hidden" name="lat" id="latInput" value="{{ $filters['lat'] ?? '' }}" />
            <input type="hidden" name="lng" id="lngInput" value="{{ $filters['lng'] ?? '' }}" />

            <button type="button" id="locationBtn" class="w-full sm:w-auto px-5 py-3 rounded-2xl bg-blue-50/80 hover:bg-blue-100/80 text-blue-600 border border-blue-100/90 font-semibold text-xs flex items-center justify-center gap-2 transition-all whitespace-nowrap">
                <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><polygon points="3 11 22 2 13 21 11 13 3 11"/></svg>
                <span id="locationText">Use my location</span>
            </button>

            <button type="submit" class="w-full sm:w-auto px-5 py-3 rounded-2xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs shadow-sm transition-all whitespace-nowrap">
                Search Parking
            </button>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 text-xs">
            <select name="city" onchange="this.form.submit()" class="px-3.5 py-2 rounded-full bg-slate-100 text-slate-700 font-semibold border border-slate-200">
                <option value="all">All Cities</option>
                @foreach($cities as $c)
                    <option value="{{ $c }}" {{ ($filters['city'] ?? '') === $c ? 'selected' : '' }}>{{ $c }}</option>
                @endforeach
            </select>

            <select name="vehicle_category" onchange="this.form.submit()" class="px-3.5 py-2 rounded-full bg-slate-100 text-slate-700 font-semibold border border-slate-200">
                <option value="all">All Vehicles</option>
                <option value="car" {{ ($filters['vehicle_category'] ?? '') === 'car' ? 'selected' : '' }}>Car</option>
                <option value="motorcycle" {{ ($filters['vehicle_category'] ?? '') === 'motorcycle' ? 'selected' : '' }}>Motorcycle</option>
                <option value="suv" {{ ($filters['vehicle_category'] ?? '') === 'suv' ? 'selected' : '' }}>SUV / MPV</option>
                <option value="ev" {{ ($filters['vehicle_category'] ?? '') === 'ev' ? 'selected' : '' }}>EV</option>
            </select>

            <label class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full font-semibold cursor-pointer {{ !empty($filters['available_only']) ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700' }}">
                <input type="checkbox" name="available_only" value="1" onchange="this.form.submit()" {{ !empty($filters['available_only']) ? 'checked' : '' }} class="hidden" />
                <span>Available Now</span>
            </label>

            <select name="facilities" onchange="this.form.submit()" class="px-3.5 py-2 rounded-full bg-slate-100 text-slate-700 font-semibold border border-slate-200">
                <option value="">All Facilities</option>
                <option value="reservation" {{ ($filters['facilities'] ?? '') === 'reservation' ? 'selected' : '' }}>Supports Reservation</option>
                <option value="anpr" {{ ($filters['facilities'] ?? '') === 'anpr' ? 'selected' : '' }}>ANPR Gate</option>
                <option value="ev_charging" {{ ($filters['facilities'] ?? '') === 'ev_charging' ? 'selected' : '' }}>EV Charging</option>
                <option value="24_hours" {{ ($filters['facilities'] ?? '') === '24_hours' ? 'selected' : '' }}>24 Hours</option>
            </select>
        </div>
    </form>
</div>

<!-- MAIN TWO-COLUMN DISCOVERY CONTENT -->
<main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-16">
    <div class="flex flex-col lg:flex-row gap-8 items-start">
        <!-- LEFT: PARKING RESULTS LIST -->
        <div class="w-full lg:w-[48%] xl:w-[46%] space-y-4">
            <div class="flex items-center justify-between pb-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">
                        {{ !empty($filters['city']) && $filters['city'] !== 'all' ? 'Parking in ' . $filters['city'] : 'Operational Parking Locations' }}
                    </h2>
                    <p class="text-xs text-slate-500" id="resultCountText">
                        {{ $items->count() }} location(s) found · Synced (polling) <span id="pollUpdatedAt">{{ \Carbon\Carbon::parse($updatedIso)->setTimezone('Asia/Jakarta')->format('H:i:s') }} WIB</span>
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <label for="sortSelect" class="text-xs text-slate-500 font-medium">Sort:</label>
                    <select id="sortSelect" onchange="const u=new URL(window.location); u.searchParams.set('sort', this.value); window.location=u;" class="bg-white border border-slate-200 text-xs font-semibold text-slate-700 rounded-xl px-3 py-1.5 shadow-sm cursor-pointer">
                        <option value="name_asc" {{ ($filters['sort'] ?? 'name_asc') === 'name_asc' ? 'selected' : '' }}>Name A–Z</option>
                        <option value="nearest" {{ ($filters['sort'] ?? '') === 'nearest' ? 'selected' : '' }}>Nearest</option>
                        <option value="available" {{ ($filters['sort'] ?? '') === 'available' ? 'selected' : '' }}>Most Available</option>
                        <option value="lowest_price" {{ ($filters['sort'] ?? '') === 'lowest_price' ? 'selected' : '' }}>Lowest Price</option>
                    </select>
                </div>
            </div>

            <div class="space-y-4" id="cardsList">
                @forelse($items as $loc)
                    @php
                        $availSlots = (int) ($loc['available_slots'] ?? 0);
                        $badgeColor = $availSlots > 5 ? 'text-emerald-600 bg-emerald-50' : ($availSlots > 0 ? 'text-amber-700 bg-amber-50' : 'text-rose-700 bg-rose-50');
                        $badgeText = $availSlots > 5 ? 'Available' : ($availSlots > 0 ? 'Limited' : 'Full');
                    @endphp
                    <div class="parking-card bg-white rounded-3xl p-4 sm:p-5 border border-slate-200/90 shadow-sm hover:shadow-md hover:border-blue-300 transition-all cursor-pointer relative"
                         id="card-{{ $loc['id'] }}"
                         data-id="{{ $loc['id'] }}"
                         onclick="selectLocationCard({{ $loc['id'] }})">
                        <div class="flex flex-col sm:flex-row gap-4 items-start">
                            <div class="relative w-full sm:w-44 h-32 rounded-2xl overflow-hidden bg-slate-100 shrink-0 border border-slate-100">
                                <img src="{{ $loc['photo_url'] ?? asset('images/mall-xyz.jpg') }}" alt="{{ $loc['name'] }}" class="w-full h-full object-cover" />
                                @if($loc['supports_reservation'])
                                    <div class="absolute top-2.5 left-2.5 inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-blue-600 text-[10px] font-bold text-white shadow-sm">
                                        RESERVABLE
                                    </div>
                                @endif
                            </div>

                            <div class="flex-1 w-full space-y-2">
                                <div>
                                    <h3 class="text-base sm:text-lg font-bold text-slate-900 leading-snug">{{ $loc['name'] }}</h3>
                                    <p class="text-[11px] text-slate-500 line-clamp-1">{{ $loc['address'] }}</p>
                                    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-xs text-slate-500 mt-1">
                                        <span class="text-slate-700 font-medium">{{ $loc['city'] }}</span>
                                        @if($loc['distance_km'] !== null)
                                            <span>•</span>
                                            <span class="font-semibold text-blue-600">{{ number_format($loc['distance_km'], 1) }} km</span>
                                        @endif
                                        <span>•</span>
                                        <span>{{ $loc['operating_hours'] }}</span>
                                        <span>•</span>
                                        <span class="{{ $loc['is_open_now'] ? 'text-emerald-600 font-semibold' : 'text-amber-600 font-semibold' }}">
                                            {{ $loc['is_open_now'] ? 'Open Now' : 'Closed Schedule' }}
                                        </span>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-2 text-xs pt-1">
                                    <div class="inline-flex items-center gap-1.5 text-xs font-semibold {{ $badgeColor }} px-2.5 py-1 rounded-lg">
                                        <span data-slot-count="{{ $loc['id'] }}">{{ $badgeText }} · {{ $availSlots }} slots available</span>
                                    </div>
                                    <div class="text-xs font-extrabold text-slate-800">
                                        {{ $loc['formatted_starting_rate'] }}<span class="font-normal text-slate-500">/hr</span>
                                    </div>
                                </div>

                                @if(!empty($loc['facilities']))
                                    <div class="flex flex-wrap gap-1.5 pt-0.5">
                                        @foreach(array_slice($loc['facilities'], 0, 3) as $fac)
                                            <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[10px] font-semibold">{{ $fac }}</span>
                                        @endforeach
                                    </div>
                                @endif

                                <div class="flex items-center gap-2 pt-2">
                                    <a href="/location-detail?id={{ $loc['id'] }}" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs shadow-sm transition-all" onclick="event.stopPropagation();">
                                        View Detail
                                    </a>
                                    @if($loc['supports_reservation'])
                                        <a href="/reservations?location_id={{ $loc['id'] }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-blue-600 font-semibold text-xs border border-blue-200 transition-all" onclick="event.stopPropagation();">
                                            Reserve
                                        </a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="bg-white rounded-3xl p-8 border border-slate-200 text-center space-y-2">
                        <h3 class="text-base font-bold text-slate-900">No Matching Parking Locations Found</h3>
                        <p class="text-xs text-slate-500">Try clearing filters or broadening your search query.</p>
                    </div>
                @endforelse
            </div>
        </div>

        <!-- RIGHT: INTERACTIVE MAP -->
        <div class="w-full lg:w-[52%] xl:w-[54%] rounded-3xl overflow-hidden shadow-lg border border-slate-200 relative min-h-[540px] lg:min-h-[620px] sticky top-28 bg-slate-100">
            <div id="interactiveMap" class="w-full h-full z-10" style="height: 620px; min-height: 540px; width: 100%;"></div>

            @if($firstItem)
            <div id="mapFloatingCard" class="absolute bottom-6 left-6 right-6 bg-white rounded-3xl p-4 sm:p-5 border border-slate-200 shadow-2xl z-30">
                <div class="flex flex-col sm:flex-row gap-4 items-center">
                    <div class="w-full sm:w-28 h-20 rounded-2xl overflow-hidden bg-slate-100 shrink-0 border border-slate-100">
                        <img id="popupImage" src="{{ $firstItem['photo_url'] ?? asset('images/mall-xyz.jpg') }}" alt="{{ $firstItem['name'] }}" class="w-full h-full object-cover" />
                    </div>
                    <div class="flex-1 w-full space-y-1">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <h4 id="popupTitle" class="text-base font-bold text-slate-900 leading-snug">{{ $firstItem['name'] }}</h4>
                                <p id="popupSubtitle" class="text-xs text-slate-500">{{ $firstItem['city'] }} · {{ $firstItem['operating_hours'] }}</p>
                            </div>
                            <div id="popupPrice" class="text-sm font-extrabold text-slate-900">{{ $firstItem['formatted_starting_rate'] }}</div>
                        </div>
                        <div class="flex items-center gap-2 pt-2">
                            <a id="popupViewBtn" href="/location-detail?id={{ $firstItem['id'] }}" class="flex-1 text-center py-2 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs shadow-sm">
                                View Parking →
                            </a>
                            <a id="popupReserveBtn" href="/reservations?location_id={{ $firstItem['id'] }}" class="py-2 px-4 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 font-semibold text-xs">
                                Reserve
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            @endif
        </div>
    </div>
</main>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const rawLocations = @json($items->values()->all());
        const mappable = rawLocations.filter(l => l.coordinates && typeof l.coordinates.lat === 'number' && typeof l.coordinates.lng === 'number');
        const center = mappable.length > 0 ? [mappable[0].coordinates.lat, mappable[0].coordinates.lng] : [-6.235, 106.820];

        const map = L.map('interactiveMap', { zoomControl: true, center: center, zoom: 13 });
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 19
        }).addTo(map);
        setTimeout(() => map.invalidateSize(), 150);

        const markers = {};
        mappable.forEach(loc => {
            const icon = L.divIcon({
                html: `<div class="w-9 h-9 rounded-full bg-blue-600 text-white font-bold text-xs flex items-center justify-center shadow-lg border-2 border-white">P</div>`,
                className: 'custom-pin-icon',
                iconSize: [36, 36],
                iconAnchor: [18, 18]
            });
            const m = L.marker([loc.coordinates.lat, loc.coordinates.lng], { icon }).addTo(map);
            m.on('click', () => selectLocationCard(loc.id));
            markers[loc.id] = m;
        });

        window.selectLocationCard = function(id) {
            const loc = rawLocations.find(l => l.id === id);
            if (!loc) return;
            if (loc.coordinates) {
                map.flyTo([loc.coordinates.lat, loc.coordinates.lng], 15, { duration: 0.7 });
            }
            const t = document.getElementById('popupTitle');
            const s = document.getElementById('popupSubtitle');
            const p = document.getElementById('popupPrice');
            const img = document.getElementById('popupImage');
            const viewBtn = document.getElementById('popupViewBtn');
            const resBtn = document.getElementById('popupReserveBtn');
            if (t) t.textContent = loc.name;
            if (s) s.textContent = `${loc.city} · ${loc.operating_hours}`;
            if (p) p.textContent = loc.formatted_starting_rate;
            if (img && loc.photo_url) img.src = loc.photo_url;
            if (viewBtn) viewBtn.href = `/location-detail?id=${loc.id}`;
            if (resBtn) resBtn.href = `/reservations?location_id=${loc.id}`;
        };

        const locBtn = document.getElementById('locationBtn');
        if (locBtn && navigator.geolocation) {
            locBtn.addEventListener('click', () => {
                navigator.geolocation.getCurrentPosition((pos) => {
                    document.getElementById('latInput').value = pos.coords.latitude.toFixed(6);
                    document.getElementById('lngInput').value = pos.coords.longitude.toFixed(6);
                    document.getElementById('searchFilterForm').submit();
                });
            });
        }

        // Efficient polling refresh for availability counts
        setInterval(async () => {
            try {
                const res = await fetch('/api/public/parking/locations' + window.location.search, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const json = await res.json();
                (json.data || []).forEach(item => {
                    const el = document.querySelector(`[data-slot-count="${item.id}"]`);
                    if (el) {
                        const cnt = item.available_slots ?? 0;
                        const label = cnt > 5 ? 'Available' : (cnt > 0 ? 'Limited' : 'Full');
                        el.textContent = `${label} · ${cnt} slots available`;
                    }
                });
                const ts = document.getElementById('pollUpdatedAt');
                if (ts) ts.textContent = new Date().toLocaleTimeString('id-ID') + ' WIB';
            } catch (e) {}
        }, {{ $pollingSeconds }} * 1000);
    });
</script>
