import React from 'react';

const STATUS_MAP: Record<string, string> = {
  online: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
  active: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
  operational: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
  healthy: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
  executed: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
  completed: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
  approved: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
  matched: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
  resolved: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
  success: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
  open: 'bg-blue-500/15 text-blue-400 border-blue-500/30',

  pending: 'bg-amber-500/15 text-amber-400 border-amber-500/30',
  queued: 'bg-amber-500/15 text-amber-400 border-amber-500/30',
  delivered: 'bg-amber-500/15 text-amber-400 border-amber-500/30',
  acknowledged: 'bg-amber-500/15 text-amber-400 border-amber-500/30',
  executing: 'bg-amber-500/15 text-amber-400 border-amber-500/30',
  maintenance: 'bg-amber-500/15 text-amber-400 border-amber-500/30',
  warning: 'bg-amber-500/15 text-amber-400 border-amber-500/30',
  testing: 'bg-amber-500/15 text-amber-400 border-amber-500/30',
  manual_review: 'bg-amber-500/15 text-amber-400 border-amber-500/30',
  investigating: 'bg-amber-500/15 text-amber-400 border-amber-500/30',

  offline: 'bg-rose-500/15 text-rose-400 border-rose-500/30',
  failed: 'bg-rose-500/15 text-rose-400 border-rose-500/30',
  fault: 'bg-rose-500/15 text-rose-400 border-rose-500/30',
  error: 'bg-rose-500/15 text-rose-400 border-rose-500/30',
  critical: 'bg-rose-500/15 text-rose-400 border-rose-500/30',
  rejected: 'bg-rose-500/15 text-rose-400 border-rose-500/30',
  expired: 'bg-rose-500/15 text-rose-400 border-rose-500/30',

  not_configured: 'bg-slate-500/15 text-slate-300 border-slate-500/30',
  unassigned: 'bg-slate-500/15 text-slate-300 border-slate-500/30',
  unknown: 'bg-slate-500/15 text-slate-300 border-slate-500/30',
  inactive: 'bg-slate-500/15 text-slate-300 border-slate-500/30',
  closed: 'bg-slate-500/15 text-slate-300 border-slate-500/30',
  info: 'bg-blue-500/15 text-blue-400 border-blue-500/30',
};

export const StatusBadge: React.FC<{ status: string | null | undefined; label?: string }> = ({
  status,
  label,
}) => {
  const key = (status ?? 'unknown').toLowerCase();
  const tone = STATUS_MAP[key] ?? 'bg-slate-500/15 text-slate-300 border-slate-500/30';

  return (
    <span className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide ${tone}`}>
      <span className="h-1.5 w-1.5 rounded-full bg-current" />
      {label ?? key.replace(/_/g, ' ')}
    </span>
  );
};
