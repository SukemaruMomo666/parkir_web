import React, { useState } from 'react';
import { PermissionGuard } from './components/PermissionGuard';
import { DesktopLayout } from './layouts/DesktopLayout';
import { AnprMonitoringPage } from './pages/AnprMonitoringPage';
import { ApiMonitorPage } from './pages/ApiMonitorPage';
import { DeviceMonitoringPage } from './pages/DeviceMonitoringPage';
import { EventLogsPage } from './pages/EventLogsPage';
import { GateControlPage } from './pages/GateControlPage';
import { LegacyIntegrationPage } from './pages/LegacyIntegrationPage';
import { LoginPage } from './pages/LoginPage';
import { NetworkMonitoringPage } from './pages/NetworkMonitoringPage';
import { OverviewDashboardPage } from './pages/OverviewDashboardPage';
import { RemoteSupportPage } from './pages/RemoteSupportPage';
import { SettingsPage } from './pages/SettingsPage';
import { AuthProvider, useAuth } from './stores/AuthContext';
import { SettingsProvider } from './stores/SettingsContext';
import type { NavSectionId } from './types';
import { SECTION_PERMISSIONS } from './utils/permissions';

export const ControlCenterShell: React.FC<{ initialSection?: NavSectionId }> = ({
  initialSection = 'overview',
}) => {
  const { isAuthenticated, initializing } = useAuth();
  const [section, setSection] = useState<NavSectionId>(initialSection);

  if (initializing) {
    return (
      <div className="flex h-screen items-center justify-center bg-slate-950 text-xs text-slate-400">
        Memeriksa sesi NusaPark Control Center...
      </div>
    );
  }

  if (!isAuthenticated) {
    return <LoginPage />;
  }

  const renderSection = () => {
    switch (section) {
      case 'overview':
        return <OverviewDashboardPage />;
      case 'devices':
        return <DeviceMonitoringPage />;
      case 'gates':
        return <GateControlPage />;
      case 'anpr':
        return <AnprMonitoringPage />;
      case 'network':
        return <NetworkMonitoringPage />;
      case 'integrations':
        return <LegacyIntegrationPage />;
      case 'api-monitor':
        return <ApiMonitorPage />;
      case 'event-logs':
        return <EventLogsPage />;
      case 'remote-support':
        return <RemoteSupportPage />;
      case 'settings':
        return <SettingsPage />;
    }
  };

  return (
    <DesktopLayout activeSection={section} onSelectSection={setSection}>
      <PermissionGuard requiredPermissions={SECTION_PERMISSIONS[section]}>
        {renderSection()}
      </PermissionGuard>
    </DesktopLayout>
  );
};

export const App: React.FC = () => (
  <SettingsProvider>
    <AuthProvider>
      <ControlCenterShell />
    </AuthProvider>
  </SettingsProvider>
);

export default App;
