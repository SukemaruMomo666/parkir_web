import { recordClientApiCall } from '../utils/apiTelemetry';
import { secureTokenStorage } from '../utils/secureTokenStorage';

export class ApiClientError extends Error {
  statusCode: number;
  errorCode?: string;
  isNetworkError: boolean;
  isUnauthorized: boolean;
  validationErrors?: Record<string, string[]>;

  constructor(
    message: string,
    options: {
      statusCode?: number;
      errorCode?: string;
      isNetworkError?: boolean;
      validationErrors?: Record<string, string[]>;
    } = {}
  ) {
    super(message);
    this.name = 'ApiClientError';
    this.statusCode = options.statusCode ?? 0;
    this.errorCode = options.errorCode;
    this.isNetworkError = Boolean(options.isNetworkError);
    this.isUnauthorized = this.statusCode === 401;
    this.validationErrors = options.validationErrors;
  }
}

interface ApiClientConfig {
  getBaseUrl: () => string;
  getTimeoutMs: () => number;
  onUnauthorized?: () => void;
  onNetworkStatusChange?: (online: boolean, latencyMs?: number) => void;
}

const config: ApiClientConfig = {
  getBaseUrl: () => 'http://127.0.0.1:8000/api/v1',
  getTimeoutMs: () => 12000,
};

export function configureApiClient(next: Partial<ApiClientConfig>): void {
  Object.assign(config, next);
}

export function getApiBaseUrl(): string {
  return config.getBaseUrl().replace(/\/+$/, '');
}

async function performRequest<T>(
  method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
  path: string,
  options: {
    body?: unknown;
    query?: Record<string, string | number | boolean | undefined | null>;
    skipAuth?: boolean;
    retryAttempt?: number;
  } = {}
): Promise<T> {
  const baseUrl = getApiBaseUrl();
  const normalizedPath = path.startsWith('/') ? path : `/${path}`;
  const url = new URL(`${baseUrl}${normalizedPath}`);

  if (options.query) {
    for (const [k, v] of Object.entries(options.query)) {
      if (v !== undefined && v !== null && v !== '' && v !== 'all') {
        url.searchParams.set(k, String(v));
      }
    }
  }

  const headers: Record<string, string> = {
    Accept: 'application/json',
  };
  if (options.body !== undefined) {
    headers['Content-Type'] = 'application/json';
  }
  if (!options.skipAuth) {
    const token = await secureTokenStorage.loadToken();
    if (token) {
      headers.Authorization = `Bearer ${token}`;
    }
  }

  const controller = new AbortController();
  const timeoutId = setTimeout(() => controller.abort(), config.getTimeoutMs());
  const startedAt = performance.now();

  try {
    const response = await fetch(url.toString(), {
      method,
      headers,
      body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
      signal: controller.signal,
    });

    const elapsedMs = performance.now() - startedAt;
    clearTimeout(timeoutId);

    config.onNetworkStatusChange?.(true, Math.round(elapsedMs));

    const contentType = response.headers.get('content-type') ?? '';
    const isJson = contentType.includes('application/json');
    const payload = isJson ? await response.json() : await response.text();

    recordClientApiCall({
      endpoint: url.toString(),
      method,
      statusCode: response.status,
      responseTimeMs: elapsedMs,
      error: response.ok
        ? null
        : typeof payload === 'object' && payload && 'message' in payload
          ? String((payload as Record<string, unknown>).message)
          : `HTTP ${response.status}`,
    });

    if (response.status === 401 && !options.skipAuth) {
      await secureTokenStorage.clearToken();
      config.onUnauthorized?.();
      throw new ApiClientError(
        (typeof payload === 'object' && payload && 'message' in payload
          ? String((payload as Record<string, unknown>).message)
          : 'Sesi autentikasi berakhir. Silakan login kembali.'),
        { statusCode: 401 }
      );
    }

    if (!response.ok) {
      const msg =
        typeof payload === 'object' && payload && 'message' in payload
          ? String((payload as Record<string, unknown>).message)
          : `Permintaan gagal dengan status HTTP ${response.status}.`;
      const errorCode =
        typeof payload === 'object' && payload && 'error_code' in payload
          ? String((payload as Record<string, unknown>).error_code)
          : undefined;
      const validationErrors =
        typeof payload === 'object' && payload && 'errors' in payload
          ? ((payload as Record<string, unknown>).errors as Record<string, string[]>)
          : undefined;

      throw new ApiClientError(msg, {
        statusCode: response.status,
        errorCode,
        validationErrors,
      });
    }

    return payload as T;
  } catch (err) {
    clearTimeout(timeoutId);
    const elapsedMs = performance.now() - startedAt;

    if (err instanceof ApiClientError) {
      throw err;
    }

    // Safe single retry ONLY for idempotent GET network failures
    const attempt = options.retryAttempt ?? 0;
    if (method === 'GET' && attempt < 1) {
      return performRequest<T>(method, path, {
        ...options,
        retryAttempt: attempt + 1,
      });
    }

    config.onNetworkStatusChange?.(false);

    const isAbort = err instanceof Error && err.name === 'AbortError';
    const message = isAbort
      ? `Koneksi ke server melebihi batas waktu (${config.getTimeoutMs()} ms).`
      : 'Tidak dapat terhubung ke server Laravel NusaPark. Periksa koneksi jaringan atau Backend API URL.';

    recordClientApiCall({
      endpoint: url.toString(),
      method,
      statusCode: 0,
      responseTimeMs: elapsedMs,
      error: message,
    });

    throw new ApiClientError(message, {
      statusCode: 0,
      isNetworkError: true,
    });
  }
}

export const apiClient = {
  get: <T>(
    path: string,
    query?: Record<string, string | number | boolean | undefined | null>
  ) => performRequest<T>('GET', path, { query }),

  post: <T>(path: string, body?: unknown, skipAuth = false) =>
    performRequest<T>('POST', path, { body, skipAuth }),

  patch: <T>(path: string, body?: unknown) =>
    performRequest<T>('PATCH', path, { body }),

  put: <T>(path: string, body?: unknown) =>
    performRequest<T>('PUT', path, { body }),

  delete: <T>(path: string) => performRequest<T>('DELETE', path),
};
