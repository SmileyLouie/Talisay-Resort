import 'dart:io';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:talisay_housekeeping/api.dart';
import 'package:talisay_housekeeping/theme.dart';
import 'package:talisay_housekeeping/widgets.dart';

class TaskDetailScreen extends StatefulWidget {
  const TaskDetailScreen({super.key, required this.api, required this.task});

  final HousekeepingApi api;
  final Map<String, dynamic> task;

  @override
  State<TaskDetailScreen> createState() => _TaskDetailScreenState();
}

class _TaskDetailScreenState extends State<TaskDetailScreen> {
  static const _statusLabels = <String, String>{
    'pending': 'Pending',
    'accepted': 'Accepted',
    'in_progress': 'In progress',
    'completed': 'Completed',
    'inspection_required': 'Inspection required',
    'approved': 'Approved',
    'rejected': 'Rejected',
    'reassigned': 'Reassigned / reopen',
  };

  late String _currentStatus;
  late String _status;
  late List<String> _allowedStatuses;
  final _notes = TextEditingController();
  final _picker = ImagePicker();
  final List<XFile> _beforePhotos = [];
  final List<XFile> _afterPhotos = [];
  bool _busy = false;
  String? _error;

  bool get _isAdmin => (widget.api.user?['role'] ?? '').toString().toLowerCase() == 'admin';

  @override
  void initState() {
    super.initState();
    _currentStatus = (widget.task['status'] ?? 'pending').toString();
    _allowedStatuses = _computeAllowedStatuses(_currentStatus);
    _status = _allowedStatuses.isNotEmpty ? _allowedStatuses.first : _currentStatus;
  }

  List<String> _computeAllowedStatuses(String from) {
    if (_isAdmin) {
      return switch (from) {
        'pending' => ['accepted', 'in_progress', 'completed', 'reassigned'],
        'accepted' => ['in_progress', 'completed', 'reassigned'],
        'in_progress' => ['completed', 'reassigned'],
        'completed' => ['inspection_required', 'approved', 'reassigned'],
        'inspection_required' => ['approved', 'rejected', 'reassigned'],
        'rejected' => ['pending', 'reassigned'],
        'reassigned' => ['pending', 'accepted', 'in_progress'],
        _ => [],
      };
    }

    return switch (from) {
      'pending' => ['accepted', 'in_progress'],
      'reassigned' => ['accepted', 'in_progress'],
      'accepted' => ['in_progress', 'completed'],
      'in_progress' => ['completed'],
      'rejected' => ['pending', 'reassigned'],
      _ => [],
    };
  }

  @override
  void dispose() {
    _notes.dispose();
    super.dispose();
  }

  Future<void> _pickPhotos({required bool isBefore}) async {
    final files = await _picker.pickMultiImage(imageQuality: 80);
    if (files.isEmpty) return;
    setState(() {
      final target = isBefore ? _beforePhotos : _afterPhotos;
      final remaining = (4 - target.length).clamp(0, 4);
      target.addAll(files.take(remaining));
    });
  }

