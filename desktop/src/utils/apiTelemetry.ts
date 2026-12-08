import type { ApiMonitorRecord } from '../types';

const SENSITIVE_PATTERN = /(token|password|secret|authorization|credential|api_key)/i;

type TelemetryListener = () => void;

const clientRecords: ApiMonitorRecord[] = [];
const listeners = new Set<TelemetryListener>();
const MAX_RECORDS = 100;

export function sanitizeEndpoint(url: string): string {
  try {
    const parsed = new URL(url);
    const params = new URLSearchParams(parsed.search);
    for (const key of Array.from(params.keys())) {
      if (SENSITIVE_PATTERN.test(key)) {
        params.set(key, '[REDACTED]');
      }
    }
    const qs = params.toString();
    return `${parsed.pathname}${qs ? `?${qs}` : ''}`;
  } catch {
    return url.split('?')[0] ?? url;
  }
}

export function recordClientApiCall(entry: {
  endpoint: string;
  method: string;
  statusCode: number;
  responseTimeMs: number;
  error?: string | null;
}): void {
  const safeError = entry.error && SENSITIVE_PATTERN.test(entry.error)
    ? '[REDACTED ERROR DETAIL]'
    : (entry.error ?? null);

  clientRecords.unshift({
    id: `cli-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
    endpoint: sanitizeEndpoint(entry.endpoint),
    method: entry.method.toUpperCase(),
    status_code: entry.statusCode,
    response_time_ms: Math.round(entry.responseTimeMs),
    source: 'NusaPark Control Center (Desktop)',
    device_type: 'desktop_client',
    error: safeError,
    timestamp: new Date().toISOString(),
  });

  if (clientRecords.length > MAX_RECORDS) {
    clientRecords.length = MAX_RECORDS;
  }

  for (const listener of listeners) {
    listener();
  }
}

export function getClientApiTelemetry(): ApiMonitorRecord[] {
  return [...clientRecords];
}

export function clearClientApiTelemetry(): void {
  clientRecords.length = 0;
  for (const listener of listeners) {
    listener();
  }
}

export function subscribeApiTelemetry(listener: TelemetryListener): () => void {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}
