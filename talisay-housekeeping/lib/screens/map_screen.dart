import 'package:flutter/material.dart';
import 'package:talisay_housekeeping/api.dart';
import 'package:talisay_housekeeping/theme.dart';
import 'package:talisay_housekeeping/widgets.dart';

class MapScreen extends StatefulWidget {
  const MapScreen({super.key, required this.api, this.refreshSignal});
  final HousekeepingApi api;
  final ValueNotifier<int>? refreshSignal;

  @override
  State<MapScreen> createState() => _MapScreenState();
}

class _MapScreenState extends State<MapScreen> {
  bool _loading = true;
  String? _error;
  String _query = '';
  String _status = '';
  List<Map<String, dynamic>> _units = [];
  List<Map<String, dynamic>> _facilities = [];
  Map<String, dynamic>? _selected;
  Map<String, String> _legend = {};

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
      final data = await widget.api.map(
        q: _query.isEmpty ? null : _query,
        status: _status.isEmpty ? null : _status,
      );
      if (!mounted) return;
      final units = (data['units'] as List? ?? [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      final selectedId = _selected?['id'];
      Map<String, dynamic>? nextSelected;
      if (selectedId != null) {
        for (final u in units) {
          if (u['id'] == selectedId) {
            nextSelected = u;
            break;
          }
        }
      }
      setState(() {
        _units = units;
        _selected = nextSelected;
        _facilities = (data['facilities'] as List? ?? [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        _legend = Map<String, String>.from(
          (data['legend'] as Map? ?? {}).map((k, v) => MapEntry(k.toString(), v.toString())),
        );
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
        _error = 'Could not load map.';
        _loading = false;
      });
    }
  }

  Color _pinColor(Map<String, dynamic> unit) {
    final named = (unit['color'] ?? '').toString();
    switch (named) {
      case 'green':
        return HkTheme.green;
      case 'red':
        return HkTheme.red;
      case 'orange':
        return HkTheme.orange;
      case 'yellow':
        return HkTheme.yellow;
      case 'blue':
        return HkTheme.azure;
      default:
        return HkTheme.statusColor(unit['housekeeping_status']?.toString());
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null) {
      return EmptyState(icon: Icons.map_outlined, title: 'Map unavailable', subtitle: _error!);
    }

    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
          child: Row(
            children: [
              Expanded(
                child: TextField(
                  decoration: const InputDecoration(
                    hintText: 'Search room or cottage',
                    prefixIcon: Icon(Icons.search),
                    isDense: true,
                  ),
                  onChanged: (v) => _query = v,
                  onSubmitted: (_) => _load(),
                ),
              ),
              const SizedBox(width: 8),
              IconButton.filledTonal(
                onPressed: _load,
                icon: const Icon(Icons.refresh_rounded),
              ),
            ],
          ),
        ),
        if (_legend.isNotEmpty)
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
            child: Row(
              children: [
                for (final entry in _legend.entries)
                  Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: FilterChip(
                      label: Text(entry.value, style: const TextStyle(fontSize: 12)),
                      selected: _status == entry.key,
                      onSelected: (selected) {
                        setState(() => _status = selected ? entry.key : '');
                        _load();
                      },
                    ),
                  ),
              ],
            ),
          ),
        Expanded(
          child: RefreshIndicator(
            onRefresh: _load,
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
              children: [
                AspectRatio(
                  aspectRatio: 0.85,
                  child: Container(
                    decoration: BoxDecoration(
                      borderRadius: BorderRadius.circular(18),
                      border: Border.all(color: HkTheme.line),
                      gradient: const LinearGradient(
                        begin: Alignment.topCenter,
                        end: Alignment.bottomCenter,
                        colors: [Color(0xFFDFF3EA), Color(0xFFF4F7FB)],
                      ),
                    ),
                    child: LayoutBuilder(
                      builder: (context, constraints) {
                        return Stack(
                          children: [
                            for (final fac in _facilities)
                              Positioned(
                                left: ((fac['map_x'] as num?)?.toDouble() ?? 50) / 100 * constraints.maxWidth - 28,
                                top: ((fac['map_y'] as num?)?.toDouble() ?? 50) / 100 * constraints.maxHeight - 18,
                                child: SizedBox(
                                  width: 56,
                                  child: Column(
                                    children: [
                                      Container(
                                        width: 30,
                                        height: 30,
                                        decoration: BoxDecoration(
                                          color: Colors.white,
                                          borderRadius: BorderRadius.circular(10),
                                          border: Border.all(color: HkTheme.line),
                                        ),
                                        child: const Icon(Icons.place_outlined, size: 16, color: HkTheme.muted),
                                      ),
                                      Text(
                                        (fac['name'] ?? '').toString(),
                                        maxLines: 2,
                                        textAlign: TextAlign.center,
                                        style: const TextStyle(fontSize: 9, fontWeight: FontWeight.w600, color: HkTheme.muted),
                                      ),
                                    ],
                                  ),
                                ),
                              ),
                            for (final unit in _units)
                              Positioned(
                                left: ((unit['map_x'] as num?)?.toDouble() ?? 50) / 100 * constraints.maxWidth - 36,
                                top: ((unit['map_y'] as num?)?.toDouble() ?? 50) / 100 * constraints.maxHeight - 16,
                                child: GestureDetector(
                                  onTap: () => setState(() => _selected = unit),
                                  child: Container(
                                    constraints: const BoxConstraints(minWidth: 72),
                                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                                    decoration: BoxDecoration(
                                      color: _pinColor(unit),
                                      borderRadius: BorderRadius.circular(12),
                                      border: Border.all(
                                        color: _selected?['id'] == unit['id'] ? Colors.white : Colors.white70,
                                        width: _selected?['id'] == unit['id'] ? 2.5 : 1,
                                      ),
                                      boxShadow: const [
                                        BoxShadow(color: Color(0x330F172A), blurRadius: 8, offset: Offset(0, 4)),
                                      ],
                                    ),
                                    child: Text(
                                      (unit['unit_number'] ?? '').toString(),
                                      textAlign: TextAlign.center,
                                      style: const TextStyle(
                                        color: Colors.white,
                                        fontSize: 11,
                                        fontWeight: FontWeight.w800,
                                      ),
                                    ),
                                  ),
                                ),
                              ),
                          ],
                        );
                      },
                    ),
                  ),
                ),
                const SizedBox(height: 12),
                if (_selected == null)
                  const EmptyState(
                    icon: Icons.touch_app_outlined,
                    title: 'Select a unit',
                    subtitle: 'Tap a room or cottage pin to see readiness and guest info.',
                  )
                else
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
                                  (_selected!['unit_number'] ?? '').toString(),
                                  style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800),
                                ),
                              ),
                              StatusPill((_selected!['housekeeping_status'] ?? 'clean').toString()),
                            ],
                          ),
                          const SizedBox(height: 4),
                          Text(
                            '${_selected!['map_zone'] ?? ''} · ${_selected!['unit_type'] ?? ''}',
                            style: const TextStyle(color: HkTheme.muted, fontSize: 13),
                          ),
                          const SizedBox(height: 10),
                          Text(
                            (_selected!['housekeeping_label'] ?? '').toString(),
                            style: const TextStyle(fontWeight: FontWeight.w700),
                          ),
                          if (_selected!['occupancy'] is Map) ...[
                            const SizedBox(height: 10),
                            Text(
                              'Guest: ${(_selected!['occupancy'] as Map)['guest_name'] ?? '—'}',
                              style: const TextStyle(fontSize: 13),
                            ),
                            Text(
                              'Ref: ${(_selected!['occupancy'] as Map)['reference_no'] ?? ''}',
                              style: const TextStyle(fontSize: 12, color: HkTheme.muted),
                            ),
                          ],
                          if ((_selected!['active_tasks'] as List? ?? []).isNotEmpty) ...[
                            const SizedBox(height: 10),
                            const Text('Active tasks', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                            for (final t in (_selected!['active_tasks'] as List).whereType<Map>())
                              Text(
                                '• ${t['task_code']} · ${t['status']}',
                                style: const TextStyle(fontSize: 12, color: HkTheme.muted),
                              ),
                          ],
                        ],
                      ),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
