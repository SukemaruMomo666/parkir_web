import React, { useState } from 'react';
import { Cable, Plus, RefreshCw } from 'lucide-react';
import { ConfirmModal } from '../components/ConfirmModal';
import { EmptyState } from '../components/EmptyState';
import { ErrorBanner } from '../components/ErrorBanner';
import { StatusBadge } from '../components/StatusBadge';
import { usePolling } from '../hooks/usePolling';
import { ApiClientError } from '../services/apiClient';
import { IntegrationService, LEGACY_ADAPTER_CATALOG } from '../services/IntegrationService';
import { useAuth } from '../stores/AuthContext';
import { useSettings } from '../stores/SettingsContext';
import type { LegacyAdapterType, LegacyIntegrationLogItem } from '../types';
import { formatDateTime } from '../utils/formatters';
import { canManageIntegrations } from '../utils/permissions';

export const LegacyIntegrationPage: React.FC = () => {
  const { user } = useAuth();
  const { settings } = useSettings();
  const canEdit = canManageIntegrations(user);

  const { data, loading, error, isNetworkError, refresh } = usePolling(
    () => IntegrationService.listIntegrations(),
    [],
    settings.pollingIntervalSeconds
  );

  const [createOpen, setCreateOpen] = useState(false);
  const [name, setName] = useState('');
  const [providerType, setProviderType] = useState('legacy_parking_bms');
  const [adapterType, setAdapterType] = useState<LegacyAdapterType>('rest_api');
  const [endpointUrl, setEndpointUrl] = useState('');
  const [credential, setCredential] = useState('');
  const [ownerAuthorized, setOwnerAuthorized] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);

  const [selectedLogs, setSelectedLogs] = useState<{ name: string; logs: LegacyIntegrationLogItem[] } | null>(null);

  const integrations = data?.data ?? [];

  const handleCreate = async () => {
    setFormError(null);
    if (name.trim().length < 3 || !ownerAuthorized) {
      setFormError('Nama sistem minimal 3 karakter dan izin pemilik sistem lama wajib dicentang.');
      return;
    }

    setSubmitting(true);
    try {
      await IntegrationService.createIntegration({
        name: name.trim(),
        provider_type: providerType.trim(),
        adapter_type: adapterType,
        endpoint_url: endpointUrl.trim() || undefined,
        credential: credential.trim() || undefined,
        owner_authorized: ownerAuthorized,
        status: 'testing',
      });
      setCreateOpen(false);
      setName('');
      setEndpointUrl('');
      setCredential('');
      setOwnerAuthorized(false);
      await refresh(true);
    } catch (err) {
      setFormError(err instanceof ApiClientError ? err.message : 'Gagal menyimpan konfigurasi integrasi.');
    } finally {
      setSubmitting(false);
    }
  };

  const openLogs = async (id: number, label: string) => {
    try {
      const res = await IntegrationService.getIntegrationLogs(id);
      setSelectedLogs({ name: label, logs: res.data });
    } catch {
      setSelectedLogs({ name: label, logs: [] });
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-base font-bold text-slate-100">Legacy System Integration</h2>
          <p className="text-xs text-slate-400">
            Menghubungkan sistem parkir lama vendor menggunakan adapter resmi &amp; kredensial ter-hash (tanpa scraping dan tanpa menulis ke DB lama tanpa izin).
          </p>
        </div>
        <div className="flex gap-2">
          <button
            type="button"
            onClick={() => void refresh(false)}
            className="inline-flex items-center gap-1 rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs font-semibold text-slate-200 hover:bg-slate-800"
          >
            <RefreshCw className={`h-3.5 w-3.5 ${loading ? 'animate-spin' : ''}`} />
            Refresh
          </button>
          {canEdit ? (
            <button
              type="button"
              onClick={() => {
                setFormError(null);
                setCreateOpen(true);
              }}
              className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-500"
            >
              <Plus className="h-3.5 w-3.5" />
              Tambah Integrasi
            </button>
          ) : null}
        </div>
      </div>

      {/* Supported Adapter Catalog */}
      <div className="grid gap-3 md:grid-cols-3 xl:grid-cols-5">
        {LEGACY_ADAPTER_CATALOG.map((ad) => (
          <div key={ad.type} className="rounded-xl border border-slate-800 bg-slate-900/60 p-3 text-xs">
            <div className="flex items-center gap-1.5 font-bold text-blue-400">
              <Cable className="h-3.5 w-3.5" />
              {ad.label}
            </div>
            <p className="mt-1 text-[11px] text-slate-400">{ad.description}</p>
          </div>
        ))}
      </div>

      {error ? (
        <ErrorBanner message={error} isNetworkError={isNetworkError} onRetry={() => void refresh(false)} />
      ) : null}

      {integrations.length === 0 && !loading ? (
        <EmptyState
          title="Belum Ada Integrasi Sistem Lama"
          description="Tambahkan konfigurasi integrasi sistem parkir vendor untuk mulai melakukan normalisasi ke format NusaPark."
        />
      ) : (
        <div className="overflow-x-auto rounded-xl border border-slate-800 bg-slate-900/70">
          <table className="w-full text-left text-xs">
            <thead className="border-b border-slate-800 bg-slate-900 text-[11px] uppercase text-slate-400">
              <tr>
                <th className="px-4 py-3">Sistem &amp; Kode</th>
                <th className="px-4 py-3">Vendor</th>
                <th className="px-4 py-3">Adapter</th>
                <th className="px-4 py-3">Endpoint / Koneksi</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3">Sinkronisasi Terakhir</th>
                <th className="px-4 py-3">Error Terakhir</th>
                <th className="px-4 py-3 text-right">Log</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {integrations.map((item) => (
                <tr key={item.id}>
                  <td className="px-4 py-3">
                    <div className="font-semibold text-white">{item.name}</div>
                    <div className="font-mono text-[10px] text-slate-400">{item.integration_code}</div>
                  </td>
                  <td className="px-4 py-3 text-slate-300">{item.vendor_name ?? `Vendor #${item.vendor_id}`}</td>
                  <td className="px-4 py-3 font-mono text-blue-400">{item.adapter_type}</td>
                  <td className="max-w-[200px] truncate px-4 py-3 font-mono text-slate-300">
                    {item.endpoint_url ?? '—'}
                  </td>
                  <td className="px-4 py-3"><StatusBadge status={item.status} /></td>
                  <td className="px-4 py-3 text-slate-400">{formatDateTime(item.last_synced_at)}</td>
                  <td className="max-w-[180px] truncate px-4 py-3 text-rose-300">{item.last_error ?? '—'}</td>
                  <td className="px-4 py-3 text-right">
                    <button
                      type="button"
                      onClick={() => void openLogs(item.id, item.name)}
                      className="rounded-md bg-slate-800 px-2.5 py-1 text-[11px] font-semibold text-slate-200 hover:bg-slate-700"
                    >
                      Lihat Log
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {selectedLogs ? (
        <div className="rounded-xl border border-slate-800 bg-slate-900 p-4 text-xs">
          <div className="flex items-center justify-between border-b border-slate-800 pb-2">
            <span className="font-bold text-white">Riwayat Sinkronisasi: {selectedLogs.name}</span>
            <button type="button" onClick={() => setSelectedLogs(null)} className="text-slate-400 hover:text-white">Tutup</button>
          </div>
          <div className="mt-2 space-y-1.5">
            {selectedLogs.logs.length === 0 ? (
              <p className="text-slate-500">Belum ada log sinkronisasi.</p>
            ) : (
              selectedLogs.logs.map((l) => (
                <div key={l.id} className="flex items-center justify-between border-b border-slate-800/60 pb-1">
                  <div className="flex items-center gap-2">
                    <StatusBadge status={l.status} />
                    <span className="font-mono text-slate-200">{l.event_type}</span>
                    {l.error_message ? <span className="text-rose-300">{l.error_message}</span> : null}
                  </div>
                  <span className="text-slate-500">{formatDateTime(l.logged_at)}</span>
                </div>
              ))
            )}
          </div>
        </div>
      ) : null}

      <ConfirmModal
        open={createOpen}
        title="Konfigurasi Integrasi Sistem Lama"
        subtitle="Kredensial akan di-hash di backend dan tidak pernah disimpan atau ditampilkan dalam plaintext."
        confirmLabel="Simpan Konfigurasi"
        submitting={submitting}
        onCancel={() => setCreateOpen(false)}
        onConfirm={() => void handleCreate()}
      >
        <div className="space-y-3 text-xs">
          {formError ? <ErrorBanner message={formError} /> : null}
          <div>
            <label htmlFor="leg-name" className="block font-semibold text-slate-300">Nama Sistem</label>
            <input
              id="leg-name"
              type="text"
              value={name}
              onChange={(e) => setName(e.target.value)}
              placeholder="Contoh: SecureGate Mall BMS"
              className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-slate-100"
            />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label htmlFor="leg-adapter" className="block font-semibold text-slate-300">Jenis Adapter</label>
              <select
                id="leg-adapter"
                value={adapterType}
                onChange={(e) => setAdapterType(e.target.value as LegacyAdapterType)}
                className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-slate-100"
              >
                {LEGACY_ADAPTER_CATALOG.map((a) => (
                  <option key={a.type} value={a.type}>{a.label}</option>
                ))}
              </select>
            </div>
            <div>
              <label htmlFor="leg-provider" className="block font-semibold text-slate-300">Provider Type</label>
              <input
                id="leg-provider"
                type="text"
                value={providerType}
                onChange={(e) => setProviderType(e.target.value)}
                className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-slate-100"
              />
            </div>
          </div>
          <div>
            <label htmlFor="leg-endpoint" className="block font-semibold text-slate-300">Endpoint / Host Koneksi</label>
            <input
              id="leg-endpoint"
              type="text"
              value={endpointUrl}
              onChange={(e) => setEndpointUrl(e.target.value)}
              placeholder="https://legacy-api.vendor.local/v1"
              className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-slate-100"
            />
          </div>
          <div>
            <label htmlFor="leg-secret" className="block font-semibold text-slate-300">Kredensial / API Key (Opsional, Write-Only)</label>
            <input
              id="leg-secret"
              type="password"
              value={credential}
              onChange={(e) => setCredential(e.target.value)}
              placeholder="Akan di-hash di Laravel backend"
              className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-slate-100"
            />
          </div>
          <label className="flex items-start gap-2 rounded-lg border border-slate-800 bg-slate-950/60 p-2.5 text-slate-300">
            <input
              type="checkbox"
              checked={ownerAuthorized}
              onChange={(e) => setOwnerAuthorized(e.target.checked)}
              className="mt-0.5"
            />
            <span>Pemilik sistem parkir lama telah memberikan otorisasi resmi untuk integrasi baca/sinkronisasi.</span>
          </label>
        </div>
      </ConfirmModal>
    </div>
  );
};