  Future<void> _save({String? overrideStatus}) async {
    final id = int.tryParse(widget.task['id'].toString());
    if (id == null) return;
    final nextStatus = overrideStatus ?? _status;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await widget.api.updateTaskStatus(
        taskId: id,
        status: nextStatus,
        notes: _notes.text,
        beforePhotos: _beforePhotos.map((f) => File(f.path)).toList(),
        afterPhotos: _afterPhotos.map((f) => File(f.path)).toList(),
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Task updated to ${_statusLabels[nextStatus] ?? nextStatus}')),
      );
      Navigator.pop(context, true);
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } catch (_) {
      setState(() => _error = 'Could not update task.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Widget _photoPreviewStrip(List<XFile> photos, void Function(int) onRemove) {
    return SizedBox(
      height: 76,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        itemCount: photos.length,
        separatorBuilder: (_, __) => const SizedBox(width: 8),
        itemBuilder: (context, i) => Stack(
          clipBehavior: Clip.none,
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(10),
              child: Image.file(File(photos[i].path), width: 72, height: 72, fit: BoxFit.cover),
            ),
            Positioned(
              top: -6,
              right: -6,
              child: GestureDetector(
                onTap: _busy ? null : () => setState(() => onRemove(i)),
                child: Container(
                  width: 22,
                  height: 22,
                  decoration: const BoxDecoration(color: HkTheme.navyDeep, shape: BoxShape.circle),
                  child: const Icon(Icons.close, size: 14, color: Colors.white),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final unit = widget.task['unit'] is Map ? Map<String, dynamic>.from(widget.task['unit'] as Map) : {};
    final request = widget.task['request'] is Map ? Map<String, dynamic>.from(widget.task['request'] as Map) : null;
    final assignee = widget.task['assignee'] is Map ? Map<String, dynamic>.from(widget.task['assignee'] as Map) : null;

    return Scaffold(
      appBar: AppBar(
        title: Text((widget.task['task_code'] ?? 'Task').toString()),
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          (widget.task['title'] ?? '').toString(),
                          style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800),
                        ),
                      ),
                      StatusPill(_currentStatus),
                    ],
                  ),
                  const SizedBox(height: 10),
                  Text('Unit: ${unit['unit_number'] ?? '—'}', style: const TextStyle(fontWeight: FontWeight.w600)),
                  Text('Priority: ${(widget.task['priority'] ?? 'normal').toString().toUpperCase()}'),
                  Text(
                    'Assigned: ${assignee?['name'] ?? 'Unassigned (tap Accept or Start to claim)'}',
                    style: const TextStyle(fontSize: 13, color: HkTheme.muted),
                  ),
                  if ((widget.task['description'] ?? '').toString().isNotEmpty) ...[
                    const SizedBox(height: 8),
                    Text(widget.task['description'].toString(), style: const TextStyle(color: HkTheme.muted, height: 1.4)),
                  ],
                  if (request != null) ...[
                    const SizedBox(height: 10),
                    Text(
                      'From guest request · ${(request['reference_no'] ?? '').toString()}',
                      style: const TextStyle(fontSize: 12, color: HkTheme.azure, fontWeight: FontWeight.w700),
                    ),
                  ],
                ],
              ),
            ),
          ),
          const SizedBox(height: 16),
          if (_allowedStatuses.isEmpty)
            Card(
              color: const Color(0xFFF1F5F9),
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Row(
                  children: [
                    const Icon(Icons.verified_outlined, color: HkTheme.green),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Text(
                        _currentStatus == 'inspection_required'
                            ? 'This task is completed and awaiting supervisor inspection.'
                            : 'This task is already ${_statusLabels[_currentStatus] ?? _currentStatus}. No further action is required.',
                        style: const TextStyle(fontWeight: FontWeight.w600, color: HkTheme.navyDeep),
                      ),
                    ),
                  ],
                ),
              ),
            )
          else ...[
            if (_allowedStatuses.length <= 3) ...[
              const SectionLabel('Quick action'),
              const SizedBox(height: 8),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  for (final s in _allowedStatuses)
                    FilledButton.tonalIcon(
                      onPressed: _busy ? null : () => _save(overrideStatus: s),
                      icon: Icon(
                        s == 'completed'
                            ? Icons.check_circle_outline
                            : s == 'in_progress'
                                ? Icons.play_arrow_rounded
                                : Icons.thumb_up_alt_outlined,
                        size: 18,
                      ),
                      label: Text(_statusLabels[s] ?? s),
                    ),
                ],
              ),
              const SizedBox(height: 16),
            ],
            const SectionLabel('Update with notes & photos'),
            const SizedBox(height: 8),
            DropdownMenu<String>(
              initialSelection: _status,
              enabled: !_busy,
              label: const Text('Next status'),
              expandedInsets: EdgeInsets.zero,
              onSelected: (v) {
                if (v != null) setState(() => _status = v);
              },
              dropdownMenuEntries: _allowedStatuses
                  .map((s) => DropdownMenuEntry(value: s, label: _statusLabels[s] ?? s))
                  .toList(),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _notes,
              maxLines: 3,
              decoration: const InputDecoration(
                labelText: 'Notes (optional)',
                hintText: 'What was cleaned, replaced, or flagged',
              ),
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: _busy || _beforePhotos.length >= 4 ? null : () => _pickPhotos(isBefore: true),
                    icon: const Icon(Icons.photo_library_outlined, size: 18),
                    label: Text(_beforePhotos.isEmpty ? 'Before photos' : 'Before (${_beforePhotos.length}/4)'),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: _busy || _afterPhotos.length >= 4 ? null : () => _pickPhotos(isBefore: false),
                    icon: const Icon(Icons.photo_camera_outlined, size: 18),
                    label: Text(_afterPhotos.isEmpty ? 'After photos' : 'After (${_afterPhotos.length}/4)'),
                  ),
                ),
              ],
            ),
            if (_beforePhotos.isNotEmpty) ...[
              const SizedBox(height: 10),
              const Text('Before photos', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: HkTheme.muted)),
              const SizedBox(height: 6),
              _photoPreviewStrip(_beforePhotos, (i) => _beforePhotos.removeAt(i)),
            ],
            if (_afterPhotos.isNotEmpty) ...[
              const SizedBox(height: 10),
              const Text('After photos', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: HkTheme.muted)),
              const SizedBox(height: 6),
              _photoPreviewStrip(_afterPhotos, (i) => _afterPhotos.removeAt(i)),
            ],
            if (_error != null) ...[
              const SizedBox(height: 12),
              Text(_error!, style: const TextStyle(color: HkTheme.red, fontWeight: FontWeight.w600)),
            ],
            const SizedBox(height: 18),
            FilledButton(
              onPressed: _busy ? null : () => _save(),
              child: _busy
                  ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                  : const Text('Save update'),
            ),
          ],
        ],
      ),
    );
  }
}
