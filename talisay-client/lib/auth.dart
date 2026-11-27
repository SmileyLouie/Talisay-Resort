import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:talisay_client/config.dart';
import 'package:talisay_client/repository.dart';
import 'package:talisay_client/theme.dart';
import 'package:talisay_client/web_ui.dart';
import 'package:url_launcher/url_launcher.dart';

/// Opens Log in when the guest is not signed in yet. Returns true once they are.
Future<bool> ensureSignedIn(BuildContext context) async {
  final repository = ResortScope.of(context).repository;
  if (repository.token != null) return true;
  final ok = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => const LoginScreen()));
  return ok == true;
}

Future<void> signOut(BuildContext context) async {
  final scope = ResortScope.of(context);
  final navigator = Navigator.of(context);
  await scope.repository.signOut();
  navigator.popUntil((route) => route.isFirst);
  shellTab.value = 0;
  scope.onAuthChanged();
}

Future<Map<String, bool>> _socialProviders(ResortRepository repository) async {
  try {
    final site = repository.cachedSite ?? await repository.site();
    final social = site['social_login'];
    if (social is Map) return {'google': social['google'] == true, 'facebook': social['facebook'] == true};
  } catch (_) {}
  return const {'google': false, 'facebook': false};
}

Future<void> _openSiteLink(ResortRepository repository, String key, String fallbackPath) async {
  final links = repository.cachedSite?['links'];
  final url = links is Map && (links[key] ?? '').toString().isNotEmpty ? links[key].toString() : '${AppConfig.apiBase}$fallbackPath';
  await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
}

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  bool _hidePassword = true;
  String? _error;
  Map<String, bool> _social = const {};
  bool _started = false;

  @override
  void initState() {
    super.initState();
    ResortRepository.rememberEmail(null);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _socialProviders(ResortScope.of(context).repository).then((value) {
      if (mounted) setState(() => _social = value);
    });
  }

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  void _finish() {
    ResortScope.of(context).onAuthChanged();
    Navigator.pop(context, true);
  }

  Future<void> _submit() async {
    final email = _email.text.trim();
    if (email.isEmpty && _password.text.isEmpty) {
      setState(() => _error = 'Enter your email address and password.');
      return;
    }
    if (email.isEmpty) {
      setState(() => _error = 'Enter your email address.');
      return;
    }
    if (_password.text.isEmpty) {
      setState(() => _error = 'Enter your password.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ResortRepository.rememberEmail(null);
      if (!mounted) return;
      await ResortScope.of(context).repository.signIn(email, _password.text);
      if (mounted) _finish();
    } on ApiException catch (error) {
      setState(() => _error = error.message);
    } catch (_) {
      setState(() => _error = 'Cannot reach the resort server. Check your internet connection and try again.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _socialSignIn(String provider) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ResortScope.of(context).repository.signInWithProvider(provider);
      if (mounted) _finish();
    } on ApiException catch (error) {
      setState(() => _error = error.message);
    } catch (_) {
      setState(() => _error = 'Cannot reach the resort server. Check your internet connection and try again.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final repository = ResortScope.of(context).repository;
    return AuthLayout(
      children: [
        Text('Log in', style: ResortTheme.title(24, color: ResortTheme.ink)),
        const SizedBox(height: 6),
        const Text('Use your guest account to book a room or cottage, or create one in under a minute.', style: TextStyle(fontSize: 13.5, color: ResortTheme.soft, height: 1.45)),
        const SizedBox(height: 18),
        if (_error != null) ...[
          AuthAlert(
            message: _error!,
            onRetry: () => setState(() {
              _error = null;
              _password.clear();
            }),
          ),
          const SizedBox(height: 14),
        ],
        const AuthLabel('Email Address', required: true),
        TextField(
          controller: _email,
          keyboardType: TextInputType.emailAddress,
          autofillHints: const [AutofillHints.username],
          decoration: const InputDecoration(hintText: 'Email address', prefixIcon: Icon(Icons.mail_outline, size: 19)),
        ),
        const SizedBox(height: 14),
        const AuthLabel('Password', required: true),
        TextField(
          controller: _password,
          obscureText: _hidePassword,
          autofillHints: const [AutofillHints.password],
          onSubmitted: (_) => _submit(),
          decoration: InputDecoration(
            hintText: 'Password',
            prefixIcon: const Icon(Icons.lock_outline, size: 19),
            suffixIcon: IconButton(
              onPressed: () => setState(() => _hidePassword = !_hidePassword),
              icon: Icon(_hidePassword ? Icons.visibility_outlined : Icons.visibility_off_outlined, size: 20),
            ),
          ),
        ),
        Align(
          alignment: Alignment.centerRight,
          child: TextButton(
            onPressed: () => _openSiteLink(repository, 'forgot_password', '/forgot-password'),
            child: const Text('Forgot password?', style: TextStyle(fontSize: 13)),
          ),
        ),
        const SizedBox(height: 16),
        Pill(label: _busy ? 'Logging in...' : 'Log In', icon: Icons.login, tone: PillTone.sandSolid, expand: true, onTap: _busy ? null : _submit),
        const SizedBox(height: 18),
        const Divider(),
        const SizedBox(height: 14),
        const Center(child: Text('New to the resort?', style: TextStyle(fontSize: 13, color: ResortTheme.soft))),
        const SizedBox(height: 10),
        Pill(
          label: 'Create an account',
          icon: Icons.person_add_alt,
          tone: PillTone.outline,
          expand: true,
          onTap: _busy
              ? null
              : () async {
                  final ok = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => const RegisterScreen()));
                  if (ok == true && context.mounted) Navigator.pop(context, true);
                },
        ),
        SocialButtons(
          google: _social['google'] == true,
          facebook: _social['facebook'] == true,
          dividerBefore: true,
          busy: _busy,
          onTap: _socialSignIn,
        ),
      ],
    );
  }
}

/// The resort's password rule (at least 8 characters with letters and numbers), or null when it passes.
String? passwordProblem(String value) {
  if (value.length < 8) return 'Use at least 8 characters.';
  if (!RegExp(r'[A-Za-z]').hasMatch(value) || !RegExp(r'\d').hasMatch(value)) {
    return 'Use both letters and numbers in your password.';
  }
  return null;
}

class RegisterScreen extends StatefulWidget {
  const RegisterScreen({super.key});

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final _first = TextEditingController();
  final _middle = TextEditingController();
  final _last = TextEditingController();
  final _email = TextEditingController();
  final _phone = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  final _passwordFocus = FocusNode();
  final _errors = <String, String?>{};
  final _good = <String>{};
  final _timers = <String, Timer>{};
  final _checking = <String>{};
  String? _confirmNote;
  int? _month;
  int? _day;
  int? _year;
  String? _gender;
  bool _busy = false;
  bool _hidePassword = true;
  bool _hideConfirm = true;
  String? _message;
  Map<String, bool> _social = const {};
  bool _started = false;

  static const _months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _socialProviders(ResortScope.of(context).repository).then((value) {
      if (mounted) setState(() => _social = value);
    });
  }

  @override
  void dispose() {
    for (final timer in _timers.values) {
      timer.cancel();
    }
    _first.dispose();
    _middle.dispose();
    _last.dispose();
    _email.dispose();
    _phone.dispose();
    _password.dispose();
    _confirm.dispose();
    _passwordFocus.dispose();
    super.dispose();
  }

  void _finish() {
    ResortScope.of(context).onAuthChanged();
    Navigator.pop(context, true);
  }

  TextEditingController _controller(String field) => switch (field) {
        'first_name' => _first,
        'middle_name' => _middle,
        'last_name' => _last,
        'email' => _email,
        _ => _phone,
      };

  static const _goodNote = {
    'first_name': 'Looks good.',
    'middle_name': 'Looks good.',
    'last_name': 'Looks good.',
    'email': 'This email can receive mail.',
    'phone': 'Valid mobile number.',
  };

  static const _emptyNote = {
    'first_name': 'Enter your first name.',
    'last_name': 'Enter your last name.',
    'email': 'Enter your email address.',
    'phone': 'Enter your mobile number.',
  };

  void _queueCheck(String field) {
    _timers[field]?.cancel();
    setState(() {
      _errors[field] = null;
      _good.remove(field);
    });
    _timers[field] = Timer(Duration(milliseconds: field == 'email' ? 900 : 600), () => _check(field));
  }

  /// Checks one field with the resort, the same check the website uses.
  Future<bool> _check(String field) async {
    final value = _controller(field).text.trim();
    if (value.isEmpty) {
      setState(() {
        _good.remove(field);
        _errors[field] = field == 'middle_name' ? null : _emptyNote[field];
      });
      return field == 'middle_name';
    }
    setState(() => _checking.add(field));
    final problem = await ResortScope.of(context).repository.checkSignupField(field, value);
    if (!mounted) return false;
    if (_controller(field).text.trim() != value) return problem == null;
    setState(() {
      _checking.remove(field);
      _errors[field] = problem;
      if (problem == null) {
        _good.add(field);
      } else {
        _good.remove(field);
      }
    });
    return problem == null;
  }

  bool get _confirmLocked => _password.text.length < 8;

  void _passwordFirst() {
    setState(() => _confirmNote = _password.text.isEmpty
        ? 'Fill in your password first, then confirm it here.'
        : 'Your password needs at least 8 characters before you can confirm it.');
    _passwordFocus.requestFocus();
  }

  Future<void> _submit() async {
    setState(() => _message = null);
    const fields = ['first_name', 'middle_name', 'last_name', 'email', 'phone'];
    final results = await Future.wait(fields.map((field) => _good.contains(field) ? Future.value(true) : _check(field)));
    if (!mounted) return;
    String? problem;
    if (results.contains(false)) {
      problem = 'Some details need fixing. Check the messages under each field.';
    } else if (passwordProblem(_password.text) != null) {
      problem = passwordProblem(_password.text);
    } else if (_password.text != _confirm.text) {
      problem = 'Password and confirm password do not match.';
    }
    if (problem != null) {
      setState(() => _message = problem);
      return;
    }
    setState(() {
      _busy = true;
      _message = null;
    });
    try {
      await ResortScope.of(context).repository.register(
            firstName: _first.text.trim(),
            middleName: _middle.text.trim(),
            lastName: _last.text.trim(),
            email: _email.text.trim(),
            password: _password.text,
            phone: _phone.text.trim(),
          );
      if (mounted) _finish();
    } on ApiException catch (error) {
      setState(() => _message = error.message);
    } catch (_) {
      setState(() => _message = 'Cannot reach the resort server. Check your internet connection and try again.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _socialSignIn(String provider) async {
    setState(() {
      _busy = true;
      _message = null;
    });
    try {
      await ResortScope.of(context).repository.signInWithProvider(provider);
      if (mounted) _finish();
    } on ApiException catch (error) {
      setState(() => _message = error.message);
    } catch (_) {
      setState(() => _message = 'Cannot reach the resort server. Check your internet connection and try again.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  int get _strength {
    final value = _password.text;
    var score = 0;
    if (value.length >= 8) score++;
    if (RegExp(r'[A-Z]').hasMatch(value) && RegExp(r'[a-z]').hasMatch(value)) score++;
    if (RegExp(r'\d').hasMatch(value)) score++;
    if (RegExp(r'[^A-Za-z0-9]').hasMatch(value)) score++;
    return score;
  }

  @override
  Widget build(BuildContext context) {
    final yearNow = DateTime.now().year;
    final strength = _strength;
    final strengthColor = [const Color(0xFFE2E8F0), const Color(0xFFEF4444), const Color(0xFFF59E0B), const Color(0xFF0EA5E9), const Color(0xFF10B981)][strength];
    final strengthLabel = ['Password strength', 'Weak', 'Fair', 'Good', 'Strong'][strength];
    final matches = _confirm.text.isNotEmpty && _confirm.text == _password.text;
    return AuthLayout(
      children: [
        Text('Create an account', style: ResortTheme.title(24, color: ResortTheme.ink)),
        const SizedBox(height: 6),
        const Text('Reserve rooms and cottages, keep your bookings on your phone, and take the 360° tour before you arrive.', style: TextStyle(fontSize: 13.5, color: ResortTheme.soft, height: 1.45)),
        SocialButtons(
          google: _social['google'] == true,
          facebook: _social['facebook'] == true,
          dividerBefore: false,
          busy: _busy,
          onTap: _socialSignIn,
        ),
        const SizedBox(height: 16),
        if (_message != null) ...[
          AuthAlert(message: _message!),
          const SizedBox(height: 14),
        ],
        const AuthLabel('First name', required: true),
        _checkedField('first_name', hint: 'First name', capitalize: true),
        const SizedBox(height: 14),
        const AuthLabel('Middle name (optional)'),
        _checkedField('middle_name', hint: 'Middle name', capitalize: true),
        const SizedBox(height: 14),
        const AuthLabel('Last name', required: true),
        _checkedField('last_name', hint: 'Last name', capitalize: true),
        const SizedBox(height: 6),
        const Text('Use your real name as it appears on your ID. The resort checks it at check-in.', style: TextStyle(fontSize: 12, color: ResortTheme.soft, height: 1.4)),
        const SizedBox(height: 14),
        const AuthLabel('Birthday', help: 'Used to verify age and for birthday guest offers.'),
        Row(
          children: [
            Expanded(child: _menu<int>(value: _month, hint: 'Month', items: [for (var i = 0; i < 12; i++) (i + 1, _months[i])], onChanged: (v) => setState(() => _month = v))),
            const SizedBox(width: 8),
            Expanded(child: _menu<int>(value: _day, hint: 'Day', items: [for (var d = 1; d <= 31; d++) (d, '$d')], onChanged: (v) => setState(() => _day = v))),
            const SizedBox(width: 8),
            Expanded(child: _menu<int>(value: _year, hint: 'Year', items: [for (var y = yearNow - 12; y >= yearNow - 95; y--) (y, '$y')], onChanged: (v) => setState(() => _year = v))),
          ],
        ),
        const SizedBox(height: 14),
        const AuthLabel('Gender', help: 'Used for demographic reporting and guest accommodation service.'),
        Row(
          children: [
            for (final choice in const [('female', 'Female'), ('male', 'Male'), ('other', 'Custom')]) ...[
              Expanded(child: _GenderChoice(label: choice.$2, selected: _gender == choice.$1, onTap: () => setState(() => _gender = choice.$1))),
              if (choice.$1 != 'other') const SizedBox(width: 8),
            ],
          ],
        ),
        const SizedBox(height: 14),
        const AuthLabel('Email address', required: true),
        _checkedField('email', hint: 'Email address', keyboard: TextInputType.emailAddress),
        const SizedBox(height: 14),
        const AuthLabel('Mobile number', required: true),
        _checkedField('phone', hint: 'Mobile number', keyboard: TextInputType.phone),
        const SizedBox(height: 6),
        const Text('You may receive SMS updates about your cottage bookings and check-in confirmation.', style: TextStyle(fontSize: 12, color: ResortTheme.soft, height: 1.4)),
        const SizedBox(height: 14),
        const AuthLabel('Password', required: true),
        TextField(
          controller: _password,
          focusNode: _passwordFocus,
          obscureText: _hidePassword,
          onChanged: (_) => setState(() {
            if (_confirmLocked) _confirm.clear();
            if (!_confirmLocked) _confirmNote = null;
          }),
          decoration: InputDecoration(
            hintText: 'New password (8+ letters and numbers)',
            errorText: _password.text.isNotEmpty ? passwordProblem(_password.text) : null,
            suffixIcon: IconButton(
              onPressed: () => setState(() => _hidePassword = !_hidePassword),
              icon: Icon(_hidePassword ? Icons.visibility_outlined : Icons.visibility_off_outlined, size: 20),
            ),
          ),
        ),
        const SizedBox(height: 8),
        Row(
          children: [
            for (var i = 1; i <= 4; i++) ...[
              Expanded(child: Container(height: 4, decoration: BoxDecoration(color: i <= strength ? strengthColor : const Color(0xFFE2E8F0), borderRadius: BorderRadius.circular(4)))),
              if (i < 4) const SizedBox(width: 5),
            ],
          ],
        ),
        const SizedBox(height: 5),
        Row(
          children: [
            Expanded(child: Text(strengthLabel, style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: strength == 0 ? ResortTheme.soft : strengthColor))),
            const Text('Min 8 chars', style: TextStyle(fontSize: 11.5, color: Color(0xFF94A3B8))),
          ],
        ),
        const SizedBox(height: 14),
        const AuthLabel('Confirm Password', required: true),
        TextField(
          controller: _confirm,
          obscureText: _hideConfirm,
          readOnly: _confirmLocked,
          onTap: _confirmLocked ? _passwordFirst : null,
          onChanged: (_) => setState(() {}),
          decoration: InputDecoration(
            hintText: _confirmLocked ? 'Type your password above first' : 'Re-type password',
            filled: true,
            fillColor: _confirmLocked ? const Color(0xFFF1F5F9) : null,
            errorMaxLines: 3,
            errorText: _confirmLocked
                ? _confirmNote
                : (_confirm.text.isNotEmpty && _confirm.text != _password.text ? 'Passwords do not match. Type the same password again.' : null),
            helperText: matches ? 'Passwords match.' : null,
            helperStyle: const TextStyle(color: Color(0xFF047857), fontWeight: FontWeight.w600),
            suffixIcon: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (matches) const Icon(Icons.check_circle, color: Color(0xFF10B981), size: 19),
                IconButton(
                  onPressed: () => setState(() => _hideConfirm = !_hideConfirm),
                  icon: Icon(_hideConfirm ? Icons.visibility_outlined : Icons.visibility_off_outlined, size: 20),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 14),
        const Text(
          'By creating an account you agree to the booking and cancellation rules of ${AppConfig.resortName}.',
          style: TextStyle(fontSize: 12, color: ResortTheme.soft, height: 1.45),
        ),
        const SizedBox(height: 16),
        Pill(label: _busy ? 'Creating account...' : 'Create account', icon: Icons.person_add_alt, tone: PillTone.sandSolid, expand: true, onTap: _busy ? null : _submit),
        const SizedBox(height: 18),
        const Divider(),
        const SizedBox(height: 14),
        const Center(child: Text('Already have an account?', style: TextStyle(fontSize: 13, color: ResortTheme.soft))),
        const SizedBox(height: 10),
        Pill(label: 'Log in', tone: PillTone.outline, expand: true, onTap: _busy ? null : () => Navigator.pop(context)),
      ],
    );
  }

  Widget _checkedField(String field, {required String hint, bool capitalize = false, TextInputType? keyboard}) {
    final checking = _checking.contains(field);
    return Focus(
      onFocusChange: (focused) {
        if (!focused && !_good.contains(field) && _errors[field] == null && _controller(field).text.trim().isNotEmpty) {
          _timers[field]?.cancel();
          _check(field);
        }
      },
      child: TextField(
        controller: _controller(field),
        keyboardType: keyboard,
        autocorrect: false,
        textCapitalization: capitalize ? TextCapitalization.words : TextCapitalization.none,
        onChanged: (_) => _queueCheck(field),
        decoration: InputDecoration(
          hintText: hint,
          errorText: _errors[field],
          errorMaxLines: 4,
          helperText: checking ? (field == 'email' ? 'Checking this email…' : 'Checking…') : (_good.contains(field) ? _goodNote[field] : null),
          helperStyle: TextStyle(color: checking ? ResortTheme.soft : const Color(0xFF047857), fontWeight: FontWeight.w600),
          suffixIcon: _good.contains(field) ? const Icon(Icons.check_circle, color: Color(0xFF10B981), size: 20) : null,
        ),
      ),
    );
  }

  Widget _menu<T>({required T? value, required String hint, required List<(T, String)> items, required ValueChanged<T?> onChanged}) {
    return DropdownButtonFormField<T>(
      initialValue: value,
      isExpanded: true,
      icon: const Icon(Icons.keyboard_arrow_down, size: 18),
      decoration: const InputDecoration(contentPadding: EdgeInsets.symmetric(horizontal: 12, vertical: 14)),
      hint: Text(hint, style: const TextStyle(fontSize: 13, color: Color(0xFF94A3B8))),
      items: [for (final item in items) DropdownMenuItem<T>(value: item.$1, child: Text(item.$2, overflow: TextOverflow.ellipsis))],
      onChanged: onChanged,
    );
  }
}

/// The log in and sign up screens: a short beach photo header, then the form on a white sheet.
class AuthLayout extends StatelessWidget {
  const AuthLayout({super.key, required this.children});
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.paddingOf(context).bottom;
    return Scaffold(
      backgroundColor: Colors.white,
      body: ListView(
        padding: EdgeInsets.zero,
        children: [
          const _AuthHero(),
          Transform.translate(
            offset: const Offset(0, -20),
            child: Container(
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
                boxShadow: [BoxShadow(color: const Color(0x14082F49).withValues(alpha: 0.08), blurRadius: 20, offset: const Offset(0, -4))],
              ),
              padding: EdgeInsets.fromLTRB(20, 24, 20, 20 + bottom),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: children),
            ),
          ),
        ],
      ),
    );
  }
}

class _AuthHero extends StatelessWidget {
  const _AuthHero();

  @override
  Widget build(BuildContext context) {
    final site = ResortScope.of(context).repository.cachedSite;
    final resort = site?['resort'] is Map ? site!['resort'] as Map : const {};
    final name = resort['name']?.toString() ?? AppConfig.resortName;
    final address = resort['address']?.toString() ?? 'Baybay City, Leyte';
    return Stack(
      children: [
        const Positioned.fill(child: Image(image: AssetImage('assets/images/hero-landing.jpg'), fit: BoxFit.cover, alignment: Alignment(0, -0.2))),
        const Positioned.fill(
          child: DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.bottomCenter,
                end: Alignment.topCenter,
                colors: [Color(0xF0082F49), Color(0x61082F49), Color(0xC7082F49)],
                stops: [0, 0.5, 1],
              ),
            ),
          ),
        ),
        SafeArea(
          bottom: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 44),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Material(
                  color: const Color(0x33FFFFFF),
                  shape: const CircleBorder(),
                  clipBehavior: Clip.antiAlias,
                  child: IconButton(
                    tooltip: 'Back',
                    onPressed: () => Navigator.maybePop(context),
                    icon: const Icon(Icons.arrow_back_ios_new_rounded, color: Colors.white, size: 18),
                  ),
                ),
                const SizedBox(height: 22),
                Row(
                  children: [
                    Image.asset('assets/images/logo.png', height: 48, width: 48),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(name, maxLines: 2, overflow: TextOverflow.ellipsis, style: ResortTheme.serif(24, color: Colors.white, height: 1.15)),
                          const SizedBox(height: 3),
                          Text(address, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Color(0xD9FFFFFF), fontSize: 12.5)),
                        ],
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

class AuthLabel extends StatelessWidget {
  const AuthLabel(this.text, {super.key, this.required = false, this.help});
  final String text;
  final bool required;
  final String? help;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        children: [
          Text.rich(
            TextSpan(
              text: text,
              style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: Color(0xFF334155)),
              children: [if (required) const TextSpan(text: ' *', style: TextStyle(color: Color(0xFFE11D48)))],
            ),
          ),
          if (help != null) ...[
            const SizedBox(width: 6),
            Tooltip(
              message: help!,
              triggerMode: TooltipTriggerMode.tap,
              child: const Icon(Icons.help_outline, size: 15, color: Color(0xFF94A3B8)),
            ),
          ],
        ],
      ),
    );
  }
}

