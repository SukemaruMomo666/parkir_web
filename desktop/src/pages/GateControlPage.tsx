import React, { useState } from 'react';
import { DoorClosed, DoorOpen, RefreshCw } from 'lucide-react';
import { ConfirmModal } from '../components/ConfirmModal';
import { EmptyState } from '../components/EmptyState';
import { ErrorBanner } from '../components/ErrorBanner';
import { StatusBadge } from '../components/StatusBadge';
import { usePolling } from '../hooks/usePolling';
import { ApiClientError } from '../services/apiClient';
import { GateService } from '../services/GateService';
import { useAuth } from '../stores/AuthContext';
import { useSettings } from '../stores/SettingsContext';
import type { GateControlItem } from '../types';
import { formatRelativeTime } from '../utils/formatters';
import { canControlGate } from '../utils/permissions';

export const GateControlPage: React.FC = () => {
  const { user } = useAuth();
  const { settings } = useSettings();
  const hasControlPerm = canControlGate(user);

  const { data, loading, error, isNetworkError, refresh } = usePolling(
    () => GateService.listGates(),
    [],
    settings.pollingIntervalSeconds
  );

  const [pendingAction, setPendingAction] = useState<{
    gate: GateControlItem;
    command: 'OPEN_GATE' | 'CLOSE_GATE';
  } | null>(null);
  const [reason, setReason] = useState('');
  const [safetyAck, setSafetyAck] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [feedback, setFeedback] = useState<{ tone: 'info' | 'error'; text: string } | null>(null);

  const gates = data?.data ?? [];

  const handleConfirmCommand = async () => {
    if (!pendingAction) return;
    if (reason.trim().length < 4 || !safetyAck) {
      setFeedback({
        tone: 'error',
        text: 'Alasan manual (min. 4 karakter) dan konfirmasi keselamatan wajib diisi.',
      });
      return;
    }

    setSubmitting(true);
    setFeedback(null);
    try {
      const res = await GateService.issueManualCommand(pendingAction.gate.id, {
        command: pendingAction.command,
        reason: reason.trim(),
        safety_acknowledged: safetyAck,
      });
      // Do NOT report physical gate movement until ESP32 executes and reports result.
      setFeedback({
        tone: 'info',
        text: `Perintah ${res.data.command_type} masuk antrean Gate Command Engine (status: ${res.data.status}). Menunggu eksekusi ESP32.`,
      });
      setPendingAction(null);
      setReason('');
      setSafetyAck(false);
      await refresh(true);
    } catch (err) {
      const msg = err instanceof ApiClientError ? err.message : 'Gagal mengirim perintah ke backend.';
      setFeedback({ tone: 'error', text: msg });
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-base font-bold text-slate-100">Gate Control Center</h2>
          <p className="text-xs text-slate-400">
            Seluruh kontrol barrier gate melalui backend Laravel &amp; Gate Command Engine. Status berhasil hanya muncul setelah ESP32 melaporkan eksekusi.
          </p>
        </div>
        <button
          type="button"
          onClick={() => void refresh(false)}
          className="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs font-semibold text-slate-200 hover:bg-slate-800"
        >
          <RefreshCw className={`h-3.5 w-3.5 ${loading ? 'animate-spin' : ''}`} />
          Sinkronkan Gerbang
        </button>
      </div>

      {feedback ? (
        <div
          role="status"
          className={`rounded-xl border px-4 py-3 text-xs font-medium ${
            feedback.tone === 'error'
              ? 'border-rose-500/40 bg-rose-950/40 text-rose-200'
              : 'border-blue-500/40 bg-blue-950/40 text-blue-200'
          }`}
        >
          {feedback.text}
        </div>
      ) : null}

      {error ? (
        <ErrorBanner message={error} isNetworkError={isNetworkError} onRetry={() => void refresh(false)} />
      ) : null}

      {gates.length === 0 && !loading ? (
        <EmptyState
          title="Belum Ada Gerbang Parkir Terdaftar"
          description="Belum ada data gerbang dari API atau tidak ada gerbang dalam scope tenant Anda."
        />
      ) : (
        <div className="grid gap-4 lg:grid-cols-2">
          {gates.map((gate) => (
            <article key={gate.id} className="rounded-xl border border-slate-800 bg-slate-900/75 p-4 space-y-3">
              <div className="flex items-start justify-between gap-2">
                <div>
                  <div className="flex items-center gap-2">
                    <span className="font-mono text-xs font-bold text-blue-400">{gate.gate_code}</span>
                    <StatusBadge status={gate.operational_status} />
                  </div>
                  <h3 className="mt-1 text-sm font-bold text-white">{gate.gate_name}</h3>
                  <p className="text-xs text-slate-400">{gate.location_name ?? '—'} • Arah: {gate.direction}</p>
                </div>

                {hasControlPerm ? (
                  <div className="flex gap-2">
                    <button
                      type="button"
                      onClick={() => {
                        setFeedback(null);
                        setReason('');
                        setSafetyAck(false);
                        setPendingAction({ gate, command: 'OPEN_GATE' });
                      }}
                      className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500"
                    >
                      <DoorOpen className="h-3.5 w-3.5" />
                      Open Gate
                    </button>
                    <button
                      type="button"
                      onClick={() => {
                        setFeedback(null);
                        setReason('');
                        setSafetyAck(false);
                        setPendingAction({ gate, command: 'CLOSE_GATE' });
                      }}
                      className="inline-flex items-center gap-1 rounded-lg bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-rose-500"
                    >
                      <DoorClosed className="h-3.5 w-3.5" />
                      Close Gate
                    </button>
                  </div>
                ) : (
                  <span className="rounded-md bg-slate-800 px-2.5 py-1 text-[10px] text-slate-400">
                    Read-only (butuh izin open_gate)
                  </span>
                )}
              </div>

              {/* Hardware Telemetry Status Grid */}
              <div className="grid grid-cols-2 gap-2 rounded-lg border border-slate-800 bg-slate-950/60 p-3 text-[11px] sm:grid-cols-4">
                <div>
                  <div className="text-slate-500">ESP32</div>
                  <div className="mt-1"><StatusBadge status={gate.components.esp32_status} /></div>
                </div>
                <div>
                  <div className="text-slate-500">Servo SG90</div>
                  <div className="mt-1"><StatusBadge status={gate.components.servo_status} /></div>
                </div>
                <div>
                  <div className="text-slate-500">Kamera</div>
                  <div className="mt-1"><StatusBadge status={gate.components.camera_status} /></div>
                </div>
                <div>
                  <div className="text-slate-500">Sensor</div>
                  <div className="mt-1"><StatusBadge status={gate.components.sensor_status} /></div>
                </div>
              </div>

              {/* Latest Command Status */}
              <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-800/80 px-3 py-2 text-xs">
                <div>
                  <span className="text-slate-400">Perintah Terakhir: </span>
                  {gate.latest_command ? (
                    <span className="font-mono font-semibold text-slate-200">
                      {gate.latest_command.command_type}
                    </span>
                  ) : (
                    <span className="text-slate-500">Belum ada</span>
                  )}
                </div>
                {gate.latest_command ? <StatusBadge status={gate.latest_command.status} /> : null}
              </div>

              {/* Recent Vehicle Passages */}
              <div className="text-xs">
                <div className="font-semibold text-slate-300">Riwayat Kendaraan Terakhir</div>
                {gate.recent_sessions.length === 0 ? (
                  <p className="mt-1 text-[11px] text-slate-500">Belum ada sesi masuk/keluar melalui gerbang ini.</p>
                ) : (
                  <div className="mt-1.5 space-y-1">
                    {gate.recent_sessions.slice(0, 3).map((s) => (
                      <div key={s.id} className="flex items-center justify-between text-[11px] text-slate-400">
                        <span className="font-mono text-slate-200">{s.plate_number} ({s.session_code})</span>
                        <span>{formatRelativeTime(s.exited_at ?? s.entered_at)}</span>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </article>
          ))}
        </div>
      )}

      <ConfirmModal
        open={Boolean(pendingAction)}
        title={pendingAction?.command === 'OPEN_GATE' ? 'Konfirmasi Buka Gerbang Manual' : 'Konfirmasi Tutup Gerbang Manual'}
        subtitle={pendingAction ? `${pendingAction.gate.gate_name} (${pendingAction.gate.gate_code})` : ''}
        confirmLabel="Kirim Perintah ke Gate Engine"
        confirmTone={pendingAction?.command === 'CLOSE_GATE' ? 'danger' : 'primary'}
        submitting={submitting}
        onCancel={() => setPendingAction(null)}
        onConfirm={() => void handleConfirmCommand()}
      >
        <div className="space-y-3 text-xs">
          <div>
            <label htmlFor="gate-reason" className="block font-semibold text-slate-300">
              Alasan Tindakan Manual (Wajib Dicatat di Audit Log)
            </label>
            <textarea
              id="gate-reason"
              rows={3}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
              placeholder="Contoh: Kendaraan darurat / verifikasi tiket manual di gerbang"
              className="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 p-2.5 text-slate-100 focus:border-blue-500 focus:outline-none"
            />
          </div>
          <label className="flex items-start gap-2 rounded-lg border border-slate-800 bg-slate-950/60 p-2.5 text-slate-300">
            <input
              type="checkbox"
              checked={safetyAck}
              onChange={(e) => setSafetyAck(e.target.checked)}
              className="mt-0.5"
            />
            <span>
              Saya telah memastikan area palang gerbang aman sebelum mengirim perintah melalui backend Gate Command Engine.
            </span>
          </label>
        </div>
      </ConfirmModal>
    </div>
  );
};
