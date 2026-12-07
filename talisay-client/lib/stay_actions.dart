import 'dart:async';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:talisay_client/payment.dart';
import 'package:talisay_client/repository.dart';
import 'package:talisay_client/theme.dart';

final _money = NumberFormat.currency(symbol: '₱', decimalDigits: 2);
final _day = DateFormat('MM/dd/yyyy');

const _openStatuses = {
  'requested',
  'awaiting_payment',
  'under_review',
  'approved',
  'conflict',
};

bool stayRequestIsOpen(Object? status) => _openStatuses.contains(status?.toString());

String stayStatusLabel(Object? status) {
  return switch (status?.toString()) {
    'requested' => 'Requested',
    'awaiting_payment' => 'Awaiting Payment',
    'under_review' => 'Under Review',
    'approved' => 'Approved',
    'confirmed' => 'Confirmed',
    'rejected' => 'Rejected',
    'cancelled' => 'Cancelled',
    'conflict' => 'Availability Conflict',
    'expired' => 'Expired',
    _ => (status?.toString() ?? '—').replaceAll('_', ' '),
  };
}

String stayTypeLabel(Object? type) {
  return switch (type?.toString()) {
    'early_check_in' => 'Early Check-in',
    'late_check_out' => 'Late Check-out',
    _ => (type?.toString() ?? 'Schedule').replaceAll('_', ' '),
  };
}

String _ymd(DateTime value) {
  final m = value.month.toString().padLeft(2, '0');
  final d = value.day.toString().padLeft(2, '0');
  return '${value.year}-$m-$d';
}

String _hm(TimeOfDay value) {
  final h = value.hour.toString().padLeft(2, '0');
  final m = value.minute.toString().padLeft(2, '0');
  return '$h:$m';
}

TimeOfDay _parseTime(String? raw, {TimeOfDay fallback = const TimeOfDay(hour: 14, minute: 0)}) {
  final text = (raw ?? '').trim();
  final match = RegExp(r'^(\d{1,2}):(\d{2})').firstMatch(text);
  if (match == null) return fallback;
  final hour = int.tryParse(match.group(1)!) ?? fallback.hour;
  final minute = int.tryParse(match.group(2)!) ?? fallback.minute;
  return TimeOfDay(hour: hour.clamp(0, 23), minute: minute.clamp(0, 59));
}

DateTime? _parseDate(Object? value) {
  final text = value?.toString() ?? '';
  if (text.length < 10) return null;
  return DateTime.tryParse(text.substring(0, 10));
}

double _number(Object? value) {
  if (value is num) return value.toDouble();
  return double.tryParse(value?.toString() ?? '') ?? 0;
}

Map<String, dynamic>? _map(Object? value) {
  if (value is Map) return Map<String, dynamic>.from(value);
  return null;
}

List<Map<String, dynamic>> _maps(Object? value) {
  if (value is! List) return const [];
  return value.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
}

/// Sky secondary chip matching the portal stay-action buttons.
class StayActionChip extends StatelessWidget {
  const StayActionChip({
    super.key,
    required this.label,
    this.icon,
    this.onTap,
    this.muted = false,
    this.emerald = false,
  });

  final String label;
  final IconData? icon;
  final VoidCallback? onTap;
  final bool muted;
  final bool emerald;

  @override
  Widget build(BuildContext context) {
    final bg = emerald
        ? const Color(0xFFECFDF5)
        : (muted ? const Color(0xFFF1F5F9) : ResortTheme.ocean50);
    final fg = emerald
        ? const Color(0xFF065F46)
        : (muted ? ResortTheme.soft : ResortTheme.ocean800);
    final border = emerald
        ? const Color(0xFFA7F3D0)
        : (muted ? const Color(0xFFE2E8F0) : ResortTheme.sky200);
    final iconColor = emerald
        ? const Color(0xFF059669)
        : (muted ? ResortTheme.soft : ResortTheme.azure);

    return Material(
      color: bg,
      borderRadius: BorderRadius.circular(14),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(14),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            alignment: Alignment.center,
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: border),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (icon != null) ...[
                  Icon(icon, size: 16, color: iconColor),
                  const SizedBox(width: 6),
                ],
                Text(label, style: TextStyle(fontSize: 13, fontWeight: FontWeight.w800, color: fg)),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Amber hold countdown pill (booking or extension).
class HoldCountdownPill extends StatefulWidget {
  const HoldCountdownPill({
    super.key,
    required this.countdown,
    this.prefix = 'Complete payment within',
  });

  final Map<String, dynamic>? countdown;
  final String prefix;

  @override
  State<HoldCountdownPill> createState() => _HoldCountdownPillState();
}

class _HoldCountdownPillState extends State<HoldCountdownPill> {
  Timer? _timer;
  int _remaining = 0;

  @override
  void initState() {
    super.initState();
    _syncFromPayload();
    _timer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      if (_remaining <= 0) {
        setState(() => _remaining = 0);
        return;
      }
      setState(() => _remaining -= 1);
    });
  }

