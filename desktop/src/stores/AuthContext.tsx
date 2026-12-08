import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { AuthService } from '../services/AuthService';
import { ApiClientError, configureApiClient } from '../services/apiClient';
import type { AuthUser } from '../types';
import { isControlCenterEligible } from '../utils/permissions';
import { secureTokenStorage } from '../utils/secureTokenStorage';
import { useSettings } from './SettingsContext';

interface AuthContextValue {
  user: AuthUser | null;
  initializing: boolean;
  isAuthenticated: boolean;
  backendReachable: boolean;
  lastLatencyMs: number | null;
  sessionNotice: string | null;
  login: (identifier: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
  clearSessionNotice: () => void;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export const AuthProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const { activeApiBaseUrl, settings } = useSettings();
  const [user, setUser] = useState<AuthUser | null>(null);
  const [initializing, setInitializing] = useState(true);
  const [backendReachable, setBackendReachable] = useState(true);
  const [lastLatencyMs, setLastLatencyMs] = useState<number | null>(null);
  const [sessionNotice, setSessionNotice] = useState<string | null>(null);

  const handleUnauthorized = useCallback(() => {
    setUser(null);
    setSessionNotice('Token autentikasi kedaluwarsa atau telah dicabut. Silakan login kembali.');
  }, []);

  useEffect(() => {
    configureApiClient({
      getBaseUrl: () => activeApiBaseUrl,
      getTimeoutMs: () => settings.timeoutMs,
      onUnauthorized: handleUnauthorized,
      onNetworkStatusChange: (online, latencyMs) => {
        setBackendReachable(online);
        if (typeof latencyMs === 'number') {
          setLastLatencyMs(latencyMs);
        }
      },
    });
  }, [activeApiBaseUrl, settings.timeoutMs, handleUnauthorized]);

  useEffect(() => {
    let active = true;
    (async () => {
      try {
        const token = await secureTokenStorage.loadToken();
        if (!token) {
          if (active) setInitializing(false);
          return;
        }
        const profile = await AuthService.fetchMe();
        if (!isControlCenterEligible(profile)) {
          await secureTokenStorage.clearToken();
          if (active) {
            setUser(null);
            setSessionNotice('Akses ditolak: NusaPark Control Center hanya untuk Super Admin, Admin, Vendor Staff, dan Teknisi.');
          }
        } else if (active) {
          setUser(profile);
        }
      } catch (err) {
        if (active && err instanceof ApiClientError && err.isNetworkError) {
          setBackendReachable(false);
        }
      } finally {
        if (active) setInitializing(false);
      }
    })();

    return () => {
      active = false;
    };
  }, []);

  const login = useCallback(async (identifier: string, password: string) => {
    setSessionNotice(null);
    const data = await AuthService.login(identifier, password);
    if (!isControlCenterEligible(data.user)) {
      await AuthService.logout();
      throw new ApiClientError(
        'Akses ditolak: Akun Driver tidak memiliki izin masuk ke NusaPark Control Center.',
        { statusCode: 403 }
      );
    }
    setUser(data.user);
    setBackendReachable(true);
  }, []);

  const logout = useCallback(async () => {
    try {
      await AuthService.logout();
    } finally {
      setUser(null);
      setSessionNotice(null);
    }
  }, []);

  return (
    <AuthContext.Provider
      value={{
        user,
        initializing,
        isAuthenticated: Boolean(user),
        backendReachable,
        lastLatencyMs,
        sessionNotice,
        login,
        logout,
        clearSessionNotice: () => setSessionNotice(null),
      }}
    >
      {children}
    </AuthContext.Provider>
  );
};

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider');
  return ctx;
}