class AuthAlert extends StatelessWidget {
  const AuthAlert({super.key, required this.message, this.onRetry});
  final String message;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.fromLTRB(14, 10, 8, 10),
      decoration: BoxDecoration(color: const Color(0xFFFFF1F2), borderRadius: BorderRadius.circular(14), border: Border.all(color: const Color(0xFFFECDD3))),
      child: Row(
        children: [
          const Icon(Icons.error, color: Color(0xFFF43F5E), size: 18),
          const SizedBox(width: 10),
          Expanded(child: Text(message, style: const TextStyle(color: Color(0xFF9F1239), fontSize: 13, fontWeight: FontWeight.w600))),
          if (onRetry != null) TextButton(onPressed: onRetry, child: const Text('Try again', style: TextStyle(fontSize: 12.5, color: Color(0xFFBE123C)))),
        ],
      ),
    );
  }
}

/// Google and Facebook buttons. Shown only when the resort has set them up, like the website.
class SocialButtons extends StatelessWidget {
  const SocialButtons({
    super.key,
    required this.google,
    required this.facebook,
    required this.dividerBefore,
    required this.busy,
    required this.onTap,
  });

  final bool google;
  final bool facebook;
  final bool dividerBefore;
  final bool busy;
  final void Function(String provider) onTap;

