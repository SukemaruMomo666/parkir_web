import React from 'react';
import {
  Activity,
  AlertOctagon,
  Car,
  Cpu,
  DoorClosed,
  DoorOpen,
  MapPin,
  Receipt,
  RefreshCw,
  Wallet,
  Wifi,
  WifiOff,
} from 'lucide-react';
import { EmptyState } from '../components/EmptyState';
import { ErrorBanner } from '../components/ErrorBanner';
import { MetricCard } from '../components/MetricCard';
import { StatusBadge } from '../components/StatusBadge';
import { usePolling } from '../hooks/usePolling';
import { DashboardService } from '../services/DashboardService';
import { useSettings } from '../stores/SettingsContext';
import { formatCurrencyIdr, formatRelativeTime } from '../utils/formatters';

export const OverviewDashboardPage: React.FC = () => {
  const { settings } = useSettings();
  const { data, loading, error, isNetworkError, lastUpdated, refresh } = usePolling(
    () => DashboardService.getOverview(),
    [],
    settings.pollingIntervalSeconds
  );

  const kpis = data?.data?.kpis;
  const activities = data?.data?.recent_activities ?? [];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-base font-bold text-slate-100">Ringkasan Infrastruktur Nasional</h2>
          <p className="text-xs text-slate-400">
            Data real-time langsung dari Laravel Control Center API ({lastUpdated ? `Diperbarui ${formatRelativeTime(lastUpdated)}` : 'Menunggu sinkronisasi'}).
          </p>
        </div>
        <button
          type="button"
          onClick={() => void refresh(false)}
          className="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs font-semibold text-slate-200 hover:bg-slate-800"
        >
          <RefreshCw className={`h-3.5 w-3.5 ${loading ? 'animate-spin' : ''}`} />
          Refresh Data
        </button>
      </div>

      {error ? (
        <ErrorBanner
          message={error}
          isNetworkError={isNetworkError}
          onRetry={() => void refresh(false)}
        />
      ) : null}

      {!kpis && !loading ? (
        <EmptyState
          title="Belum Ada Data Operasional dari Backend"
          description="Control Center tidak menampilkan angka dummy. Pastikan koneksi ke Laravel API tersedia untuk memuat metrik lokasi, gerbang, perangkat IoT, dan transaksi."
        />
      ) : null}

      {kpis ? (
        <>
          <div className="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4">
            <MetricCard title="Total Lokasi Parkir" value={kpis.total_locations} icon={<MapPin className="h-4 w-4" />} />
            <MetricCard title="Total Gerbang" value={kpis.total_gates} icon={<DoorOpen className="h-4 w-4" />} />
            <MetricCard title="Total Perangkat IoT" value={kpis.total_devices} tone="accent" icon={<Cpu className="h-4 w-4" />} />
            <MetricCard title="Perangkat Online" value={kpis.devices_online} tone="success" icon={<Wifi className="h-4 w-4" />} />
            <MetricCard
              title="Perangkat Offline"
              value={kpis.devices_offline}
              tone={kpis.devices_offline > 0 ? 'danger' : 'default'}
              icon={<WifiOff className="h-4 w-4" />}
            />
            <MetricCard title="Gerbang Aktif" value={kpis.gates_active} tone="success" icon={<DoorOpen className="h-4 w-4" />} />
            <MetricCard
              title="Gerbang Bermasalah"
              value={kpis.gates_faulty}
              tone={kpis.gates_faulty > 0 ? 'warning' : 'default'}
              icon={<DoorClosed className="h-4 w-4" />}
            />
            <MetricCard title="Kendaraan Sedang Parkir" value={kpis.active_vehicles_parked} tone="accent" icon={<Car className="h-4 w-4" />} />
            <MetricCard title="Transaksi Hari Ini" value={kpis.transactions_today} icon={<Receipt className="h-4 w-4" />} />
            <MetricCard title="Total Pendapatan Hari Ini" value={formatCurrencyIdr(kpis.revenue_today)} tone="success" icon={<Wallet className="h-4 w-4" />} />
            <MetricCard
              title="Error Sistem (24 Jam)"
              value={kpis.system_errors_24h}
              tone={kpis.system_errors_24h > 0 ? 'danger' : 'default'}
              icon={<AlertOctagon className="h-4 w-4" />}
            />
            <MetricCard title="Perangkat Maintenance" value={kpis.devices_maintenance} tone="warning" icon={<Activity className="h-4 w-4" />} />
          </div>

          <section className="rounded-xl border border-slate-800 bg-slate-900/70 p-4">
            <h3 className="text-sm font-bold text-slate-100">Aktivitas Sistem Terbaru</h3>
            {activities.length === 0 ? (
              <p className="mt-3 text-xs text-slate-400">Belum ada aktivitas event sistem tercatat di database.</p>
            ) : (
              <div className="mt-3 divide-y divide-slate-800/80">
                {activities.map((item) => (
                  <div key={item.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-xs">
                    <div className="min-w-0">
                      <div className="flex items-center gap-2">
                        <StatusBadge status={item.severity} />
                        <span className="font-mono font-semibold text-slate-200">{item.type}</span>
                        {item.location_name ? (
                          <span className="text-slate-400">• {item.location_name}</span>
                        ) : null}
                      </div>
                      <p className="mt-1 truncate text-slate-400">{item.summary}</p>
                    </div>
                    <span className="text-[11px] text-slate-500">
                      {formatRelativeTime(item.occurred_at)}
                    </span>
                  </div>
                ))}
              </div>
            )}
          </section>
        </>
      ) : null}
    </div>
  );
};
