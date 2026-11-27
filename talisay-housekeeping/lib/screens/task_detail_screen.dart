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
  late String _status;
  final _notes = TextEditingController();
  final _picker = ImagePicker();
  final List<XFile> _afterPhotos = [];
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _status = (widget.task['status'] ?? 'accepted').toString();
    if (_status == 'pending') _status = 'accepted';
  }

  @override
  void dispose() {
    _notes.dispose();
    super.dispose();
  }

  Future<void> _pickPhotos() async {
    final files = await _picker.pickMultiImage(imageQuality: 75);
    if (files.isEmpty) return;
    setState(() => _afterPhotos.addAll(files.take(4)));
  }

  Future<void> _save() async {
    final id = int.tryParse(widget.task['id'].toString());
    if (id == null) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await widget.api.updateTaskStatus(
        taskId: id,
        status: _status,
        notes: _notes.text,
        afterPhotos: _afterPhotos.map((f) => File(f.path)).toList(),
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Task updated')),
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

  @override
  Widget build(BuildContext context) {
    final unit = widget.task['unit'] is Map ? Map<String, dynamic>.from(widget.task['unit'] as Map) : {};
    final request = widget.task['request'] is Map ? Map<String, dynamic>.from(widget.task['request'] as Map) : null;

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
                      StatusPill((widget.task['status'] ?? 'pending').toString()),
                    ],
                  ),
                  const SizedBox(height: 10),
                  Text('Unit: ${unit['unit_number'] ?? '—'}', style: const TextStyle(fontWeight: FontWeight.w600)),
                  Text('Priority: ${(widget.task['priority'] ?? 'normal').toString()}'),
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
          const SectionLabel('Update status'),
          const SizedBox(height: 8),
          DropdownMenu<String>(
            initialSelection: _status,
            enabled: !_busy,
            label: const Text('Status'),
            expandedInsets: EdgeInsets.zero,
            onSelected: (v) {
              if (v != null) setState(() => _status = v);
            },
            dropdownMenuEntries: const [
              DropdownMenuEntry(value: 'accepted', label: 'Accepted'),
              DropdownMenuEntry(value: 'in_progress', label: 'In progress'),
              DropdownMenuEntry(value: 'completed', label: 'Completed'),
              DropdownMenuEntry(value: 'reassigned', label: 'Reassigned / reopen'),
            ],
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _notes,
            maxLines: 3,
            decoration: const InputDecoration(
              labelText: 'Notes (optional)',
              hintText: 'What was done / blockers',
            ),
          ),
          const SizedBox(height: 12),
          OutlinedButton.icon(
            onPressed: _busy ? null : _pickPhotos,
            icon: const Icon(Icons.photo_camera_outlined),
            label: Text(_afterPhotos.isEmpty ? 'Add after photos' : '${_afterPhotos.length} photo(s) attached'),
          ),
          if (_afterPhotos.isNotEmpty) ...[
            const SizedBox(height: 10),
            SizedBox(
              height: 72,
              child: ListView.separated(
                scrollDirection: Axis.horizontal,
                itemCount: _afterPhotos.length,
                separatorBuilder: (_, __) => const SizedBox(width: 8),
                itemBuilder: (context, i) => ClipRRect(
                  borderRadius: BorderRadius.circular(10),
                  child: Image.file(File(_afterPhotos[i].path), width: 72, height: 72, fit: BoxFit.cover),
                ),
              ),
            ),
          ],
          if (_error != null) ...[
            const SizedBox(height: 12),
            Text(_error!, style: const TextStyle(color: HkTheme.red, fontWeight: FontWeight.w600)),
          ],
          const SizedBox(height: 18),
          FilledButton(
            onPressed: _busy ? null : _save,
            child: _busy
                ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                : const Text('Save update'),
          ),
        ],
      ),
    );
  }
}
