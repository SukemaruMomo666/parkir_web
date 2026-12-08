import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/config/app_config.dart';
import '../auth/auth_provider.dart';
import '../auth/settings_provider.dart';

class ProfileScreen extends StatelessWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final settings = context.watch<SettingsProvider>();
    final user = auth.user;

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(user?.name ?? 'User', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                Text(user?.email ?? '', style: const TextStyle(color: Colors.grey, fontSize: 13)),
                const SizedBox(height: 10),
                Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  children: [
                    Chip(label: Text('Role: ${user?.role ?? ""}')),
                    Chip(label: Text('Permissions: ${user?.permissions.length ?? 0}')),
                  ],
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 12),
        Card(
          child: Column(
            children: [
              SwitchListTile(
                title: const Text('Mode Gelap (Dark Mode)'),
                value: settings.isDarkMode,
                onChanged: (v) {
                  settings.toggleTheme(v);
                },
              ),
              ListTile(
                title: const Text('Environment Backend'),
                subtitle: Text(settings.config.activeApiBaseUrl, style: const TextStyle(fontSize: 11)),
                trailing: DropdownButton<AppEnvironment>(
                  value: settings.config.environment,
                  onChanged: (v) {
                    if (v != null) {
                      settings.setEnvironment(v);
                      auth.apiClient.updateConfig(settings.config);
                    }
                  },
                  items: const [
                    DropdownMenuItem(value: AppEnvironment.development, child: Text('Dev')),
                    DropdownMenuItem(value: AppEnvironment.production, child: Text('Prod')),
                  ],
                ),
              ),
              ListTile(
                title: const Text('Penyimpanan Token Aman'),
                subtitle: Text(auth.apiClient.tokenStorage.backendLabel, style: const TextStyle(fontSize: 11)),
                leading: const Icon(Icons.verified_user_outlined, color: Color(0xFF10B981)),
              ),
            ],
          ),
        ),
        const SizedBox(height: 18),
        FilledButton.tonalIcon(
          key: const Key('logout-button'),
          onPressed: () async {
            final ok = await showDialog<bool>(
              context: context,
              builder: (ctx) => AlertDialog(
                title: const Text('Konfirmasi Logout'),
                content: const Text('Keluar dan cabut token sesi aplikasi mobile dari server?'),
                actions: [
                  TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Batal')),
                  FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Logout')),
                ],
              ),
            );
            if (ok == true) await auth.logout();
          },
          icon: const Icon(Icons.logout, color: Color(0xFFEF4444)),
          label: const Text('Logout', style: TextStyle(color: Color(0xFFEF4444))),
        ),
      ],
    );
  }
}
