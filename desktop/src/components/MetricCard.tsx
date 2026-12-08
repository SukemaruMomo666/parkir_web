import React from 'react';

interface MetricCardProps {
  title: string;
  value: string | number;
  subtitle?: string;
  tone?: 'default' | 'success' | 'warning' | 'danger' | 'accent';
  icon?: React.ReactNode;
}

const TONE_ACCENTS: Record<NonNullable<MetricCardProps['tone']>, string> = {
  default: 'border-slate-800 bg-slate-900/80',
  accent: 'border-blue-500/30 bg-slate-900/90',
  success: 'border-emerald-500/30 bg-slate-900/90',
  warning: 'border-amber-500/30 bg-slate-900/90',
  danger: 'border-rose-500/30 bg-slate-900/90',
};

export const MetricCard: React.FC<MetricCardProps> = ({
  title,
  value,
  subtitle,
  tone = 'default',
  icon,
}) => {
  return (
    <div className={`rounded-xl border p-4 shadow-sm transition-colors ${TONE_ACCENTS[tone]}`}>
      <div className="flex items-start justify-between gap-2">
        <span className="text-xs font-medium uppercase tracking-wider text-slate-400">{title}</span>
        {icon ? <span className="text-slate-400">{icon}</span> : null}
      </div>
      <div className="mt-2 text-2xl font-bold tracking-tight text-slate-100">{value}</div>
      {subtitle ? <div className="mt-1 text-xs text-slate-400">{subtitle}</div> : null}
    </div>
  );
};