  @override
  void didUpdateWidget(covariant HoldCountdownPill oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.countdown != widget.countdown) _syncFromPayload();
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  void _syncFromPayload() {
    final payload = widget.countdown;
    if (payload == null) {
      _remaining = 0;
      return;
    }
    final expires = payload['expires_at']?.toString();
    final serverNow = payload['server_now']?.toString();
    final expiresAt = expires == null ? null : DateTime.tryParse(expires);
    final now = serverNow == null ? DateTime.now() : (DateTime.tryParse(serverNow) ?? DateTime.now());
    if (expiresAt != null) {
      _remaining = expiresAt.difference(now.toLocal()).inSeconds;
    } else {
      _remaining = (payload['remaining_seconds'] as num?)?.toInt() ?? 0;
    }
    if (_remaining < 0) _remaining = 0;
  }

  @override
  Widget build(BuildContext context) {
    if (widget.countdown == null || _remaining <= 0) return const SizedBox.shrink();
    final mins = _remaining ~/ 60;
    final secs = _remaining % 60;
    final label = '$mins:${secs.toString().padLeft(2, '0')}';

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: const Color(0xFFFFFBEB),
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: const Color(0xFFFDE68A)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.hourglass_bottom, size: 13, color: Color(0xFF92400E)),
          const SizedBox(width: 4),
          Text(
            '${widget.prefix} $label',
            style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: Color(0xFF92400E)),
          ),
        ],
      ),
    );
  }
}

class StayRequestPanel extends StatelessWidget {
  const StayRequestPanel({
    super.key,
    required this.label,
    required this.children,
  });

  final String label;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    if (children.isEmpty) return const SizedBox.shrink();
    return Container(
      width: double.infinity,
      margin: const EdgeInsets.only(top: 10),
      padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
      decoration: BoxDecoration(
        color: const Color(0xFFF8FAFC),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label.toUpperCase(),
            style: const TextStyle(
              fontSize: 10,
              fontWeight: FontWeight.w800,
              letterSpacing: 0.7,
              color: Color(0xFF0369A1),
            ),
          ),
          const SizedBox(height: 6),
          ...children,
        ],
      ),
    );
  }
}

Future<bool> openChargePayment(
  BuildContext context,
  ResortRepository repository,
  Map<String, dynamic>? payment,
) async {
  if (payment == null || payment['id'] == null) return false;
  final paymentId = (payment['id'] as num).toInt();
  final gateway = payment['gateway']?.toString() ?? '';
  final online = gateway.startsWith('xendit');
  if (online) return payNow(context, repository, paymentId);
  final changed = await Navigator.push<bool>(
    context,
    MaterialPageRoute(builder: (_) => ConfirmPaymentPage(repository: repository, paymentId: paymentId)),
  );
  return changed ?? false;
}

Future<bool> showExtendStaySheet({
  required BuildContext context,
  required ResortRepository repository,
  required Map<String, dynamic> trip,
}) async {
  final result = await showModalBottomSheet<Map<String, dynamic>>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    builder: (_) => _ExtendStaySheet(repository: repository, trip: trip),
  );
  if (result?['ok'] != true) return false;
  final payment = _map(result?['payment']);
  if (payment != null && payment['status'] == 'pending' && context.mounted) {
    await openChargePayment(context, repository, payment);
  }
  return true;
}

Future<bool> showScheduleRequestSheet({
  required BuildContext context,
  required ResortRepository repository,
  required Map<String, dynamic> trip,
  required String requestType,
}) async {
  final result = await showModalBottomSheet<Map<String, dynamic>>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    builder: (_) => _ScheduleRequestSheet(
      repository: repository,
      trip: trip,
      requestType: requestType,
    ),
  );
  if (result?['ok'] != true) return false;
  final payment = _map(result?['payment']);
  if (payment != null && payment['status'] == 'pending' && context.mounted) {
    await openChargePayment(context, repository, payment);
  }
  return true;
}

Future<bool> showHousekeepingRequestSheet({
  required BuildContext context,
  required ResortRepository repository,
  required Map<String, dynamic> trip,
}) async {
  final result = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    builder: (_) => _HousekeepingRequestSheet(repository: repository, trip: trip),
  );
  return result == true;
}

class _SheetShell extends StatelessWidget {
  const _SheetShell({required this.title, required this.subtitle, required this.child});
  final String title;
  final String subtitle;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.viewInsetsOf(context).bottom;
    return Padding(
      padding: EdgeInsets.only(bottom: bottom),
      child: Container(
        constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.92),
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const SizedBox(height: 10),
            Container(width: 42, height: 4, decoration: BoxDecoration(color: const Color(0xFFE2E8F0), borderRadius: BorderRadius.circular(99))),
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 14, 12, 8),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(title, style: ResortTheme.title(20)),
                        const SizedBox(height: 2),
                        Text(subtitle, style: const TextStyle(fontSize: 12, color: ResortTheme.soft, fontWeight: FontWeight.w600)),
                      ],
                    ),
                  ),
                  IconButton(onPressed: () => Navigator.pop(context), icon: const Icon(Icons.close)),
                ],
              ),
            ),
            const Divider(height: 1),
            Flexible(child: child),
          ],
        ),
      ),
    );
  }
}

