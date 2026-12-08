<x-layouts.vendor activeNav="reservations" title="Reservations Management - NusaPark Vendor Portal">
    @php
        $updatedFormatted = \Carbon\Carbon::parse($updatedAt ?? now())->setTimezone('Asia/Jakarta')->format('d M Y, H:i:s');
    @endphp

    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-black text-slate-900 tracking-tight">Reservations Management</h1>
                <p class="text-xs text-slate-500 mt-1">
                    Monitor incoming bookings, slot holds, payment statuses, and operator check-ins · Polling synced: <span id="vendorRsvPollAt">{{ $updatedFormatted }}</span>
                </p>
            </div>
        </div>

        @if(session('success'))
            <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold">
                @foreach($errors->all() as $err)
                    <div>{{ $err }}</div>
                @endforeach
            </div>
        @endif

        <!-- KPI Strip -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white rounded-2xl border border-slate-200 p-4">
                <div class="text-xs font-semibold text-slate-500">Total Reservations</div>
                <div class="text-2xl font-black text-slate-900 mt-1" id="kpiTotal">{{ $kpis['total'] ?? 0 }}</div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4">
                <div class="text-xs font-semibold text-slate-500">Confirmed & Paid</div>
                <div class="text-2xl font-black text-emerald-600 mt-1" id="kpiConfirmed">{{ $kpis['confirmed'] ?? 0 }}</div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4">
                <div class="text-xs font-semibold text-slate-500">Awaiting Payment</div>
                <div class="text-2xl font-black text-amber-600 mt-1">{{ $kpis['awaiting_payment'] ?? 0 }}</div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4">
                <div class="text-xs font-semibold text-slate-500">Checked In</div>
                <div class="text-2xl font-black text-blue-600 mt-1" id="kpiCheckedIn">{{ $kpis['checked_in'] ?? 0 }}</div>
            </div>
        </div>

        <!-- Filters -->
        <form method="GET" action="/vendor/reservations" class="bg-white rounded-2xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-6 gap-3 text-xs">
            <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search code or plate..." class="sm:col-span-2 px-3 py-2 rounded-xl border border-slate-200 bg-slate-50" />
            <select name="facility" class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                <option value="all">All Locations</option>
                @foreach(($facilities ?? []) as $fac)
                    <option value="{{ $fac['id'] }}" {{ (string) ($filters['facility'] ?? '') === (string) $fac['id'] ? 'selected' : '' }}>{{ $fac['name'] }}</option>
                @endforeach
            </select>
            <select name="status" class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                <option value="all">All Statuses</option>
                @foreach(['awaiting_payment', 'confirmed', 'checked_in', 'completed', 'expired', 'cancelled', 'no_show'] as $st)
                    <option value="{{ $st }}" {{ ($filters['status'] ?? '') === $st ? 'selected' : '' }}>{{ strtoupper($st) }}</option>
                @endforeach
            </select>
            <input type="date" name="date" value="{{ $filters['date'] ?? '' }}" class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50" />
            <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold">Filter</button>
        </form>

        <!-- Table -->
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider font-bold">
                        <tr>
                            <th class="px-4 py-3">Reservation</th>
                            <th class="px-4 py-3">Driver / Plate</th>
                            <th class="px-4 py-3">Location / Slot</th>
                            <th class="px-4 py-3">Schedule</th>
                            <th class="px-4 py-3">Fee / Payment</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($reservations as $rsv)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 font-bold text-slate-900">
                                    <div>{{ $rsv->reservation_code }}</div>
                                    <div class="text-[10px] font-medium text-slate-400">{{ $rsv->reservation_type }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-800">{{ $rsv->plate_number }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $rsv->user?->name ?? 'Driver' }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-800">{{ $rsv->location?->name ?? '-' }}</div>
                                    <div class="text-[11px] text-slate-500">
                                        {{ $rsv->parkingArea?->name ?? 'Area' }}{{ $rsv->parkingSlot ? ' · ' . $rsv->parkingSlot->slot_code : ' (Capacity)' }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-slate-600">
                                    <div>{{ $rsv->scheduled_start_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i') }}</div>
                                    <div class="text-[11px] text-slate-400">to {{ $rsv->scheduled_end_at?->setTimezone('Asia/Jakarta')->format('H:i') }} WIB</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-900">Rp {{ number_format((int) $rsv->total_amount, 0, ',', '.') }}</div>
                                    <div class="text-[10px] uppercase font-bold text-slate-500">{{ $rsv->payment_status }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-blue-50 text-blue-700">
                                        {{ $rsv->status?->value ?? $rsv->status }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right space-x-1 whitespace-nowrap">
                                    @if(!empty($canManageSessions) && $rsv->status === \App\Enums\ReservationStatus::Confirmed)
                                        <form method="POST" action="{{ route('vendor.reservations.check-in', $rsv->id) }}" class="inline">
                                            @csrf
                                            <input type="hidden" name="force_override" value="1" />
                                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-bold text-[11px]">Check In</button>
                                        </form>
                                    @endif
                                    @if(!empty($canManageSessions) && $rsv->status->isCancellable())
                                        <form method="POST" action="{{ route('vendor.reservations.cancel', $rsv->id) }}" class="inline">
                                            @csrf
                                            <input type="hidden" name="cancellation_reason" value="Cancelled by vendor operator." />
                                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 font-bold text-[11px]">Cancel</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-slate-500">No reservations found for the selected criteria.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($reservations->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $reservations->links() }}
                </div>
            @endif
        </div>
    </div>

    <script>
        setInterval(async () => {
            try {
                const res = await fetch('/api/vendor/reservations/poll', { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const json = await res.json();
                if (json.kpis) {
                    document.getElementById('kpiTotal').textContent = json.kpis.total ?? 0;
                    document.getElementById('kpiConfirmed').textContent = json.kpis.confirmed ?? 0;
                    document.getElementById('kpiCheckedIn').textContent = json.kpis.checked_in ?? 0;
                }
                document.getElementById('vendorRsvPollAt').textContent = new Date().toLocaleTimeString('id-ID') + ' WIB';
            } catch (e) {}
        }, {{ (int) config('reservation.polling_interval_seconds', 15) }} * 1000);
    </script>
</x-layouts.vendor>
