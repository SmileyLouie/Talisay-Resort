import 'package:flutter/material.dart';
import 'package:talisay_housekeeping/api.dart';
import 'package:talisay_housekeeping/config.dart';
import 'package:talisay_housekeeping/screens/login_screen.dart';
import 'package:talisay_housekeeping/screens/shell.dart';
import 'package:talisay_housekeeping/theme.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final api = await HousekeepingApi.load();
  runApp(HousekeepingApp(api: api));
}

class HousekeepingApp extends StatefulWidget {
  const HousekeepingApp({super.key, required this.api});
  final HousekeepingApi api;

  @override
  State<HousekeepingApp> createState() => _HousekeepingAppState();
}

class _HousekeepingAppState extends State<HousekeepingApp> {
  late bool _signedIn = widget.api.isSignedIn;

  void _refreshAuth() => setState(() => _signedIn = widget.api.isSignedIn);

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: '${AppConfig.appName} · ${AppConfig.resortName}',
      debugShowCheckedModeBanner: false,
      theme: HkTheme.light(),
      home: _signedIn
          ? StaffShell(api: widget.api, onSignedOut: _refreshAuth)
          : LoginScreen(api: widget.api, onSignedIn: _refreshAuth),
    );
  }
}
