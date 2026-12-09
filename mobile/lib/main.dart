import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import 'core/network/api_client.dart';
import 'core/security/token_storage.dart';
import 'core/theme/app_theme.dart';
import 'features/auth/auth_provider.dart';
import 'features/auth/login_screen.dart';
import 'features/auth/settings_provider.dart';
import 'features/auth/splash_screen.dart';
import 'features/dashboard/home_shell.dart';
import 'shared/services/auth_service.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const NusaParkMobileApp());
}

class NusaParkMobileApp extends StatelessWidget {
  final TokenStorage? tokenStorage;
  final ApiClient? apiClientOverride;
  final bool autoBootstrap;

  const NusaParkMobileApp({
    super.key,
    this.tokenStorage,
    this.apiClientOverride,
    this.autoBootstrap = true,
  });

  @override
  Widget build(BuildContext context) {
    final storage = tokenStorage ?? SecureTokenStorage();
    final settingsProvider = SettingsProvider()..loadFromPrefs();
    final client = apiClientOverride ?? ApiClient(tokenStorage: storage);
    final authProvider = AuthProvider(
      apiClient: client,
      authService: AuthService(client),
    );
    if (autoBootstrap) {
      authProvider.bootstrap(
        minSplash: apiClientOverride == null
            ? const Duration(milliseconds: 2600)
            : Duration.zero,
      );
    }

    return MultiProvider(
      providers: [
        ChangeNotifierProvider<SettingsProvider>.value(value: settingsProvider),
        Provider<ApiClient>.value(value: client),
        ChangeNotifierProvider<AuthProvider>.value(value: authProvider),
      ],
      child: Consumer2<SettingsProvider, AuthProvider>(
        builder: (context, settings, auth, _) {
          client.updateConfig(settings.config);
          return MaterialApp(
            title: 'NusaPark Mobile',
            debugShowCheckedModeBanner: false,
            theme: NusaParkTheme.light(),
            darkTheme: NusaParkTheme.dark(),
            themeMode: settings.themeMode,
            home: auth.initializing
                ? const SplashScreen()
                : auth.isAuthenticated
                    ? const HomeShell()
                    : const LoginScreen(),
          );
        },
      ),
    );
  }
}
