import { useCallback, useEffect, useRef, useState } from 'react';
import { ApiClientError } from '../services/apiClient';

export function usePolling<T>(
  fetcher: () => Promise<T>,
  deps: unknown[] = [],
  intervalSeconds = 15,
  enabled = true
) {
  const [data, setData] = useState<T | null>(null);
  const [loading, setLoading] = useState<boolean>(enabled);
  const [error, setError] = useState<string | null>(null);
  const [isNetworkError, setIsNetworkError] = useState(false);
  const [lastUpdated, setLastUpdated] = useState<string | null>(null);
  const fetcherRef = useRef(fetcher);
  fetcherRef.current = fetcher;

  const refresh = useCallback(async (silent = false) => {
    if (!silent) setLoading(true);
    try {
      const result = await fetcherRef.current();
      setData(result);
      setError(null);
      setIsNetworkError(false);
      setLastUpdated(new Date().toISOString());
    } catch (err) {
      if (err instanceof ApiClientError) {
        setError(err.message);
        setIsNetworkError(err.isNetworkError);
      } else {
        setError(err instanceof Error ? err.message : 'Gagal memuat data dari server.');
        setIsNetworkError(false);
      }
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (!enabled) return;
    void refresh(false);
    const id = setInterval(() => {
      void refresh(true);
    }, Math.max(5, intervalSeconds) * 1000);
    return () => clearInterval(id);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [enabled, intervalSeconds, refresh, ...deps]);

  return { data, loading, error, isNetworkError, lastUpdated, refresh };
}
