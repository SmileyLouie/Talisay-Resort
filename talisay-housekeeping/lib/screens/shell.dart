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

  @override
  Widget build(BuildContext context) {
    final pages = [
      DashboardScreen(api: widget.api, onOpenTasks: () => setState(() => _index = 1)),
      TasksScreen(api: widget.api),
      MapScreen(api: widget.api),
      RequestsScreen(api: widget.api),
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
        onDestinationSelected: (i) => setState(() => _index = i),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.grid_view_rounded), label: 'Home'),
          NavigationDestination(icon: Icon(Icons.checklist_rounded), label: 'Tasks'),
          NavigationDestination(icon: Icon(Icons.map_outlined), label: 'Map'),
          NavigationDestination(icon: Icon(Icons.notifications_none_rounded), label: 'Requests'),
        ],
      ),
    );
  }
}
