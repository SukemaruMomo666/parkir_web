import React, { useEffect, useState } from 'react';
import { Cpu, RefreshCw, Search, X } from 'lucide-react';
import { EmptyState } from '../components/EmptyState';
import { ErrorBanner } from '../components/ErrorBanner';
import { StatusBadge } from '../components/StatusBadge';
import { usePolling } from '../hooks/usePolling';
import { DeviceService } from '../services/DeviceService';
import { useSettings } from '../stores/SettingsContext';
import type { DeviceDetailPayload, GateCommandRecord, IoTDeviceItem } from '../types';
import { formatDateTime, formatRelativeTime, formatUptime } from '../utils/formatters';

export const DeviceMonitoringPage: React.FC = () => {
  const { settings } = useSettings();
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('all');
  const [typeFilter, setTypeFilter] = useState('all');
  const [vendorFilter, setVendorFilter] = useState('');
  const [locationFilter, setLocationFilter] = useState('');

  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [detail, setDetail] = useState<DeviceDetailPayload | null>(null);
  const [commands, setCommands] = useState<GateCommandRecord[]>([]);
  const [detailLoading, setDetailLoading] = useState(false);

  const connectionParam =
    statusFilter === 'online' || statusFilter === 'offline' ? statusFilter : undefined;
  const opParam = statusFilter === 'maintenance' ? 'maintenance' : undefined;

  const { data, loading, error, isNetworkError, refresh } = usePolling(
    () =>
      DeviceService.listDevices({
        q: search,
        connection_status: connectionParam,
        operational_status: opParam,
        device_type: typeFilter,
        vendor_id: vendorFilter || undefined,
        location_id: locationFilter || undefined,
      }),
    [search, statusFilter, typeFilter, vendorFilter, locationFilter],
    settings.pollingIntervalSeconds
  );

  const devices: IoTDeviceItem[] = data?.data ?? [];

  useEffect(() => {
    if (!selectedId) return;
    let active = true;
    setDetailLoading(true);
    Promise.all([
      DeviceService.getDeviceDetail(selectedId),
      DeviceService.getDeviceCommands(selectedId),
    ])
      .then(([dRes, cRes]) => {
        if (!active) return;
        setDetail(dRes.data);
        setCommands(cRes.data);
      })
      .catch(() => {
        if (active) setDetail(null);
      })
      .finally(() => {
        if (active) setDetailLoading(false);
      });
    return () => {
      active = false;
    };
  }, [selectedId]);

  return (
    <div className="space-y-4">
      {/* Filter Toolbar */}
      <div className="flex flex-wrap items-center gap-2.5 rounded-xl border border-slate-800 bg-slate-900/70 p-3">
        <div className="relative min-w-[200px] flex-1">
          <Search className="pointer-events-none absolute top-2.5 left-3 h-3.5 w-3.5 text-slate-500" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Cari Device ID, nama, serial, atau IP..."
            className="w-full rounded-lg border border-slate-700 bg-slate-950 py-1.5 pr-3 pl-8 text-xs text-slate-100 focus:border-blue-500 focus:outline-none"
          />
        </div>

        <select
          aria-label="Filter Status Perangkat"
          value={statusFilter}
          onChange={(e) => setStatusFilter(e.target.value)}
          className="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200"
        >
          <option value="all">Semua Status</option>
          <option value="online">Online</option>
          <option value="offline">Offline</option>
          <option value="maintenance">Maintenance</option>
        </select>

        <select
          aria-label="Filter Jenis Perangkat"
          value={typeFilter}
          onChange={(e) => setTypeFilter(e.target.value)}
          className="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200"
        >
          <option value="all">Semua Jenis</option>
          <option value="esp32_controller">ESP32 Controller</option>
          <option value="anpr_camera">ANPR Camera</option>
          <option value="barrier_gate">Barrier Gate</option>
          <option value="ultrasonic_sensor">Sensor</option>
        </select>

        <input
          type="text"
          value={vendorFilter}
          onChange={(e) => setVendorFilter(e.target.value.replace(/\D/g, ''))}
          placeholder="Vendor ID"
          className="w-24 rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200"
        />

        <input
          type="text"
          value={locationFilter}
          onChange={(e) => setLocationFilter(e.target.value.replace(/\D/g, ''))}
          placeholder="Lokasi ID"
          className="w-24 rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200"
        />

        <button
          type="button"
          onClick={() => void refresh(false)}
          className="inline-flex items-center gap-1 rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-semibold text-slate-200 hover:bg-slate-700"
        >
          <RefreshCw className={`h-3.5 w-3.5 ${loading ? 'animate-spin' : ''}`} />
          Muat Ulang
        </button>
      </div>

      {error ? (
        <ErrorBanner message={error} isNetworkError={isNetworkError} onRetry={() => void refresh(false)} />
      ) : null}

      {devices.length === 0 && !loading ? (
        <EmptyState
          title="Tidak Ada Perangkat IoT Ditemukan"
          description="Belum ada perangkat terdaftar atau tidak cocok dengan filter aktif."
        />
      ) : (
        <div className="overflow-x-auto rounded-xl border border-slate-800 bg-slate-900/70">
          <table className="w-full text-left text-xs">
            <thead className="border-b border-slate-800 bg-slate-900 text-[11px] uppercase text-slate-400">
              <tr>
                <th className="px-4 py-3">Device ID</th>
                <th className="px-4 py-3">Nama &amp; Jenis</th>
                <th className="px-4 py-3">Vendor &amp; Lokasi</th>
                <th className="px-4 py-3">Gerbang</th>
                <th className="px-4 py-3">Koneksi</th>
                <th className="px-4 py-3">Firmware</th>
                <th className="px-4 py-3">Last Heartbeat</th>
                <th className="px-4 py-3">Error Terakhir</th>
                <th className="px-4 py-3 text-right">Detail</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {devices.map((dev) => (
                <tr key={dev.id} className="hover:bg-slate-800/40">
                  <td className="px-4 py-3 font-mono font-semibold text-blue-400">{dev.device_code}</td>
                  <td className="px-4 py-3">
                    <div className="font-semibold text-slate-100">{dev.device_name}</div>
                    <div className="text-[11px] text-slate-400">{dev.device_type}</div>
                  </td>
                  <td className="px-4 py-3">
                    <div className="text-slate-200">{dev.vendor?.name ?? `Vendor #${dev.vendor_id}`}</div>
                    <div className="text-[11px] text-slate-400">{dev.location?.name ?? '—'}</div>
                  </td>
                  <td className="px-4 py-3 text-slate-300">{dev.gate?.name ?? '—'}</td>
                  <td className="px-4 py-3">
                    <div className="flex flex-col gap-1">
                      <StatusBadge status={dev.connection_status} />
                      {dev.operational_status !== 'active' ? (
                        <StatusBadge status={dev.operational_status} />
                      ) : null}
                    </div>
                  </td>
                  <td className="px-4 py-3 font-mono text-slate-300">{dev.firmware_version ?? '—'}</td>
                  <td className="px-4 py-3 text-slate-300">{formatRelativeTime(dev.last_heartbeat_at)}</td>
                  <td className="max-w-[200px] truncate px-4 py-3 text-rose-300">
                    {dev.last_error_message ?? '—'}
                  </td>
                  <td className="px-4 py-3 text-right">
                    <button
                      type="button"
                      onClick={() => setSelectedId(dev.id)}
                      className="inline-flex items-center gap-1 rounded-lg bg-blue-600/20 px-2.5 py-1 text-[11px] font-semibold text-blue-300 hover:bg-blue-600/40"
                    >
                      <Cpu className="h-3.5 w-3.5" />
                      Detail
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {/* Detail Perangkat Panel */}
      {selectedId ? (
        <div className="rounded-2xl border border-blue-500/30 bg-slate-900 p-5 shadow-xl">
          <div className="flex items-center justify-between border-b border-slate-800 pb-3">
            <div>
              <h3 className="text-sm font-bold text-white">
                Detail Perangkat {detail?.device.device_code ?? `#${selectedId}`}
              </h3>
              <p className="text-xs text-slate-400">
                Heartbeat, telemetry, riwayat error, perintah gerbang, dan informasi firmware.
              </p>
            </div>
            <button
              type="button"
              onClick={() => {
                setSelectedId(null);
                setDetail(null);
              }}
              className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 hover:text-white"
              aria-label="Tutup detail perangkat"
            >
              <X className="h-4 w-4" />
            </button>
          </div>

          {detailLoading ? (
            <p className="py-6 text-xs text-slate-400">Memuat telemetry &amp; riwayat perangkat...</p>
          ) : detail ? (
            <div className="mt-4 grid gap-4 md:grid-cols-2">
              <div className="rounded-xl border border-slate-800 bg-slate-950/60 p-4 text-xs space-y-1.5">
                <div className="font-bold text-slate-200">Informasi Perangkat &amp; Firmware</div>
                <div>Serial Number: <span className="font-mono text-slate-300">{detail.device.serial_number}</span></div>
                <div>Firmware: <span className="font-mono text-blue-400">{detail.device.firmware_version ?? '—'}</span></div>
                <div>Local IP / MAC: <span className="font-mono text-slate-300">{detail.device.local_ip ?? '—'} / {detail.device.mac_address ?? '—'}</span></div>
                <div>Uptime: <span className="text-slate-300">{formatUptime(detail.device.uptime_seconds)}</span></div>
                <div>Last Heartbeat: <span className="text-slate-300">{formatDateTime(detail.device.last_heartbeat_at)}</span></div>
              </div>

              <div className="rounded-xl border border-slate-800 bg-slate-950/60 p-4 text-xs">
                <div className="font-bold text-slate-200">Riwayat Telemetry Terbaru ({detail.latest_telemetry.length})</div>
                <div className="mt-2 max-h-36 space-y-1.5 overflow-y-auto">
                  {detail.latest_telemetry.length === 0 ? (
                    <div className="text-slate-500">Belum ada telemetry masuk.</div>
                  ) : (
                    detail.latest_telemetry.map((t) => (
                      <div key={t.id} className="flex justify-between border-b border-slate-800/60 pb-1">
                        <span>RSSI {t.rssi_dbm ?? '—'} dBm • Temp {t.temperature_c ?? '—'}°C</span>
                        <span className="text-slate-500">{formatRelativeTime(t.recorded_at)}</span>
                      </div>
                    ))
                  )}
                </div>
              </div>

              <div className="rounded-xl border border-slate-800 bg-slate-950/60 p-4 text-xs">
                <div className="font-bold text-slate-200">Riwayat Log &amp; Error ({detail.recent_logs.length})</div>
                <div className="mt-2 max-h-40 space-y-1.5 overflow-y-auto">
                  {detail.recent_logs.length === 0 ? (
                    <div className="text-slate-500">Belum ada log aktivitas.</div>
                  ) : (
                    detail.recent_logs.map((l) => (
                      <div key={l.id} className="flex items-start justify-between gap-2 border-b border-slate-800/60 pb-1">
                        <div>
                          <StatusBadge status={l.log_level} />
                          <span className="ml-2 text-slate-300">{l.message}</span>
                        </div>
                        <span className="shrink-0 text-slate-500">{formatRelativeTime(l.logged_at)}</span>
                      </div>
                    ))
                  )}
                </div>
              </div>

              <div className="rounded-xl border border-slate-800 bg-slate-950/60 p-4 text-xs">
                <div className="font-bold text-slate-200">Riwayat Perintah Gerbang ({commands.length})</div>
                <div className="mt-2 max-h-40 space-y-1.5 overflow-y-auto">
                  {commands.length === 0 ? (
                    <div className="text-slate-500">Belum ada perintah dikirim.</div>
                  ) : (
                    commands.map((cmd) => (
                      <div key={cmd.id} className="flex items-center justify-between gap-2 border-b border-slate-800/60 pb-1">
                        <div>
                          <span className="font-mono font-semibold text-slate-200">{cmd.command_type}</span>
                          {cmd.reason ? <span className="ml-1.5 text-slate-400">({cmd.reason})</span> : null}
                        </div>
                        <StatusBadge status={cmd.status} />
                      </div>
                    ))
                  )}
                </div>
              </div>
            </div>
          ) : null}
        </div>
      ) : null}
    </div>
  );
};
