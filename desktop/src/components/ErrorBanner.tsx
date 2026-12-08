import React from 'react';
import { AlertTriangle, RefreshCw, WifiOff } from 'lucide-react';

interface ErrorBannerProps {
  message: string;
  isNetworkError?: boolean;
  onRetry?: () => void;
}

export const ErrorBanner: React.FC<ErrorBannerProps> = ({
  message,
  isNetworkError,
  onRetry,
}) => (
  <div
    role="alert"
    className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-500/40 bg-rose-950/40 px-4 py-3 text-sm text-rose-200"
  >
    <div className="flex items-center gap-2.5">
      {isNetworkError ? (
        <WifiOff className="h-4 w-4 shrink-0 text-rose-400" />
      ) : (
        <AlertTriangle className="h-4 w-4 shrink-0 text-rose-400" />
      )}
      <span>{message}</span>
    </div>
    {onRetry ? (
      <button
        type="button"
        onClick={onRetry}
        className="inline-flex items-center gap-1.5 rounded-lg border border-rose-400/40 bg-rose-900/40 px-3 py-1.5 text-xs font-semibold text-rose-100 hover:bg-rose-900/70"
      >
        <RefreshCw className="h-3.5 w-3.5" />
        Coba Lagi
      </button>
    ) : null}
  </div>
);
