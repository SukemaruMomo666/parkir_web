import { apiClient } from './apiClient';
import type {
  ApiEnvelope,
  LegacyAdapterType,
  LegacyIntegrationItem,
  LegacyIntegrationLogItem,
} from '../types';

export interface LegacyAdapterDefinition {
  type: LegacyAdapterType;
  label: string;
  description: string;
  requiresEndpoint: boolean;
}

export const LEGACY_ADAPTER_CATALOG: LegacyAdapterDefinition[] = [
  {
    type: 'rest_api',
    label: 'REST API Adapter',
    description: 'Sinkronisasi dua arah dengan REST API sistem parkir eksisting menggunakan kredensial ter-hash.',
    requiresEndpoint: true,
  },
  {
    type: 'webhook',
    label: 'Webhook Adapter',
    description: 'Menerima callback event masuk/keluar/settlement dari sistem vendor melalui HMAC signature.',
    requiresEndpoint: true,
  },
  {
    type: 'readonly_db',
    label: 'Database Read-Only Connector',
    description: 'Pembacaan data historis/tarif tanpa mengubah skema atau record database sistem lama.',
    requiresEndpoint: true,
  },
  {
    type: 'csv_sync',
    label: 'CSV Import / Export Adapter',
    description: 'Pertukaran batch terstruktur untuk rekonsiliasi transaksi atau master kendaraan.',
    requiresEndpoint: false,
  },
  {
    type: 'local_gateway_agent',
    label: 'Local Gateway Agent',
    description: 'Agen lokal di jaringan LAN gerbang untuk sistem lama berbasis serial/desktop lokal.',
    requiresEndpoint: true,
  },
];

export const IntegrationService = {
  async listIntegrations(vendorId?: number | null): Promise<ApiEnvelope<LegacyIntegrationItem[]>> {
    return apiClient.get<ApiEnvelope<LegacyIntegrationItem[]>>('/control-center/integrations', {
      vendor_id: vendorId ?? undefined,
    });
  },

  async createIntegration(payload: {
    vendor_id?: number;
    location_id?: number;
    name: string;
    provider_type: string;
    adapter_type: LegacyAdapterType;
    endpoint_url?: string;
    credential?: string;
    owner_authorized: boolean;
    status?: 'active' | 'inactive' | 'testing' | 'error';
  }): Promise<ApiEnvelope<LegacyIntegrationItem>> {
    return apiClient.post<ApiEnvelope<LegacyIntegrationItem>>('/control-center/integrations', payload);
  },

  async updateIntegration(
    id: number,
    payload: {
      name?: string;
      endpoint_url?: string;
      credential?: string;
      status?: 'active' | 'inactive' | 'testing' | 'error';
    }
  ): Promise<ApiEnvelope<LegacyIntegrationItem>> {
    return apiClient.patch<ApiEnvelope<LegacyIntegrationItem>>(`/control-center/integrations/${id}`, payload);
  },

  async getIntegrationLogs(id: number): Promise<ApiEnvelope<LegacyIntegrationLogItem[]>> {
    return apiClient.get<ApiEnvelope<LegacyIntegrationLogItem[]>>(`/control-center/integrations/${id}/logs`);
  },
};
