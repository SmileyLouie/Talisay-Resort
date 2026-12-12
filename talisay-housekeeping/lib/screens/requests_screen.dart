import 'package:flutter/material.dart';
import 'package:talisay_housekeeping/api.dart';
import 'package:talisay_housekeeping/theme.dart';
import 'package:talisay_housekeeping/widgets.dart';

class RequestsScreen extends StatefulWidget {
  const RequestsScreen({
    super.key,
    required this.api,
    this.refreshSignal,
    this.onDataChanged,
  });
  final HousekeepingApi api;
  final ValueNotifier<int>? refreshSignal;
  final VoidCallback? onDataChanged;

  @override
  State<RequestsScreen> createState() => _RequestsScreenState();
}

class _RequestsScreenState extends State<RequestsScreen> {
  static const _statusOptions = <MapEntry<String, String>>[
    MapEntry('pending', 'Pending'),
    MapEntry('assigned', 'Assigned'),
    MapEntry('in_progress', 'In Progress'),
    MapEntry('completed', 'Completed'),
    MapEntry('cancelled', 'Cancelled'),
  ];

  bool _loading = true;
  String? _error;
  List<Map<String, dynamic>> _requests = [];
  final Map<int, String> _selectedStatuses = {};
  final Set<int> _savingIds = {};

  @override
  void initState() {
    super.initState();
    widget.refreshSignal?.addListener(_load);
    _load();
  }

  @override
  void dispose() {
    widget.refreshSignal?.removeListener(_load);
    super.dispose();
  }

  Future<void> _load() async {
    if (!mounted) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final data = await widget.api.requests();
      final list = (data['data'] as List? ?? [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      if (!mounted) return;
      setState(() {
        _requests = list;
        _selectedStatuses.clear();
        for (final r in list) {
          final id = (r['id'] as num?)?.toInt();
          if (id != null) {
            _selectedStatuses[id] = (r['status'] ?? 'pending').toString();
          }
        }
        _loading = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.message;
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _error = 'Could not load requests.';
        _loading = false;
      });
    }
  }

  Future<void> _updateStatus(int requestId) async {
    final nextStatus = _selectedStatuses[requestId];
    if (nextStatus == null || _savingIds.contains(requestId)) return;
    setState(() => _savingIds.add(requestId));
    try {
      await widget.api.updateRequestStatus(requestId: requestId, status: nextStatus);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Status updated to ${nextStatus.replaceAll('_', ' ')}.')),
      );
      await _load();
      widget.onDataChanged?.call();
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Could not update status.')));
    } finally {
      if (mounted) setState(() => _savingIds.remove(requestId));
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null) {
      return EmptyState(icon: Icons.notifications_off_outlined, title: 'Requests unavailable', subtitle: _error!);
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: _requests.isEmpty
          ? ListView(
              children: const [
                SizedBox(height: 80),
                EmptyState(
                  icon: Icons.notifications_none_rounded,
                  title: 'No open guest requests',
                  subtitle: 'Checked-in guest housekeeping requests will appear here.',
                ),
              ],
            )
          : ListView.separated(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
              itemCount: _requests.length,
              separatorBuilder: (_, __) => const SizedBox(height: 10),
              itemBuilder: (context, index) {
                final req = _requests[index];
                final reqId = (req['id'] as num?)?.toInt();
                final guest = req['guest'] is Map ? Map<String, dynamic>.from(req['guest'] as Map) : {};
                final unit = req['unit'] is Map ? Map<String, dynamic>.from(req['unit'] as Map) : {};
                final currentStatus = (req['status'] ?? 'pending').toString();
                final selectedStatus = (reqId != null ? _selectedStatuses[reqId] : null) ?? currentStatus;
                final saving = reqId != null && _savingIds.contains(reqId);
                return Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(16),
                    border: Border.all(color: HkTheme.line),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              (req['reference_no'] ?? 'Request').toString(),
                              style: const TextStyle(fontWeight: FontWeight.w800, color: HkTheme.navyDeep),
                            ),
                          ),
                          StatusPill(currentStatus),
                        ],
                      ),
                      const SizedBox(height: 6),
                      Text(
                        (req['service_type'] ?? '').toString().replaceAll('_', ' '),
                        style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        '${guest['name'] ?? 'Guest'} · ${unit['unit_number'] ?? '—'}',
                        style: const TextStyle(color: HkTheme.muted, fontSize: 13),
                      ),
                      Text(
                        'Priority: ${(req['priority'] ?? 'normal').toString()}',
                        style: TextStyle(
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                          color: (req['priority'] == 'urgent' || req['priority'] == 'high')
                              ? HkTheme.red
                              : HkTheme.muted,
                        ),
                      ),
                      if ((req['notes'] ?? '').toString().trim().isNotEmpty) ...[
                        const SizedBox(height: 8),
                        Text(req['notes'].toString(), style: const TextStyle(fontSize: 13, height: 1.35)),
                      ],
                      if (reqId != null) ...[
                        const SizedBox(height: 12),
                        Row(
                          children: [
                            Expanded(
                              child: DropdownButtonFormField<String>(
                                key: ValueKey('hk_req_${reqId}_$selectedStatus'),
                                initialValue: _statusOptions.any((e) => e.key == selectedStatus) ? selectedStatus : 'pending',
                                isDense: true,
                                decoration: InputDecoration(
                                  contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                                  border: OutlineInputBorder(
                                    borderRadius: BorderRadius.circular(10),
                                    borderSide: const BorderSide(color: HkTheme.line),
                                  ),
                                ),
                                items: _statusOptions
                                    .map((e) => DropdownMenuItem<String>(value: e.key, child: Text(e.value)))
                                    .toList(),
                                onChanged: saving
                                    ? null
                                    : (val) {
                                        if (val != null) {
                                          setState(() => _selectedStatuses[reqId] = val);
                                        }
                                      },
                              ),
                            ),
                            const SizedBox(width: 10),
                            FilledButton(
                              onPressed: saving ? null : () => _updateStatus(reqId),
                              child: saving
                                  ? const SizedBox(
                                      width: 16,
                                      height: 16,
                                      child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                    )
                                  : const Text('Update'),
                            ),
                          ],
                        ),
                      ],
                    ],
                  ),
                );
              },
            ),
    );
  }
}
