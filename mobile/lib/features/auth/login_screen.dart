import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/config/app_config.dart';
import '../../core/network/api_client.dart';
import '../../shared/widgets/common_widgets.dart';
import 'auth_provider.dart';
import 'forgot_password_screen.dart';
import 'settings_provider.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _identifierCtrl = TextEditingController();
  final _passwordCtrl = TextEditingController();
  bool _submitting = false;
  bool _obscure = true;
  String? _error;

  @override
  void dispose() {
    _identifierCtrl.dispose();
    _passwordCtrl.dispose();
    super.dispose();
  }

  void _fillDemo(String email, String password) {
    _identifierCtrl.text = email;
    _passwordCtrl.text = password;
    setState(() => _error = null);
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    final auth = context.read<AuthProvider>();
    auth.clearSessionNotice();
    setState(() {
      _submitting = true;
      _error = null;
    });

    try {
      await auth.login(_identifierCtrl.text, _passwordCtrl.text);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) setState(() => _error = 'Gagal menghubungi server NusaPark.');
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final settings = context.watch<SettingsProvider>();
    final alertMessage = _error ?? auth.sessionNotice;
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final muted = isDark ? const Color(0xFF94A3B8) : const Color(0xFF475569);

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 440),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Row(
                          children: [
                            Container(
                              width: 10,
                              height: 10,
                              decoration: const BoxDecoration(
                                color: Color(0xFF10B981),
                                shape: BoxShape.circle,
                              ),
                            ),
                            const SizedBox(width: 8),
                            Text(
                              'NusaPark Smart Ecosystem',
                              style: TextStyle(
                                fontSize: 12,
                                fontWeight: FontWeight.w700,
                                color: muted,
                              ),
                            ),
                          ],
                        ),
                        IconButton(
                          tooltip: settings.isDarkMode ? 'Mode Terang' : 'Mode Gelap',
                          onPressed: () => settings.toggleTheme(!settings.isDarkMode),
                          icon: Icon(
                            settings.isDarkMode
                                ? Icons.light_mode_outlined
                                : Icons.dark_mode_outlined,
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    StaggeredFadeSlide(
                      index: 0,
                      child: GlassHeroBanner(
                        badge: 'SMART GATE • IOT • MOBILE',
                        title: 'NusaPark Mobile',
                        subtitle: 'Masuk untuk membuka palang parkir otomatis, lihat tiket QR, dan pantau transaksi Anda.',
                        imageAsset: 'assets/animations/splash/frame_12.png',
                      ),
                    ),
                    AnimatedSize(
                      duration: const Duration(milliseconds: 220),
                      curve: Curves.easeOutCubic,
                      child: alertMessage != null
                          ? Container(
                              margin: const EdgeInsets.only(bottom: 14),
                              padding: const EdgeInsets.all(12),
                              decoration: BoxDecoration(
                                color: const Color(0xFFEF4444).withValues(alpha: 0.12),
                                borderRadius: BorderRadius.circular(14),
                                border: Border.all(
                                  color: const Color(0xFFEF4444).withValues(alpha: 0.45),
                                ),
                              ),
                              child: Row(
                                children: [
                                  const Icon(Icons.error_outline, size: 18, color: Color(0xFFEF4444)),
                                  const SizedBox(width: 10),
                                  Expanded(
                                    child: Text(
                                      alertMessage,
                                      style: const TextStyle(
                                        color: Color(0xFFEF4444),
                                        fontSize: 12.5,
                                        fontWeight: FontWeight.w600,
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            )
                          : const SizedBox.shrink(),
                    ),
                    StaggeredFadeSlide(
                      index: 1,
                      child: InteractiveGlassCard(
                        padding: const EdgeInsets.all(18),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            TextFormField(
                              key: const Key('login-identifier-field'),
                              controller: _identifierCtrl,
                              keyboardType: TextInputType.emailAddress,
                              textInputAction: TextInputAction.next,
                              decoration: const InputDecoration(
                                labelText: 'Email atau Nomor HP',
                                hintText: 'contoh: alex.driver@nusapark.id',
                                prefixIcon: Icon(Icons.person_outline),
                              ),
                              validator: (v) =>
                                  (v == null || v.trim().isEmpty) ? 'Email atau nomor HP wajib diisi.' : null,
                            ),
                            const SizedBox(height: 14),
                            TextFormField(
                              key: const Key('login-password-field'),
                              controller: _passwordCtrl,
                              obscureText: _obscure,
                              textInputAction: TextInputAction.done,
                              onFieldSubmitted: (_) => _submitting ? null : _submit(),
                              decoration: InputDecoration(
                                labelText: 'Password',
                                prefixIcon: const Icon(Icons.lock_outline),
                                suffixIcon: IconButton(
                                  tooltip: _obscure ? 'Tampilkan password' : 'Sembunyikan password',
                                  onPressed: () => setState(() => _obscure = !_obscure),
                                  icon: Icon(_obscure ? Icons.visibility_off : Icons.visibility),
                                ),
                              ),
                              validator: (v) => (v == null || v.isEmpty) ? 'Password wajib diisi.' : null,
                            ),
                            const SizedBox(height: 6),
                            Align(
                              alignment: Alignment.centerRight,
                              child: TextButton(
                                onPressed: () {
                                  Navigator.of(context).push(
                                    MaterialPageRoute(builder: (_) => const ForgotPasswordScreen()),
                                  );
                                },
                                child: const Text('Lupa Password?'),
                              ),
                            ),
                            const SizedBox(height: 8),
                            FilledButton(
                              key: const Key('login-submit-button'),
                              onPressed: _submitting ? null : _submit,
                              child: AnimatedSwitcher(
                                duration: const Duration(milliseconds: 200),
                                child: _submitting
                                    ? const Row(
                                        key: ValueKey('loading'),
                                        mainAxisAlignment: MainAxisAlignment.center,
                                        children: [
                                          SizedBox(
                                            width: 18,
                                            height: 18,
                                            child: CircularProgressIndicator(
                                              strokeWidth: 2.2,
                                              color: Colors.white,
                                            ),
                                          ),
                                          SizedBox(width: 10),
                                          Text('Memverifikasi...'),
                                        ],
                                      )
                                    : const Row(
                                        key: ValueKey('idle'),
                                        mainAxisAlignment: MainAxisAlignment.center,
                                        children: [
                                          Icon(Icons.login_rounded, size: 18),
                                          SizedBox(width: 8),
                                          Text('Masuk'),
                                        ],
                                      ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                    StaggeredFadeSlide(
                      index: 2,
                      child: InteractiveGlassCard(
                        padding: const EdgeInsets.all(14),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Akses Cepat Demo (1-Klik)',
                              style: TextStyle(
                                fontSize: 12.5,
                                fontWeight: FontWeight.w800,
                                color: isDark ? Colors.white : const Color(0xFF0F172A),
                              ),
                            ),
                            const SizedBox(height: 4),
                            Text(
                              'Pilih peran untuk mengisi akun uji coba secara otomatis:',
                              style: TextStyle(fontSize: 11.5, color: muted),
                            ),
                            const SizedBox(height: 10),
                            Wrap(
                              spacing: 8,
                              runSpacing: 8,
                              children: [
                                ActionChip(
                                  avatar: const Icon(Icons.directions_car_outlined, size: 16),
                                  label: const Text('Driver'),
                                  onPressed: () => _fillDemo('alex.driver@nusapark.id', 'password123'),
                                ),
                                ActionChip(
                                  avatar: const Icon(Icons.badge_outlined, size: 16),
                                  label: const Text('Vendor Staff'),
                                  onPressed: () => _fillDemo('budi.santoso@nusapark.id', 'password123'),
                                ),
                                ActionChip(
                                  avatar: const Icon(Icons.admin_panel_settings_outlined, size: 16),
                                  label: const Text('Super Admin'),
                                  onPressed: () => _fillDemo('raditya.pratama@nusapark.id', 'password123'),
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                    ),
                    StaggeredFadeSlide(
                      index: 3,
                      child: InteractiveGlassCard(
                        padding: const EdgeInsets.all(14),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                const Text(
                                  'Environment API',
                                  style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
                                ),
                                DropdownButton<AppEnvironment>(
                                  value: settings.config.environment,
                                  isDense: true,
                                  underline: const SizedBox.shrink(),
                                  onChanged: (val) {
                                    if (val != null) {
                                      settings.setEnvironment(val);
                                    }
                                  },
                                  items: const [
                                    DropdownMenuItem(value: AppEnvironment.development, child: Text('Development')),
                                    DropdownMenuItem(value: AppEnvironment.production, child: Text('Production')),
                                  ],
                                ),
                              ],
                            ),
                            const SizedBox(height: 4),
                            Text(
                              settings.config.activeApiBaseUrl,
                              style: TextStyle(fontSize: 11.5, color: muted, fontWeight: FontWeight.w600),
                            ),
                            const SizedBox(height: 6),
                            Text(
                              'Catatan OAuth: Google OAuth web menggunakan redirect browser terpisah; login mobile menggunakan token Bearer atau endpoint penukaran ID Token terdedikasi.',
                              style: TextStyle(fontSize: 11, color: muted),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
