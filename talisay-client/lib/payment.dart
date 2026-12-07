import 'dart:async';
import 'dart:ui' show ImageFilter;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:qr_flutter/qr_flutter.dart';
import 'package:talisay_client/config.dart';
import 'package:talisay_client/repository.dart';
import 'package:talisay_client/theme.dart';
import 'package:talisay_client/web_ui.dart';
import 'package:url_launcher/url_launcher.dart';

final _money = NumberFormat.currency(symbol: '₱', decimalDigits: 2);
final _longDay = DateFormat('MM/dd/yyyy');

const _required = Color(0xFFDC2626);

double _num(Object? value) {
  if (value is num) return value.toDouble();
  return double.tryParse(value?.toString() ?? '') ?? 0;
}

String _ymd(DateTime value) => '${value.year}-${value.month.toString().padLeft(2, '0')}-${value.day.toString().padLeft(2, '0')}';

Widget requiredLabel(String text) => Text.rich(TextSpan(children: [
      TextSpan(text: '$text '),
      const TextSpan(text: '*', style: TextStyle(color: _required, fontWeight: FontWeight.w800)),
    ]));

/// Activities the guest picked, with how many people join each one.
class ActivityChoice {
  final Map<int, int> people = {};

  bool has(int id) => people.containsKey(id);
  List<int> get ids => people.keys.toList();

  double total(List<Map<String, dynamic>> activities) {
    var sum = 0.0;
    for (final row in activities) {
      final id = (row['id'] as num?)?.toInt();
      if (id != null && people.containsKey(id)) sum += _num(row['price']) * people[id]!;
    }
    return sum;
  }

  /// People already booked for an activity on the check-in date, from `activity_usage`.
  static int bookedOn(Map<String, dynamic> usage, int id, DateTime? day) {
    if (day == null) return 0;
    final row = usage['$id'];
    if (row is! Map) return 0;
    return _num(row[_ymd(day)]).round();
  }

  static int? spotsLeft(Map<String, dynamic> activity, Map<String, dynamic> usage, DateTime? day) {
    final limit = (activity['daily_limit'] as num?)?.toInt();
    final id = (activity['id'] as num?)?.toInt();
    if (limit == null || limit <= 0 || id == null) return null;
    return (limit - bookedOn(usage, id, day)).clamp(0, limit);
  }

  /// Drops or trims picks that no longer fit after the date changes.
  void fitTo(List<Map<String, dynamic>> activities, Map<String, dynamic> usage, DateTime? day) {
    for (final row in activities) {
      final id = (row['id'] as num?)?.toInt();
      if (id == null || !people.containsKey(id)) continue;
      final left = spotsLeft(row, usage, day);
      if (left == 0) {
        people.remove(id);
      } else if (left != null && people[id]! > left) {
        people[id] = left;
      }
    }
  }
}

/// The web booking page's activity list: people per activity, spots left on the
/// check-in date, and full activities blurred out.
class ActivityPicker extends StatelessWidget {
  const ActivityPicker({
    super.key,
    required this.activities,
    required this.usage,
    required this.day,
    required this.choice,
    required this.onChanged,
  });

  final List<Map<String, dynamic>> activities;
  final Map<String, dynamic> usage;
  final DateTime? day;
  final ActivityChoice choice;
  final VoidCallback onChanged;

  @override
  Widget build(BuildContext context) {
    if (activities.isEmpty) return const SizedBox.shrink();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text('Add an activity', style: TextStyle(fontSize: 13, fontWeight: FontWeight.w800, color: ResortTheme.ink)),
        const SizedBox(height: 4),
        const Text('Priced per person. Pick how many people will join.', style: TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
        if (day == null) ...[
          const SizedBox(height: 8),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
            decoration: BoxDecoration(color: const Color(0xFFFFFBEB), borderRadius: BorderRadius.circular(12), border: Border.all(color: const Color(0xFFFDE68A))),
            child: const Row(children: [
              Icon(Icons.info_outline, size: 16, color: Color(0xFFB45309)),
              SizedBox(width: 8),
              Expanded(child: Text('Choose your check-in date first.', style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700, color: Color(0xFF92400E)))),
            ]),
          ),
        ],
        const SizedBox(height: 8),
        for (final activity in activities) ...[
          _ActivityRow(activity: activity, usage: usage, day: day, choice: choice, onChanged: onChanged),
          const SizedBox(height: 8),
        ],
      ],
    );
  }
}

class _ActivityRow extends StatelessWidget {
  const _ActivityRow({required this.activity, required this.usage, required this.day, required this.choice, required this.onChanged});
  final Map<String, dynamic> activity;
  final Map<String, dynamic> usage;
  final DateTime? day;
  final ActivityChoice choice;
  final VoidCallback onChanged;

