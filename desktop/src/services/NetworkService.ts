import { apiClient } from './apiClient';
import type {
  ApiEnvelope,
  NetworkOverviewPayload,
  RouterAdapterStatus,
} from '../types';

export interface NetworkRouterAdapter {
  readonly code: string;
  readonly displayName: string;
  describeStatus(remoteStatus?: RouterAdapterStatus): RouterAdapterStatus;
}

/**
 * MikroTik RouterOS adapter placeholder:
 * Never attempts unauthorized router connections without valid host credentials.
 */
export const mikrotikNetworkAdapter: NetworkRouterAdapter = {
  code: 'mikrotik_routeros',
  displayName: 'MikroTik RouterOS / VPN Gateway',
  describeStatus(remoteStatus) {
    if (remoteStatus) return remoteStatus;
    return {
      adapter: 'mikrotik_routeros',
      display_name: 'MikroTik RouterOS / VPN Monitor',
      configured: false,
      status: 'not_configured',
      notes: 'Belum dikonfigurasi. Memerlukan endpoint RouterOS REST/API & kredensial resmi pemilik jaringan.',
    };
  },
};

export const NetworkService = {
  async getNetworkStatus(vendorId?: number | null): Promise<ApiEnvelope<NetworkOverviewPayload>> {
    return apiClient.get<ApiEnvelope<NetworkOverviewPayload>>('/control-center/network', {
      vendor_id: vendorId ?? undefined,
    });
  },
};