class _ExtendStaySheet extends StatefulWidget {
  const _ExtendStaySheet({required this.repository, required this.trip});
  final ResortRepository repository;
  final Map<String, dynamic> trip;

  @override
  State<_ExtendStaySheet> createState() => _ExtendStaySheetState();
}

class _ExtendStaySheetState extends State<_ExtendStaySheet> {
  final _notes = TextEditingController();
  final _pay = _ChargePayDraft();
  DateTime? _checkout;
  int? _requestedUnitId;
  bool _confirmTransfer = false;
  bool _busy = false;
  bool _loadingPreview = false;
  Map<String, dynamic>? _preview;
  String? _error;
  Timer? _debounce;

  @override
  void initState() {
    super.initState();
    final currentOut = _parseDate(widget.trip['check_out_date']) ?? DateTime.now();
    _checkout = currentOut.add(const Duration(days: 1));
    _requestedUnitId = (widget.trip['accommodation_unit_id'] as num?)?.toInt();
    widget.repository.paymentInfo().then((info) {
      if (!mounted) return;
      setState(() => _pay.applyInfo(info));
      _queuePreview();
    }).catchError((_) {});
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _notes.dispose();
    super.dispose();
  }

  void _queuePreview() {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 350), _loadPreview);
  }

  Future<void> _loadPreview() async {
    final checkout = _checkout;
    if (checkout == null) return;
    setState(() {
      _loadingPreview = true;
      _error = null;
    });
    try {
      final preview = await widget.repository.previewExtension(
        bookingId: (widget.trip['id'] as num).toInt(),
        newCheckOut: _ymd(checkout),
        requestedUnitId: _requestedUnitId,
      );
      if (!mounted) return;
      setState(() {
        _preview = preview;
        _loadingPreview = false;
        if (preview['is_transfer'] != true) _confirmTransfer = false;
      });
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _preview = null;
        _loadingPreview = false;
        _error = error.message;
      });
    }
  }

  Future<void> _pickDate() async {
    final currentOut = _parseDate(widget.trip['check_out_date']) ?? DateTime.now();
    final first = currentOut.add(const Duration(days: 1));
    final picked = await showDatePicker(
      context: context,
      initialDate: _checkout ?? first,
      firstDate: first,
      lastDate: first.add(const Duration(days: 365)),
    );
    if (picked == null) return;
    setState(() => _checkout = picked);
    _queuePreview();
  }

  bool get _canSubmit {
    final preview = _preview;
    if (preview == null || preview['available'] != true) return false;
    if (preview['is_transfer'] == true && !_confirmTransfer) return false;
    return _pay.validate() == null && !_busy;
  }

  Future<void> _submit() async {
    final checkout = _checkout;
    if (checkout == null || !_canSubmit) return;
    final payError = _pay.validate();
    if (payError != null) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(payError)));
      return;
    }
    setState(() => _busy = true);
    try {
      final result = await widget.repository.submitExtension(
        bookingId: (widget.trip['id'] as num).toInt(),
        newCheckOut: _ymd(checkout),
        paymentMethod: _pay.method,
        requestedUnitId: _requestedUnitId,
        notes: _notes.text,
        confirmTransfer: _confirmTransfer,
      );
      if (!mounted) return;
      final extension = _map(result['extension']);
      final payment = _map(extension?['payment']);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(result['message']?.toString() ?? 'Extension request submitted.')),
      );
      Navigator.pop(context, {'ok': true, if (payment != null) 'payment': payment});
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final unit = _map(widget.trip['accommodation_unit']);
    final unitName = unit?['unit_number']?.toString() ?? 'Stay';
    final preview = _preview;
    final alternatives = _maps(preview?['alternatives']);
    final available = preview?['available'] == true;

    return _SheetShell(
      title: 'Extend Booking',
      subtitle: 'Reference ${widget.trip['reference_no'] ?? ''}',
      child: ListView(
        padding: const EdgeInsets.fromLTRB(20, 16, 20, 28),
        children: [
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: const Color(0xFFF8FAFC),
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(unitName, style: const TextStyle(fontWeight: FontWeight.w800, color: ResortTheme.ink)),
                const SizedBox(height: 4),
                Text(
                  'Stay: ${_stayShort(widget.trip['check_in_date'])} → ${_stayShort(widget.trip['check_out_date'])} · ${widget.trip['guests_count'] ?? '—'} guests',
                  style: const TextStyle(fontSize: 12.5, color: ResortTheme.muted),
                ),
                Text(
                  'Original total: ${_money.format(_number(widget.trip['total_amount']))}',
                  style: const TextStyle(fontSize: 12.5, color: ResortTheme.muted),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          const Text('New check-out date', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: ResortTheme.muted)),
          const SizedBox(height: 8),
          OutlinedButton.icon(
            onPressed: _busy ? null : _pickDate,
            icon: const Icon(Icons.calendar_month_outlined),
            label: Text(_checkout == null ? 'Choose date' : _day.format(_checkout!)),
          ),
          const SizedBox(height: 6),
          const Text('Extension starts on your current check-out date.', style: TextStyle(fontSize: 11, color: ResortTheme.soft)),
          const SizedBox(height: 14),
          if (_loadingPreview)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 12),
              child: Center(child: CircularProgressIndicator(strokeWidth: 2)),
            ),
          if (_error != null)
            _PreviewBox(ok: false, child: Text(_error!, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: Color(0xFF92400E)))),
          if (preview != null) ...[
            _PreviewBox(
              ok: available,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(preview['message']?.toString() ?? '', style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700)),
                  if (preview['amount_due'] != null) ...[
                    const SizedBox(height: 4),
                    Text(
                      'Extension charge: ${_money.format(_number(preview['amount_due']))} · ${preview['additional_nights'] ?? 0} night(s)',
                      style: const TextStyle(fontSize: 12.5),
                    ),
                  ],
                  if (preview['is_transfer'] == true) ...[
                    const SizedBox(height: 10),
                    CheckboxListTile(
                      contentPadding: EdgeInsets.zero,
                      dense: true,
                      value: _confirmTransfer,
                      onChanged: (value) => setState(() => _confirmTransfer = value ?? false),
                      title: Text(
                        preview['transfer_schedule'] is Map
                            ? 'Confirm transfer for the extension nights.'
                            : 'Confirm accommodation transfer for the extension nights.',
                        style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: Color(0xFF92400E)),
                      ),
                      controlAffinity: ListTileControlAffinity.leading,
                    ),
                  ],
                ],
              ),
            ),
            if (!available && alternatives.isNotEmpty) ...[
              const SizedBox(height: 10),
              const Text('Available alternatives', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: ResortTheme.muted)),
              const SizedBox(height: 6),
              for (final alt in alternatives)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: Material(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(14),
                    child: InkWell(
                      borderRadius: BorderRadius.circular(14),
                      onTap: () {
                        setState(() => _requestedUnitId = (alt['id'] as num?)?.toInt());
                        _queuePreview();
                      },
                      child: Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(14),
                          border: Border.all(color: ResortTheme.sky200),
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(alt['name']?.toString() ?? 'Unit', style: const TextStyle(fontWeight: FontWeight.w800)),
                            Text(
                              '${alt['type'] ?? ''} · fits ${alt['capacity'] ?? '—'} · ${_money.format(_number(alt['extension_total']))}',
                              style: const TextStyle(fontSize: 11.5, color: ResortTheme.soft),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
            ],
          ],
          const SizedBox(height: 16),
          TextField(
            controller: _notes,
            maxLines: 2,
            decoration: const InputDecoration(labelText: 'Notes (optional)', hintText: 'Any notes for the front desk'),
          ),
          const SizedBox(height: 16),
          const Text('Payment for extension', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: ResortTheme.muted)),
          const SizedBox(height: 8),
          _ChargePayFields(draft: _pay, amountDue: _number(preview?['amount_due']), onChanged: () => setState(() {})),
          const SizedBox(height: 18),
          SizedBox(
            width: double.infinity,
            child: FilledButton(
              onPressed: _canSubmit ? _submit : null,
              style: FilledButton.styleFrom(
                backgroundColor: ResortTheme.ocean600,
                foregroundColor: Colors.white,
                minimumSize: const Size.fromHeight(48),
              ),
              child: Text(_busy ? 'Submitting…' : 'Submit extension'),
            ),
          ),
        ],
      ),
    );
  }

  String _stayShort(Object? value) {
    final date = _parseDate(value);
    return date == null ? '—' : _day.format(date);
  }
}