  @override
  Widget build(BuildContext context) {
    final id = (activity['id'] as num?)?.toInt() ?? 0;
    final price = _num(activity['price']);
    final perBooking = (activity['max_guests'] as num?)?.toInt();
    final left = ActivityChoice.spotsLeft(activity, usage, day);
    final full = day != null && left == 0;
    final picked = choice.has(id);
    final cap = [perBooking ?? 20, if (left != null) left].reduce((a, b) => a < b ? a : b).clamp(1, 500);
    final people = choice.people[id] ?? 1;
    final details = [
      (activity['schedule'] ?? '').toString().trim().isEmpty ? 'By arrangement' : activity['schedule'].toString(),
      if ((activity['duration'] ?? '').toString().trim().isNotEmpty) activity['duration'].toString(),
    ].join(' · ');

    final card = Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: picked ? ResortTheme.ocean50 : Colors.white,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: picked ? ResortTheme.ocean600 : ResortTheme.line),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Checkbox(
                value: picked,
                visualDensity: VisualDensity.compact,
                onChanged: (full || day == null)
                    ? null
                    : (checked) {
                        if (checked == true) {
                          choice.people[id] = 1;
                        } else {
                          choice.people.remove(id);
                        }
                        onChanged();
                      },
              ),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(activity['title']?.toString() ?? 'Activity', style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w800, color: ResortTheme.ink)),
                    const SizedBox(height: 2),
                    Text(details, style: const TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
                    const SizedBox(height: 4),
                    Text(price > 0 ? '${_money.format(price)} per person' : 'Free', style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: ResortTheme.ocean800)),
                    if (perBooking != null) Text('Up to $perBooking people per booking', style: const TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
                    if (day != null && left != null && !full)
                      Text('$left ${left == 1 ? 'spot' : 'spots'} left on ${_longDay.format(day!)}',
                          style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: left <= 3 ? const Color(0xFFB45309) : const Color(0xFF047857))),
                  ],
                ),
              ),
            ],
          ),
          if (picked) ...[
            const SizedBox(height: 8),
            Row(
              children: [
                const SizedBox(width: 8),
                const Text('People', style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800)),
                const SizedBox(width: 12),
                SizedBox(
                  width: 96,
                  child: DropdownButtonFormField<int>(
                    initialValue: people.clamp(1, cap),
                    isDense: true,
                    items: [for (var n = 1; n <= cap; n++) DropdownMenuItem(value: n, child: Text('$n'))],
                    onChanged: (value) {
                      choice.people[id] = value ?? 1;
                      onChanged();
                    },
                  ),
                ),
                const Spacer(),
                Text(_money.format(price * people), style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w900, color: ResortTheme.ocean900)),
              ],
            ),
          ],
        ],
      ),
    );

    if (!full) return card;
    return Stack(
      children: [
        ImageFiltered(
          imageFilter: ImageFilter.blur(sigmaX: 2.2, sigmaY: 2.2),
          child: Opacity(opacity: 0.55, child: IgnorePointer(child: card)),
        ),
        Positioned.fill(
          child: Center(
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
              decoration: BoxDecoration(color: const Color(0xFF991B1B), borderRadius: BorderRadius.circular(20)),
              child: Text('Fully booked on ${_longDay.format(day!)}', style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w800)),
            ),
          ),
        ),
      ],
    );
  }
}

/// After a booking is saved: online payments open Xendit and then the
/// "Confirm your payment" screen, exactly like the website.
Future<void> continueAfterBooking(
  BuildContext context,
  ResortRepository repository,
  Map<String, dynamic> result, {
  required String doneTitle,
  required String doneMessage,
}) async {
  final booking = result['booking'] is Map ? Map<String, dynamic>.from(result['booking'] as Map) : result;
  final payment = booking['payment'] is Map ? Map<String, dynamic>.from(booking['payment'] as Map) : null;
  final state = booking['payment_state'] is Map ? Map<String, dynamic>.from(booking['payment_state'] as Map) : const <String, dynamic>{};
  final step = state['step']?.toString() ?? '';
  final paymentId = (payment?['id'] as num?)?.toInt();

  if (paymentId != null && (step == 'pay_now' || step == 'confirm' || step == 'send_proof')) {
    final url = result['checkout_url']?.toString() ?? '';
    if (step == 'pay_now' && url.isNotEmpty) {
      await repository.openPaymentPage(url);
    }
    if (!context.mounted) return;
    await Navigator.pushReplacement(
      context,
      MaterialPageRoute(builder: (_) => ConfirmPaymentPage(repository: repository, paymentId: paymentId, justBooked: true)),
    );
    return;
  }

  final isPaid = payment?['status']?.toString() == 'success' || step == 'paid';
  final txId = payment?['transaction_id']?.toString() ?? '';
  final shownTitle = isPaid ? 'Card Payment Confirmed' : doneTitle;
  final shownMessage = isPaid
      ? (result['message']?.toString().isNotEmpty == true
          ? result['message'].toString()
          : 'Reference ${booking['reference_no'] ?? ''}. Your card payment${txId.isNotEmpty ? ' ($txId)' : ''} was automatically processed and credited to the Resort Admin Card.')
      : doneMessage.replaceAll('{ref}', booking['reference_no']?.toString() ?? '');

  await showDialog<void>(
    context: context,
    builder: (context) => AlertDialog(
      title: Text(shownTitle),
      content: Text(shownMessage),
      actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('Close'))],
    ),
  );
  if (context.mounted) Navigator.pop(context);
}