  @override
  Widget build(BuildContext context) {
    if (!google && !facebook) return const SizedBox.shrink();
    final divider = Row(
      children: [
        const Expanded(child: Divider()),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12),
          child: Text(dividerBefore ? 'OR CONTINUE WITH' : 'OR', style: GoogleFonts.inter(fontSize: 11, letterSpacing: 1.3, fontWeight: FontWeight.w700, color: ResortTheme.soft)),
        ),
        const Expanded(child: Divider()),
      ],
    );
    return Padding(
      padding: const EdgeInsets.only(top: 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (dividerBefore) ...[divider, const SizedBox(height: 12)],
          if (google)
            _SocialButton(
              label: 'Continue with Google',
              background: Colors.white,
              foreground: ResortTheme.ink,
              border: ResortTheme.line,
              icon: const Text('G', style: TextStyle(fontWeight: FontWeight.w900, fontSize: 17, color: Color(0xFF4285F4))),
              onTap: busy ? null : () => onTap('google'),
            ),
          if (google && facebook) const SizedBox(height: 10),
          if (facebook)
            _SocialButton(
              label: 'Continue with Facebook',
              background: const Color(0xFF1877F2),
              foreground: Colors.white,
              border: const Color(0xFF1877F2),
              icon: const Icon(Icons.facebook, color: Colors.white, size: 20),
              onTap: busy ? null : () => onTap('facebook'),
            ),
          if (!dividerBefore) ...[const SizedBox(height: 12), divider],
        ],
      ),
    );
  }
}