class _ScheduleRequestSheet extends StatefulWidget {
  const _ScheduleRequestSheet({
    required this.repository,
    required this.trip,
    required this.requestType,
  });

  final ResortRepository repository;
  final Map<String, dynamic> trip;
  final String requestType;

  @override
  State<_ScheduleRequestSheet> createState() => _ScheduleRequestSheetState();
}

class _ScheduleRequestSheetState extends State<_ScheduleRequestSheet> {
  final _notes = TextEditingController();
  final _pay = _ChargePayDraft();
  late TimeOfDay _time;
  bool _busy = false;
  bool _loadingPreview = false;
  Map<String, dynamic>? _preview;
  String? _error;
  Timer? _debounce;

  bool get _early => widget.requestType == 'early_check_in';

  @override
  void initState() {
    super.initState();
    _time = _early ? const TimeOfDay(hour: 12, minute: 0) : const TimeOfDay(hour: 16, minute: 0);
    widget.repository.paymentInfo().then((info) {
      if (!mounted) return;
      setState(() => _pay.applyInfo(info));
      _queuePreview();
    }).catchError((_) {});
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _notes.dispose();
    super.dispose();
  }

  void _queuePreview() {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 350), _loadPreview);
  }

  Future<void> _loadPreview() async {
    setState(() {
      _loadingPreview = true;
      _error = null;
    });
    try {
      final preview = await widget.repository.previewScheduleRequest(
        bookingId: (widget.trip['id'] as num).toInt(),
        requestType: widget.requestType,
        requestedTime: _hm(_time),
      );
      if (!mounted) return;
      setState(() {
        _preview = preview;
        _loadingPreview = false;
      });
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _preview = null;
        _loadingPreview = false;
        _error = error.message;
      });
    }
  }

  Future<void> _pickTime() async {
    final picked = await showTimePicker(context: context, initialTime: _time);
    if (picked == null) return;
    setState(() => _time = picked);
    _queuePreview();
  }

  bool get _canSubmit {
    final preview = _preview;
    if (preview == null || preview['available'] != true) return false;
    return _pay.validate() == null && !_busy;
  }

  Future<void> _submit() async {
    if (!_canSubmit) return;
    final payError = _pay.validate();
    if (payError != null) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(payError)));
      return;
    }
    setState(() => _busy = true);
    try {
      final result = await widget.repository.submitScheduleRequest(
        bookingId: (widget.trip['id'] as num).toInt(),
        requestType: widget.requestType,
        requestedTime: _hm(_time),
        paymentMethod: _pay.method,
        notes: _notes.text,
      );
      if (!mounted) return;
      final schedule = _map(result['schedule_request']);
      final payment = _map(schedule?['payment']);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(result['message']?.toString() ?? 'Schedule request submitted.')),
      );
      Navigator.pop(context, {'ok': true, if (payment != null) 'payment': payment});
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final unit = _map(widget.trip['accommodation_unit']);
    final preview = _preview;
    final alternatives = _maps(preview?['alternatives']);
    final available = preview?['available'] == true;
    final title = stayTypeLabel(widget.requestType);

    return _SheetShell(
      title: title,
      subtitle: 'Reference ${widget.trip['reference_no'] ?? ''}',
      child: ListView(
        padding: const EdgeInsets.fromLTRB(20, 16, 20, 28),
        children: [
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: const Color(0xFFF8FAFC),
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  '${widget.trip['guest_name'] ?? 'Guest'} · ${unit?['unit_number'] ?? 'Stay'} · ${widget.trip['guests_count'] ?? '—'} guests',
                  style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: ResortTheme.ink),
                ),
                if (preview?['original_display'] != null)
                  Text('Original: ${preview!['original_display']}', style: const TextStyle(fontSize: 12, color: ResortTheme.muted)),
                if (preview?['standard_check_in'] != null || preview?['standard_check_out'] != null)
                  Text(
                    'Standard time: ${_early ? preview!['standard_check_in'] : preview!['standard_check_out']}',
                    style: const TextStyle(fontSize: 12, color: ResortTheme.muted),
                  ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          Text(_early ? 'Requested arrival time' : 'Requested departure time',
              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: ResortTheme.muted)),
          const SizedBox(height: 8),
          OutlinedButton.icon(
            onPressed: _busy ? null : _pickTime,
            icon: const Icon(Icons.schedule),
            label: Text(_time.format(context)),
          ),
          const SizedBox(height: 14),
          if (_loadingPreview)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 12),
              child: Center(child: CircularProgressIndicator(strokeWidth: 2)),
            ),
          if (_error != null)
            _PreviewBox(ok: false, child: Text(_error!, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: Color(0xFF92400E)))),
          if (preview != null) ...[
            _PreviewBox(
              ok: available,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(preview['message']?.toString() ?? '', style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700)),
                  const SizedBox(height: 4),
                  Text(
                    'Charge: ${_money.format(_number(preview['amount_due']))} · ${preview['additional_hours'] ?? 0} hr',
                    style: const TextStyle(fontSize: 12.5),
                  ),
                  for (final row in _maps(preview['price_breakdown']))
                    Text(
                      '${row['label']}: ${row['value']}',
                      style: const TextStyle(fontSize: 11.5, color: ResortTheme.soft),
                    ),
                ],
              ),
            ),
            if (!available && alternatives.isNotEmpty) ...[
              const SizedBox(height: 10),
              const Text('Suggested times', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: ResortTheme.muted)),
              const SizedBox(height: 6),
              for (final alt in alternatives)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: Material(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(14),
                    child: InkWell(
                      borderRadius: BorderRadius.circular(14),
                      onTap: () {
                        setState(() => _time = _parseTime(alt['time']?.toString(), fallback: _time));
                        _queuePreview();
                      },
                      child: Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(14),
                          border: Border.all(color: ResortTheme.sky200),
                        ),
                        child: Text(alt['display']?.toString() ?? alt['time']?.toString() ?? 'Time', style: const TextStyle(fontWeight: FontWeight.w800)),
                      ),
                    ),
                  ),
                ),
            ],
          ],
          const SizedBox(height: 16),
          TextField(
            controller: _notes,
            maxLines: 2,
            decoration: const InputDecoration(labelText: 'Notes (optional)', hintText: 'Any notes for the front desk'),
          ),
          const SizedBox(height: 16),
          const Text('Payment for additional charge', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: ResortTheme.muted)),
          const SizedBox(height: 8),
          _ChargePayFields(draft: _pay, amountDue: _number(preview?['amount_due']), onChanged: () => setState(() {})),
          const SizedBox(height: 18),
          SizedBox(
            width: double.infinity,
            child: FilledButton(
              onPressed: _canSubmit ? _submit : null,
              style: FilledButton.styleFrom(
                backgroundColor: ResortTheme.ocean600,
                foregroundColor: Colors.white,
                minimumSize: const Size.fromHeight(48),
              ),
              child: Text(_busy ? 'Submitting…' : 'Submit request'),
            ),
          ),
        ],
      ),
    );
  }
}

