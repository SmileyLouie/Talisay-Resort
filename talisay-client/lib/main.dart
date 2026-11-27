import 'package:flutter/material.dart';
import 'package:talisay_client/config.dart';
import 'package:talisay_client/repository.dart';
import 'package:talisay_client/site.dart';
import 'package:talisay_client/theme.dart';
import 'package:talisay_client/web_ui.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final repository = await ResortRepository.load();
  runApp(ResortApp(repository: repository));
}

class ResortApp extends StatefulWidget {
  const ResortApp({super.key, required this.repository});
  final ResortRepository repository;

  @override
  State<ResortApp> createState() => _ResortAppState();
}

class _ResortAppState extends State<ResortApp> {
  int _version = 0;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: AppConfig.resortName,
      debugShowCheckedModeBanner: false,
      theme: ResortTheme.light(),
      builder: (context, child) => ResortScope(
        repository: widget.repository,
        version: _version,
        onAuthChanged: () => setState(() => _version++),
        child: child!,
      ),
      home: const GuestLanding(),
    );
  }
}
