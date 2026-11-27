import 'package:flutter/material.dart';
import 'package:talisay_housekeeping/api.dart';
import 'package:talisay_housekeeping/screens/task_detail_screen.dart';
import 'package:talisay_housekeeping/theme.dart';
import 'package:talisay_housekeeping/widgets.dart';

class TasksScreen extends StatefulWidget {
  const TasksScreen({super.key, required this.api});
  final HousekeepingApi api;

  @override
  State<TasksScreen> createState() => _TasksScreenState();
}

class _TasksScreenState extends State<TasksScreen> {
  bool _loading = true;
  String? _error;
  String _filter = '';
  List<Map<String, dynamic>> _tasks = [];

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
      final data = await widget.api.tasks(status: _filter.isEmpty ? null : _filter);
      final rows = (data['data'] as List? ?? [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      setState(() {
        _tasks = rows;
        _loading = false;
      });
    } on ApiException catch (e) {
      setState(() {
        _error = e.message;
        _loading = false;
      });
    } catch (_) {
      setState(() {
        _error = 'Could not load tasks.';
        _loading = false;
      });
    }
  }

  Future<void> _openTask(Map<String, dynamic> task) async {
    final changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => TaskDetailScreen(api: widget.api, task: task),
      ),
    );
    if (changed == true) _load();
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
          child: Row(
            children: [
              for (final entry in const [
                ('', 'All'),
                ('pending', 'Pending'),
                ('accepted', 'Accepted'),
                ('in_progress', 'In progress'),
                ('completed', 'Completed'),
                ('inspection_required', 'Inspect'),
              ])
                Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text(entry.$2),
                    selected: _filter == entry.$1,
                    onSelected: (_) {
                      setState(() => _filter = entry.$1);
                      _load();
                    },
                  ),
                ),
            ],
          ),
        ),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : _error != null
                  ? EmptyState(icon: Icons.error_outline, title: 'Tasks unavailable', subtitle: _error!)
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: _tasks.isEmpty
                          ? ListView(
                              children: const [
                                SizedBox(height: 80),
                                EmptyState(
                                  icon: Icons.checklist_rounded,
                                  title: 'No tasks here',
                                  subtitle: 'Assigned cleaning work will show up on this board.',
                                ),
                              ],
                            )
                          : ListView.separated(
                              padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                              itemCount: _tasks.length,
                              separatorBuilder: (_, __) => const SizedBox(height: 10),
                              itemBuilder: (context, index) {
                                final task = _tasks[index];
                                final unit = task['unit'] is Map ? Map<String, dynamic>.from(task['unit'] as Map) : {};
                                return InkWell(
                                  borderRadius: BorderRadius.circular(16),
                                  onTap: () => _openTask(task),
                                  child: Ink(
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
                                                (task['task_code'] ?? 'Task').toString(),
                                                style: const TextStyle(fontWeight: FontWeight.w800, color: HkTheme.navyDeep),
                                              ),
                                            ),
                                            StatusPill((task['status'] ?? 'pending').toString()),
                                          ],
                                        ),
                                        const SizedBox(height: 6),
                                        Text(
                                          (task['title'] ?? '').toString(),
                                          style: const TextStyle(fontWeight: FontWeight.w600),
                                        ),
                                        const SizedBox(height: 8),
                                        Row(
                                          children: [
                                            const Icon(Icons.meeting_room_outlined, size: 16, color: HkTheme.muted),
                                            const SizedBox(width: 4),
                                            Text(
                                              (unit['unit_number'] ?? '—').toString(),
                                              style: const TextStyle(color: HkTheme.muted, fontSize: 13),
                                            ),
                                            const SizedBox(width: 12),
                                            Text(
                                              (task['priority'] ?? 'normal').toString().toUpperCase(),
                                              style: TextStyle(
                                                fontSize: 11,
                                                fontWeight: FontWeight.w800,
                                                color: (task['priority'] == 'urgent' || task['priority'] == 'high')
                                                    ? HkTheme.red
                                                    : HkTheme.muted,
                                              ),
                                            ),
                                          ],
                                        ),
                                      ],
                                    ),
                                  ),
                                );
                              },
                            ),
                    ),
        ),
      ],
    );
  }
}
