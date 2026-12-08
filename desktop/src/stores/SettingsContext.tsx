import React, { createContext, useContext, useEffect, useMemo, useState } from 'react';
import type { DesktopSettings } from '../types';

const SETTINGS_STORAGE_KEY = 'nusapark_cc_settings_v1';

const DEFAULT_SETTINGS: DesktopSettings = {
  environment: (import.meta.env.VITE_DEFAULT_ENV === 'production' ? 'production' : 'development'),
  devApiBaseUrl: import.meta.env.VITE_API_BASE_URL_DEV || 'http://127.0.0.1:8000/api/v1',
  prodApiBaseUrl: import.meta.env.VITE_API_BASE_URL_PROD || 'https://api.nusapark.id/api/v1',
  timeoutMs: 12000,
  pollingIntervalSeconds: 15,
  theme: 'dark',
  desktopNotificationsEnabled: true,
};

function readNonSecretSettings(): DesktopSettings {
  try {
    const raw = window.localStorage.getItem(SETTINGS_STORAGE_KEY);
    if (!raw) return DEFAULT_SETTINGS;
    const parsed = JSON.parse(raw) as Partial<DesktopSettings>;
    return {
      ...DEFAULT_SETTINGS,
      environment: parsed.environment === 'production' ? 'production' : 'development',
      devApiBaseUrl: typeof parsed.devApiBaseUrl === 'string' && parsed.devApiBaseUrl ? parsed.devApiBaseUrl : DEFAULT_SETTINGS.devApiBaseUrl,
      prodApiBaseUrl: typeof parsed.prodApiBaseUrl === 'string' && parsed.prodApiBaseUrl ? parsed.prodApiBaseUrl : DEFAULT_SETTINGS.prodApiBaseUrl,
      timeoutMs: typeof parsed.timeoutMs === 'number' && parsed.timeoutMs >= 3000 ? parsed.timeoutMs : DEFAULT_SETTINGS.timeoutMs,
      pollingIntervalSeconds: typeof parsed.pollingIntervalSeconds === 'number' && parsed.pollingIntervalSeconds >= 5 ? parsed.pollingIntervalSeconds : DEFAULT_SETTINGS.pollingIntervalSeconds,
      theme: parsed.theme === 'light' ? 'light' : 'dark',
      desktopNotificationsEnabled: parsed.desktopNotificationsEnabled ?? true,
    };
  } catch {
    return DEFAULT_SETTINGS;
  }
}

interface SettingsContextValue {
  settings: DesktopSettings;
  activeApiBaseUrl: string;
  updateSettings: (partial: Partial<DesktopSettings>) => void;
  resetSettings: () => void;
}

const SettingsContext = createContext<SettingsContextValue | null>(null);

export const SettingsProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [settings, setSettings] = useState<DesktopSettings>(() => readNonSecretSettings());

  const activeApiBaseUrl = useMemo(() => {
    return settings.environment === 'production'
      ? settings.prodApiBaseUrl
      : settings.devApiBaseUrl;
  }, [settings]);

  useEffect(() => {
    try {
      window.localStorage.setItem(SETTINGS_STORAGE_KEY, JSON.stringify(settings));
    } catch {
      // Ignore storage quota errors cleanly
    }
  }, [settings]);

  const value = useMemo<SettingsContextValue>(() => ({
    settings,
    activeApiBaseUrl,
    updateSettings: (partial) => setSettings((prev) => ({ ...prev, ...partial })),
    resetSettings: () => setSettings(DEFAULT_SETTINGS),
  }), [settings, activeApiBaseUrl]);

  return <SettingsContext.Provider value={value}>{children}</SettingsContext.Provider>;
};

export function useSettings(): SettingsContextValue {
  const ctx = useContext(SettingsContext);
  if (!ctx) throw new Error('useSettings must be used inside SettingsProvider');
  return ctx;
}
