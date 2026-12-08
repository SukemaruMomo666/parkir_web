import React, { useState } from 'react';
import { Lock, Server, ShieldAlert } from 'lucide-react';
import { ApiClientError } from '../services/apiClient';
import { useAuth } from '../stores/AuthContext';
import { useSettings } from '../stores/SettingsContext';
import { secureTokenStorage } from '../utils/secureTokenStorage';

export const LoginPage: React.FC = () => {
  const { login, sessionNotice, clearSessionNotice } = useAuth();
  const { settings, activeApiBaseUrl, updateSettings } = useSettings();
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    clearSessionNotice();
    setError(null);
    if (!identifier.trim() || !password) {
      setError('Email/nomor telepon dan password wajib diisi.');
      return;
    }

    setSubmitting(true);
    try {
      await login(identifier, password);
    } catch (err) {
      if (err instanceof ApiClientError) {
        setError(err.message);
      } else {
        setError('Gagal melakukan autentikasi ke backend Laravel.');
      }
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="flex min-h-screen items-center justify-center bg-slate-950 p-6 text-slate-100">
      <div className="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900/90 p-7 shadow-2xl">
        <div className="flex items-center gap-3">
          <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-600 font-black text-white shadow-lg shadow-blue-600/30">
            NP
          </div>
          <div>
            <h1 className="text-lg font-bold tracking-tight text-white">NusaPark Control Center</h1>
            <p className="text-xs text-slate-400">
              Pusat Operasi Super Admin, Admin &amp; Teknisi
            </p>
          </div>
        </div>

        {(sessionNotice || error) ? (
          <div
            role="alert"
            className="mt-5 flex items-start gap-2.5 rounded-xl border border-rose-500/40 bg-rose-950/40 p-3 text-xs text-rose-200"
          >
            <ShieldAlert className="mt-0.5 h-4 w-4 shrink-0 text-rose-400" />
            <span>{error ?? sessionNotice}</span>
          </div>
        ) : null}

        <form onSubmit={handleSubmit} className="mt-5 space-y-4">
          <div>
            <label htmlFor="cc-login-id" className="block text-xs font-semibold text-slate-300">
              Email atau Nomor HP Akun Terdaftar
            </label>
            <input
              id="cc-login-id"
              type="text"
              autoComplete="username"
              value={identifier}
              onChange={(e) => setIdentifier(e.target.value)}
              placeholder="admin@nusapark.id"
              className="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-blue-500 focus:outline-none"
            />
          </div>

          <div>
            <label htmlFor="cc-login-pw" className="block text-xs font-semibold text-slate-300">
              Password
            </label>
            <input
              id="cc-login-pw"
              type="password"
              autoComplete="current-password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              placeholder="••••••••"
              className="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-blue-500 focus:outline-none"
            />
          </div>

          <div className="rounded-lg border border-slate-800 bg-slate-950/60 p-3">
            <div className="flex items-center justify-between text-[11px] text-slate-400">
              <span className="inline-flex items-center gap-1.5">
                <Server className="h-3.5 w-3.5 text-blue-400" />
                Environment Target
              </span>
              <select
                aria-label="Environment Target"
                value={settings.environment}
                onChange={(e) =>
                  updateSettings({
                    environment: e.target.value === 'production' ? 'production' : 'development',
                  })
                }
                className="rounded border border-slate-700 bg-slate-900 px-2 py-0.5 text-[11px] text-slate-200"
              >
                <option value="development">Development</option>
                <option value="production">Production</option>
              </select>
            </div>
            <div className="mt-1 truncate font-mono text-[10px] text-slate-500">
              {activeApiBaseUrl}
            </div>
          </div>

          <button
            type="submit"
            disabled={submitting}
            className="flex w-full items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-500 disabled:opacity-50"
          >
            <Lock className="h-4 w-4" />
            {submitting ? 'Memverifikasi Kredensial...' : 'Masuk ke Control Center'}
          </button>
        </form>

        <div className="mt-5 border-t border-slate-800 pt-3 text-center text-[11px] text-slate-500">
          Penyimpanan Token: {secureTokenStorage.getStorageBackendLabel()} • Tanpa penyimpanan password plaintext
        </div>
      </div>
    </div>
  );
};
