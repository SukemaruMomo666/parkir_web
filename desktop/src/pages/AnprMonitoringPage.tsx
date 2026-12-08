import React, { useEffect, useState } from 'react';
import { Camera, CheckCircle2, Edit3, RefreshCw, X } from 'lucide-react';
import { EmptyState } from '../components/EmptyState';
import { ErrorBanner } from '../components/ErrorBanner';
import { StatusBadge } from '../components/StatusBadge';
import { usePolling } from '../hooks/usePolling';
import { ApiClientError } from '../services/apiClient';
import { AnprService } from '../services/AnprService';
import { useAuth } from '../stores/AuthContext';
import { useSettings } from '../stores/SettingsContext';
import type { AnprRecognitionItem } from '../types';
import { formatDateTime } from '../utils/formatters';
import { canReviewAnpr } from '../utils/permissions';

export const AnprMonitoringPage: React.FC = () => {
  const { user } = useAuth();
  const { settings } = useSettings();
  const canReview = canReviewAnpr(user);

  const [plateSearch, setPlateSearch] = useState('');
  const [reviewFilter, setReviewFilter] = useState('all');
  const [selected, setSelected] = useState<AnprRecognitionItem | null>(null);
  const [imageUrl, setImageUrl] = useState<string | null>(null);
  const [history, setHistory] = useState<AnprRecognitionItem[]>([]);

  const [correctedPlate, setCorrectedPlate] = useState('');
  const [reviewNotes, setReviewNotes] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [actionError, setActionError] = useState<string | null>(null);

  const { data, loading, error, isNetworkError, refresh } = usePolling(
    () => AnprService.listRecognitions({ plate: plateSearch, review_status: reviewFilter }),
    [plateSearch, reviewFilter],
    settings.pollingIntervalSeconds
  );

  const items = data?.data ?? [];

  useEffect(() => {
    let revokeUrl: string | null = null;
    if (!selected) {
      setImageUrl(null);
      setHistory([]);
      return;
    }

    setCorrectedPlate(selected.normalized_plate ?? selected.raw_plate ?? '');
    setReviewNotes('');
    setActionError(null);

    if (selected.image_url) {
      void AnprService.fetchAuthorizedImageObjectUrl(selected.id).then((url) => {
        revokeUrl = url;
        setImageUrl(url);
      });
    }

    const plateLookup = selected.normalized_plate ?? selected.raw_plate;
    if (plateLookup) {
      void AnprService.getVehicleHistory(plateLookup)
        .then((res) => setHistory(res.data))
        .catch(() => setHistory([]));
    }

    return () => {
      if (revokeUrl) URL.revokeObjectURL(revokeUrl);
    };
  }, [selected]);

  const handleReview = async (action: 'approve' | 'correct') => {
    if (!selected) return;
    if (reviewNotes.trim().length < 4) {
      setActionError('Catatan review minimal 4 karakter.');
      return;
    }
    setSubmitting(true);
    setActionError(null);
    try {
      await AnprService.reviewRecognition(selected.id, {
        action,
        corrected_plate: action === 'correct' ? correctedPlate.trim() : undefined,
        review_notes: reviewNotes.trim(),
      });
      setSelected(null);
      await refresh(true);
    } catch (err) {
      setActionError(err instanceof ApiClientError ? err.message : 'Gagal menyimpan review ANPR.');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-800 bg-slate-900/70 p-3">
        <div className="flex flex-wrap items-center gap-2.5">
          <input
            type="text"
            value={plateSearch}
            onChange={(e) => setPlateSearch(e.target.value)}
            placeholder="Cari plat nomor..."
            className="rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-100 focus:border-blue-500 focus:outline-none"
          />
          <select
            aria-label="Filter Review ANPR"
            value={reviewFilter}
            onChange={(e) => setReviewFilter(e.target.value)}
            className="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200"
          >
            <option value="all">Semua Status Review</option>
            <option value="pending">Pending Review</option>
            <option value="approved">Approved</option>
            <option value="corrected">Corrected</option>
          </select>
        </div>

        <div className="flex items-center gap-2.5">
          <span className="rounded-md border border-slate-700 bg-slate-950 px-2.5 py-1 text-[11px] text-slate-400">
            Capture Feed API (Non-Live Stream)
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

      {items.length === 0 && !loading ? (
        <EmptyState
          title="Belum Ada Capture ANPR"
          description="Menunggu hasil tangkapan kamera ESP32-S3 CAM OV5640 dari API Laravel."
        />
      ) : (
        <div className="overflow-x-auto rounded-xl border border-slate-800 bg-slate-900/70">
          <table className="w-full text-left text-xs">
            <thead className="border-b border-slate-800 bg-slate-900 text-[11px] uppercase text-slate-400">
              <tr>
                <th className="px-4 py-3">Nomor Polisi</th>
                <th className="px-4 py-3">Confidence</th>
                <th className="px-4 py-3">Lokasi &amp; Gerbang</th>
                <th className="px-4 py-3">Waktu Pengambilan</th>
                <th className="px-4 py-3">Pemrosesan</th>
                <th className="px-4 py-3">Review Manual</th>
                <th className="px-4 py-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {items.map((item) => (
                <tr key={item.id} className="hover:bg-slate-800/40">
                  <td className="px-4 py-3 font-mono font-bold text-white">
                    {item.normalized_plate ?? item.raw_plate ?? 'TIDAK TERBACA'}
                  </td>
                  <td className="px-4 py-3 font-mono text-slate-300">
                    {item.confidence_score !== null ? `${item.confidence_score.toFixed(1)}%` : '—'}
                  </td>
                  <td className="px-4 py-3">
                    <div className="text-slate-200">{item.location?.name ?? '—'}</div>
                    <div className="text-[11px] text-slate-400">{item.gate?.name ?? '—'}</div>
                  </td>
                  <td className="px-4 py-3 text-slate-300">{formatDateTime(item.created_at)}</td>
                  <td className="px-4 py-3"><StatusBadge status={item.processing_status} /></td>
                  <td className="px-4 py-3"><StatusBadge status={item.review_status} /></td>
                  <td className="px-4 py-3 text-right">
                    <button
                      type="button"
                      onClick={() => setSelected(item)}
                      className="inline-flex items-center gap-1 rounded-lg bg-blue-600/20 px-2.5 py-1 text-[11px] font-semibold text-blue-300 hover:bg-blue-600/40"
                    >
                      <Camera className="h-3.5 w-3.5" />
                      Periksa
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {selected ? (
        <div className="rounded-2xl border border-blue-500/30 bg-slate-900 p-5 shadow-xl">
          <div className="flex items-center justify-between border-b border-slate-800 pb-3">
            <div>
              <h3 className="text-sm font-bold text-white">
                Inspeksi Pengenalan Plat #{selected.id}
              </h3>
              <p className="text-xs text-slate-400">
                Raw OCR: {selected.raw_plate ?? '—'} • Provider: {selected.provider_name ?? '—'}
              </p>
            </div>
            <button
              type="button"
              onClick={() => setSelected(null)}
              className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-800"
              aria-label="Tutup detail ANPR"
            >
              <X className="h-4 w-4" />
            </button>
          </div>

          <div className="mt-4 grid gap-4 md:grid-cols-2">
            <div className="flex min-h-[180px] items-center justify-center rounded-xl border border-slate-800 bg-slate-950 p-3">
              {imageUrl ? (
                <img src={imageUrl} alt="Capture ANPR" className="max-h-56 rounded-lg object-contain" />
              ) : (
                <span className="text-xs text-slate-500">
                  {selected.image_url ? 'Memuat gambar capture...' : 'File gambar capture sudah kedaluwarsa atau belum tersedia.'}
                </span>
              )}
            </div>

            <div className="space-y-3 text-xs">
              {actionError ? <ErrorBanner message={actionError} /> : null}
              {canReview ? (
                <>
                  <div>
                    <label className="block font-semibold text-slate-300">Koreksi Nomor Polisi</label>
                    <input
                      type="text"
                      value={correctedPlate}
                      onChange={(e) => setCorrectedPlate(e.target.value)}
                      className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 font-mono text-slate-100"
                    />
                  </div>
                  <div>
                    <label className="block font-semibold text-slate-300">Catatan Verifikasi</label>
                    <input
                      type="text"
                      value={reviewNotes}
                      onChange={(e) => setReviewNotes(e.target.value)}
                      placeholder="Alasan persetujuan atau koreksi plat"
                      className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-slate-100"
                    />
                  </div>
                  <div className="flex gap-2">
                    <button
                      type="button"
                      disabled={submitting}
                      onClick={() => void handleReview('approve')}
                      className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 font-semibold text-white hover:bg-emerald-500 disabled:opacity-50"
                    >
                      <CheckCircle2 className="h-3.5 w-3.5" />
                      Setujui Hasil
                    </button>
                    <button
                      type="button"
                      disabled={submitting}
                      onClick={() => void handleReview('correct')}
                      className="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-3 py-1.5 font-semibold text-white hover:bg-blue-500 disabled:opacity-50"
                    >
                      <Edit3 className="h-3.5 w-3.5" />
                      Koreksi Plat
                    </button>
                  </div>
                </>
              ) : (
                <p className="text-slate-400">Mode lihat saja (butuh izin review ANPR untuk koreksi/persetujuan).</p>
              )}

              <div className="border-t border-slate-800 pt-2">
                <div className="font-semibold text-slate-300">Riwayat Kendaraan ({history.length})</div>
                <div className="mt-1 max-h-24 space-y-1 overflow-y-auto text-[11px] text-slate-400">
                  {history.length === 0 ? (
                    <span>Tidak ada riwayat tambahan untuk plat ini.</span>
                  ) : (
                    history.map((h) => (
                      <div key={h.id} className="flex justify-between">
                        <span>{h.location?.name ?? 'Lokasi'} ({h.gate?.name ?? 'Gate'})</span>
                        <span>{formatDateTime(h.created_at)}</span>
                      </div>
                    ))
                  )}
                </div>
              </div>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  );
};
