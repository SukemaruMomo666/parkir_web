import { apiClient } from './apiClient';
import type { ApiEnvelope, OverviewPayload } from '../types';

export const DashboardService = {
  async getOverview(vendorId?: number | null): Promise<ApiEnvelope<OverviewPayload>> {
    return apiClient.get<ApiEnvelope<OverviewPayload>>('/control-center/overview', {
      vendor_id: vendorId ?? undefined,
    });
  },
};
