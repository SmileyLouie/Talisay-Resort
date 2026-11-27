import 'package:flutter/foundation.dart';

/// Housekeeping staff app talks to the Laravel API (same database as guest/staff portals).
///
/// Connection order: saved server → `--dart-define=API_BASE=…` → public guest URL → LAN.
/// Keep URLs in sync via `talisay-resort/start-public.ps1`.
class AppConfig {
  /// Current PC Wi-Fi LAN IP.
  static const lanHost = '192.168.254.160';

  static const publicGuestUrl = String.fromEnvironment(
    'PUBLIC_GUEST_URL',
    defaultValue: 'https://forecasts-blogs-ministers-warming.trycloudflare.com',
  );

  static const apiBaseOverride = String.fromEnvironment('API_BASE', defaultValue: '');

  /// Address saved on the phone from Settings.
  static String? savedBase;

  static String get apiBase {
    final saved = savedBase;
    if (saved != null && saved.isNotEmpty) return saved;
    if (apiBaseOverride.isNotEmpty) return apiBaseOverride;
    if (kIsWeb) return 'http://127.0.0.1:8000';
    switch (defaultTargetPlatform) {
      case TargetPlatform.android:
      case TargetPlatform.iOS:
        if (publicGuestUrl.isNotEmpty) return publicGuestUrl;
        return 'http://$lanHost:8000';
      default:
        return 'http://127.0.0.1:8000';
    }
  }

  static const resortName = 'Talisay Beach Resort';
  static const appName = 'Housekeeping';
  static const location = 'Barangay Maslug, Baybay City, Leyte';
}
