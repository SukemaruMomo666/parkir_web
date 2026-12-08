import { apiClient } from './apiClient';
import type { ApiEnvelope, AuthUser, LoginResponseData } from '../types';
import { secureTokenStorage } from '../utils/secureTokenStorage';

export const AuthService = {
  async login(login: string, password: string): Promise<LoginResponseData> {
    const res = await apiClient.post<ApiEnvelope<LoginResponseData>>(
      '/auth/login',
      {
        login: login.trim(),
        password,
        client_type: 'desktop',
        token_name: 'nusapark-control-center',
        device_name: 'NusaPark Control Center Desktop',
      },
      true
    );

    await secureTokenStorage.saveToken(res.data.token);
    return res.data;
  },

  async fetchMe(): Promise<AuthUser> {
    const res = await apiClient.get<ApiEnvelope<{ user: AuthUser }>>('/auth/me');
    return res.data.user;
  },

  async logout(): Promise<void> {
    try {
      await apiClient.post<ApiEnvelope<unknown>>('/auth/logout', {});
    } finally {
      await secureTokenStorage.clearToken();
    }
  },
};
