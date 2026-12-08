import React, { useEffect, useState } from 'react';
import { Headset, ShieldAlert } from 'lucide-react';
import { EmptyState } from '../components/EmptyState';
import { ErrorBanner } from '../components/ErrorBanner';
import { StatusBadge } from '../components/StatusBadge';
import { ApiClientError } from '../services/apiClient';
import { DeviceService } from '../services/DeviceService';
import { EventService } from '../services/EventService';
import { useAuth } from '../stores/AuthContext';
import type { IoTDeviceItem, RemoteSupportPayload } from '../types';
import { formatDateTime } from '../utils/formatters';
import { canAddTechnicianNotes } from '../utils/permissions';

export const RemoteSupportPage: React.FC = () => {
  const { user } = useAuth();
  const canAnnotate = canAddTechnicianNotes(user);

  const [devices, setDevices] = useState<IoTDeviceItem[]>([]);
  const [selectedDeviceId, setSelectedDeviceId] = useState<number | null>(null);
  const [supportData, setSupportData] = useState<RemoteSupportPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const [note, setNote] = useState('');
  const [resolutionStatus, setResolutionStatus] = useState<'open' | 'investigating' | 'resolved'>('investigating');
  const [savingNote, setSavingNote] = useState(false);

  useEffect(() => {
    let active = true;
    DeviceService.listDevices({ per_page: 50 })
      .then((res) => {
        if (!active) return;
        setDevices(res.data);
        if (res.data.length > 0) {
          setSelectedDeviceId(res.data[0].id);
        }
      })
      .catch((err) => {
        if (active) {
          setError(err instanceof ApiClientError ? err.message : 'Gagal memuat daftar perangkat.');
        }
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, []);

  const loadDiagnostics = async (id: number) => {
    setError(null);
    try {
      const res = await EventService.getRemoteSupportDevice(id);
      setSupportData(res.data);
    } catch (err) {
      setError(err instanceof ApiClientError ? err.message : 'Gagal memuat diagnostik perangkat.');
    }
  };

  useEffect(() => {
    if (selectedDeviceId) {
      void loadDiagnostics(selectedDeviceId);
    }
  }, [selectedDeviceId]);

  const handleSaveNote = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedDeviceId || note.trim().length < 4) return;
    setSavingNote(true);
    setError(null);
    try {
      await EventService.addTechnicianNote(selectedDeviceId, {
        note: note.trim(),
        resolution_status: resolutionStatus,
      });
      setNote('');
      await loadDiagnostics(selectedDeviceId);
    } catch (err) {
      setError(err instanceof ApiClientError ? err.message : 'Gagal menyimpan catatan teknisi.');
    } finally {
      setSavingNote(false);
    }
  };

  return (
    <div className="space-y-4">
      <div className="flex items-start gap-2.5 rounded-xl border border-amber-500/30 bg-amber-950/20 px-4 py-3 text-xs text-amber-200">
        <ShieldAlert className="mt-0.5 h-4 w-4 shrink-0 text-amber-400" />
        <span>
          Keamanan Remote Support: Akses shell langsung dan remote desktop dinonaktifkan. Seluruh diagnosa dan catatan penanganan teknisi tercatat di Audit Log backend.
        </span>
      </div>

      {error ? <ErrorBanner message={error} /> : null}

      <div className="flex flex-wrap items-center gap-3 rounded-xl border border-slate-800 bg-slate-900/70 p-3 text-xs">
        <Headset className="h-4 w-4 text-blue-400" />
        <label htmlFor="rs-device-select" className="font-semibold text-slate-300">
          Pilih Perangkat Target:
        </label>
        <select
          id="rs-device-select"
          value={selectedDeviceId ?? ''}
          onChange={(e) => setSelectedDeviceId(Number(e.target.value))}
          className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-slate-100"
        >
          {devices.map((d) => (
            <option key={d.id} value={d.id}>
              {d.device_code} — {d.device_name} ({d.connection_status})
            </option>
          ))}
        </select>
      </div>

      {!supportData && !loading ? (
        <EmptyState title="Belum Ada Perangkat Dipilih" description="Daftarkan perangkat IoT terlebih dahulu untuk memulai sesi dukungan teknis." />
      ) : supportData ? (
        <div className="grid gap-4 lg:grid-cols-2">
          <div className="space-y-4">
            <div className="rounded-xl border border-slate-800 bg-slate-900/70 p-4 text-xs space-y-2">
              <div className="flex items-center justify-between">
                <h3 className="font-bold text-white">{supportData.device.device_name}</h3>
                <StatusBadge status={supportData.device.connection_status} />
              </div>
              <div className="text-slate-400">
                Kode: <span className="font-mono text-slate-200">{supportData.device.device_code}</span> • Firmware: <span className="font-mono">{supportData.device.firmware_version ?? '—'}</span>
              </div>
              <div className="text-slate-400">
                Lokasi: {supportData.device.location_name ?? '—'} • Gerbang: {supportData.device.gate_name ?? '—'}
              </div>
            </div>

            <div className="rounded-xl border border-slate-800 bg-slate-900/70 p-4 text-xs">
              <h3 className="font-bold text-slate-200">Riwayat Error Perangkat ({supportData.error_history.length})</h3>
              <div className="mt-2 max-h-48 space-y-1.5 overflow-y-auto">
                {supportData.error_history.length === 0 ? (
                  <p className="text-slate-500">Tidak ada error perangkat tercatat.</p>
                ) : (
                  supportData.error_history.map((er) => (
                    <div key={er.id} className="border-b border-slate-800/70 pb-1.5">
                      <div className="flex justify-between">
                        <StatusBadge status={er.log_level} />
                        <span className="text-slate-500">{formatDateTime(er.logged_at)}</span>
                      </div>
                      <p className="mt-1 text-slate-300">{er.message}</p>
                    </div>
                  ))
                )}
              </div>
            </div>
          </div>

          <div className="space-y-4">
            {canAnnotate ? (
              <form onSubmit={handleSaveNote} className="rounded-xl border border-slate-800 bg-slate-900/70 p-4 text-xs space-y-3">
                <h3 className="font-bold text-white">Catat Tindakan &amp; Penanganan Teknisi</h3>
                <div>
                  <label className="block font-semibold text-slate-300">Status Penanganan</label>
                  <select
                    value={resolutionStatus}
                    onChange={(e) => setResolutionStatus(e.target.value as 'open' | 'investigating' | 'resolved')}
                    className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-slate-100"
                  >
                    <option value="open">Open</option>
                    <option value="investigating">Investigating</option>
                    <option value="resolved">Resolved</option>
                  </select>
                </div>
                <div>
                  <label className="block font-semibold text-slate-300">Catatan Teknisi</label>
                  <textarea
                    rows={3}
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                    placeholder="Hasil diagnosa RSSI, daya servo, kamera, atau penggantian komponen..."
                    className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 p-2.5 text-slate-100"
                  />
                </div>
                <button
                  type="submit"
                  disabled={savingNote || note.trim().length < 4}
                  className="rounded-lg bg-blue-600 px-3.5 py-1.5 font-semibold text-white hover:bg-blue-500 disabled:opacity-50"
                >
                  {savingNote ? 'Menyimpan...' : 'Simpan Catatan Audit'}
                </button>
              </form>
            ) : null}

            <div className="rounded-xl border border-slate-800 bg-slate-900/70 p-4 text-xs">
              <h3 className="font-bold text-slate-200">Riwayat Penanganan Gangguan ({supportData.technician_notes.length})</h3>
              <div className="mt-2 max-h-48 space-y-2 overflow-y-auto">
                {supportData.technician_notes.length === 0 ? (
                  <p className="text-slate-500">Belum ada catatan teknisi.</p>
                ) : (
                  supportData.technician_notes.map((n) => (
                    <div key={n.id} className="rounded-lg border border-slate-800 bg-slate-950/60 p-2.5">
                      <div className="flex items-center justify-between">
                        <span className="font-semibold text-slate-200">{n.author_name}</span>
                        <StatusBadge status={n.resolution_status} />
                      </div>
                      <p className="mt-1 text-slate-300">{n.note}</p>
                      <div className="mt-1 text-[10px] text-slate-500">{formatDateTime(n.logged_at)}</div>
                    </div>
                  ))
                )}
              </div>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  );
};