class _ChargePayDraft {
  String method = 'card';
  List<Map<String, dynamic>> methods = const [];

  void applyInfo(Map<String, dynamic> info) {
    methods = _maps(info['methods'])
        .where((row) => row['code']?.toString() != 'cash')
        .toList();
    if (methods.isEmpty) {
      methods = [
        {'code': 'card', 'name': 'Card'},
        {'code': 'gcash', 'name': 'GCash'},
        {'code': 'gotyme', 'name': 'GoTyme'},
      ];
    }
    method = methods.first['code']?.toString() ?? 'card';
  }

  String? validate() => method.trim().isEmpty ? 'Choose a payment method.' : null;
}

class _ChargePayFields extends StatelessWidget {
  const _ChargePayFields({required this.draft, required this.amountDue, required this.onChanged});
  final _ChargePayDraft draft;
  final double amountDue;
  final VoidCallback onChanged;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (amountDue > 0)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Text('Amount due ${_money.format(amountDue)}', style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w800, color: ResortTheme.navy)),
          ),
        const Text('Online payment', style: TextStyle(fontSize: 13, fontWeight: FontWeight.w800, color: ResortTheme.ink)),
        const SizedBox(height: 8),
        for (final row in draft.methods) ...[
          ChoiceChip(
            label: SizedBox(
              width: double.infinity,
              child: Text(
                row['name']?.toString() ?? row['code']?.toString() ?? 'Method',
                textAlign: TextAlign.center,
              ),
            ),
            selected: draft.method == row['code']?.toString(),
            onSelected: (_) {
              draft.method = row['code']?.toString() ?? draft.method;
              onChanged();
            },
            selectedColor: ResortTheme.ocean100,
            labelStyle: TextStyle(
              fontWeight: FontWeight.w700,
              color: draft.method == row['code']?.toString() ? ResortTheme.ocean800 : ResortTheme.muted,
            ),
            side: BorderSide(color: draft.method == row['code']?.toString() ? ResortTheme.azure : const Color(0xFFE2E8F0)),
          ),
          const SizedBox(height: 8),
        ],
      ],
    );
  }
}

