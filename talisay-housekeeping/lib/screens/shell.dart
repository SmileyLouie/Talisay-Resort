import 'dart:async';

import 'package:flutter/material.dart';
import 'package:talisay_housekeeping/api.dart';
import 'package:talisay_housekeeping/screens/dashboard_screen.dart';
import 'package:talisay_housekeeping/screens/map_screen.dart';
import 'package:talisay_housekeeping/screens/requests_screen.dart';
import 'package:talisay_housekeeping/screens/tasks_screen.dart';
import 'package:talisay_housekeeping/theme.dart';

class StaffShell extends StatefulWidget {
  const StaffShell({super.key, required this.api, required this.onSignedOut});

  final HousekeepingApi api;
  final VoidCallback onSignedOut;

  @override
  State<StaffShell> createState() => _StaffShellState();
}

class _StaffShellState extends State<StaffShell> {
  int _index = 0;
  int _openTasks = 0;
  int _pendingRequests = 0;
  Timer? _pollTimer;
  final ValueNotifier<int> _refreshSignal = ValueNotifier<int>(0);

  @override
  void initState() {
    super.initState();
    _syncBadges();
    _pollTimer = Timer.periodic(const Duration(seconds: 20), (_) => _syncBadges());
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    _refreshSignal.dispose();
    super.dispose();
  }

  Future<void> _syncBadges() async {
    try {
      final data = await widget.api.dashboard();
      final stats = data['stats'] is Map ? Map<String, dynamic>.from(data['stats'] as Map) : <String, dynamic>{};
      if (!mounted) return;
      setState(() {
        _openTasks = (stats['my_open_tasks'] as num?)?.toInt() ?? 0;
        _pendingRequests = (stats['pending_requests'] as num?)?.toInt() ?? 0;
      });
    } catch (_) {}
  }

  void _triggerGlobalRefresh() {
    _refreshSignal.value++;
    _syncBadges();
  }

  Widget _badgedIcon(IconData icon, int count) {
    if (count <= 0) return Icon(icon);
    return Badge(
      label: Text(count > 99 ? '99+' : '$count'),
      child: Icon(icon),
    );
  }

  @override
  Widget build(BuildContext context) {
    final pages = [
      DashboardScreen(
        api: widget.api,
        refreshSignal: _refreshSignal,
        onOpenTasks: () => setState(() => _index = 1),
        onOpenMap: () => setState(() => _index = 2),
        onOpenRequests: () => setState(() => _index = 3),
      ),
      TasksScreen(
        api: widget.api,
        refreshSignal: _refreshSignal,
        onDataChanged: _triggerGlobalRefresh,
      ),
      MapScreen(
        api: widget.api,
        refreshSignal: _refreshSignal,
      ),
      RequestsScreen(
        api: widget.api,
        refreshSignal: _refreshSignal,
        onDataChanged: _triggerGlobalRefresh,
      ),
    ];

    return Scaffold(
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Housekeeping'),
            Text(
              '${widget.api.displayName}${widget.api.staffId.isNotEmpty ? ' · ${widget.api.staffId}' : ''}',
              style: const TextStyle(fontSize: 12, color: HkTheme.muted, fontWeight: FontWeight.w500),
            ),
          ],
        ),
        actions: [
          IconButton(
            tooltip: 'Sync now',
            onPressed: _triggerGlobalRefresh,
            icon: const Icon(Icons.sync_rounded),
          ),
          IconButton(
            tooltip: 'Sign out',
            onPressed: () async {
              await widget.api.signOut();
              widget.onSignedOut();
            },
            icon: const Icon(Icons.logout_rounded),
          ),
        ],
      ),
      body: IndexedStack(index: _index, children: pages),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (i) {
          setState(() => _index = i);
          _syncBadges();
        },
        destinations: [
          const NavigationDestination(icon: Icon(Icons.grid_view_rounded), label: 'Home'),
          NavigationDestination(icon: _badgedIcon(Icons.checklist_rounded, _openTasks), label: 'Tasks'),
          const NavigationDestination(icon: Icon(Icons.map_outlined), label: 'Map'),
          NavigationDestination(icon: _badgedIcon(Icons.notifications_none_rounded, _pendingRequests), label: 'Requests'),
        ],
      ),
    );
  }
}
