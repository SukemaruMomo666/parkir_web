import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import App, { ControlCenterShell } from '../App';
import { AuthProvider } from '../stores/AuthContext';
import { SettingsProvider } from '../stores/SettingsContext';
import type { AuthUser, NavSectionId } from '../types';
import { secureTokenStorage } from '../utils/secureTokenStorage';

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

const SUPER_ADMIN_USER: AuthUser = {
  id: 1,
  name: 'Raka Super Admin',
  email: 'superadmin@nusapark.id',
  role: 'Super Admin',
  roles: ['super_admin'],
  permissions: [
    'view_platform_dashboard',
    'manage_platform_iot',
    'manage_iot_devices',
    'open_gate',
    'manage_gates',
    'manage_api',
    'view_audit_logs',
    'manage_vendors',
  ],
  active_vendor_id: null,
};

const TECHNICIAN_READONLY_USER: AuthUser = {
  id: 2,
  name: 'Andi Teknisi',
  email: 'teknisi@nusapark.id',
  role: 'Technical Admin',
  roles: ['technical_admin'],
  permissions: ['view_platform_dashboard', 'manage_platform_iot', 'manage_iot_devices'],
  active_vendor_id: null,
};

const DRIVER_USER: AuthUser = {
  id: 3,
  name: 'Budi Driver',
  email: 'driver@nusapark.id',
  role: 'Driver',
  roles: ['driver'],
  permissions: ['view_own_sessions', 'create_reservations'],
  active_vendor_id: null,
};

function renderSection(section: NavSectionId) {
  return render(
    <SettingsProvider>
      <AuthProvider>
        <ControlCenterShell initialSection={section} />
      </AuthProvider>
    </SettingsProvider>
  );
}

