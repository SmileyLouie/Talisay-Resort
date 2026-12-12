import 'package:flutter/material.dart';
import 'package:talisay_housekeeping/api.dart';
import 'package:talisay_housekeeping/theme.dart';
import 'package:talisay_housekeeping/widgets.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({
    super.key,
    required this.api,
    required this.onOpenTasks,
    this.onOpenMap,
    this.onOpenRequests,
    this.refreshSignal,
  });

  final HousekeepingApi api;
  final VoidCallback onOpenTasks;
  final VoidCallback? onOpenMap;
  final VoidCallback? onOpenRequests;
  final ValueNotifier<int>? refreshSignal;

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  bool _loading = true;
  String? _error;
  Map<String, dynamic> _stats = {};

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
      final data = await widget.api.dashboard();
      if (!mounted) return;
      setState(() {
        _stats = Map<String, dynamic>.from(data['stats'] as Map? ?? {});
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
        _error = 'Could not load dashboard.';
        _loading = false;
      });
    }
  }

  String _n(String key) => (_stats[key] ?? 0).toString();

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }
    if (_error != null) {
      return EmptyState(
        icon: Icons.wifi_off_rounded,
        title: 'Dashboard unavailable',
        subtitle: _error!,
      );
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
        children: [
          Container(
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(20),
              gradient: const LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [HkTheme.navyDeep, HkTheme.azure],
              ),
              boxShadow: const [BoxShadow(color: Color(0x22082F49), blurRadius: 18, offset: Offset(0, 8))],
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Welcome back, ${widget.api.displayName.split(' ').first}',
                  style: const TextStyle(fontSize: 21, fontWeight: FontWeight.w800, color: Colors.white),
                ),
                const SizedBox(height: 4),
                Text(
                  '${widget.api.position}${widget.api.staffId.isNotEmpty ? ' · ${widget.api.staffId}' : ''}',
                  style: const TextStyle(color: Color(0xFFBAE6FD), fontWeight: FontWeight.w600, fontSize: 13),
                ),
                const SizedBox(height: 14),
                Row(
                  children: [
                    Expanded(
                      child: FilledButton.icon(
                        style: FilledButton.styleFrom(backgroundColor: Colors.white, foregroundColor: HkTheme.navyDeep),
                        onPressed: widget.onOpenTasks,
                        icon: const Icon(Icons.checklist_rounded, size: 18),
                        label: const Text('Tasks', style: TextStyle(fontWeight: FontWeight.w800)),
                      ),
                    ),
                    if (widget.onOpenMap != null) ...[
                      const SizedBox(width: 8),
                      Expanded(
                        child: OutlinedButton.icon(
                          style: OutlinedButton.styleFrom(foregroundColor: Colors.white, side: const BorderSide(color: Color(0x66FFFFFF))),
                          onPressed: widget.onOpenMap,
                          icon: const Icon(Icons.map_outlined, size: 18),
                          label: const Text('Map'),
                        ),
                      ),
                    ],
                    if (widget.onOpenRequests != null) ...[
                      const SizedBox(width: 8),
                      Expanded(
                        child: OutlinedButton.icon(
                          style: OutlinedButton.styleFrom(foregroundColor: Colors.white, side: const BorderSide(color: Color(0x66FFFFFF))),
                          onPressed: widget.onOpenRequests,
                          icon: const Icon(Icons.notifications_none_rounded, size: 18),
                          label: const Text('Requests'),
                        ),
                      ),
                    ],
                  ],
                ),
              ],
            ),
          ),
          const SizedBox(height: 18),
          const SectionLabel('Floor status'),
          const SizedBox(height: 10),
          GridView.count(
            crossAxisCount: 2,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            mainAxisSpacing: 10,
            crossAxisSpacing: 10,
            childAspectRatio: 1.35,
            children: [
              StatTile(label: 'My open tasks', value: _n('my_open_tasks'), hint: 'Assigned to you', tone: HkTheme.orange),
              StatTile(label: 'Needs cleaning', value: _n('needs_cleaning'), hint: 'Dirty / requested'),
              StatTile(label: 'In progress', value: _n('in_progress_tasks'), hint: 'Active cleaning', tone: HkTheme.yellow),
              StatTile(label: 'Done today', value: _n('completed_tasks_today'), hint: 'Completed / inspected', tone: HkTheme.green),
            ],
          ),
          const SizedBox(height: 14),
          GridView.count(
            crossAxisCount: 2,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            mainAxisSpacing: 10,
            crossAxisSpacing: 10,
            childAspectRatio: 1.55,
            children: [
              StatTile(label: 'Pending requests', value: _n('pending_requests')),
              StatTile(label: 'Urgent', value: _n('urgent_requests'), tone: HkTheme.red),
              StatTile(label: 'Occupied', value: _n('occupied_units')),
              StatTile(label: 'Available', value: _n('available_units'), tone: HkTheme.green),
            ],
          ),
          const SizedBox(height: 20),
          FilledButton.icon(
            onPressed: widget.onOpenTasks,
            icon: const Icon(Icons.checklist_rounded),
            label: const Text('Open my task board'),
          ),
        ],
      ),
    );
  }
}
