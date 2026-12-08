import React, { useEffect, useState } from 'react';
import { RefreshCw, Trash2 } from 'lucide-react';
import { EmptyState } from '../components/EmptyState';
import { ErrorBanner } from '../components/ErrorBanner';
import { usePolling } from '../hooks/usePolling';
import { EventService } from '../services/EventService';
import { useSettings } from '../stores/SettingsContext';
import type { ApiMonitorRecord } from '../types';
import {
  clearClientApiTelemetry,
  getClientApiTelemetry,
  subscribeApiTelemetry,
} from '../utils/apiTelemetry';
import { formatDateTime } from '../utils/formatters';

export const ApiMonitorPage: React.FC = () => {
  const { settings } = useSettings();
  const [endpointQuery, setEndpointQuery] = useState('');
  const [methodFilter, setMethodFilter] = useState('ALL');
  const [statusFilter, setStatusFilter] = useState('');
  const [deviceTypeFilter, setDeviceTypeFilter] = useState('');
  const [clientTelemetry, setClientTelemetry] = useState<ApiMonitorRecord[]>(() =>
    getClientApiTelemetry()
  );

  useEffect(() => {
    return subscribeApiTelemetry(() => {
      setClientTelemetry(getClientApiTelemetry());
    });
  }, []);

  const { data, loading, error, isNetworkError, refresh } = usePolling(
    () =>
      EventService.listApiMonitor({
        q: endpointQuery,
        method: methodFilter,
        status_code: statusFilter,
        device_type: deviceTypeFilter,
      }),
    [endpointQuery, methodFilter, statusFilter, deviceTypeFilter],
    settings.pollingIntervalSeconds
  );

  const combined: ApiMonitorRecord[] = [
    ...clientTelemetry.filter((c) => {
      if (endpointQuery && !c.endpoint.toLowerCase().includes(endpointQuery.toLowerCase())) return false;
      if (methodFilter !== 'ALL' && c.method !== methodFilter) return false;
      if (statusFilter && String(c.status_code) !== statusFilter) return false;
      if (deviceTypeFilter && c.device_type !== deviceTypeFilter) return false;
      return true;
    }),
    ...(data?.data ?? []),
  ];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2.5 rounded-xl border border-slate-800 bg-slate-900/70 p-3">
        <div className="flex flex-wrap items-center gap-2">
          <input
            type="text"
            value={endpointQuery}
            onChange={(e) => setEndpointQuery(e.target.value)}
            placeholder="Filter endpoint..."
            className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-100"
          />
          <select
            aria-label="Filter HTTP Method"
            value={methodFilter}
            onChange={(e) => setMethodFilter(e.target.value)}
            className="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200"
          >
            <option value="ALL">Semua Method</option>
            <option value="GET">GET</option>
            <option value="POST">POST</option>
            <option value="PATCH">PATCH</option>
            <option value="PUT">PUT</option>
          </select>
          <input
            type="text"
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value.replace(/\D/g, ''))}
            placeholder="Status Code (200/401/500)"
            className="w-40 rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200"
          />
          <select
            aria-label="Filter Jenis Perangkat API"
            value={deviceTypeFilter}
            onChange={(e) => setDeviceTypeFilter(e.target.value)}
            className="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200"
          >
            <option value="">Semua Sumber</option>
            <option value="desktop_client">Desktop Client</option>
            <option value="esp32_controller">ESP32 Controller</option>
            <option value="integration">Legacy Integration</option>
          </select>
        </div>

        <div className="flex gap-2">
          <button
            type="button"
            onClick={() => clearClientApiTelemetry()}
            className="inline-flex items-center gap-1 rounded-lg border border-slate-700 px-2.5 py-1.5 text-xs text-slate-300 hover:bg-slate-800"
          >
            <Trash2 className="h-3.5 w-3.5" />
            Bersihkan Buffer Lokal
          </button>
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

      <p className="text-[11px] text-slate-400">
        Token Bearer, password, dan parameter sensitif otomatis disanitasi (`[REDACTED]`) dari seluruh catatan request.
      </p>

      {combined.length === 0 ? (
        <EmptyState title="Belum Ada Aktivitas Request API" description="Belum ada log komunikasi yang sesuai dengan filter." />
      ) : (
        <div className="overflow-x-auto rounded-xl border border-slate-800 bg-slate-900/70">
          <table className="w-full text-left text-xs">
            <thead className="border-b border-slate-800 bg-slate-900 text-[11px] uppercase text-slate-400">
              <tr>
                <th className="px-4 py-3">Method</th>
                <th className="px-4 py-3">Endpoint</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3">Response Time</th>
                <th className="px-4 py-3">Sumber</th>
                <th className="px-4 py-3">Timestamp</th>
                <th className="px-4 py-3">Error</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {combined.slice(0, 60).map((row) => (
                <tr key={row.id}>
                  <td className="px-4 py-2.5 font-mono font-bold text-blue-400">{row.method}</td>
                  <td className="px-4 py-2.5 font-mono text-slate-200">{row.endpoint}</td>
                  <td className="px-4 py-2.5 font-mono">
                    <span
                      className={
                        row.status_code >= 500 || row.status_code === 0
                          ? 'text-rose-400'
                          : row.status_code >= 400
                            ? 'text-amber-400'
                            : 'text-emerald-400'
                      }
                    >
                      {row.status_code === 0 ? 'NET_ERR' : row.status_code}
                    </span>
                  </td>
                  <td className="px-4 py-2.5 font-mono text-slate-300">
                    {row.response_time_ms !== null ? `${row.response_time_ms} ms` : '—'}
                  </td>
                  <td className="px-4 py-2.5 text-slate-300">{row.source}</td>
                  <td className="px-4 py-2.5 text-slate-400">{formatDateTime(row.timestamp)}</td>
                  <td className="max-w-[200px] truncate px-4 py-2.5 text-rose-300">{row.error ?? '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
};