/// "Pay now" on My Bookings: open Xendit, then the confirm screen.
Future<bool> payNow(BuildContext context, ResortRepository repository, int paymentId) async {
  try {
    final url = await repository.checkout(paymentId);
    await repository.openPaymentPage(url);
  } on ApiException catch (error) {
    if (context.mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    return false;
  }
  if (!context.mounted) return false;
  final changed = await Navigator.push<bool>(
    context,
    MaterialPageRoute(builder: (_) => ConfirmPaymentPage(repository: repository, paymentId: paymentId)),
  );
  return changed ?? true;
}

/// The website's "Confirm your payment" page: pay first, then send the
/// reference number, amount, and receipt. The server checks them before
/// the payment is marked successful.
class ConfirmPaymentPage extends StatefulWidget {
  const ConfirmPaymentPage({super.key, required this.repository, required this.paymentId, this.justBooked = false});
  final ResortRepository repository;
  final int paymentId;
  final bool justBooked;

  @override
  State<ConfirmPaymentPage> createState() => _ConfirmPaymentPageState();
}

class _ConfirmPaymentPageState extends State<ConfirmPaymentPage> with WidgetsBindingObserver {
  final _reference = TextEditingController();
  final _amount = TextEditingController();
  String? _receiptPath;
  String? _receiptName;
  Map<String, dynamic>? _payment;
  Map<String, dynamic> _state = const {};
  bool _loading = true;
  bool _busy = false;
  bool _changed = false;
  String? _error;
  String? _success;
  final Map<String, String> _fieldErrors = {};
  Timer? _live;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _load();
    _live = Timer.periodic(const Duration(seconds: 3), (_) {
      if (!_busy && !_loading) _load(quiet: true);
    });
  }

  @override
  void dispose() {
    _live?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    _reference.dispose();
    _amount.dispose();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && !_busy) _load(quiet: true);
  }

  Future<void> _load({bool quiet = false}) async {
    if (!quiet) setState(() => _loading = true);
    try {
      final body = await widget.repository.paymentStatus(widget.paymentId);
      if (!mounted) return;
      setState(() {
        _payment = body['payment'] is Map ? Map<String, dynamic>.from(body['payment'] as Map) : null;
        _state = body['payment_state'] is Map ? Map<String, dynamic>.from(body['payment_state'] as Map) : const {};
      });
    } on ApiException catch (error) {
      if (mounted && !quiet) setState(() => _error = error.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  double get _due => _num(_payment?['amount']);
  bool get _viaXendit => _state['via_xendit'] == true;
  bool get _received => _state['xendit_received'] == true;
  String get _step => _state['step']?.toString() ?? '';
  String get _ref => (_payment?['booking'] is Map ? (_payment!['booking'] as Map)['reference_no']?.toString() : null) ?? '';

  bool get _isGcash => (_payment?['gateway']?.toString() ?? '') == 'gcash';

  Future<void> _payWithLocalGcash() async {
    final mobileCtrl = TextEditingController(text: '09171230001');
    final mpinCtrl = TextEditingController(text: '1234');
    String? sheetError;
    bool sheetBusy = false;

    final paidBody = await showModalBottomSheet<Map<String, dynamic>>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) => Padding(
          padding: EdgeInsets.only(bottom: MediaQuery.of(ctx).viewInsets.bottom),
          child: Container(
            decoration: const BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
            ),
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Container(
                    padding: const EdgeInsets.fromLTRB(20, 18, 20, 18),
                    decoration: const BoxDecoration(
                      gradient: LinearGradient(
                        colors: [Color(0xFF007DFE), Color(0xFF005CE6)],
                        begin: Alignment.topLeft,
                        end: Alignment.bottomRight,
                      ),
                      borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
                    ),
                    child: Column(
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            const Row(
                              children: [
                                CircleAvatar(
                                  radius: 14,
                                  backgroundColor: Colors.white,
                                  child: Text('G', style: TextStyle(color: Color(0xFF007DFE), fontWeight: FontWeight.w900, fontSize: 15)),
                                ),
                                SizedBox(width: 8),
                                Text('GCash Express Pay', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w900, fontSize: 16)),
                              ],
                            ),
                            IconButton(
                              onPressed: sheetBusy ? null : () => Navigator.pop(ctx),
                              icon: const Icon(Icons.close, color: Colors.white),
                            ),
                          ],
                        ),
                        const SizedBox(height: 6),
                        const Text('Talisay Beach Resort', style: TextStyle(color: Colors.white70, fontSize: 12.5, fontWeight: FontWeight.w700)),
                        const SizedBox(height: 4),
                        Text(_money.format(_due), style: const TextStyle(color: Colors.white, fontSize: 28, fontWeight: FontWeight.w900)),
                        if (_ref.isNotEmpty)
                          Text('Booking $_ref', style: const TextStyle(color: Colors.white70, fontSize: 12)),
                      ],
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(20, 18, 20, 24),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        if (sheetError != null) ...[
                          _Notice.error(sheetError!),
                          const SizedBox(height: 12),
                        ],
                        TextField(
                          controller: mobileCtrl,
                          keyboardType: TextInputType.phone,
                          inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(11)],
                          decoration: const InputDecoration(
                            labelText: 'Your GCash mobile number',
                            hintText: 'Mobile number',
                            prefixIcon: Icon(Icons.phone_android_rounded, size: 19),
                          ),
                        ),
                        const SizedBox(height: 8),
                        Wrap(
                          spacing: 8,
                          children: [
                            ActionChip(
                              label: const Text('0917 123 0001', style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700)),
                              onPressed: sheetBusy
                                  ? null
                                  : () {
                                      mobileCtrl.text = '09171230001';
                                      mpinCtrl.text = '1234';
                                    },
                            ),
                            ActionChip(
                              label: const Text('0917 123 0002', style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700)),
                              onPressed: sheetBusy
                                  ? null
                                  : () {
                                      mobileCtrl.text = '09171230002';
                                      mpinCtrl.text = '2345';
                                    },
                            ),
                          ],
                        ),
                        const SizedBox(height: 12),
                        TextField(
                          controller: mpinCtrl,
                          obscureText: true,
                          keyboardType: TextInputType.number,
                          inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(4)],
                          decoration: const InputDecoration(
                            labelText: '4-digit GCash MPIN',
                            hintText: '••••',
                            prefixIcon: Icon(Icons.lock_outline_rounded, size: 19),
                          ),
                        ),
                        const SizedBox(height: 16),
                        FilledButton.icon(
                          style: FilledButton.styleFrom(
                            backgroundColor: const Color(0xFF007DFE),
                            padding: const EdgeInsets.symmetric(vertical: 14),
                          ),
                          onPressed: sheetBusy
                              ? null
                              : () async {
                                  final m = mobileCtrl.text.trim();
                                  final p = mpinCtrl.text.trim();
                                  if (!RegExp(r'^09\d{9}$').hasMatch(m)) {
                                    setSheet(() => sheetError = 'Enter a valid 11-digit GCash number (09XXXXXXXXX).');
                                    return;
                                  }
                                  if (!RegExp(r'^\d{4}$').hasMatch(p)) {
                                    setSheet(() => sheetError = 'Enter your 4-digit GCash MPIN.');
                                    return;
                                  }
                                  setSheet(() {
                                    sheetBusy = true;
                                    sheetError = null;
                                  });
                                  try {
                                    final body = await widget.repository.payWithLocalGcash(
                                      paymentId: widget.paymentId,
                                      mobileNumber: m,
                                      mpin: p,
                                    );
                                    if (ctx.mounted) Navigator.pop(ctx, body);
                                  } on ApiException catch (error) {
                                    if (ctx.mounted) {
                                      setSheet(() {
                                        sheetBusy = false;
                                        sheetError = error.message;
                                      });
                                    }
                                  }
                                },
                          icon: sheetBusy
                              ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                              : const Icon(Icons.shield_outlined, size: 18),
                          label: Text(sheetBusy ? 'Processing GCash payment…' : 'Pay ${_money.format(_due)} Now'),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );

    mobileCtrl.dispose();
    mpinCtrl.dispose();

    if (paidBody != null && mounted) {
      _changed = true;
      setState(() {
        _error = null;
        _success = paidBody['message']?.toString() ?? 'GCash payment confirmed.';
        if (paidBody['payment'] is Map) _payment = Map<String, dynamic>.from(paidBody['payment'] as Map);
        if (paidBody['payment_state'] is Map) _state = Map<String, dynamic>.from(paidBody['payment_state'] as Map);
      });
      await _load(quiet: true);
    }
  }

  Future<void> _payOnXendit() async {
    setState(() => _busy = true);
    try {
      final url = await widget.repository.checkout(widget.paymentId);
      await widget.repository.openPaymentPage(url);
    } on ApiException catch (error) {
      if (mounted) setState(() => _error = error.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _pickReceipt() async {
    final photo = await ImagePicker().pickImage(source: ImageSource.gallery, imageQuality: 85);
    if (photo == null) return;
    setState(() {
      _receiptPath = photo.path;
      _receiptName = photo.name;
      _fieldErrors.remove('receipt');
    });
  }

  bool _check() {
    _fieldErrors.clear();
    final reference = _reference.text.trim();
    final method = _payment?['gateway']?.toString() ?? '';
    if (reference.isEmpty) {
      _fieldErrors['reference'] = 'Enter the reference number from your receipt.';
    } else if (method == 'gcash' && reference.replaceAll(RegExp(r'\D'), '').length != 13) {
      _fieldErrors['reference'] = 'The GCash reference number has 13 digits.';
    } else if (method != 'gcash' && !RegExp(r'^[A-Za-z0-9\- ]{6,40}$').hasMatch(reference)) {
      _fieldErrors['reference'] = 'Use 6 to 40 letters and numbers, exactly as on your receipt.';
    }
    final amount = double.tryParse(_amount.text.replaceAll(',', '').trim());
    if (amount == null || amount <= 0) {
      _fieldErrors['amount'] = 'Enter the amount you sent.';
    } else if ((amount - _due).abs() > 0.004) {
      _fieldErrors['amount'] = 'The amount must be exactly ${_money.format(_due)}.';
    }
    if (_receiptPath == null) _fieldErrors['receipt'] = 'Upload the screenshot of your payment receipt.';
    return _fieldErrors.isEmpty;
  }

  Future<void> _submit() async {
    setState(() {
      _error = null;
      _success = null;
    });
    if (!_check()) {
      setState(() {});
      return;
    }
    setState(() => _busy = true);
    try {
      final body = await widget.repository.uploadProof(
        paymentId: widget.paymentId,
        filePath: _receiptPath!,
        referenceNumber: _reference.text,
        amountSent: _amount.text,
      );
      if (!mounted) return;
      _changed = true;
      setState(() {
        _success = body['message']?.toString() ?? 'Payment sent.';
        if (body['payment'] is Map) _payment = Map<String, dynamic>.from(body['payment'] as Map);
        if (body['payment_state'] is Map) _state = Map<String, dynamic>.from(body['payment_state'] as Map);
      });
      await _load(quiet: true);
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() => _error = error.message);
      await _load(quiet: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) Navigator.pop(context, _changed);
      },
      child: Scaffold(
        appBar: const WebHeader(title: 'Payment'),
        body: RefreshIndicator(
          onRefresh: () => _load(quiet: true),
          child: ListView(
            padding: EdgeInsets.zero,
            children: [
              PageBanner(
                eyebrow: 'Payment',
                title: _viaXendit || _payment == null ? 'Confirm your payment' : 'Pay with ${_state['method_name'] ?? 'GCash'}',
                lead: _ref.isEmpty ? 'Send your reference number, amount, and receipt.' : 'Booking $_ref',
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 22, 20, 20),
                child: _loading && _payment == null ? const LoadingBlock() : Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: _body()),
              ),
            ],
          ),
        ),
      ),
    );
  }

  List<Widget> _body() {
    if (_payment == null) {
      return [_Notice.error(_error ?? 'This payment could not be loaded.'), const SizedBox(height: 12), OutlinedButton(onPressed: _load, child: const Text('Try again'))];
    }
    final rejected = _step == 'send_again';
    return [
      _Header(reference: _ref, amount: _due, method: _state['method_name']?.toString() ?? '', channel: _state['channel']?.toString()),
      const SizedBox(height: 14),
      if (_success != null) ...[_Notice.success(_success!), const SizedBox(height: 12)],
      if (_error != null) ...[_Notice.error(_error!), const SizedBox(height: 12)],
      if (_step == 'paid')
        ..._paid()
      else if (_step == 'cancelled')
        _Notice.error('This booking was cancelled, so it no longer takes payments. Please make a new booking.')
      else if (_step == 'checking')
        _Notice.info('The resort is checking your reference number and receipt. You will be notified once your payment is confirmed.')
      else ...[
        if (rejected) ...[
          _Notice.error('Payment not accepted. ${(_state['rejected_reason'] ?? '').toString().trim().isEmpty ? 'Please send your reference number and receipt again.' : _state['rejected_reason']}'),
          const SizedBox(height: 12),
        ],
        _viaXendit ? _xenditStep() : _walletStep(),
        const SizedBox(height: 14),
        _form(),
      ],
      const SizedBox(height: 24),
    ];
  }

  List<Widget> _paid() {
    final txn = (_payment?['transaction_id'] ?? '').toString().trim();
    return [
      _Notice.success(
        txn.isNotEmpty
            ? 'Payment successful (Ref. No. $txn). Booking $_ref is confirmed.'
            : 'Payment successful. Booking $_ref is confirmed.',
      ),
      const SizedBox(height: 14),
      FilledButton.icon(
        onPressed: () => Navigator.pop(context, true),
        icon: const Icon(Icons.check_circle_outline, size: 18),
        label: const Text('Back to My Bookings'),
      ),
    ];
  }

  Widget _xenditStep() {
    return _Card(
      title: 'Step 1 · Pay on Xendit',
      icon: Icons.shield_outlined,
      children: [
        Row(
          children: [
            Icon(_received ? Icons.check_circle : Icons.hourglass_top, size: 18, color: _received ? const Color(0xFF047857) : const Color(0xFFB45309)),
            const SizedBox(width: 8),
            Expanded(
              child: Text(
                _received ? 'Xendit received ${_money.format(_due)}.' : 'Waiting for Xendit to receive ${_money.format(_due)}.',
                style: TextStyle(fontSize: 13, fontWeight: FontWeight.w800, color: _received ? const Color(0xFF065F46) : const Color(0xFF92400E)),
              ),
            ),
          ],
        ),
        const SizedBox(height: 8),
        Text(
          _received
              ? 'Now enter the reference number and amount from your receipt, and upload the receipt below to finish.'
              : 'Enter your card on Xendit\'s secure page. Visa and Mastercard are accepted. Card numbers stay with Xendit.',
          style: const TextStyle(fontSize: 13.5, height: 1.4, color: ResortTheme.muted),
        ),
        if (!_received) ...[
          const SizedBox(height: 12),
          FilledButton.icon(
            onPressed: _busy ? null : _payOnXendit,
            icon: const Icon(Icons.lock_outline, size: 18),
            label: Text('Pay on Xendit · ${_money.format(_due)}'),
          ),
          const SizedBox(height: 8),
          OutlinedButton.icon(
            onPressed: _busy ? null : () => _load(),
            icon: const Icon(Icons.refresh, size: 18),
            label: const Text('I already paid · check again'),
          ),
        ],
        if (_state['hold_minutes'] != null && !_received) ...[
          const SizedBox(height: 8),
          Text('Unpaid bookings are held for ${_state['hold_minutes']} minutes.', style: const TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
        ],
      ],
    );
  }

  Widget _walletStep() {
    final name = _state['account_name']?.toString().trim() ?? '';
    final number = _state['account_number']?.toString().trim() ?? '';
    final gcashQrUrl = _state['gcash_qr_url']?.toString().trim() ?? '';
    final qr = _state['qr_url']?.toString() ?? '';
    final methodLabel = _state['method_name']?.toString().trim().isNotEmpty == true
        ? _state['method_name'].toString().trim()
        : (_isGcash ? 'GCash' : 'Payment');
    final gatewayCode = (_payment?['gateway']?.toString().toLowerCase() ?? '') == 'gotyme' ? 'gotyme' : 'gcash';
    final fallbackPayload = Uri.parse('${AppConfig.apiBase}/pay/open/$gatewayCode').replace(
      queryParameters: {
        'amount': _due.toStringAsFixed(2),
        'number': number.isEmpty ? '09631180498' : number,
        'name': name.isEmpty ? 'LOUIE JAY CALACAT' : name,
        if (_ref.isNotEmpty) 'ref': _ref,
      },
    ).toString();

    return _Card(
      title: _isGcash
          ? 'Step 1 · Auto-Generated GCash QR'
          : 'Step 1 · Send ${_money.format(_due)} to ${_state['method_name'] ?? 'the resort'}',
      icon: _isGcash ? Icons.qr_code_2_rounded : Icons.account_balance_wallet_outlined,
      children: [
        if (_isGcash) ...[
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              gradient: const LinearGradient(
                colors: [Color(0xFF007DFE), Color(0xFF005CE6)],
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
              ),
              borderRadius: BorderRadius.circular(16),
            ),
            child: Column(
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text('GCash Express Pay', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 13)),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                      decoration: BoxDecoration(color: Colors.white24, borderRadius: BorderRadius.circular(999)),
                      child: const Text('Auto-Generated QR', style: TextStyle(color: Colors.white, fontSize: 10.5, fontWeight: FontWeight.w800)),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(14)),
                  child: Column(
                    children: [
                      QrImageView(
                        data: gcashQrUrl.isNotEmpty ? gcashQrUrl : fallbackPayload,
                        size: 184,
                        padding: EdgeInsets.zero,
                      ),
                      const SizedBox(height: 6),
                      Text(
                        '${_money.format(_due)}${_ref.isNotEmpty ? ' · $_ref' : ''}',
                        style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: ResortTheme.ink),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 12),
                SizedBox(
                  width: double.infinity,
                  child: FilledButton.icon(
                    style: FilledButton.styleFrom(
                      backgroundColor: Colors.white,
                      foregroundColor: const Color(0xFF005CE6),
                      padding: const EdgeInsets.symmetric(vertical: 13),
                    ),
                    onPressed: _busy ? null : _payWithLocalGcash,
                    icon: const Icon(Icons.qr_code_scanner_rounded, size: 18),
                    label: Text('Pay ${_money.format(_due)} with GCash Now', style: const TextStyle(fontWeight: FontWeight.w800)),
                  ),
                ),
                if (gcashQrUrl.isNotEmpty) ...[
                  const SizedBox(height: 8),
                  OutlinedButton.icon(
                    style: OutlinedButton.styleFrom(
                      foregroundColor: Colors.white,
                      side: const BorderSide(color: Colors.white54),
                    ),
                    onPressed: () {
                      Clipboard.setData(ClipboardData(text: gcashQrUrl));
                      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('GCash QR payment link copied')));
                    },
                    icon: const Icon(Icons.link_rounded, size: 16),
                    label: const Text('Copy QR Payment Link', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                  ),
                ],
              ],
            ),
          ),
          const SizedBox(height: 12),
        ] else if (qr.isNotEmpty) ...[
          Center(
            child: ClipRRect(
              borderRadius: BorderRadius.circular(12),
              child: Image.network(qr, width: 200, height: 200, fit: BoxFit.contain, errorBuilder: (_, __, ___) => const SizedBox.shrink()),
            ),
          ),
          const SizedBox(height: 12),
        ] else ...[
          Center(
            child: Container(
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: const Color(0xFFE2E8F0)),
              ),
              child: QrImageView(
                data: fallbackPayload,
                size: 168,
                padding: EdgeInsets.zero,
              ),
            ),
          ),
          const SizedBox(height: 12),
        ],
        _CopyRow(label: 'Account number', value: number.isEmpty ? '09631180498' : number, copy: true),
        _CopyRow(label: 'Account name', value: name.isEmpty ? 'LOUIE JAY CALACAT' : name),
        _CopyRow(label: 'Exact amount', value: _money.format(_due), copy: true, copyValue: _due.toStringAsFixed(2)),
        const SizedBox(height: 10),
        SizedBox(
          width: double.infinity,
          child: OutlinedButton.icon(
            onPressed: () async {
              final numToCopy = number.isEmpty ? '09631180498' : number;
              await Clipboard.setData(ClipboardData(text: numToCopy));
              if (mounted) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text('$methodLabel number ($numToCopy) copied! Opening $methodLabel app…')),
                );
              }
              final schemeUri = Uri.parse(gatewayCode == 'gotyme' ? 'gotyme://' : 'gcash://');
              try {
                if (await launchUrl(schemeUri, mode: LaunchMode.externalApplication)) return;
              } catch (_) {}
              await launchUrl(Uri.parse(fallbackPayload), mode: LaunchMode.externalApplication);
            },
            icon: const Icon(Icons.open_in_new_rounded, size: 17),
            label: Text('Open $methodLabel App on Phone', style: const TextStyle(fontWeight: FontWeight.w800)),
          ),
        ),
        if (!_isGcash && (_state['instructions'] ?? '').toString().trim().isNotEmpty) ...[
          const SizedBox(height: 6),
          Text(_state['instructions'].toString(), style: const TextStyle(fontSize: 12.5, height: 1.4, color: ResortTheme.muted)),
        ],
      ],
    );
  }

  Widget _form() {
    final hint = _state['reference_hint']?.toString() ?? 'Reference number from your receipt';
    return _Card(
      title: _isGcash ? 'Or upload GCash receipt manually' : 'Step 2 · Send your reference and receipt',
      icon: Icons.receipt_long_outlined,
      children: [
        Text(
          _isGcash
              ? 'Paid via the GCash QR button above? Your booking confirms automatically. Use this form only if you paid outside the app.'
              : 'All fields marked * are required. The system checks them before your payment is marked successful.',
          style: const TextStyle(fontSize: 12.5, height: 1.4, color: ResortTheme.muted),
        ),
        const SizedBox(height: 12),
        TextField(
          controller: _reference,
          maxLength: 40,
          onChanged: (_) => setState(() => _fieldErrors.remove('reference')),
          decoration: InputDecoration(label: requiredLabel('Reference number'), hintText: hint, counterText: '', errorText: _fieldErrors['reference']),
        ),
        const SizedBox(height: 12),
        TextField(
          controller: _amount,
          keyboardType: const TextInputType.numberWithOptions(decimal: true),
          inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9.,]'))],
          onChanged: (_) => setState(() => _fieldErrors.remove('amount')),
          decoration: InputDecoration(label: requiredLabel('Amount you sent'), prefixText: '₱ ', helperText: 'Exactly ${_money.format(_due)}', errorText: _fieldErrors['amount']),
        ),
        const SizedBox(height: 12),
        OutlinedButton.icon(
          onPressed: _busy ? null : _pickReceipt,
          style: OutlinedButton.styleFrom(side: BorderSide(color: _fieldErrors.containsKey('receipt') ? _required : ResortTheme.line)),
          icon: Icon(_receiptName == null ? Icons.upload_file : Icons.check_circle, color: _receiptName == null ? null : const Color(0xFF047857)),
          label: _receiptName == null ? requiredLabel('Upload receipt') : Text(_receiptName!, overflow: TextOverflow.ellipsis),
        ),
        if (_fieldErrors['receipt'] != null) ...[
          const SizedBox(height: 4),
          Text(_fieldErrors['receipt']!, style: const TextStyle(fontSize: 13.5, color: _required)),
        ],
        if (_viaXendit && !_received) ...[
          const SizedBox(height: 10),
          const Text('Xendit has not received your payment yet. Pay on Xendit first, or the system will ask you to send this again.',
              style: TextStyle(fontSize: 12.5, height: 1.4, color: Color(0xFFB45309), fontWeight: FontWeight.w700)),
        ],
        const SizedBox(height: 14),
        FilledButton(
          onPressed: _busy ? null : _submit,
          child: Text(_busy ? 'Checking…' : (_viaXendit ? 'Verify and confirm payment' : 'Send for checking')),
        ),
      ],
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({required this.reference, required this.amount, required this.method, this.channel});
  final String reference;
  final double amount;
  final String method;
  final String? channel;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        gradient: const LinearGradient(colors: [ResortTheme.ocean900, ResortTheme.ocean800], begin: Alignment.topLeft, end: Alignment.bottomRight),
        borderRadius: BorderRadius.circular(18),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(reference.isEmpty ? 'Your booking' : 'Booking $reference', style: const TextStyle(color: Color(0xFFBAE6FD), fontSize: 12, fontWeight: FontWeight.w700)),
          const SizedBox(height: 6),
          const Text('Amount to pay', style: TextStyle(color: Colors.white70, fontSize: 11)),
          Text(_money.format(amount), style: const TextStyle(color: Colors.white, fontSize: 28, fontWeight: FontWeight.w900)),
          if (method.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text([method, if ((channel ?? '').isNotEmpty) channel!.replaceAll('_', ' ')].join(' · '), style: const TextStyle(color: Color(0xFFE0F2FE), fontSize: 12, fontWeight: FontWeight.w600)),
          ],
        ],
      ),
    );
  }
}

