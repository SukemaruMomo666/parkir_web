import React from 'react';
import {
  Activity,
  Cable,
  Camera,
  Cpu,
  DoorOpen,
  FileClock,
  Headset,
  LayoutDashboard,
  LogOut,
  Network,
  Settings,
  ShieldCheck,
  Wifi,
  WifiOff,
} from 'lucide-react';
import { useAuth } from '../stores/AuthContext';
import { useSettings } from '../stores/SettingsContext';
import type { NavSectionId } from '../types';
import { canAccessSection } from '../utils/permissions';

export const NAV_ITEMS: Array<{
  id: NavSectionId;
  label: string;
  icon: React.FC<{ className?: string }>;
}> = [
  { id: 'overview', label: 'Overview Dashboard', icon: LayoutDashboard },
  { id: 'devices', label: 'Device Monitoring', icon: Cpu },
  { id: 'gates', label: 'Gate Control', icon: DoorOpen },
  { id: 'anpr', label: 'ANPR Monitoring', icon: Camera },
  { id: 'network', label: 'Network Monitoring', icon: Network },
  { id: 'integrations', label: 'Legacy System Integration', icon: Cable },
  { id: 'api-monitor', label: 'API Monitor', icon: Activity },
  { id: 'event-logs', label: 'Event Logs', icon: FileClock },
  { id: 'remote-support', label: 'Remote Support', icon: Headset },
  { id: 'settings', label: 'Settings', icon: Settings },
];

interface DesktopLayoutProps {
  activeSection: NavSectionId;
  onSelectSection: (section: NavSectionId) => void;
  children: React.ReactNode;
}

export const DesktopLayout: React.FC<DesktopLayoutProps> = ({
  activeSection,
  onSelectSection,
  children,
}) => {
  const { user, logout, backendReachable, lastLatencyMs } = useAuth();
  const { settings } = useSettings();
  const isLight = settings.theme === 'light';

  const currentItem = NAV_ITEMS.find((i) => i.id === activeSection) ?? NAV_ITEMS[0];

  return (
    <div
      className={`flex h-screen w-full overflow-hidden ${
        isLight ? 'bg-slate-50 text-slate-900' : 'bg-slate-950 text-slate-100'
      }`}
    >
      {/* Left Desktop Sidebar Navigation */}
      <aside
        className={`flex w-64 shrink-0 flex-col border-r ${
          isLight
            ? 'border-slate-200 bg-slate-900 text-slate-100'
            : 'border-slate-800/90 bg-slate-900/95 text-slate-100'
        }`}
      >
        <div className="flex items-center gap-3 border-b border-slate-800 px-5 py-4">
          <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-blue-600 font-black text-white shadow-lg shadow-blue-600/30">
            NP
          </div>
          <div className="min-w-0">
            <div className="truncate text-sm font-bold tracking-tight text-white">NusaPark</div>
            <div className="truncate text-[11px] font-medium text-blue-400">Control Center v1.0</div>
          </div>
        </div>

        <nav className="flex-1 space-y-1 overflow-y-auto px-3 py-4" aria-label="Navigasi Control Center">
          {NAV_ITEMS.map((item) => {
            const Icon = item.icon;
            const allowed = canAccessSection(user, item.id);
            const active = activeSection === item.id;
            return (
              <button
                key={item.id}
                type="button"
                disabled={!allowed}
                onClick={() => onSelectSection(item.id)}
                className={`flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-xs font-medium transition ${
                  active
                    ? 'bg-blue-600 text-white shadow-sm shadow-blue-600/30'
                    : allowed
                      ? 'text-slate-300 hover:bg-slate-800 hover:text-white'
                      : 'cursor-not-allowed text-slate-600 opacity-50'
                }`}
              >
                <Icon className="h-4 w-4 shrink-0" />
                <span className="truncate">{item.label}</span>
              </button>
            );
          })}
        </nav>

        {/* Operator Identity Footer */}
        <div className="border-t border-slate-800 p-3">
          <div className="rounded-lg bg-slate-950/70 px-3 py-2.5">
            <div className="flex items-center gap-2">
              <ShieldCheck className="h-4 w-4 shrink-0 text-emerald-400" />
              <div className="min-w-0">
                <div className="truncate text-xs font-semibold text-white">{user?.name}</div>
                <div className="truncate text-[10px] uppercase tracking-wider text-slate-400">
                  {user?.role}
                </div>
              </div>
            </div>
            <button
              type="button"
              onClick={() => void logout()}
              className="mt-2.5 flex w-full items-center justify-center gap-1.5 rounded-md border border-slate-700 bg-slate-800/80 px-2.5 py-1.5 text-[11px] font-semibold text-slate-200 hover:bg-rose-600/20 hover:border-rose-500/40 hover:text-rose-200"
            >
              <LogOut className="h-3.5 w-3.5" />
              Logout Sesi
            </button>
          </div>
        </div>
      </aside>

      {/* Main Content Area */}
      <div className="flex min-w-0 flex-1 flex-col overflow-hidden">
        {/* Top NOC Telemetry Bar */}
        <header
          className={`flex h-14 shrink-0 items-center justify-between border-b px-6 ${
            isLight ? 'border-slate-200 bg-white' : 'border-slate-800 bg-slate-900/70'
          }`}
        >
          <div className="flex items-center gap-3">
            <h1 className="text-sm font-bold tracking-tight">{currentItem.label}</h1>
            <span
              className={`rounded-md px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider ${
                settings.environment === 'production'
                  ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/30'
                  : 'bg-amber-500/15 text-amber-400 border border-amber-500/30'
              }`}
            >
              {settings.environment}
            </span>
          </div>

          <div className="flex items-center gap-3 text-xs">
            <div
              className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-medium ${
                backendReachable
                  ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-400'
                  : 'border-rose-500/30 bg-rose-500/10 text-rose-400'
              }`}
            >
              {backendReachable ? <Wifi className="h-3.5 w-3.5" /> : <WifiOff className="h-3.5 w-3.5" />}
              <span>{backendReachable ? 'API Terhubung' : 'Koneksi Terputus'}</span>
              {backendReachable && lastLatencyMs !== null ? (
                <span className="text-slate-400">({lastLatencyMs} ms)</span>
              ) : null}
            </div>
            <span className="hidden text-[11px] text-slate-400 sm:inline">
              Polling {settings.pollingIntervalSeconds}s
            </span>
          </div>
        </header>

        <main className="flex-1 overflow-y-auto p-6">{children}</main>
      </div>
    </div>
  );
};