class _PreviewBox extends StatelessWidget {
  const _PreviewBox({required this.ok, required this.child});
  final bool ok;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: ok ? ResortTheme.ocean50 : const Color(0xFFFFFBEB),
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: ok ? ResortTheme.sky200 : const Color(0xFFFDE68A)),
      ),
      child: DefaultTextStyle(
        style: TextStyle(color: ok ? const Color(0xFF0C4A6E) : const Color(0xFF92400E), height: 1.35),
        child: child,
      ),
    );
  }
}

/// Extension + schedule request panels for a booking card / detail page.
class StayRequestSections extends StatelessWidget {
  const StayRequestSections({
    super.key,
    required this.trip,
    required this.onCancelExtension,
    required this.onCancelSchedule,
    required this.onPay,
  });

  final Map<String, dynamic> trip;
  final Future<void> Function(Map<String, dynamic> extension) onCancelExtension;
  final Future<void> Function(Map<String, dynamic> schedule) onCancelSchedule;
  final Future<void> Function(Map<String, dynamic>? payment) onPay;

  @override
  Widget build(BuildContext context) {
    final extensions = _maps(trip['extensions']);
    final schedules = _maps(trip['schedule_requests']);
    final extCountdowns = _maps(trip['extensions_countdown']);
    Map<String, dynamic>? countdownFor(int id) {
      for (final row in extCountdowns) {
        if ((row['id'] as num?)?.toInt() == id) return _map(row['countdown']);
      }
      return null;
    }

    final housekeeping = _maps(trip['housekeeping_requests']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (schedules.isNotEmpty)
          StayRequestPanel(
            label: 'Early / late schedule',
            children: [
              for (final sched in schedules)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Expanded(
                        child: Text(
                          '${sched['type_label'] ?? stayTypeLabel(sched['request_type'])}'
                          ' · ${_formatClock(sched['original_at'])} → ${_formatClock(sched['requested_at'])}'
                          ' · ${_number(sched['additional_hours']).toStringAsFixed(1)} hr'
                          ' · ${_money.format(_number(sched['amount_due']))}'
                          ' (${sched['status_label'] ?? stayStatusLabel(sched['status'])})',
                          style: const TextStyle(fontSize: 12, color: ResortTheme.muted, height: 1.35),
                        ),
                      ),
                      const SizedBox(width: 8),
                      if (stayRequestIsOpen(sched['status']) || sched['is_open'] == true)
                        StayActionChip(label: 'Cancel', muted: true, icon: Icons.cancel_outlined, onTap: () => onCancelSchedule(sched))
                      else if (_needsPay(sched['payment']))
                        StayActionChip(label: 'Pay charge', icon: Icons.lock_outline, onTap: () => onPay(_map(sched['payment']))),
                    ],
                  ),
                ),
            ],
          ),
        if (extensions.isNotEmpty)
          StayRequestPanel(
            label: 'Extension requests',
            children: [
              for (final ext in extensions)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Expanded(
                            child: Text(
                              '${_formatDay(ext['extension_start'])} → ${_formatDay(ext['extension_end'])}'
                              ' · ${ext['additional_nights'] ?? 0} night(s)'
                              ' · ${_money.format(_number(ext['amount_due']))}'
                              '${(ext['is_transfer'] == true || (ext['requested_unit_id'] != null && ext['requested_unit_id'] != ext['original_unit_id'])) ? ' · transfer' : ''}'
                              ' (${ext['status_label'] ?? stayStatusLabel(ext['status'])})',
                              style: const TextStyle(fontSize: 12, color: ResortTheme.muted, height: 1.35),
                            ),
                          ),
                          const SizedBox(width: 8),
                          if (stayRequestIsOpen(ext['status']) || ext['is_open'] == true)
                            StayActionChip(label: 'Cancel', muted: true, icon: Icons.cancel_outlined, onTap: () => onCancelExtension(ext))
                          else if (_needsPay(ext['payment']))
                            StayActionChip(label: 'Pay extension', icon: Icons.lock_outline, onTap: () => onPay(_map(ext['payment']))),
                        ],
                      ),
                      if ((stayRequestIsOpen(ext['status']) || ext['is_open'] == true) && countdownFor((ext['id'] as num).toInt()) != null) ...[
                        const SizedBox(height: 6),
                        HoldCountdownPill(
                          countdown: countdownFor((ext['id'] as num).toInt()),
                          prefix: 'Hold',
                        ),
                      ],
                    ],
                  ),
                ),
            ],
          ),
        if (housekeeping.isNotEmpty)
          StayRequestPanel(
            label: 'Housekeeping requests',
            children: [
              for (final req in housekeeping.take(5))
                Padding(
                  padding: const EdgeInsets.only(bottom: 6),
                  child: Text(
                    '${req['service_label'] ?? (req['service_type'] ?? '').toString().replaceAll('_', ' ')}'
                    ' · ${(req['priority'] ?? 'normal').toString()}'
                    ' (${(req['status'] ?? 'pending').toString().replaceAll('_', ' ')})',
                    style: const TextStyle(fontSize: 12, color: ResortTheme.muted, height: 1.35),
                  ),
                ),
            ],
          ),
      ],
    );
  }

  bool _needsPay(Object? payment) {
    final map = _map(payment);
    if (map == null) return false;
    final status = map['status']?.toString();
    final gateway = map['gateway']?.toString() ?? '';
    return status == 'pending' && gateway != 'cash';
  }

  String _formatDay(Object? value) {
    final date = _parseDate(value);
    if (date == null) return '—';
    return DateFormat('MM/dd/yyyy').format(date);
  }

  String _formatClock(Object? value) {
    final text = value?.toString() ?? '';
    final dt = DateTime.tryParse(text);
    if (dt == null) return '—';
    return DateFormat('h:mm a').format(dt.toLocal());
  }
}