class _SocialButton extends StatelessWidget {
  const _SocialButton({required this.label, required this.background, required this.foreground, required this.border, required this.icon, this.onTap});
  final String label;
  final Color background;
  final Color foreground;
  final Color border;
  final Widget icon;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: background,
      shape: StadiumBorder(side: BorderSide(color: border, width: 1.5)),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: SizedBox(
          height: 48,
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [icon, const SizedBox(width: 10), Text(label, style: TextStyle(color: foreground, fontWeight: FontWeight.w700, fontSize: 14))],
          ),
        ),
      ),
    );
  }
}

class _GenderChoice extends StatelessWidget {
  const _GenderChoice({required this.label, required this.selected, required this.onTap});
  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(14),
      child: Container(
        height: 50,
        padding: const EdgeInsets.symmetric(horizontal: 12),
        decoration: BoxDecoration(
          color: selected ? ResortTheme.ocean50 : const Color(0xFFF8FAFC),
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: selected ? ResortTheme.azure : const Color(0xFFE2E8F0), width: selected ? 1.6 : 1),
        ),
        child: Row(
          children: [
            Expanded(child: Text(label, style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w600, color: ResortTheme.ink))),
            Icon(selected ? Icons.radio_button_checked : Icons.radio_button_off, size: 18, color: selected ? ResortTheme.azure : const Color(0xFF94A3B8)),
          ],
        ),
      ),
    );
  }
}
