import 'package:flutter/material.dart';
import 'package:talisay_housekeeping/api.dart';
import 'package:talisay_housekeeping/theme.dart';
import 'package:talisay_housekeeping/widgets.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key, required this.api, required this.onOpenTasks});

  final HousekeepingApi api;
  final VoidCallback onOpenTasks;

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
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final data = await widget.api.dashboard();
      setState(() {
        _stats = Map<String, dynamic>.from(data['stats'] as Map? ?? {});
        _loading = false;
      });
    } on ApiException catch (e) {
      setState(() {
        _error = e.message;
        _loading = false;
      });
    } catch (_) {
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
          Text(
            'Welcome back, ${widget.api.displayName.split(' ').first}',
            style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: HkTheme.navyDeep),
          ),
          const SizedBox(height: 4),
          Text(
            widget.api.position,
            style: const TextStyle(color: HkTheme.muted, fontWeight: FontWeight.w600),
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
