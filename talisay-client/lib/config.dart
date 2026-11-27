import 'package:flutter/foundation.dart';

/// Guest app talks to the Laravel resort API (same SQLite/MySQL database as the website).
///
/// Connection order: Account → Server address (saved) → `--dart-define=API_BASE=…` →
/// public Cloudflare guest URL → same-Wi‑Fi LAN → localhost.
///
/// Keep `publicGuestUrl` / `lanHost` in sync via `talisay-resort/start-public.ps1`.
class AppConfig {
  /// Current PC Wi‑Fi LAN IP (`php artisan serve --host=0.0.0.0 --port=8000`).
  static const lanHost = '192.168.254.160';

  /// Live guest portal from `start-public.ps1` (changes when tunnels restart).
  static const publicGuestUrl = String.fromEnvironment(
    'PUBLIC_GUEST_URL',
    defaultValue: 'https://forecasts-blogs-ministers-warming.trycloudflare.com',
  );

  static const apiBaseOverride = String.fromEnvironment('API_BASE', defaultValue: '');

  /// Address saved on the phone from Account → Server address.
  static String? savedBase;

  static String get apiBase {
    final saved = savedBase;
    if (saved != null && saved.isNotEmpty) return saved;
    if (apiBaseOverride.isNotEmpty) return apiBaseOverride;
    if (kIsWeb) return 'http://127.0.0.1:8000';
    switch (defaultTargetPlatform) {
      case TargetPlatform.android:
      case TargetPlatform.iOS:
        // Prefer the public tunnel so the phone works off Wi‑Fi / cellular too.
        if (publicGuestUrl.isNotEmpty) return publicGuestUrl;
        return 'http://$lanHost:8000';
      default:
        return 'http://127.0.0.1:8000';
    }
  }

  static const resortName = 'Talisay Beach Resort';
  static const location = 'Barangay Maslug, Baybay City, Leyte';
  static const tourPath = '/tour';
}