describe('NusaPark Control Center Desktop Suite', () => {
  beforeEach(async () => {
    await secureTokenStorage.clearToken();
  });

  it('01. Login flow stores bearer token in secure storage (not localStorage) and loads Dashboard', async () => {
    const fetchMock = vi.fn(async (input: RequestInfo | URL) => {
      const url = String(input);
      if (url.endsWith('/auth/login')) {
        return jsonResponse({
          status: 'success',
          data: {
            user: SUPER_ADMIN_USER,
            token: 'secret-desktop-bearer-token-123',
            token_type: 'Bearer',
            expires_at: null,
            abilities: ['*'],
          },
        });
      }
      if (url.includes('/control-center/overview')) {
        return jsonResponse({
          status: 'success',
          data: {
            kpis: {
              total_locations: 12,
              total_gates: 28,
              total_devices: 34,
              devices_online: 31,
              devices_offline: 3,
              devices_maintenance: 1,
              gates_active: 26,
              gates_faulty: 2,
              active_vehicles_parked: 145,
              transactions_today: 410,
              revenue_today: 6150000,
              system_errors_24h: 2,
            },
            recent_activities: [],
          },
        });
      }
      return jsonResponse({ status: 'success', data: [] });
    });
    vi.stubGlobal('fetch', fetchMock);

    render(<App />);

    await userEvent.type(await screen.findByLabelText(/Email atau Nomor HP/i), 'superadmin@nusapark.id');
    await userEvent.type(screen.getByLabelText(/Password/i), 'password123');
    await userEvent.click(screen.getByRole('button', { name: /Masuk ke Control Center/i }));

    await waitFor(() => {
      expect(screen.getByText('Ringkasan Infrastruktur Nasional')).toBeInTheDocument();
    });

    // Verify token saved via secureTokenStorage & NEVER leaked to localStorage
    expect(await secureTokenStorage.loadToken()).toBe('secret-desktop-bearer-token-123');
    expect(JSON.stringify(window.localStorage)).not.toContain('secret-desktop-bearer-token-123');
    expect(screen.getByText('145')).toBeInTheDocument();
  });

  it('02. Logout calls backend revocation endpoint and clears token cleanly', async () => {
    await secureTokenStorage.saveToken('active-token-to-revoke');
    const fetchMock = vi.fn(async (input: RequestInfo | URL) => {
      const url = String(input);
      if (url.endsWith('/auth/me')) return jsonResponse({ status: 'success', data: { user: SUPER_ADMIN_USER } });
      if (url.endsWith('/auth/logout')) return jsonResponse({ status: 'success', message: 'Logged out' });
      return jsonResponse({ status: 'success', data: { kpis: null, recent_activities: [] } });
    });
    vi.stubGlobal('fetch', fetchMock);

    renderSection('overview');
    await waitFor(() => expect(screen.getByText('Raka Super Admin')).toBeInTheDocument());

    await userEvent.click(screen.getByRole('button', { name: /Logout Sesi/i }));
    await waitFor(() => expect(screen.getByRole('button', { name: /Masuk ke Control Center/i })).toBeInTheDocument());

    expect(await secureTokenStorage.loadToken()).toBeNull();
    expect(fetchMock).toHaveBeenCalledWith(expect.stringContaining('/auth/logout'), expect.any(Object));
  });

  it('03. Expired token (401) automatically logs operator out with clear session message', async () => {
    await secureTokenStorage.saveToken('expired-token');
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL) => {
        const url = String(input);
        if (url.endsWith('/auth/me')) {
          return jsonResponse({ status: 'error', message: 'Token expired' }, 401);
        }
        return jsonResponse({}, 401);
      })
    );

    renderSection('overview');
    await waitFor(() => {
      expect(screen.getByText(/Sesi autentikasi berakhir|Token autentikasi kedaluwarsa/i)).toBeInTheDocument();
    });
    expect(await secureTokenStorage.loadToken()).toBeNull();
  });

  it('04. Rejects Driver login and enforces permission guards on Technician vs Admin', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL) => {
        const url = String(input);
        if (url.endsWith('/auth/login')) {
          return jsonResponse({
            status: 'success',
            data: { user: DRIVER_USER, token: 'drv-tok', token_type: 'Bearer', expires_at: null, abilities: [] },
          });
        }
        return jsonResponse({ status: 'success', message: 'ok' });
      })
    );

    render(<App />);
    await userEvent.type(await screen.findByLabelText(/Email atau Nomor HP/i), 'driver@nusapark.id');
    await userEvent.type(screen.getByLabelText(/Password/i), 'password123');
    await userEvent.click(screen.getByRole('button', { name: /Masuk ke Control Center/i }));

    await waitFor(() => {
      expect(screen.getByText(/Akun Driver tidak memiliki izin/i)).toBeInTheDocument();
    });

    // Technician without open_gate sees read-only notice on Gate Control
    await secureTokenStorage.saveToken('tech-tok');
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL) => {
        const url = String(input);
        if (url.endsWith('/auth/me')) return jsonResponse({ status: 'success', data: { user: TECHNICIAN_READONLY_USER } });
        if (url.includes('/control-center/gates')) {
          return jsonResponse({
            status: 'success',
            data: [
              {
                id: 5,
                vendor_id: 1,
                vendor_name: 'PT Alpha',
                location_id: 1,
                location_name: 'Sudirman Hub',
                gate_code: 'GT-01',
                gate_name: 'Entry Gate 1',
                direction: 'entry',
                operational_status: 'operational',
                connection_status: 'online',
                barrier_state: 'closed',
                components: { esp32_status: 'online', servo_status: 'closed', camera_status: 'online', sensor_status: 'reported' },
                device: null,
                latest_command: null,
                recent_sessions: [],
              },
            ],
          });
        }
        return jsonResponse({ status: 'success', data: [] });
      })
    );

    renderSection('gates');
    await waitFor(() => {
      expect(screen.getByText(/Read-only \(butuh izin open_gate\)/i)).toBeInTheDocument();
    });
    expect(screen.queryByRole('button', { name: /Open Gate/i })).not.toBeInTheDocument();
  });

  it('05. Overview Dashboard renders real API KPIs without dummy data and handles empty state cleanly', async () => {
    await secureTokenStorage.saveToken('tok-empty');
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL) => {
        const url = String(input);
        if (url.endsWith('/auth/me')) return jsonResponse({ status: 'success', data: { user: SUPER_ADMIN_USER } });
        if (url.includes('/control-center/overview')) {
          return jsonResponse({
            status: 'success',
            data: {
              kpis: {
                total_locations: 0,
                total_gates: 0,
                total_devices: 0,
                devices_online: 0,
                devices_offline: 0,
                devices_maintenance: 0,
                gates_active: 0,
                gates_faulty: 0,
                active_vehicles_parked: 0,
                transactions_today: 0,
                revenue_today: 0,
                system_errors_24h: 0,
              },
              recent_activities: [],
            },
          });
        }
        return jsonResponse({ status: 'success', data: [] });
      })
    );

    renderSection('overview');
    await waitFor(() => {
      expect(screen.getByText(/Belum ada aktivitas event sistem tercatat/i)).toBeInTheDocument();
    });
  });

  it('06. Device Monitoring filters devices and loads hardware telemetry + command detail', async () => {
    await secureTokenStorage.saveToken('tok-dev');
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL) => {
        const url = String(input);
        if (url.endsWith('/auth/me')) return jsonResponse({ status: 'success', data: { user: SUPER_ADMIN_USER } });
        if (url.includes('/iot/devices/11')) {
          return jsonResponse({
            status: 'success',
            data: {
              device: {
                id: 11,
                vendor_id: 1,
                location_id: 1,
                gate_id: 2,
                device_code: 'ESP32-ENT-11',
                device_name: 'Cam Gate 11',
                device_type: 'esp32_controller',
                serial_number: 'SN-11',
                connection_status: 'online',
                operational_status: 'active',
                is_online: true,
                last_seen_at: '2026-12-08T07:00:00Z',
                last_heartbeat_at: '2026-12-08T07:00:00Z',
                heartbeat_interval_seconds: 30,
                firmware_version: '2.1.4',
                uptime_seconds: 3600,
                local_ip: '192.168.10.11',
                mac_address: 'AA:BB:CC:11:22:33',
                last_error_message: null,
              },
              credentials: [],
              latest_telemetry: [{ id: 1, rssi_dbm: -52, temperature_c: 42, recorded_at: '2026-12-08T07:00:00Z' }],
              recent_logs: [],
            },
          });
        }
        if (url.includes('/control-center/devices/11/commands')) {
          return jsonResponse({ status: 'success', data: [] });
        }
        if (url.includes('/iot/devices')) {
          return jsonResponse({
            status: 'success',
            data: [
              {
                id: 11,
                vendor_id: 1,
                location_id: 1,
                gate_id: 2,
                device_code: 'ESP32-ENT-11',
                device_name: 'Cam Gate 11',
                device_type: 'esp32_controller',
                serial_number: 'SN-11',
                connection_status: 'online',
                operational_status: 'active',
                is_online: true,
                last_seen_at: null,
                last_heartbeat_at: '2026-12-08T07:00:00Z',
                heartbeat_interval_seconds: 30,
                firmware_version: '2.1.4',
                uptime_seconds: 3600,
                local_ip: '192.168.10.11',
                mac_address: 'AA:BB:CC:11:22:33',
                last_error_message: null,
                vendor: { id: 1, name: 'PT Alpha' },
                location: { id: 1, name: 'Plaza Central', code: 'LOC-1' },
                gate: { id: 2, code: 'GT-1', name: 'Gate In 1', direction: 'entry' },
              },
            ],
          });
        }
        return jsonResponse({ status: 'success', data: [] });
      })
    );

    renderSection('devices');
    await waitFor(() => expect(screen.getByText('ESP32-ENT-11')).toBeInTheDocument());

    await userEvent.click(screen.getByRole('button', { name: /Detail/i }));
    await waitFor(() => expect(screen.getByText(/Detail Perangkat ESP32-ENT-11/i)).toBeInTheDocument());
    expect(screen.getByText(/RSSI -52 dBm/i)).toBeInTheDocument();
  });

  it('07. Manual Gate Command requires confirmation + reason and displays pending backend queue status', async () => {
    await secureTokenStorage.saveToken('tok-gate');
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL) => {
        const url = String(input);
        if (url.endsWith('/auth/me')) return jsonResponse({ status: 'success', data: { user: SUPER_ADMIN_USER } });
        if (url.includes('/control-center/gates')) {
          return jsonResponse({
            status: 'success',
            data: [
              {
                id: 9,
                vendor_id: 1,
                vendor_name: 'PT Alpha',
                location_id: 1,
                location_name: 'Sudirman Hub',
                gate_code: 'GT-09',
                gate_name: 'Emergency Exit 9',
                direction: 'exit',
                operational_status: 'operational',
                connection_status: 'online',
                barrier_state: 'closed',
                components: { esp32_status: 'online', servo_status: 'closed', camera_status: 'online', sensor_status: 'reported' },
                device: null,
                latest_command: null,
                recent_sessions: [],
              },
            ],
          });
        }
        if (url.endsWith('/gates/9/commands')) {
          return jsonResponse({
            status: 'success',
            data: {
              id: 99,
              command_uuid: 'uuid-99',
              vendor_id: 1,
              location_id: 1,
              gate_id: 9,
              iot_device_id: 1,
              command_type: 'OPEN_GATE',
              source: 'manual',
              reason: 'Ambulance emergency pass',
              status: 'pending',
              error_message: null,
              issued_at: '2026-12-08T07:05:00Z',
              executed_at: null,
              expires_at: '2026-12-08T07:06:00Z',
            },
          });
        }
        return jsonResponse({ status: 'success', data: [] });
      })
    );

    renderSection('gates');
    await waitFor(() => expect(screen.getByText('Emergency Exit 9')).toBeInTheDocument());

    await userEvent.click(screen.getByRole('button', { name: /Open Gate/i }));
    await userEvent.type(screen.getByLabelText(/Alasan Tindakan Manual/i), 'Ambulance emergency pass');
    await userEvent.click(screen.getByRole('checkbox'));
    await userEvent.click(screen.getByRole('button', { name: /Kirim Perintah ke Gate Engine/i }));

    await waitFor(() => {
      expect(screen.getByText(/status: pending.*Menunggu eksekusi ESP32/i)).toBeInTheDocument();
    });
  });

  it('08. API errors & Network disconnection display non-blocking error banner without crashing', async () => {
    await secureTokenStorage.saveToken('tok-err');
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL) => {
        const url = String(input);
        if (url.endsWith('/auth/me')) return jsonResponse({ status: 'success', data: { user: SUPER_ADMIN_USER } });
        if (url.includes('/control-center/network')) {
          throw new TypeError('Failed to fetch');
        }
        return jsonResponse({ status: 'error', message: 'Internal Server Error' }, 500);
      })
    );

    renderSection('network');
    await waitFor(() => {
      expect(screen.getByRole('alert')).toHaveTextContent(/Tidak dapat terhubung ke server Laravel NusaPark/i);
    });
  });

  it('09. ANPR Monitoring renders API captures (non-live notice) and submits plate correction', async () => {
    await secureTokenStorage.saveToken('tok-anpr');
    const fetchMock = vi.fn(async (input: RequestInfo | URL) => {
      const url = String(input);
      if (url.endsWith('/auth/me')) return jsonResponse({ status: 'success', data: { user: SUPER_ADMIN_USER } });
      if (url.includes('/anpr/recognitions/50/review')) {
        return jsonResponse({ status: 'success', data: { recognition: { id: 50, review_status: 'corrected' } } });
      }
      if (url.includes('/anpr/vehicles/')) {
        return jsonResponse({ status: 'success', data: [] });
      }
      if (url.includes('/anpr/recognitions')) {
        return jsonResponse({
          status: 'success',
          data: [
            {
              id: 50,
              recognition_uuid: 'rec-50',
              vendor_id: 1,
              location_id: 1,
              gate_id: 1,
              iot_device_id: 1,
              raw_plate: 'B 1234 XY',
              normalized_plate: 'B 1234 XY',
              plate_key: 'B1234XY',
              pattern_valid: true,
              confidence_score: 74.2,
              confidence_tier: 'medium',
              processing_status: 'manual_review',
              processing_time_ms: 140,
              provider_name: 'mock',
              is_simulated: true,
              review_status: 'pending',
              review_notes: null,
              error_message: null,
              image_url: null,
              location: { id: 1, code: 'L1', name: 'Sudirman Plaza' },
              gate: { id: 1, code: 'G1', name: 'Entry 1', direction: 'entry' },
              created_at: '2026-12-08T07:10:00Z',
            },
          ],
        });
      }
      return jsonResponse({ status: 'success', data: [] });
    });
    vi.stubGlobal('fetch', fetchMock);

    renderSection('anpr');
    await screen.findByText('Capture Feed API (Non-Live Stream)');
    expect(await screen.findByText('B 1234 XY')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: /Periksa/i }));
    await waitFor(() => expect(screen.getByText(/Inspeksi Pengenalan Plat #50/i)).toBeInTheDocument());

    await userEvent.type(screen.getByPlaceholderText(/Alasan persetujuan atau koreksi plat/i), 'Verified visually');
    await userEvent.click(screen.getByRole('button', { name: /Koreksi Plat/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(expect.stringContaining('/anpr/recognitions/50/review'), expect.any(Object));
    });
  });

  it('10. Legacy System Integration configuration lists adapters and validates owner authorization', async () => {
    await secureTokenStorage.saveToken('tok-int');
    const fetchMock = vi.fn(async (input: RequestInfo | URL) => {
      const url = String(input);
      if (url.endsWith('/auth/me')) return jsonResponse({ status: 'success', data: { user: SUPER_ADMIN_USER } });
      if (url.endsWith('/control-center/integrations') && !url.includes('logs')) {
        return jsonResponse({ status: 'success', data: [] });
      }
      return jsonResponse({ status: 'success', data: { id: 1, name: 'Mall Old System', status: 'testing' } }, 201);
    });
    vi.stubGlobal('fetch', fetchMock);

    renderSection('integrations');
    await waitFor(() => expect(screen.getByText('REST API Adapter')).toBeInTheDocument());
    expect(screen.getByText('Database Read-Only Connector')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: /Tambah Integrasi/i }));
    await userEvent.type(screen.getByLabelText(/Nama Sistem/i), 'Mall Old System');
    await userEvent.click(screen.getByRole('checkbox'));
    await userEvent.click(screen.getByRole('button', { name: /Simpan Konfigurasi/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        expect.stringContaining('/control-center/integrations'),
        expect.objectContaining({ method: 'POST' })
      );
    });
  });
});