class _HousekeepingRequestSheet extends StatefulWidget {
  const _HousekeepingRequestSheet({required this.repository, required this.trip});

  final ResortRepository repository;
  final Map<String, dynamic> trip;

  @override
  State<_HousekeepingRequestSheet> createState() => _HousekeepingRequestSheetState();
}

class _HousekeepingRequestSheetState extends State<_HousekeepingRequestSheet> {
  List<Map<String, dynamic>> _services = const [];
  String? _service;
  String _priority = 'normal';
  final _notes = TextEditingController();
  final _picker = ImagePicker();
  final List<XFile> _photos = [];
  bool _loading = true;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _notes.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final services = await widget.repository.housekeepingCatalog();
      if (!mounted) return;
      setState(() {
        _services = services;
        _service = services.isNotEmpty ? services.first['key']?.toString() : null;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.toString().replaceFirst('Exception: ', '');
        _loading = false;
      });
    }
  }

  Future<void> _pickPhotos() async {
    final files = await _picker.pickMultiImage(imageQuality: 75);
    if (files.isEmpty) return;
    setState(() => _photos
      ..clear()
      ..addAll(files.take(4)));
  }

  Future<void> _submit() async {
    final bookingId = (widget.trip['id'] as num?)?.toInt();
    if (bookingId == null || _service == null) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await widget.repository.submitHousekeepingRequest(
        bookingId: bookingId,
        serviceType: _service!,
        priority: _priority,
        notes: _notes.text,
        photoPaths: _photos.map((f) => f.path).toList(),
      );
      if (!mounted) return;
      Navigator.pop(context, true);
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Housekeeping request sent to resort staff.')),
      );
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _saving = false;
        _error = e.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final unit = widget.trip['accommodation_unit'] is Map
        ? widget.trip['accommodation_unit']['unit_number']?.toString()
        : 'your room';

    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      child: Container(
        margin: const EdgeInsets.fromLTRB(12, 0, 12, 12),
        padding: const EdgeInsets.fromLTRB(18, 16, 18, 18),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(22),
          border: Border.all(color: ResortTheme.line),
        ),
        child: _loading
            ? const SizedBox(height: 160, child: Center(child: CircularProgressIndicator()))
            : Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Housekeeping request', style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                  const SizedBox(height: 4),
                  Text('For $unit · ${widget.trip['reference_no'] ?? ''}', style: const TextStyle(color: ResortTheme.muted, fontSize: 13)),
                  const SizedBox(height: 14),
                  DropdownMenu<String>(
                    initialSelection: _service,
                    enabled: !_saving,
                    label: const Text('Service'),
                    expandedInsets: EdgeInsets.zero,
                    onSelected: (value) => setState(() => _service = value),
                    dropdownMenuEntries: [
                      for (final row in _services)
                        DropdownMenuEntry(
                          value: row['key']?.toString() ?? '',
                          label: row['label']?.toString() ?? row['key']?.toString() ?? '',
                        ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  DropdownMenu<String>(
                    initialSelection: _priority,
                    enabled: !_saving,
                    label: const Text('Priority'),
                    expandedInsets: EdgeInsets.zero,
                    onSelected: (value) => setState(() => _priority = value ?? 'normal'),
                    dropdownMenuEntries: const [
                      DropdownMenuEntry(value: 'low', label: 'Low'),
                      DropdownMenuEntry(value: 'normal', label: 'Normal'),
                      DropdownMenuEntry(value: 'high', label: 'High'),
                      DropdownMenuEntry(value: 'urgent', label: 'Urgent'),
                    ],
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: _notes,
                    maxLines: 3,
                    enabled: !_saving,
                    decoration: const InputDecoration(
                      labelText: 'Additional instructions',
                      hintText: 'Optional notes for housekeeping staff',
                    ),
                  ),
                  const SizedBox(height: 10),
                  OutlinedButton.icon(
                    onPressed: _saving ? null : _pickPhotos,
                    icon: const Icon(Icons.photo_outlined),
                    label: Text(_photos.isEmpty ? 'Add photos (optional)' : '${_photos.length} photo(s) attached'),
                  ),
                  if (_photos.isNotEmpty) ...[
                    const SizedBox(height: 10),
                    SizedBox(
                      height: 64,
                      child: ListView.separated(
                        scrollDirection: Axis.horizontal,
                        itemCount: _photos.length,
                        separatorBuilder: (_, __) => const SizedBox(width: 8),
                        itemBuilder: (context, i) => ClipRRect(
                          borderRadius: BorderRadius.circular(10),
                          child: Image.file(File(_photos[i].path), width: 64, height: 64, fit: BoxFit.cover),
                        ),
                      ),
                    ),
                  ],
                  if (_error != null) ...[
                    const SizedBox(height: 10),
                    Text(_error!, style: const TextStyle(color: Color(0xFFB91C1C), fontSize: 13)),
                  ],
                  const SizedBox(height: 14),
                  SizedBox(
                    width: double.infinity,
                    child: FilledButton(
                      onPressed: _saving || _service == null ? null : _submit,
                      child: Text(_saving ? 'Sending…' : 'Submit request'),
                    ),
                  ),
                ],
              ),
      ),
    );
  }
}
