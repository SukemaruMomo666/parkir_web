import React from 'react';
import { RefreshCw, Router, Server, Wifi } from 'lucide-react';
import { EmptyState } from '../components/EmptyState';
import { ErrorBanner } from '../components/ErrorBanner';
import { MetricCard } from '../components/MetricCard';
import { StatusBadge } from '../components/StatusBadge';
import { usePolling } from '../hooks/usePolling';
import { mikrotikNetworkAdapter, NetworkService } from '../services/NetworkService';
import { useAuth } from '../stores/AuthContext';
import { useSettings } from '../stores/SettingsContext';
import { formatRelativeTime } from '../utils/formatters';

export const NetworkMonitoringPage: React.FC = () => {
  const { settings } = useSettings();
  const { lastLatencyMs } = useAuth();

  const { data, loading, error, isNetworkError, refresh } = usePolling(
    () => NetworkService.getNetworkStatus(),
    [],
    settings.pollingIntervalSeconds
  );

  const payload = data?.data;
  const mikrotik = mikrotikNetworkAdapter.describeStatus(
    payload?.router_adapters.find((r) => r.adapter === 'mikrotik_routeros')
  );

  return (
    <div className="space-y-5">
      <div className="flex items-center justify-between">
        <div>
          <h2 className="text-base font-bold text-slate-100">Network &amp; Gateway Monitoring</h2>
          <p className="text-xs text-slate-400">
            Status konektivitas server Laravel, latency terukur, IP perangkat edge, riwayat gangguan, dan adapter router MikroTik.
          </p>
        </div>
        <button
          type="button"
          onClick={() => void refresh(false)}
          className="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs font-semibold text-slate-200 hover:bg-slate-800"
        >
          <RefreshCw className={`h-3.5 w-3.5 ${loading ? 'animate-spin' : ''}`} />
          Uji Ulang
        </button>
      </div>

      {error ? (
        <ErrorBanner message={error} isNetworkError={isNetworkError} onRetry={() => void refresh(false)} />
      ) : null}

      {payload ? (
        <>
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <MetricCard title="Status Server Backend" value={payload.server_status.toUpperCase()} tone="success" icon={<Server className="h-4 w-4" />} />
            <MetricCard title="Latency API / DB" value={lastLatencyMs !== null ? `${lastLatencyMs} ms (API)` : `${payload.db_latency_ms} ms (DB)`} subtitle={`DB Probe: ${payload.db_latency_ms} ms`} icon={<Wifi className="h-4 w-4" />} />
            <MetricCard title="Node Perangkat Online" value={payload.online_devices} tone="success" />
            <MetricCard title="Node Perangkat Offline" value={payload.offline_devices} tone={payload.offline_devices > 0 ? 'danger' : 'default'} />
          </div>

          {/* MikroTik Adapter Blueprint Card */}
          <div className="rounded-xl border border-slate-800 bg-slate-900/80 p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex items-center gap-2.5">
                <Router className="h-5 w-5 text-blue-400" />
                <div>
                  <div className="text-sm font-bold text-white">{mikrotik.display_name}</div>
                  <div className="text-xs text-slate-400">{mikrotik.notes}</div>
                </div>
              </div>
              <StatusBadge status={mikrotik.status} />
            </div>
          </div>

          {/* Device IP & Connection Table */}
          <div className="rounded-xl border border-slate-800 bg-slate-900/70">
            <div className="border-b border-slate-800 px-4 py-3 text-xs font-bold uppercase text-slate-300">
              Informasi IP &amp; Status Koneksi Perangkat Edge ({payload.device_nodes.length})
            </div>
            {payload.device_nodes.length === 0 ? (
              <div className="p-6 text-center text-xs text-slate-500">Belum ada node perangkat IoT terdaftar.</div>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead className="border-b border-slate-800 text-[11px] uppercase text-slate-400">
                    <tr>
                      <th className="px-4 py-2.5">Perangkat</th>
                      <th className="px-4 py-2.5">Lokasi / Gerbang</th>
                      <th className="px-4 py-2.5">Alamat IP</th>
                      <th className="px-4 py-2.5">MAC Address</th>
                      <th className="px-4 py-2.5">Status</th>
                      <th className="px-4 py-2.5">Heartbeat</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-800/70">
                    {payload.device_nodes.map((node) => (
                      <tr key={node.id}>
                        <td className="px-4 py-2.5 font-mono font-semibold text-blue-400">{node.device_code}</td>
                        <td className="px-4 py-2.5 text-slate-300">{node.location_name ?? '—'} • {node.gate_name ?? '—'}</td>
                        <td className="px-4 py-2.5 font-mono text-slate-200">{node.local_ip ?? 'Belum dilaporkan'}</td>
                        <td className="px-4 py-2.5 font-mono text-slate-400">{node.mac_address ?? '—'}</td>
                        <td className="px-4 py-2.5"><StatusBadge status={node.connection_status} /></td>
                        <td className="px-4 py-2.5 text-slate-400">{formatRelativeTime(node.last_heartbeat_at)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>

          {/* Network Disturbance History */}
          <div className="rounded-xl border border-slate-800 bg-slate-900/70 p-4">
            <h3 className="text-xs font-bold uppercase text-slate-300">Riwayat Gangguan Jaringan &amp; Koneksi</h3>
            {payload.disturbance_history.length === 0 ? (
              <p className="mt-2 text-xs text-slate-500">Tidak ada gangguan konektivitas tercatat.</p>
            ) : (
              <div className="mt-2 divide-y divide-slate-800/70 text-xs">
                {payload.disturbance_history.map((d) => (
                  <div key={d.id} className="flex items-center justify-between gap-2 py-2">
                    <div className="flex items-center gap-2">
                      <StatusBadge status={d.severity} />
                      <span className="font-mono text-slate-200">{d.event_type}</span>
                      <span className="text-slate-400">{d.message}</span>
                    </div>
                    <span className="shrink-0 text-slate-500">{formatRelativeTime(d.occurred_at)}</span>
                  </div>
                ))}
              </div>
            )}
          </div>
        </>
      ) : !loading ? (
        <EmptyState title="Status Jaringan Tidak Tersedia" description="Tidak dapat mengambil telemetri jaringan dari API." />
      ) : null}
    </div>
  );
};
