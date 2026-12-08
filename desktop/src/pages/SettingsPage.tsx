import React, { useState } from 'react';
import { RotateCcw, Save, ShieldCheck } from 'lucide-react';
import { useSettings } from '../stores/SettingsContext';
import { secureTokenStorage } from '../utils/secureTokenStorage';

export const SettingsPage: React.FC = () => {
  const { settings, activeApiBaseUrl, updateSettings, resetSettings } = useSettings();
  const [savedNotice, setSavedNotice] = useState(false);

  const handleSave = (e: React.FormEvent) => {
    e.preventDefault();
    setSavedNotice(true);
    setTimeout(() => setSavedNotice(false), 2500);
  };

  return (
    <div className="max-w-3xl space-y-5">
      <div>
        <h2 className="text-base font-bold text-slate-100">Pengaturan NusaPark Control Center</h2>
        <p className="text-xs text-slate-400">
          Konfigurasi profil Development &amp; Production terpisah. Tidak ada secret atau token plaintext yang disimpan di pengaturan ini.
        </p>
      </div>

      <form onSubmit={handleSave} className="space-y-4 rounded-xl border border-slate-800 bg-slate-900/75 p-5 text-xs">
        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label htmlFor="set-env" className="block font-semibold text-slate-300">Environment Aktif</label>
            <select
              id="set-env"
              value={settings.environment}
              onChange={(e) =>
                updateSettings({
                  environment: e.target.value === 'production' ? 'production' : 'development',
                })
              }
              className="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100"
            >
              <option value="development">Development</option>
              <option value="production">Production</option>
            </select>
          </div>

          <div>
            <label htmlFor="set-theme" className="block font-semibold text-slate-300">Tema Antarmuka</label>
            <select
              id="set-theme"
              value={settings.theme}
              onChange={(e) =>
                updateSettings({
                  theme: e.target.value === 'light' ? 'light' : 'dark',
                })
              }
              className="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100"
            >
              <option value="dark">NOC Dark (Default)</option>
              <option value="light">NusaPark Light</option>
            </select>
          </div>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label htmlFor="set-dev-url" className="block font-semibold text-slate-300">
              Backend API URL (Development)
            </label>
            <input
              id="set-dev-url"
              type="url"
              value={settings.devApiBaseUrl}
              onChange={(e) => updateSettings({ devApiBaseUrl: e.target.value })}
              className="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-slate-100"
            />
          </div>

          <div>
            <label htmlFor="set-prod-url" className="block font-semibold text-slate-300">
              Backend API URL (Production)
            </label>
            <input
              id="set-prod-url"
              type="url"
              value={settings.prodApiBaseUrl}
              onChange={(e) => updateSettings({ prodApiBaseUrl: e.target.value })}
              className="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-slate-100"
            />
          </div>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label htmlFor="set-timeout" className="block font-semibold text-slate-300">
              Connection Timeout (ms)
            </label>
            <input
              id="set-timeout"
              type="number"
              min={3000}
              max={60000}
              step={1000}
              value={settings.timeoutMs}
              onChange={(e) => updateSettings({ timeoutMs: Number(e.target.value) || 12000 })}
              className="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-slate-100"
            />
          </div>

          <div>
            <label htmlFor="set-poll" className="block font-semibold text-slate-300">
              Refresh Polling Interval (detik)
            </label>
            <input
              id="set-poll"
              type="number"
              min={5}
              max={120}
              step={5}
              value={settings.pollingIntervalSeconds}
              onChange={(e) => updateSettings({ pollingIntervalSeconds: Number(e.target.value) || 15 })}
              className="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-slate-100"
            />
          </div>
        </div>

        <label className="flex items-center gap-2.5 pt-1 text-slate-200">
          <input
            type="checkbox"
            checked={settings.desktopNotificationsEnabled}
            onChange={(e) => updateSettings({ desktopNotificationsEnabled: e.target.checked })}
          />
          <span>Aktifkan peringatan notifikasi desktop untuk error kritis &amp; perangkat offline</span>
        </label>

        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-800 pt-4">
          <div className="text-[11px] text-slate-400">
            Endpoint Aktif: <span className="font-mono text-blue-400">{activeApiBaseUrl}</span>
          </div>
          <div className="flex gap-2">
            <button
              type="button"
              onClick={resetSettings}
              className="inline-flex items-center gap-1 rounded-lg border border-slate-700 px-3 py-1.5 font-semibold text-slate-300 hover:bg-slate-800"
            >
              <RotateCcw className="h-3.5 w-3.5" />
              Reset Default
            </button>
            <button
              type="submit"
              className="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-3.5 py-1.5 font-semibold text-white hover:bg-blue-500"
            >
              <Save className="h-3.5 w-3.5" />
              {savedNotice ? 'Tersimpan' : 'Terapkan Pengaturan'}
            </button>
          </div>
        </div>
      </form>

      {/* Application Metadata */}
      <div className="rounded-xl border border-slate-800 bg-slate-900/60 p-4 text-xs text-slate-400 space-y-1">
        <div className="flex items-center gap-2 font-bold text-slate-200">
          <ShieldCheck className="h-4 w-4 text-emerald-400" />
          Informasi Aplikasi &amp; Keamanan
        </div>
        <div>Aplikasi: NusaPark Control Center Desktop v1.0.0</div>
        <div>Runtime UI: Tauri 2 + React 19 + TypeScript + Vite + Tailwind CSS</div>
        <div>Mekanisme Token: {secureTokenStorage.getStorageBackendLabel()}</div>
      </div>
    </div>
  );
};
