import React, { useState } from 'react';
import { RefreshCw, ShieldCheck } from 'lucide-react';
import { EmptyState } from '../components/EmptyState';
import { ErrorBanner } from '../components/ErrorBanner';
import { StatusBadge } from '../components/StatusBadge';
import { usePolling } from '../hooks/usePolling';
import { EventService } from '../services/EventService';
import { useSettings } from '../stores/SettingsContext';
import { formatDateTime } from '../utils/formatters';

const EVENT_CATEGORIES = [
  { value: 'all', label: 'Semua Kategori' },
  { value: 'system', label: 'System' },
  { value: 'iot', label: 'Device (IoT)' },
  { value: 'gate', label: 'Gate' },
  { value: 'vehicle', label: 'ANPR / Vehicle' },
  { value: 'payment', label: 'Payment' },
  { value: 'parking', label: 'Parking Session' },
  { value: 'security', label: 'Security' },
  { value: 'maintenance', label: 'Network / Maintenance' },
];

export const EventLogsPage: React.FC = () => {
  const { settings } = useSettings();
  const [category, setCategory] = useState('all');
  const [severity, setSeverity] = useState('all');
  const [eventTypeSearch, setEventTypeSearch] = useState('');

  const { data, loading, error, isNetworkError, refresh } = usePolling(
    () =>
      EventService.listSystemEvents({
        category,
        priority: severity,
        event_type: eventTypeSearch.trim().toUpperCase() || undefined,
      }),
    [category, severity, eventTypeSearch],
    settings.pollingIntervalSeconds
  );

  const events = data?.data ?? [];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2.5 rounded-xl border border-slate-800 bg-slate-900/70 p-3">
        <div className="flex flex-wrap items-center gap-2">
          <input
            type="text"
            value={eventTypeSearch}
            onChange={(e) => setEventTypeSearch(e.target.value)}
            placeholder="Cari Event Type (mis. GATE_ERROR)"
            className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-100"
          />
          <select
            aria-label="Filter Kategori Event"
            value={category}
            onChange={(e) => setCategory(e.target.value)}
            className="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200"
          >
            {EVENT_CATEGORIES.map((c) => (
              <option key={c.value} value={c.value}>{c.label}</option>
            ))}
          </select>
          <select
            aria-label="Filter Severity Event"
            value={severity}
            onChange={(e) => setSeverity(e.target.value)}
            className="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200"
          >
            <option value="all">Semua Severity</option>
            <option value="info">Info</option>
            <option value="success">Success</option>
            <option value="warning">Warning</option>
            <option value="critical">Critical</option>
          </select>
        </div>

        <div className="flex items-center gap-2">
          <span className="inline-flex items-center gap-1 rounded-md bg-slate-950 px-2.5 py-1 text-[11px] text-slate-400">
            <ShieldCheck className="h-3.5 w-3.5 text-emerald-400" />
            Read-Only Audit Trail
          </span>
          <button
            type="button"
            onClick={() => void refresh(false)}
            className="inline-flex items-center gap-1 rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-semibold text-slate-200 hover:bg-slate-700"
          >
            <RefreshCw className={`h-3.5 w-3.5 ${loading ? 'animate-spin' : ''}`} />
            Refresh
          </button>
        </div>
      </div>

      {error ? (
        <ErrorBanner message={error} isNetworkError={isNetworkError} onRetry={() => void refresh(false)} />
      ) : null}

      {events.length === 0 && !loading ? (
        <EmptyState
          title="Tidak Ada Event Log"
          description="Belum ada catatan event sistem untuk filter yang dipilih."
        />
      ) : (
        <div className="overflow-x-auto rounded-xl border border-slate-800 bg-slate-900/70">
          <table className="w-full text-left text-xs">
            <thead className="border-b border-slate-800 bg-slate-900 text-[11px] uppercase text-slate-400">
              <tr>
                <th className="px-4 py-3">Waktu</th>
                <th className="px-4 py-3">Event Type</th>
                <th className="px-4 py-3">Kategori</th>
                <th className="px-4 py-3">Severity</th>
                <th className="px-4 py-3">Sumber</th>
                <th className="px-4 py-3">Lokasi / Detail</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {events.map((ev) => (
                <tr key={ev.id}>
                  <td className="px-4 py-2.5 text-slate-400">{formatDateTime(ev.occurred_at ?? ev.created_at)}</td>
                  <td className="px-4 py-2.5 font-mono font-semibold text-slate-100">{ev.event_type}</td>
                  <td className="px-4 py-2.5 text-slate-300">{ev.category}</td>
                  <td className="px-4 py-2.5"><StatusBadge status={ev.priority} /></td>
                  <td className="px-4 py-2.5 font-mono text-slate-400">{ev.source}</td>
                  <td className="max-w-xs truncate px-4 py-2.5 text-slate-300">
                    {String(ev.payload?.location_name ?? ev.location_id ?? 'Global')} —{' '}
                    {String(ev.payload?.message ?? ev.last_error ?? ev.related_id ?? '—')}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
};
