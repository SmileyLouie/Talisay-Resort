import 'dart:async';

import 'package:flutter/material.dart';
import 'package:talisay_housekeeping/api.dart';
import 'package:talisay_housekeeping/config.dart';
import 'package:talisay_housekeeping/theme.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key, required this.api, required this.onSignedIn});

  final HousekeepingApi api;
  final VoidCallback onSignedIn;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _login = TextEditingController();
  final _password = TextEditingController();
  final _server = TextEditingController(text: AppConfig.apiBase);
  bool _busy = false;
  bool _hidePassword = true;
  bool _showServer = false;
  bool _submitted = false;
  String? _error;
  List<String> _heroImages = const [];
  int _slideIndex = 0;
  Timer? _slideTimer;

  @override
  void initState() {
    super.initState();
    widget.api.heroImages().then((imgs) {
      if (!mounted || imgs.isEmpty) return;
      setState(() => _heroImages = imgs);
      if (imgs.length > 1) {
        _slideTimer = Timer.periodic(const Duration(seconds: 6), (_) {
          if (!mounted) return;
          setState(() => _slideIndex = (_slideIndex + 1) % _heroImages.length);
        });
      }
    });
  }

  String? get _loginError {
    final v = _login.text.trim();
    if (!_submitted && v.isEmpty) return null;
    if (v.isEmpty) return 'Enter your email or staff ID.';
    if (v.contains('@') && !RegExp(r'^[^\s@]+@[^\s@]+\.[^\s@]{2,}$').hasMatch(v)) {
      return 'Enter a valid email address.';
    }
    return null;
  }

  String? get _passwordError {
    final v = _password.text;
    if (!_submitted && v.isEmpty) return null;
    if (v.isEmpty) return 'Enter your password.';
    return null;
  }

  String? get _serverError {
    if (!_showServer) return null;
    final v = _server.text.trim();
    if (v.isEmpty) return 'Enter the API base URL.';
    final uri = Uri.tryParse(v);
    if (uri == null || !(uri.isScheme('http') || uri.isScheme('https')) || uri.host.isEmpty) {
      return 'Enter a valid http:// or https:// address.';
    }
    return null;
  }

  @override
  void dispose() {
    _slideTimer?.cancel();
    _login.dispose();
    _password.dispose();
    _server.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() => _submitted = true);
    final login = _login.text.trim();
    if (_loginError != null || _passwordError != null || _serverError != null) {
      setState(() => _error = _loginError ?? _passwordError ?? _serverError);
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      if (_showServer) {
        await HousekeepingApi.saveServer(_server.text);
      }
      await widget.api.signIn(login, _password.text);
      if (mounted) widget.onSignedIn();
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } catch (_) {
      setState(() => _error = 'Cannot reach the resort server. Check the API address and try again.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(24, 36, 24, 24),
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(24),
              child: SizedBox(
                height: 172,
                child: Stack(
                  fit: StackFit.expand,
                  children: [
                    if (_heroImages.isNotEmpty)
                      AnimatedSwitcher(
                        duration: const Duration(milliseconds: 900),
                        child: Image.network(
                          _heroImages[_slideIndex % _heroImages.length],
                          key: ValueKey(_heroImages[_slideIndex % _heroImages.length]),
                          fit: BoxFit.cover,
                          width: double.infinity,
                          height: double.infinity,
                          errorBuilder: (_, __, ___) => const ColoredBox(color: HkTheme.navyDeep),
                        ),
                      ),
                    Container(
                      decoration: BoxDecoration(
                        gradient: LinearGradient(
                          begin: Alignment.topLeft,
                          end: Alignment.bottomRight,
                          colors: _heroImages.isNotEmpty
                              ? const [Color(0xA6082F49), Color(0xCC0C4A6E)]
                              : const [HkTheme.navyDeep, HkTheme.azure],
                        ),
                      ),
                      padding: const EdgeInsets.all(22),
                      child: const Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Icon(Icons.cleaning_services_rounded, color: Colors.white, size: 28),
                          Spacer(),
                          Text(
                            AppConfig.resortName,
                            style: TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w800),
                          ),
                          SizedBox(height: 4),
                          Text(
                            'Staff & Housekeeping Portal',
                            style: TextStyle(color: Color(0xFFBAE6FD), fontSize: 14, fontWeight: FontWeight.w600),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 28),
            const Text('Sign in', style: TextStyle(fontSize: 24, fontWeight: FontWeight.w800)),
            const SizedBox(height: 6),
            const Text(
              'For housekeeping attendants and resort staff. Guests use the client app.',
              style: TextStyle(color: HkTheme.muted, height: 1.4),
            ),
            const SizedBox(height: 22),
            TextField(
              controller: _login,
              keyboardType: TextInputType.emailAddress,
              textInputAction: TextInputAction.next,
              decoration: const InputDecoration(
                labelText: 'Email or Staff ID',
                hintText: 'Email or Staff ID',
              ),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _password,
              obscureText: _hidePassword,
              onSubmitted: (_) => _submit(),
              decoration: InputDecoration(
                labelText: 'Password',
                suffixIcon: IconButton(
                  onPressed: () => setState(() => _hidePassword = !_hidePassword),
                  icon: Icon(_hidePassword ? Icons.visibility_outlined : Icons.visibility_off_outlined),
                ),
              ),
            ),
            const SizedBox(height: 8),
            Align(
              alignment: Alignment.centerLeft,
              child: TextButton(
                onPressed: () => setState(() => _showServer = !_showServer),
                child: Text(_showServer ? 'Hide server settings' : 'Server settings'),
              ),
            ),
            if (_showServer) ...[
              TextField(
                controller: _server,
                decoration: const InputDecoration(
                  labelText: 'API base URL',
                  hintText: 'http://192.168.x.x:8000',
                ),
              ),
              const SizedBox(height: 8),
            ],
            if (_error != null) ...[
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: const Color(0xFFFEF2F2),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: const Color(0xFFFECACA)),
                ),
                child: Text(_error!, style: const TextStyle(color: HkTheme.red, fontWeight: FontWeight.w600)),
              ),
              const SizedBox(height: 12),
            ],
            FilledButton(
              onPressed: _busy ? null : _submit,
              child: _busy
                  ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                  : const Text('Log in'),
            ),
            const SizedBox(height: 18),
            Text(
              AppConfig.location,
              textAlign: TextAlign.center,
              style: const TextStyle(color: HkTheme.muted, fontSize: 12),
            ),
          ],
        ),
      ),
    );
  }
}
