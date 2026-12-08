<x-layouts.vendor activeNav="rates" title="Parking Rates & Tariffs - NusaPark Enterprise">

    @if(session('success'))
    <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-start justify-between gap-3 shadow-xs" role="alert">
        <div class="text-sm font-medium">{{ session('success') }}</div>
        <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 font-bold text-xs">Dismiss</button>
    </div>
    @endif

    @if($errors->any())
    <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 shadow-xs" role="alert">
        <ul class="text-sm list-disc list-inside space-y-0.5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 pb-2 border-b border-[var(--border)]">
        <div>
            <div class="flex items-center gap-2 text-xs text-[var(--text-muted)] font-medium mb-1">
                <span>Vendor Portal</span>
                <span class="text-slate-300">/</span>
                <span>Tariff Engine</span>
                <span class="text-slate-300">/</span>
                <span class="text-[var(--primary)] font-semibold">Parking Rates</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-[var(--text)] tracking-tight">Parking Rates & Tariffs</h1>
            <p class="text-sm text-[var(--text-muted)] mt-1">
                Configure dynamic flat, hourly, or progressive parking rates per location, area, vehicle category, and day schedule with immutable rate history.
            </p>
        </div>

        <button type="button" onclick="document.getElementById('modal-add-rate').classList.remove('hidden')"
                class="px-4 py-2.5 rounded-xl bg-[var(--primary)] hover:bg-slate-800 text-white text-xs font-bold shadow-xs cursor-pointer">
            + Add Parking Rate
        </button>
    </div>

    <!-- Filters -->
    <div class="p-4 rounded-2xl bg-[var(--surface)] border border-[var(--border)] shadow-xs">
        <form method="GET" action="/vendor/parking-rates" class="grid grid-cols-1 sm:grid-cols-5 gap-3">
            <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search tariff name..."
                   class="px-3 py-2 rounded-xl border border-[var(--border)] bg-slate-50 text-xs">

            <select name="location_id" onchange="this.form.submit()" class="px-3 py-2 rounded-xl border border-[var(--border)] bg-slate-50 text-xs font-semibold">
                <option value="all">All Locations</option>
                @foreach($facilities as $f)
                    <option value="{{ $f['id'] }}" {{ ($filters['location_id'] ?? 'all') == $f['id'] ? 'selected' : '' }}>{{ $f['name'] }}</option>
                @endforeach
            </select>

            <select name="vehicle_category" onchange="this.form.submit()" class="px-3 py-2 rounded-xl border border-[var(--border)] bg-slate-50 text-xs font-semibold">
                <option value="all">All Vehicle Categories</option>
                @foreach($vehicleCategories as $k => $lbl)
                    <option value="{{ $k }}" {{ ($filters['vehicle_category'] ?? 'all') === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                @endforeach
            </select>

            <select name="pricing_model" onchange="this.form.submit()" class="px-3 py-2 rounded-xl border border-[var(--border)] bg-slate-50 text-xs font-semibold">
                <option value="all">All Models</option>
                @foreach($pricingModels as $k => $lbl)
                    <option value="{{ $k }}" {{ ($filters['pricing_model'] ?? 'all') === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                @endforeach
            </select>

            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-800 text-white text-xs font-bold">Filter</button>
        </form>
    </div>

    <!-- Rates Table -->
    <div class="bg-[var(--surface)] border border-[var(--border)] rounded-2xl shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
                <thead>
                    <tr class="border-b border-[var(--border)] bg-slate-50 text-[11px] font-bold uppercase text-slate-500">
                        <th class="py-3 px-4">Tariff Name</th>
                        <th class="py-3 px-4">Location & Area</th>
                        <th class="py-3 px-4">Vehicle & Model</th>
                        <th class="py-3 px-4">Fees (IDR)</th>
                        <th class="py-3 px-4">Schedule & Grace</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[var(--border)]">
                    @forelse($rates as $rate)
                    <tr class="hover:bg-slate-50">
                        <td class="py-3.5 px-4">
                            <div class="font-bold text-slate-900">{{ $rate['name'] }}</div>
                            <div class="text-[11px] text-slate-500">History versions: {{ $rate['histories_count'] }}</div>
                        </td>
                        <td class="py-3.5 px-4">
                            <div class="font-semibold text-slate-800">{{ $rate['location_name'] }}</div>
                            <div class="text-[11px] text-slate-500">{{ $rate['area_name'] }}</div>
                        </td>
                        <td class="py-3.5 px-4">
                            <span class="px-2 py-0.5 rounded bg-blue-50 text-[var(--accent)] font-bold">{{ $rate['vehicle_category_label'] }}</span>
                            <div class="text-[11px] text-slate-500 mt-1">{{ $rate['pricing_model_label'] }}</div>
                        </td>
                        <td class="py-3.5 px-4 font-mono">
                            <div>Base: Rp {{ number_format($rate['base_fee'], 0, ',', '.') }}</div>
                            <div>Hourly: Rp {{ number_format($rate['hourly_fee'], 0, ',', '.') }}</div>
                            @if($rate['daily_max_fee'] !== null)
                            <div class="text-slate-500">Max/day: Rp {{ number_format($rate['daily_max_fee'], 0, ',', '.') }}</div>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-[11px]">
                            <div>Grace: {{ $rate['grace_period_minutes'] }} min</div>
                            <div class="text-slate-500">{{ !empty($rate['applicable_days']) ? strtoupper(implode(', ', $rate['applicable_days'])) : 'Every Day' }}</div>
                        </td>
                        <td class="py-3.5 px-4">
                            @if($rate['is_active'])
                                <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold border border-emerald-200">Active</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-bold border border-slate-200">Inactive</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-right space-x-2">
                            <form method="POST" action="/vendor/parking-rates/{{ $rate['id'] }}/status" class="inline">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ $rate['is_active'] ? '0' : '1' }}">
                                <button type="submit" class="px-2.5 py-1 rounded-lg border border-slate-200 text-xs font-semibold hover:bg-slate-100">
                                    {{ $rate['is_active'] ? 'Deactivate' : 'Activate' }}
                                </button>
                            </form>
                            <form method="POST" action="/vendor/parking-rates/{{ $rate['id'] }}" class="inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-2.5 py-1 rounded-lg text-rose-600 hover:bg-rose-50 text-xs font-semibold">Archive</button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="py-10 text-center text-slate-500">No parking rates configured yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Add Rate Modal -->
    <div id="modal-add-rate" class="fixed inset-0 z-50 hidden">
        <div class="fixed inset-0 bg-slate-900/60" onclick="document.getElementById('modal-add-rate').classList.add('hidden')"></div>
        <div class="fixed inset-0 flex items-center justify-center p-4 z-10 overflow-y-auto">
            <div class="bg-[var(--surface)] border border-[var(--border)] rounded-2xl max-w-xl w-full shadow-2xl p-6 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-base font-bold text-slate-900">Create Parking Rate</h3>
                    <button type="button" onclick="document.getElementById('modal-add-rate').classList.add('hidden')" class="text-slate-400">✕</button>
                </div>

                <form method="POST" action="/vendor/parking-rates" class="space-y-3 text-xs">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold mb-1">Location *</label>
                            <select name="location_id" required class="w-full px-3 py-2 rounded-xl border border-[var(--border)]">
                                @foreach($facilities as $f)
                                    <option value="{{ $f['id'] }}">{{ $f['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Parking Area (Optional)</label>
                            <select name="parking_area_id" class="w-full px-3 py-2 rounded-xl border border-[var(--border)]">
                                <option value="">Location-wide Default</option>
                                @foreach($areas as $a)
                                    <option value="{{ $a['id'] }}">{{ $a['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold mb-1">Tariff Name *</label>
                            <input type="text" name="name" required placeholder="e.g. Standard Car Progressive Rate" class="w-full px-3 py-2 rounded-xl border border-[var(--border)]">
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Vehicle Category *</label>
                            <select name="vehicle_category" required class="w-full px-3 py-2 rounded-xl border border-[var(--border)]">
                                @foreach($vehicleCategories as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Pricing Model *</label>
                            <select name="pricing_model" required class="w-full px-3 py-2 rounded-xl border border-[var(--border)]">
                                @foreach($pricingModels as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Base Fee (IDR) *</label>
                            <input type="number" name="base_fee" required value="5000" min="0" class="w-full px-3 py-2 rounded-xl border border-[var(--border)]">
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Hourly Fee (IDR)</label>
                            <input type="number" name="hourly_fee" value="4000" min="0" class="w-full px-3 py-2 rounded-xl border border-[var(--border)]">
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Daily Max Fee (IDR)</label>
                            <input type="number" name="daily_max_fee" value="50000" min="0" class="w-full px-3 py-2 rounded-xl border border-[var(--border)]">
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Grace Period (Minutes)</label>
                            <input type="number" name="grace_period_minutes" value="10" min="0" max="180" class="w-full px-3 py-2 rounded-xl border border-[var(--border)]">
                        </div>
                    </div>

                    <div class="pt-3 flex justify-end gap-2 border-t border-slate-100">
                        <button type="button" onclick="document.getElementById('modal-add-rate').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-200 font-bold">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[var(--primary)] text-white font-bold">Save Tariff</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

</x-layouts.vendor>
