import { apiClient } from './apiClient';
import type { ApiEnvelope, GateCommandRecord, GateControlItem } from '../types';

export const GateService = {
  async listGates(locationId?: number | null): Promise<ApiEnvelope<GateControlItem[]>> {
    return apiClient.get<ApiEnvelope<GateControlItem[]>>('/control-center/gates', {
      location_id: locationId ?? undefined,
    });
  },

  async issueManualCommand(
    gateId: number,
    payload: {
      command: 'OPEN_GATE' | 'CLOSE_GATE' | 'RESET_DEVICE' | 'GET_DEVICE_STATUS';
      reason: string;
      safety_acknowledged: boolean;
    }
  ): Promise<ApiEnvelope<GateCommandRecord>> {
    const res = await apiClient.post<
      ApiEnvelope<GateCommandRecord | { command: GateCommandRecord; idempotent_replay?: boolean }>
    >(`/gates/${gateId}/commands`, payload);
    const raw = res.data;
    const cmd = raw && typeof raw === 'object' && 'command' in raw ? raw.command : (raw as GateCommandRecord);
    return {
      ...res,
      data: cmd,
    };
  },
};