class _Card extends StatelessWidget {
  const _Card({required this.title, required this.icon, required this.children});
  final String title;
  final IconData icon;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(22),
        border: Border.all(color: ResortTheme.line),
        boxShadow: const [BoxShadow(color: Color(0x0F082F49), blurRadius: 24, offset: Offset(0, 10))],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(children: [
            Icon(icon, size: 20, color: ResortTheme.azure),
            const SizedBox(width: 10),
            Expanded(child: Text(title, style: ResortTheme.title(17, color: ResortTheme.navyDeep))),
          ]),
          const SizedBox(height: 12),
          ...children,
        ],
      ),
    );
  }
}

class _CopyRow extends StatelessWidget {
  const _CopyRow({required this.label, required this.value, this.copy = false, this.copyValue});
  final String label;
  final String value;
  final bool copy;
  final String? copyValue;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(label.toUpperCase(), style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w800, letterSpacing: 0.4, color: Color(0xFF94A3B8))),
                Text(value, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w900, color: ResortTheme.ocean800)),
              ],
            ),
          ),
          if (copy)
            IconButton(
              tooltip: 'Copy',
              icon: const Icon(Icons.copy, size: 18),
              onPressed: () {
                Clipboard.setData(ClipboardData(text: copyValue ?? value));
                ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$label copied')));
              },
            ),
        ],
      ),
    );
  }
}

class _Notice extends StatelessWidget {
  const _Notice(this.message, this.background, this.border, this.color, this.icon);
  const _Notice.success(String message) : this(message, const Color(0xFFECFDF5), const Color(0xFFA7F3D0), const Color(0xFF065F46), Icons.check_circle);
  const _Notice.error(String message) : this(message, const Color(0xFFFEF2F2), const Color(0xFFFECACA), const Color(0xFF991B1B), Icons.error_outline);
  const _Notice.info(String message) : this(message, const Color(0xFFF0F9FF), const Color(0xFFBAE6FD), const Color(0xFF075985), Icons.hourglass_top);

  final String message;
  final Color background;
  final Color border;
  final Color color;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(color: background, borderRadius: BorderRadius.circular(12), border: Border.all(color: border)),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 18, color: color),
          const SizedBox(width: 8),
          Expanded(child: Text(message, style: TextStyle(fontSize: 13.5, height: 1.4, fontWeight: FontWeight.w700, color: color))),
        ],
      ),
    );
  }
}
