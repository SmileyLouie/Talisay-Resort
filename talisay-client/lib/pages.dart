import 'dart:async';
import 'dart:io' show File;
import 'dart:ui' show ImageFilter;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:qr_flutter/qr_flutter.dart';
import 'package:talisay_client/auth.dart';
import 'package:talisay_client/config.dart';
import 'package:talisay_client/payment.dart';
import 'package:talisay_client/repository.dart';
import 'package:talisay_client/site.dart';
import 'package:talisay_client/stay_actions.dart';
import 'package:talisay_client/theme.dart';
import 'package:talisay_client/web_ui.dart';
import 'package:url_launcher/url_launcher.dart';

final _money = NumberFormat.currency(symbol: '₱', decimalDigits: 2);
final _peso = NumberFormat('#,##0', 'en_US');
final _day = DateFormat('MM/dd/yyyy');
final _memberSince = DateFormat('MM/dd/yyyy');

Future<void> openResortTour(BuildContext context, {String? videoUrl}) async {
  final target = (videoUrl != null && videoUrl.isNotEmpty) ? videoUrl : '${AppConfig.apiBase}${AppConfig.tourPath}';
  final opened = await launchUrl(Uri.parse(target), mode: LaunchMode.externalApplication);
  if (!opened && context.mounted) {
    ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('The virtual tour could not be opened.')));
  }
}

Future<T?> _push<T>(BuildContext context, Widget page) => Navigator.push<T>(context, MaterialPageRoute(builder: (_) => page));

Future<void> _pushSignedIn(BuildContext context, Widget Function(ResortRepository repository) page) async {
  if (!await ensureSignedIn(context) || !context.mounted) return;
  await _push<void>(context, page(ResortScope.of(context).repository));
}

/// Opens a page by its website menu name.
Future<void> openSection(BuildContext context, String section) async {
  switch (section) {
    case 'home':
      openTab(context, 0);
    case 'about':
      await _push<void>(context, const AboutPage());
    case 'tour':
      await openResortTour(context);
    case 'rooms':
      openTab(context, 1);
    case 'cottages':
      openTab(context, 2);
    case 'booking':
      openTab(context, 3);
    case 'activities':
      await _push<void>(context, const ActivitiesPage());
    case 'reviews':
      await _push<void>(context, const PublicReviewsPage());
    case 'contact':
      await _push<void>(context, const ContactPage());
    case 'terms':
      await _push<void>(context, const TermsPoliciesPage());
    case 'login':
      await ensureSignedIn(context);
    case 'register':
      await _push<bool>(context, const RegisterScreen());
    case 'exclusive':
      await _pushSignedIn(context, (repo) => SpecialResortPage(repository: repo));
    case 'bookings':
      await _pushSignedIn(context, (repo) => TripsPage(repository: repo));
    case 'profile':
      await _pushSignedIn(context, (repo) => AccountPage(repository: repo));
    case 'notifications':
      await _pushSignedIn(context, (repo) => NotificationsPage(repository: repo));
    case 'my-reviews':
      await _pushSignedIn(context, (repo) => ReviewsPage(repository: repo));
    case 'chat':
      await openBobordsChat(context);
    case 'account':
      openTab(context, 4);
  }
}

/// Opens the floating Bobords AI assistant panel as a mobile bottom sheet.
Future<void> openBobordsChat(BuildContext context) async {
  final repository = ResortScope.of(context).repository;
  await showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    useSafeArea: true,
    backgroundColor: Colors.transparent,
    builder: (sheetContext) => FractionallySizedBox(
      heightFactor: 0.88,
      child: ClipRRect(
        borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
        child: ChatPage(repository: repository, isModal: true),
      ),
    ),
  );
}

Future<void> openUnit(BuildContext context, Map<String, dynamic> unit, {DateTime? checkIn, DateTime? checkOut, int? guests}) {
  return _push<void>(context, StayDetailPage(repository: ResortScope.of(context).repository, unit: unit, checkIn: checkIn, checkOut: checkOut, guests: guests));
}

/// Book on a unit: opens the 5-step mobile booking wizard pre-selected to this unit.
Future<void> bookUnit(BuildContext context, Map<String, dynamic> unit, {DateTime? checkIn, DateTime? checkOut, int? guests}) {
  final repository = ResortScope.of(context).repository;
  return _push<void>(
    context,
    MobileBookingWizardPage(
      repository: repository,
      initialUnit: unit,
      initialCheckIn: checkIn,
      initialCheckOut: checkOut,
      initialGuests: guests,
    ),
  );
}

/// The home page search: the exclusive booking, or the 5-step booking wizard at Step 2 with the selected dates.
Future<void> openSearch(BuildContext context, {required String kind, required DateTime checkIn, required DateTime checkOut, required int guests, int rooms = 1}) async {
  if (kind == 'exclusive') {
    await _pushSignedIn(context, (repo) => SpecialResortPage(repository: repo, initialCheckIn: checkIn, initialCheckOut: checkOut, initialGuests: guests));
    return;
  }
  await _push<void>(
    context,
    MobileBookingWizardPage(
      repository: ResortScope.of(context).repository,
      initialKind: kind == 'all' ? 'all' : kind,
      initialCheckIn: checkIn,
      initialCheckOut: checkOut,
      initialGuests: guests,
      initialStep: 2,
    ),
  );
}

/// The website's room and cottage card (lp-unit-card).
class UnitPoster extends StatelessWidget {
  const UnitPoster({super.key, required this.repository, required this.unit, required this.onTap, this.checkIn, this.checkOut, this.guests});
  final ResortRepository repository;
  final Map<String, dynamic> unit;
  final VoidCallback onTap;
  final DateTime? checkIn;
  final DateTime? checkOut;
  final int? guests;

  @override
  Widget build(BuildContext context) {
    final premium = unit['variant']?.toString() == 'premium';
    final images = unit['images'];
    final image = images is List && images.isNotEmpty ? images.first.toString() : null;
    final video = (unit['tour_video_url'] ?? '').toString().isNotEmpty;
    final cottage = unit['unit_type'] == 'cottage';
    final amenities = unit['amenities'] is List ? (unit['amenities'] as List).where((item) => item.toString().trim().isNotEmpty).toList() : const [];
    final description = unit['description']?.toString() ?? '';
    final area = unit['floor_area_sqm'];
    final beds = unit['bed_configuration']?.toString() ?? '';
    final placeholder = ColoredBox(color: ResortTheme.navyDeep, child: Center(child: Icon(cottage ? Icons.cottage_outlined : Icons.meeting_room_outlined, color: const Color(0x66FFFFFF), size: 46)));
    final available = unit['is_available'] == true;
    final card = Container(
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: const Color(0xFFE8EEF3)),
        boxShadow: const [BoxShadow(color: Color(0x0D082F49), blurRadius: 16, offset: Offset(0, 6))],
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          GestureDetector(
            onTap: available ? onTap : null,
            child: AspectRatio(
              aspectRatio: 16 / 10,
              child: Stack(
                fit: StackFit.expand,
                children: [
                  if (image != null) Image.network(image, fit: BoxFit.cover, errorBuilder: (_, __, ___) => placeholder) else placeholder,
                  Positioned(
                    top: 14,
                    left: 14,
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                      decoration: BoxDecoration(color: premium ? ResortTheme.sand : Colors.white, borderRadius: BorderRadius.circular(999)),
                      child: Text(_variantLabel(unit['variant']), style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: premium ? ResortTheme.ink : ResortTheme.navy)),
                    ),
                  ),
                  if (unit['is_available'] != true)
                    Positioned(
                      top: 14,
                      right: 14,
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                        decoration: BoxDecoration(color: const Color(0xFFDC2626), borderRadius: BorderRadius.circular(999)),
                        child: const Text('Reserved', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: Colors.white)),
                      ),
                    ),
                  if (video)
                    Positioned(
                      left: 14,
                      bottom: 14,
                      child: Material(
                        color: const Color(0xB3082F49),
                        borderRadius: BorderRadius.circular(999),
                        child: InkWell(
                          borderRadius: BorderRadius.circular(999),
                          onTap: () => openResortTour(context, videoUrl: unit['tour_video_url']?.toString()),
                          child: const Padding(
                            padding: EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                            child: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Icon(Icons.threesixty, color: Colors.white, size: 14),
                                SizedBox(width: 5),
                                Text('360° video', style: TextStyle(color: Colors.white, fontSize: 11.5, fontWeight: FontWeight.w700)),
                              ],
                            ),
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(_title(unit['unit_type']).toUpperCase(), style: GoogleFonts.inter(fontSize: 11, letterSpacing: 0.6, fontWeight: FontWeight.w700, color: ResortTheme.soft)),
                          const SizedBox(height: 2),
                          GestureDetector(onTap: onTap, child: Text(unit['unit_number']?.toString() ?? 'Stay', style: ResortTheme.title(19))),
                        ],
                      ),
                    ),
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        Text.rich(TextSpan(children: [
                          TextSpan(text: '₱${_peso.format(_number(unit['price_per_night']))}', style: ResortTheme.title(20, color: ResortTheme.navy)),
                          TextSpan(text: ' ${unitRatePeriodLabel(unit)}', style: const TextStyle(fontSize: 11.5, color: ResortTheme.soft)),
                        ])),
                        Text(unitAllowsHourly(unit) ? '₱${_peso.format(_shownHourly(unit))} per hour' : (unitIsCottage(unit) ? 'Day rate only' : 'Nightly only'),
                            style: const TextStyle(fontSize: 12.5, color: ResortTheme.azure, fontWeight: FontWeight.w600)),
                      ],
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                Wrap(
                  spacing: 14,
                  runSpacing: 6,
                  children: [
                    _Fact(icon: Icons.people_outline, text: 'Up to ${partyLabel(unit)}'),
                    if (area != null) _Fact(icon: Icons.aspect_ratio, text: '${_plain(area)} sqm'),
                    if (beds.isNotEmpty) _Fact(icon: Icons.nightlight_outlined, text: beds),
                    if (video) const _Fact(icon: Icons.threesixty, text: '360° video'),
                  ],
                ),
                if (description.isNotEmpty) ...[
                  const SizedBox(height: 10),
                  Text(description, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 13.5, color: ResortTheme.muted, height: 1.55)),
                ],
                if (amenities.isNotEmpty) ...[
                  const SizedBox(height: 12),
                  Wrap(
                    spacing: 6,
                    runSpacing: 6,
                    children: [
                      for (final item in amenities.take(3)) UnitChip(item.toString()),
                      if (amenities.length > 3) UnitChip('+${amenities.length - 3} more'),
                    ],
                  ),
                ],
                const SizedBox(height: 16),
                Row(
                  children: [
                    Expanded(
                      child: Pill(
                        label: 'View details',
                        tone: PillTone.outline,
                        dense: true,
                        expand: true,
                        onTap: available ? onTap : null,
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Pill(
                        label: available ? 'Book' : 'Booked',
                        icon: available ? Icons.event_available : Icons.lock_outline,
                        tone: PillTone.navy,
                        dense: true,
                        expand: true,
                        onTap: available ? () => bookUnit(context, unit, checkIn: checkIn, checkOut: checkOut, guests: guests) : null,
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
    if (available) return card;
    return Stack(
      children: [
        ImageFiltered(
          imageFilter: ImageFilter.blur(sigmaX: 2.2, sigmaY: 2.2),
          child: Opacity(opacity: 0.55, child: IgnorePointer(child: card)),
        ),
        Positioned(
          top: 14,
          right: 14,
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
            decoration: BoxDecoration(color: const Color(0xFF0F172A), borderRadius: BorderRadius.circular(999)),
            child: const Text('BOOKED', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: Colors.white, letterSpacing: 0.4)),
          ),
        ),
      ],
    );
  }
}

class _Fact extends StatelessWidget {
  const _Fact({required this.icon, required this.text});
  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 15, color: ResortTheme.azure),
        const SizedBox(width: 5),
        Flexible(child: Text(text, style: const TextStyle(fontSize: 12.5, color: ResortTheme.navy, fontWeight: FontWeight.w600))),
      ],
    );
  }
}

class _Badge extends StatelessWidget {
  const _Badge({required this.text, required this.color});
  final String text;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(999)),
      child: Text(text, style: const TextStyle(color: Colors.white, fontSize: 10.5, fontWeight: FontWeight.w800, letterSpacing: 0.5)),
    );
  }
}

/// Toggle pill used for the website's filters.
class _Toggle extends StatelessWidget {
  const _Toggle({required this.label, required this.selected, required this.onTap});
  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: selected ? ResortTheme.navy : Colors.white,
      shape: StadiumBorder(side: BorderSide(color: selected ? ResortTheme.navy : ResortTheme.line, width: 1.4)),
      child: InkWell(
        customBorder: const StadiumBorder(),
        onTap: onTap,
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
            child: Center(
              child: Text(label, style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: selected ? Colors.white : ResortTheme.navy)),
            ),
          ),
        ),
      ),
    );
  }
}

/// Rooms, Cottages, and Booking pages of the website.
class StaysPage extends StatefulWidget {
  const StaysPage({super.key, required this.repository, this.kind, this.checkIn, this.checkOut, this.guests, this.rooms = 1});
  final ResortRepository repository;
  final String? kind;
  final DateTime? checkIn;
  final DateTime? checkOut;
  final int? guests;
  final int rooms;

  @override
  State<StaysPage> createState() => _StaysPageState();
}

class _StaysPageState extends State<StaysPage> {
  late Future<List<Map<String, dynamic>>> _units = widget.repository.units();
  late String _type = widget.kind ?? 'all';
  String _variant = 'all';

  bool get _booking => widget.kind == null;

  @override
  Widget build(BuildContext context) {
    final room = widget.kind == 'room';
    final banner = _booking
        ? const PageBanner(eyebrow: 'Reservations', title: 'Book your stay', lead: 'Pick your dates, choose a room or cottage, then pay online with Card or GCash.')
        : PageBanner(
            eyebrow: room ? 'Time to reconnect' : 'By the water',
            title: room ? 'Our Rooms' : 'Our Cottages',
            lead: room
                ? 'Clean, quiet rooms a short walk from the sand. Every room lists its rate, occupancy, size, and amenities, with a 360° look inside before you book.'
                : 'Open-air cottages for families and groups right on the beachfront. Book a day stay by the water.',
          );
    return WebPage(
      active: _booking ? 'booking' : (room ? 'rooms' : 'cottages'),
      onRefresh: () async {
        final next = widget.repository.units();
        setState(() {
          _units = next;
        });
        await next;
      },
      children: [
        banner,
        FutureBuilder<List<Map<String, dynamic>>>(
          future: _units,
          builder: (context, snapshot) {
            if (snapshot.hasError) {
              return Padding(padding: const EdgeInsets.all(22), child: EmptyNote(snapshot.error.toString(), icon: Icons.wifi_off));
            }
            if (snapshot.connectionState != ConnectionState.done) return const LoadingBlock(height: 260);
            final listed = (snapshot.data ?? []).where((unit) => unit['is_available'] == true).toList();
            final party = widget.guests ?? 0;
            final inType = listed.where((unit) => _type == 'all' || unit['unit_type'] == _type).toList();
            var units = inType.where((unit) => _variant == 'all' || unit['variant'] == _variant).toList();
            if (party > 0 && widget.rooms <= 1) {
              units = units.where((unit) => ((unit['max_occupancy'] as num?)?.toInt() ?? 0) >= party).toList();
            } else if (party > 0) {
              units.sort((a, b) => ((b['max_occupancy'] as num?) ?? 0).compareTo((a['max_occupancy'] as num?) ?? 0));
            }
            final noun = _type == 'room'
                ? 'room'
                : _type == 'cottage'
                    ? 'cottage'
                    : 'place';
            return WebSection(
              top: 30,
              bottom: 44,
              children: [
                if (_booking) ...[
                  SmartSearch(
                    flat: true,
                    initialKind: widget.kind ?? 'all',
                    initialCheckIn: widget.checkIn,
                    initialCheckOut: widget.checkOut,
                    initialGuests: widget.guests,
                    initialRooms: widget.rooms,
                  ),
                  const SizedBox(height: 30),
                ],
                SectionLabel('${units.length} ${units.length == 1 ? noun : '${noun}s'} available'),
                SectionTitle(_booking ? 'Pick your stay' : 'Pick your $noun'),
                if (widget.checkIn != null && widget.checkOut != null) ...[
                  const SizedBox(height: 10),
                  Text(
                    '${_day.format(widget.checkIn!)} to ${_day.format(widget.checkOut!)}${party > 0 ? ' · $party ${party == 1 ? 'guest' : 'guests'}' : ''}. Dates are checked again when you book.',
                    style: const TextStyle(color: ResortTheme.muted, fontSize: 13.5, height: 1.5),
                  ),
                ],
                const SizedBox(height: 18),
                if (_booking) ...[
                  SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    child: Row(
                      children: [
                        _Toggle(label: 'All', selected: _type == 'all', onTap: () => setState(() => _type = 'all')),
                        const SizedBox(width: 8),
                        _Toggle(label: 'Rooms', selected: _type == 'room', onTap: () => setState(() => _type = 'room')),
                        const SizedBox(width: 8),
                        _Toggle(label: 'Cottages', selected: _type == 'cottage', onTap: () => setState(() => _type = 'cottage')),
                        const SizedBox(width: 8),
                        _Toggle(label: 'Full resort', selected: false, onTap: () => openSection(context, 'exclusive')),
                      ],
                    ),
                  ),
                  const SizedBox(height: 10),
                ],
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  child: Row(
                    children: [
                      _Toggle(label: _type == 'all' ? 'All styles' : 'All ${noun}s', selected: _variant == 'all', onTap: () => setState(() => _variant = 'all')),
                      const SizedBox(width: 8),
                      _Toggle(label: 'Normal', selected: _variant == 'normal', onTap: () => setState(() => _variant = 'normal')),
                      const SizedBox(width: 8),
                      _Toggle(label: 'Deluxe', selected: _variant == 'premium', onTap: () => setState(() => _variant = 'premium')),
                    ],
                  ),
                ),
                const SizedBox(height: 22),
                if (units.isEmpty)
                  EmptyNote(
                    listed.isEmpty
                        ? '${room ? 'Rooms' : _booking ? 'Rooms and cottages' : 'Cottages'} will appear here as soon as they are added by the resort.'
                        : party > 0
                            ? 'No single $noun fits $party guests in this style. Try another style, more rooms, or the exclusive full resort.'
                            : 'No $noun matches this style yet. Try another one.',
                    icon: Icons.search_off,
                  )
                else
                  for (final unit in units) ...[
                    UnitPoster(
                      repository: widget.repository,
                      unit: unit,
                      checkIn: widget.checkIn,
                      checkOut: widget.checkOut,
                      guests: widget.guests,
                      onTap: () => openUnit(context, unit, checkIn: widget.checkIn, checkOut: widget.checkOut, guests: widget.guests),
                    ),
                    const SizedBox(height: 20),
                  ],
                Text(
                  'Booking opens the date calendar. After you choose a ${noun == 'place' ? 'room or cottage' : noun}, sign in to confirm the reservation.',
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: ResortTheme.soft, fontSize: 13, height: 1.5),
                ),
                const SizedBox(height: 20),
                if (!_booking)
                  Center(
                    child: Pill(
                      label: room ? 'See cottages' : 'See rooms',
                      trailing: Icons.arrow_forward,
                      tone: PillTone.outline,
                      onTap: () => openSection(context, room ? 'cottages' : 'rooms'),
                    ),
                  )
                else
                  const _ExclusiveTeaser(),
              ],
            );
          },
        ),
      ],
    );
  }
}

class _ExclusiveTeaser extends StatelessWidget {
  const _ExclusiveTeaser();

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(24),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(24),
        gradient: const LinearGradient(colors: [ResortTheme.navyDeep, ResortTheme.navy], begin: Alignment.topLeft, end: Alignment.bottomRight),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const SectionLabel('Exclusive reservation', light: true),
          const SectionTitle('Book the whole resort', light: true, size: 28),
          const SizedBox(height: 10),
          const Text('A private stay for one group across every room and cottage, for weddings, reunions, and company outings.', style: TextStyle(color: Color(0xD9FFFFFF), height: 1.6)),
          const SizedBox(height: 18),
          Pill(label: 'Reserve the full resort', icon: Icons.auto_awesome, tone: PillTone.sand, onTap: () => openSection(context, 'exclusive')),
        ],
      ),
    );
  }
}

/// The website's 5-Step Booking Wizard adapted for mobile:
/// 1. Check-in & Check-out Date -> 2. Select Room / Cottage -> 3. Full Total -> 4. Payment -> 5. Booking Confirmation.
class MobileBookingWizardPage extends StatefulWidget {
  const MobileBookingWizardPage({
    super.key,
    required this.repository,
    this.initialUnit,
    this.initialKind = 'all',
    this.initialCheckIn,
    this.initialCheckOut,
    this.initialGuests,
    this.initialStep = 1,
  });

  final ResortRepository repository;
  final Map<String, dynamic>? initialUnit;
  final String initialKind;
  final DateTime? initialCheckIn;
  final DateTime? initialCheckOut;
  final int? initialGuests;
  final int initialStep;

  @override
  State<MobileBookingWizardPage> createState() => _MobileBookingWizardPageState();
}

class _MobileBookingWizardPageState extends State<MobileBookingWizardPage> {
  late int _step = widget.initialStep.clamp(1, 5);
  String _stay = 'night'; // 'night', 'hour', or 'exclusive'
  late DateTime? _checkIn = widget.initialCheckIn;
  late DateTime? _checkOut = widget.initialCheckOut;
  int _hourStart = 14;
  int _hours = 1;
  bool _hourlyAllowed = true;
  List<int> _hourOptions = [for (var h = 8; h <= 20; h++) h];

  List<Map<String, dynamic>> _allUnits = [];
  bool _loadingUnits = true;
  late Map<String, dynamic>? _selectedUnit = widget.initialUnit;
  late String _filterKind = widget.initialKind; // 'all', 'room', 'cottage'
  String _filterVariant = 'all'; // 'all', 'normal', 'premium'
  bool _showActivitiesSection = false;

  List<Map<String, dynamic>> _activities = [];
  Map<String, dynamic> _activityUsage = {};
  final _activityChoice = ActivityChoice();

  List<Map<String, dynamic>> _exclusiveBusy = [];
  List<Map<String, dynamic>> _fullResortDays = [];
  int _checkOutMinutes = 12 * 60;
  int _closingHour = 22;
  int _minNights = 1;
  bool _showCalendar = false;
  bool _pickingCheckOut = false;
  late DateTime _calendarMonth = DateTime(DateTime.now().year, DateTime.now().month, 1);
  String? _calendarAlertText;

  late int _adults = (widget.initialGuests ?? 2).clamp(1, 30);
  int _children = 0;
  final _notes = TextEditingController();

  final _pay = ResortPayDraft();
  String _gcashName = '';
  String _gcashNumber = '';
  bool _agreeTerms = false;

  // Optional verified discount (Senior Citizen / PWD / Student / Promo)
  List<Map<String, dynamic>> _discounts = [];
  int? _selectedDiscountId;
  final _promoCodeCtrl = TextEditingController();
  final _discountIdNameCtrl = TextEditingController();
  final _discountIdNumberCtrl = TextEditingController();
  String? _discountIdProofPath;

  bool _checkingQuote = false;
  Map<String, dynamic>? _quote;
  bool _submitting = false;
  Map<String, dynamic>? _doneBookingResult;

  static const _stepDefs = [
    (1, 'Check-in & Check-out Date', Icons.calendar_month_outlined),
    (2, 'Select Room / Cottage', Icons.home_outlined),
    (3, 'Full Total', Icons.receipt_long_outlined),
    (4, 'Payment', Icons.account_balance_wallet_outlined),
    (5, 'Booking Confirmation', Icons.check_rounded),
  ];

  @override
  void initState() {
    super.initState();
    _loadData();
  }

  @override
  void dispose() {
    _notes.dispose();
    _promoCodeCtrl.dispose();
    _discountIdNameCtrl.dispose();
    _discountIdNumberCtrl.dispose();
    _pay.dispose();
    super.dispose();
  }

  Future<void> _loadData() async {
    setState(() => _loadingUnits = true);
    try {
      final results = await Future.wait<Object>([
        widget.repository.units(),
        widget.repository.paymentInfo(),
      ]);
      if (!mounted) return;
      final units = (results[0] as List).cast<Map<String, dynamic>>();
      final info = Map<String, dynamic>.from(results[1] as Map);
      setState(() {
        _allUnits = units;
        _loadingUnits = false;
        _gcashName = info['gcash_name']?.toString() ?? '';
        _gcashNumber = info['gcash_number']?.toString() ?? '';
        _pay.applyInfo(info);
        _hourlyAllowed = info['hourly_stays_enabled'] != false;
        _minNights = ((info['min_nights'] as num?)?.toInt() ?? 1).clamp(1, 365);
        if (!_hourlyAllowed && _stay == 'hour') _stay = 'night';
        final hours = info['hour_options'];
        if (hours is List) {
          final parsed = hours.whereType<Map>().map((row) => int.tryParse(row['value']?.toString().split(':').first ?? '')).whereType<int>().toList();
          if (parsed.isNotEmpty) {
            _hourOptions = parsed;
            if (!_hourOptions.contains(_hourStart)) _hourStart = _hourOptions.contains(14) ? 14 : _hourOptions.first;
          }
        }
        final rows = info['activities'];
        _activities = rows is List ? rows.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList() : [];
        final discRows = info['discounts'];
        _discounts = discRows is List ? discRows.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList() : [];
        _activityUsage = info['activity_usage'] is Map ? Map<String, dynamic>.from(info['activity_usage'] as Map) : {};
        final busy = info['exclusive_busy'];
        _exclusiveBusy = busy is List ? busy.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList() : [];
        final fullDays = info['full_resort_days'];
        _fullResortDays = fullDays is List ? fullDays.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList() : [];
        final checkOutStr = info['check_out_time']?.toString() ?? '12:00';
        final checkOutParts = checkOutStr.split(':');
        if (checkOutParts.length >= 2) {
          final hh = int.tryParse(checkOutParts[0]) ?? 12;
          final mm = int.tryParse(checkOutParts[1]) ?? 0;
          _checkOutMinutes = hh * 60 + mm;
        }
        final closingStr = info['closing_time']?.toString() ?? '22:00';
        final closingParts = closingStr.split(':');
        if (closingParts.isNotEmpty) {
          _closingHour = int.tryParse(closingParts[0]) ?? 22;
        }
        if (_selectedUnit != null) {
          final match = _allUnits.where((u) => u['id'] == _selectedUnit!['id']).toList();
          if (match.isNotEmpty) _selectedUnit = match.first;
        }
      });
      if (_selectedUnit != null && _datesValid) {
        await _refreshQuote();
      }
    } catch (_) {
      if (mounted) setState(() => _loadingUnits = false);
    }
  }

  bool get _hourly => _stay == 'hour';
  int get _nights => (_checkIn != null && _checkOut != null) ? _checkOut!.difference(_checkIn!).inDays : 0;
  bool get _datesValid => _hourly ? (_checkIn != null && _hours >= 1 && _hours <= 12) : (_checkIn != null && _checkOut != null && _nights >= 1);

  double get _unitBaseCost {
    final unit = _selectedUnit;
    if (unit == null) return 0;
    if (_hourly) {
      final rate = unit['hourly_rate'] == null ? _hourlyRate(unit['price_per_night']) : _number(unit['hourly_rate']);
      return rate * _hours;
    }
    return _number(unit['price_per_night']) * (_nights > 0 ? _nights : 1);
  }

  double get _activityExtra => _activityChoice.total(_activities);
  Map<String, dynamic>? get _selectedDiscount {
    if (_selectedDiscountId == null) return null;
    for (final d in _discounts) {
      if ((d['id'] as num?)?.toInt() == _selectedDiscountId) return d;
    }
    return null;
  }

  double get _rawSubtotal => (_quote?['available'] == true && _quote?['total_amount'] != null ? _number(_quote!['total_amount']) : _unitBaseCost) + _activityExtra;

  double get _discountAmount {
    final d = _selectedDiscount;
    if (d == null) return 0;
    final sub = _rawSubtotal;
    final minAmt = _number(d['min_amount']);
    if (minAmt > 0 && sub < minAmt) return 0;
    final val = _number(d['value']);
    if (d['type']?.toString() == 'percent') {
      return (sub * (val / 100)).clamp(0, sub);
    }
    return val.clamp(0, sub);
  }

  String? get _discountProblem {
    final d = _selectedDiscount;
    if (d == null) return null;
    final name = d['name']?.toString() ?? 'Selected discount';
    if (d['is_promo'] == true) {
      final expected = (d['code']?.toString() ?? '').trim().toUpperCase();
      final typed = _promoCodeCtrl.text.trim().toUpperCase();
      if (expected.isNotEmpty && typed != expected) {
        return 'Enter the exact promo code for $name.';
      }
    }
    if (d['requires_id_proof'] == true) {
      if (_discountIdNameCtrl.text.trim().isEmpty) {
        return 'Enter the ID holder full name for $name.';
      }
      if (_discountIdNumberCtrl.text.trim().isEmpty) {
        return 'Enter the valid ID number for $name.';
      }
      if (_discountIdProofPath == null || _discountIdProofPath!.isEmpty) {
        return 'Upload a clear photo of your valid ID for $name.';
      }
    }
    return null;
  }

  double get _grandTotal => (_rawSubtotal - _discountAmount).clamp(0, double.infinity);

  int get _adultCap => _selectedUnit == null ? 10 : unitAdultLimit(_selectedUnit!);
  int get _childCap => _selectedUnit == null ? 10 : unitChildLimit(_selectedUnit!);

  String? get _partyProblem {
    final unit = _selectedUnit;
    if (unit == null) return null;
    final noun = unit['unit_type'] == 'cottage' ? 'cottage' : 'room';
    final total = _adults + _children;
    if (_adults < 1) return 'Add at least one adult.';
    if (noun == 'cottage') {
      return total > _adultCap + _childCap ? 'This cottage fits up to ${partyLabel(unit)}.' : null;
    }
    if (_adults > _adultCap) return 'This $noun allows up to $_adultCap ${_adultCap == 1 ? 'adult' : 'adults'}.';
    if (_children > _childCap + _adultCap - _adults) return 'This $noun fits ${partyLabel(unit)}. Choose fewer children or another $noun.';
    return null;
  }

  void _need(String msg) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(msg), behavior: SnackBarBehavior.floating));
  }

  String _isoDate(DateTime d) =>
      '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  int _parseClockMinutes(String? clock) {
    final parts = (clock ?? '00:00').split(':');
    final h = parts.isNotEmpty ? (int.tryParse(parts[0]) ?? 0) : 0;
    final m = parts.length > 1 ? (int.tryParse(parts[1]) ?? 0) : 0;
    return h * 60 + m;
  }

  bool _exclusiveClash(String startIso, String endIso) {
    return _exclusiveBusy.any((r) {
      final cin = r['check_in']?.toString() ?? '';
      final cout = r['check_out']?.toString() ?? '';
      return cin.isNotEmpty && cout.isNotEmpty && cin.compareTo(endIso) < 0 && cout.compareTo(startIso) > 0;
    });
  }

  Map<String, dynamic>? _fullResortOn(String dayIso) {
    for (final r in _fullResortDays) {
      final cin = r['check_in']?.toString() ?? '';
      final cout = r['check_out']?.toString() ?? '';
      if (cin.isNotEmpty && cout.isNotEmpty && cin.compareTo(dayIso) <= 0 && dayIso.compareTo(cout) < 0) {
        return r;
      }
    }
    return null;
  }

  Map<String, dynamic>? _fullResortIn(String startIso, String endIso) {
    for (final r in _fullResortDays) {
      final cin = r['check_in']?.toString() ?? '';
      final cout = r['check_out']?.toString() ?? '';
      if (cin.isNotEmpty && cout.isNotEmpty && cin.compareTo(endIso) < 0 && cout.compareTo(startIso) > 0) {
        return r;
      }
    }
    return null;
  }

  bool _morningTaken(Map<String, dynamic> unit, String dayIso) {
    final ranges = unit['ranges'];
    if (ranges is! List) return false;
    final beginMin = _hourStart * 60;
    for (final item in ranges.whereType<Map>()) {
      final isHourly = item['hourly'] == true;
      final cout = item['check_out']?.toString() ?? '';
      if (!isHourly && cout == dayIso && beginMin < _checkOutMinutes) {
        return true;
      }
    }
    return false;
  }

  bool _unitOverlaps(Map<String, dynamic> unit, String startIso, String endIso, {bool? forHourly}) {
    final hourlyMode = forHourly ?? _hourly;
    final ranges = unit['ranges'];
    if (ranges is! List) return false;
    for (final item in ranges.whereType<Map>()) {
      final cin = item['check_in']?.toString() ?? '';
      final cout = item['check_out']?.toString() ?? '';
      if (cin.isEmpty || cout.isEmpty) continue;
      if (cin.compareTo(endIso) < 0 && cout.compareTo(startIso) > 0) {
        if (hourlyMode && item['hourly'] == true && item['hour_start'] != null) {
          final existingStart = _parseClockMinutes(item['hour_start']?.toString());
          final existingHours = (item['hours_count'] as num?)?.toInt() ?? 1;
          final existingEnd = existingStart + (existingHours < 1 ? 1 : existingHours) * 60;
          final reqStart = _hourStart * 60;
          final reqEnd = reqStart + _hours * 60;
          if (existingStart < reqEnd && existingEnd > reqStart) {
            return true;
          }
          continue;
        }
        return true;
      }
    }
    return false;
  }

  bool _isUnitOpenForCurrentSelection(Map<String, dynamic> unit) {
    if (unit['is_available'] != true) return false;
    if (_hourly && !unitAllowsHourly(unit)) return false;
    if (_checkIn == null) return true;
    final startIso = _isoDate(_checkIn!);
    final endIso = _hourly
        ? _isoDate(_checkIn!.add(const Duration(days: 1)))
        : (_checkOut != null ? _isoDate(_checkOut!) : _isoDate(_checkIn!.add(const Duration(days: 1))));
    if (_fullResortIn(startIso, endIso) != null) return false;
    if (_unitOverlaps(unit, startIso, endIso)) return false;
    if (_hourly && _morningTaken(unit, startIso)) return false;
    return true;
  }

  bool _isNightClosedOnDate(DateTime date) {
    final start = _isoDate(date);
    final end = _isoDate(date.add(const Duration(days: 1)));
    if (_stay == 'exclusive') return _exclusiveClash(start, end);
    if (_fullResortOn(start) != null) return true;
    if (_selectedUnit != null) {
      return _unitOverlaps(_selectedUnit!, start, end) || (_hourly && _morningTaken(_selectedUnit!, start));
    }
    final pool = _allUnits.where((u) => u['is_available'] == true && (!_hourly || unitAllowsHourly(u))).toList();
    return pool.isNotEmpty && pool.every((u) => _unitOverlaps(u, start, end) || (_hourly && _morningTaken(u, start)));
  }

  bool _isRangeClosedForCheckout(DateTime checkInDate, DateTime candidateOut) {
    final start = _isoDate(checkInDate);
    final end = _isoDate(candidateOut);
    if (end.compareTo(start) <= 0) return true;
    if (candidateOut.difference(checkInDate).inDays < _minNights) return true;
    if (_fullResortIn(start, end) != null) return true;
    if (_stay == 'exclusive') return _exclusiveClash(start, end);
    if (_selectedUnit != null) return _unitOverlaps(_selectedUnit!, start, end);
    final pool = _allUnits.where((u) => u['is_available'] == true).toList();
    return pool.isNotEmpty && pool.every((u) => _unitOverlaps(u, start, end));
  }

  void _openCalendarPicker(bool isCheckIn) {
    if (!isCheckIn && !_hourly && _checkIn == null) {
      _need('Choose your check-in date first.');
      isCheckIn = true;
    }
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final targetDate = (!isCheckIn && _checkOut != null) ? _checkOut! : (_checkIn ?? today);
    final targetMonth = DateTime(targetDate.year, targetDate.month, 1);
    final minMonth = DateTime(today.year, today.month, 1);
    setState(() {
      _pickingCheckOut = !_hourly && !isCheckIn;
      _showCalendar = true;
      _calendarAlertText = null;
      _calendarMonth = targetMonth.isBefore(minMonth) ? minMonth : targetMonth;
    });
  }

  Future<void> _selectCalendarDay(DateTime date) async {
    final key = _isoDate(date);
    setState(() {
      _calendarAlertText = null;
      if (_hourly) {
        _checkIn = date;
        _checkOut = null;
        _showCalendar = false;
        _activityChoice.fitTo(_activities, _activityUsage, date);
      } else if (_pickingCheckOut && _checkIn != null) {
        if (!date.isAfter(_checkIn!)) return;
        if (date.difference(_checkIn!).inDays < _minNights) {
          _calendarAlertText = 'Minimum overnight stay is $_minNights nights.';
          return;
        }
        _checkOut = date;
        _showCalendar = false;
      } else {
        _checkIn = date;
        if (_checkOut != null) {
          final outKey = _isoDate(_checkOut!);
          if (outKey.compareTo(key) <= 0 || _isRangeClosedForCheckout(date, _checkOut!)) {
            _checkOut = null;
          }
        }
        _activityChoice.fitTo(_activities, _activityUsage, date);
        if (_checkOut != null) {
          _showCalendar = false;
        } else {
          _pickingCheckOut = true;
        }
      }
      if (_selectedUnit != null && !_isUnitOpenForCurrentSelection(_selectedUnit!)) {
        _selectedUnit = null;
      }
      _quote = null;
    });
    if (_selectedUnit != null && _datesValid) {
      await _refreshQuote();
    }
  }

  Future<void> _refreshQuote() async {
    final unit = _selectedUnit;
    if (unit == null || !_datesValid) return;
    setState(() => _checkingQuote = true);
    try {
      final quote = await widget.repository.checkStay(
        unitId: (unit['id'] as num).toInt(),
        checkIn: _checkIn!,
        checkOut: _hourly ? null : _checkOut,
        stayType: _hourly ? 'hour' : 'night',
        hours: _hourly ? _hours : null,
        hourStart: _hourly ? _clock(_hourStart) : null,
      );
      if (mounted) setState(() => _quote = quote);
    } on ApiException catch (error) {
      if (mounted) _need(error.message);
    } finally {
      if (mounted) setState(() => _checkingQuote = false);
    }
  }

  Future<void> _goToStep(int target) async {
    if (target == _step) return;
    if (target > 1 && !_datesValid) {
      _need(_hourly ? 'Choose your stay date first.' : 'Choose your check-in and check-out dates first.');
      return;
    }
    if (_stay == 'exclusive' && target > 1) {
      await _pushSignedIn(
        context,
        (repo) => SpecialResortPage(
          repository: repo,
          initialCheckIn: _checkIn,
          initialCheckOut: _checkOut,
          initialGuests: _adults + _children,
        ),
      );
      return;
    }
    if (target > 2 && _selectedUnit == null) {
      _need('Add at least one room or cottage first, then press Continue.');
      setState(() => _step = 2);
      return;
    }
    if (target >= 3 && _selectedUnit != null) {
      if (_adults > _adultCap) _adults = _adultCap;
      if (_quote == null && !_checkingQuote) {
        await _refreshQuote();
      }
      if (_quote != null && _quote!['available'] == false) {
        _need(_quote!['message']?.toString() ?? 'That room or cottage is not available for the selected dates.');
        return;
      }
    }
    if (target > 3 && _partyProblem != null) {
      _need(_partyProblem!);
      setState(() => _step = 3);
      return;
    }
    if (target == 5 && _doneBookingResult == null) {
      return;
    }
    setState(() => _step = target);
  }

  Future<void> _submitWizardBooking() async {
    if (!_datesValid) {
      _need('Choose your check-in and check-out dates first.');
      setState(() => _step = 1);
      return;
    }
    if (_selectedUnit == null) {
      _need('Choose a room or cottage first.');
      setState(() => _step = 2);
      return;
    }
    if (_partyProblem != null) {
      _need(_partyProblem!);
      setState(() => _step = 3);
      return;
    }
    final payProblem = _pay.validate();
    if (payProblem != null) {
      _need(payProblem);
      return;
    }
    if (!_agreeTerms) {
      _need('Please agree to the Terms & Conditions to continue.');
      return;
    }
    if (widget.repository.token == null) {
      final ok = await ensureSignedIn(context);
      if (!ok || !mounted) return;
    }
    if (_quote == null) {
      await _refreshQuote();
    }
    if (_quote?['available'] != true) {
      _need(_quote?['message']?.toString() ?? 'Selected dates are not available for this unit.');
      return;
    }
    setState(() => _submitting = true);
    try {
      final result = await widget.repository.requestBooking(
        unitId: (_selectedUnit!['id'] as num).toInt(),
        checkIn: _checkIn!,
        checkOut: _hourly ? null : _checkOut,
        guests: _adults + _children,
        adults: _adults,
        children: _children,
        paymentMethod: _pay.method,
        stayType: _hourly ? 'hour' : 'night',
        hours: _hourly ? _hours : null,
        hourStart: _hourly ? _clock(_hourStart) : null,
        paymentPlan: _pay.online ? _pay.plan : 'full',
        gcashMethod: _pay.gcashMethod,
        cardLastFour: _pay.method == 'card' ? _pay.cardLastFour : null,
        referenceNumber: _pay.referenceNumber.text.trim(),
        proofPath: _pay.receiptPath,
        notes: _notes.text,
        agreeTerms: _agreeTerms,
        activityIds: _activityChoice.ids,
        activityPeople: Map.of(_activityChoice.people),
        discountId: _selectedDiscountId,
        promoCode: _promoCodeCtrl.text.trim().isNotEmpty ? _promoCodeCtrl.text.trim() : null,
        discountIdName: _discountIdNameCtrl.text.trim().isNotEmpty ? _discountIdNameCtrl.text.trim() : null,
        discountIdNumber: _discountIdNumberCtrl.text.trim().isNotEmpty ? _discountIdNumberCtrl.text.trim() : null,
        discountIdProofPath: _discountIdProofPath,
      );
      if (!mounted) return;
      final createdBooking = result['booking'] is Map ? Map<String, dynamic>.from(result['booking'] as Map) : null;
      final createdPayment = createdBooking?['payment'] is Map ? Map<String, dynamic>.from(createdBooking!['payment'] as Map) : null;
      final paymentId = (createdPayment?['id'] as num?)?.toInt();

      if (_pay.isGcashAutoQr && paymentId != null) {
        await Navigator.push<bool>(
          context,
          MaterialPageRoute(
            builder: (_) => ConfirmPaymentPage(
              repository: widget.repository,
              paymentId: paymentId,
              justBooked: true,
            ),
          ),
        );
        if (!mounted) return;
        try {
          final fresh = await widget.repository.paymentStatus(paymentId);
          if (fresh['payment'] is Map && createdBooking != null) {
            final p = Map<String, dynamic>.from(fresh['payment'] as Map);
            createdBooking['payment'] = p;
            if (p['booking'] is Map) {
              createdBooking['status'] = (p['booking'] as Map)['status'] ?? createdBooking['status'];
            }
            result['booking'] = createdBooking;
          }
        } catch (_) {}
      }

      if (!mounted) return;
      setState(() {
        _doneBookingResult = result;
        _step = 5;
      });
    } on ApiException catch (error) {
      if (mounted) _need(error.message);
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  String get _datesSummary {
    if (_checkIn == null) return 'No dates selected';
    if (_hourly) {
      return '${_day.format(_checkIn!)} · ${_ampm(_hourStart)} ($_hours ${_hours == 1 ? 'hour' : 'hours'})';
    }
    if (_checkOut == null) return _day.format(_checkIn!);
    return '${_day.format(_checkIn!)} – ${_day.format(_checkOut!)} ($_nights ${_nights == 1 ? 'night' : 'nights'})';
  }

  @override
  Widget build(BuildContext context) {
    return WebPage(
      active: 'booking',
      title: 'Book a stay',
      onRefresh: _loadData,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 0),
          child: _buildStepperCard(),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
          child: _buildStepPanel(),
        ),
      ],
    );
  }

  static const _shortStepNames = ['Dates', 'Room/Cottage', 'Full Total', 'Payment', 'Confirm'];

  Widget _buildStepperCard() {
    return Container(
      padding: const EdgeInsets.fromLTRB(12, 14, 12, 12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: const Color(0xFFE8EEF3)),
        boxShadow: const [BoxShadow(color: Color(0x0A082F49), blurRadius: 16, offset: Offset(0, 6))],
      ),
      child: Column(
        children: [
          Row(
            children: [
              for (var i = 0; i < _stepDefs.length; i++) ...[
                GestureDetector(
                  onTap: () => _goToStep(_stepDefs[i].$1),
                  child: Container(
                    width: 36,
                    height: 36,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      color: _step == _stepDefs[i].$1
                          ? ResortTheme.navyDeep
                          : (_step > _stepDefs[i].$1 ? ResortTheme.ocean100 : Colors.white),
                      border: Border.all(
                        color: _step == _stepDefs[i].$1
                            ? const Color(0xFFFDE68A)
                            : (_step > _stepDefs[i].$1 ? ResortTheme.azure : const Color(0xFFCBD5E1)),
                        width: _step == _stepDefs[i].$1 ? 2.8 : 1.4,
                      ),
                    ),
                    child: Icon(
                      _step > _stepDefs[i].$1 ? Icons.check_rounded : _stepDefs[i].$3,
                      size: 17,
                      color: _step == _stepDefs[i].$1
                          ? Colors.white
                          : (_step > _stepDefs[i].$1 ? ResortTheme.navy : const Color(0xFF94A3B8)),
                    ),
                  ),
                ),
                if (i < _stepDefs.length - 1)
                  Expanded(
                    child: Container(
                      height: 2,
                      margin: const EdgeInsets.symmetric(horizontal: 4),
                      color: _step > _stepDefs[i].$1 ? ResortTheme.azure : const Color(0xFFE2E8F0),
                    ),
                  ),
              ],
            ],
          ),
          const SizedBox(height: 8),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              for (var i = 0; i < _stepDefs.length; i++)
                Expanded(
                  child: GestureDetector(
                    onTap: () => _goToStep(_stepDefs[i].$1),
                    child: Text(
                      _shortStepNames[i],
                      textAlign: TextAlign.center,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: GoogleFonts.inter(
                        fontSize: 10,
                        fontWeight: _step == _stepDefs[i].$1 ? FontWeight.w800 : FontWeight.w600,
                        color: _step == _stepDefs[i].$1
                            ? ResortTheme.navyDeep
                            : (_step > _stepDefs[i].$1 ? ResortTheme.navy : const Color(0xFF94A3B8)),
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildStepHeader(int stepNumber, String title) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Container(width: 22, height: 2.5, decoration: BoxDecoration(color: ResortTheme.sand, borderRadius: BorderRadius.circular(2))),
            const SizedBox(width: 8),
            Text(
              'STEP $stepNumber OF 5',
              style: GoogleFonts.inter(fontSize: 11, fontWeight: FontWeight.w800, letterSpacing: 1.1, color: ResortTheme.azure),
            ),
          ],
        ),
        const SizedBox(height: 6),
        Text(title, style: ResortTheme.serif(24, color: ResortTheme.navyDeep)),
      ],
    );
  }

  Widget _buildStepPanel() {
    switch (_step) {
      case 1:
        return _buildStep1Dates();
      case 2:
        return _buildStep2Units();
      case 3:
        return _buildStep3FullTotal();
      case 4:
        return _buildStep4Payment();
      case 5:
        return _buildStep5Confirmation();
      default:
        return _buildStep1Dates();
    }
  }

  Widget _buildStep1Dates() {
    final maxHoursForStart = (_closingHour - _hourStart).clamp(1, 12);
    if (_hourly && _hours > maxHoursForStart) {
      _hours = maxHoursForStart;
    }
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(22),
        border: Border.all(color: const Color(0xFFE8EEF3)),
        boxShadow: const [BoxShadow(color: Color(0x0D082F49), blurRadius: 20, offset: Offset(0, 8))],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _buildStepHeader(1, 'Choose your dates'),
          if (_selectedUnit != null && _stay != 'exclusive') ...[
            const SizedBox(height: 12),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              decoration: BoxDecoration(color: ResortTheme.ocean50, borderRadius: BorderRadius.circular(12), border: Border.all(color: ResortTheme.ocean100)),
              child: Row(
                children: [
                  const Icon(Icons.check_circle, size: 17, color: ResortTheme.azure),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'Selected: ${_selectedUnit!['unit_number']} (${_title(_selectedUnit!['unit_type'])})',
                      style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: ResortTheme.navy),
                    ),
                  ),
                  TextButton(
                    style: TextButton.styleFrom(padding: EdgeInsets.zero, minimumSize: const Size(50, 28), tapTargetSize: MaterialTapTargetSize.shrinkWrap),
                    onPressed: () => setState(() => _selectedUnit = null),
                    child: const Text('Change', style: TextStyle(fontSize: 12)),
                  ),
                ],
              ),
            ),
          ],
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.all(4),
            decoration: BoxDecoration(color: const Color(0xFFF1F5F9), borderRadius: BorderRadius.circular(999)),
            child: Row(
              children: [
                Expanded(
                  child: _modeSegment('Per night', _stay == 'night', () {
                    setState(() {
                      _stay = 'night';
                      _calendarAlertText = null;
                      _quote = null;
                    });
                  }),
                ),
                if (_hourlyAllowed)
                  Expanded(
                    child: _modeSegment('Per hour', _stay == 'hour', () {
                      setState(() {
                        _stay = 'hour';
                        _pickingCheckOut = false;
                        _calendarAlertText = null;
                        if (_selectedUnit != null && !unitAllowsHourly(_selectedUnit!)) {
                          _selectedUnit = null;
                        }
                        if (_filterKind == 'cottage') {
                          _filterKind = 'room';
                        }
                        _quote = null;
                      });
                    }),
                  ),
              ],
            ),
          ),
          const SizedBox(height: 10),
          Material(
            color: _stay == 'exclusive' ? const Color(0xFFFEF3C7) : const Color(0xFFFFFBEB),
            shape: StadiumBorder(side: BorderSide(color: const Color(0xFFF59E0B), width: _stay == 'exclusive' ? 2 : 1.2)),
            child: InkWell(
              customBorder: const StadiumBorder(),
              onTap: () {
                setState(() {
                  _stay = 'exclusive';
                  _calendarAlertText = null;
                  if (_checkIn != null) {
                    final inIso = _isoDate(_checkIn!);
                    final nextIso = _isoDate(_checkIn!.add(const Duration(days: 1)));
                    if (_exclusiveClash(inIso, nextIso)) {
                      _checkIn = null;
                      _checkOut = null;
                    } else if (_checkOut != null && _exclusiveClash(inIso, _isoDate(_checkOut!))) {
                      _checkOut = null;
                    }
                  }
                  _showCalendar = true;
                  _pickingCheckOut = _checkIn != null && _checkOut == null;
                });
              },
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    const Icon(Icons.auto_awesome, size: 16, color: Color(0xFFD97706)),
                    const SizedBox(width: 6),
                    Text('Exclusive full resort', style: GoogleFonts.inter(fontSize: 13, fontWeight: FontWeight.w800, color: const Color(0xFF92400E))),
                  ],
                ),
              ),
            ),
          ),
          if (_stay == 'exclusive') ...[
            const SizedBox(height: 10),
            const Text(
              'This reserves every room and cottage. Dates that already have a booking are blurred out. Choose check-in and check-out, then press Continue.',
              style: TextStyle(fontSize: 12.5, color: ResortTheme.muted, height: 1.45),
            ),
          ],
          const SizedBox(height: 16),
          if (!_hourly)
            Row(
              children: [
                Expanded(
                  child: _wizardDateField(
                    label: 'CHECK-IN',
                    value: _checkIn == null ? 'Select a date' : _day.format(_checkIn!),
                    hasValue: _checkIn != null || (_showCalendar && !_pickingCheckOut),
                    onTap: () => _openCalendarPicker(true),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: _wizardDateField(
                    label: 'CHECK-OUT',
                    value: _checkOut == null ? 'Select a date' : _day.format(_checkOut!),
                    hasValue: _checkOut != null || (_showCalendar && _pickingCheckOut),
                    onTap: () => _openCalendarPicker(false),
                  ),
                ),
              ],
            )
          else ...[
            _wizardDateField(
              label: 'STAY DATE',
              value: _checkIn == null ? 'Select a date' : _day.format(_checkIn!),
              hasValue: _checkIn != null || _showCalendar,
              onTap: () => _openCalendarPicker(true),
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('CHECK-IN TIME', style: GoogleFonts.inter(fontSize: 10.5, fontWeight: FontWeight.w800, letterSpacing: 0.7, color: ResortTheme.azure)),
                      const SizedBox(height: 6),
                      DropdownButtonFormField<int>(
                        key: ValueKey('hs-${_hourOptions.join(",")}'),
                        initialValue: _hourOptions.contains(_hourStart) ? _hourStart : _hourOptions.first,
                        items: [for (final h in _hourOptions) DropdownMenuItem(value: h, child: Text(_ampm(h)))],
                        onChanged: (v) => setState(() {
                          _hourStart = v ?? _hourOptions.first;
                          final maxH = (_closingHour - _hourStart).clamp(1, 12);
                          if (_hours > maxH) _hours = maxH;
                          if (_selectedUnit != null && !_isUnitOpenForCurrentSelection(_selectedUnit!)) {
                            _selectedUnit = null;
                          }
                          _quote = null;
                        }),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('CHECK-OUT TIME', style: GoogleFonts.inter(fontSize: 10.5, fontWeight: FontWeight.w800, letterSpacing: 0.7, color: ResortTheme.azure)),
                      const SizedBox(height: 6),
                      DropdownButtonFormField<int>(
                        key: ValueKey('hc-$_hourStart-$maxHoursForStart'),
                        initialValue: _hours.clamp(1, maxHoursForStart),
                        items: [
                          for (var h = 1; h <= maxHoursForStart; h++)
                            DropdownMenuItem(
                              value: h,
                              child: Text('${_ampm((_hourStart + h) % 24)} ($h ${h == 1 ? 'hr' : 'hrs'})'),
                            ),
                        ],
                        onChanged: (v) => setState(() {
                          _hours = v ?? 1;
                          if (_selectedUnit != null && !_isUnitOpenForCurrentSelection(_selectedUnit!)) {
                            _selectedUnit = null;
                          }
                          _quote = null;
                        }),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ],
          if (_showCalendar) ...[
            const SizedBox(height: 12),
            _buildWebCalendarCard(),
          ],
          const SizedBox(height: 12),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
            decoration: BoxDecoration(
              color: const Color(0xFFF8FAFC),
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(
                  _hourly ? 'NUMBER OF HOUR(S)' : 'NUMBER OF NIGHT(S)',
                  style: GoogleFonts.inter(fontSize: 10.5, fontWeight: FontWeight.w800, letterSpacing: 0.7, color: ResortTheme.azure),
                ),
                Text(
                  _hourly
                      ? '$_hours ${_hours == 1 ? 'hour' : 'hours'}'
                      : (_nights > 0 ? '$_nights ${_nights == 1 ? 'night' : 'nights'}' : '—'),
                  style: ResortTheme.title(16, color: ResortTheme.navyDeep),
                ),
              ],
            ),
          ),
          const SizedBox(height: 14),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(14),
              gradient: const LinearGradient(colors: [Color(0xFF082F49), Color(0xFF0284C7)]),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text.rich(
                  TextSpan(
                    children: _hourly
                        ? [
                            const TextSpan(text: 'Check-in: ', style: TextStyle(color: Color(0xFFFDE68A), fontWeight: FontWeight.w800)),
                            TextSpan(text: '${_ampm(_hourStart)}   |   '),
                            const TextSpan(text: 'Check-out: ', style: TextStyle(color: Color(0xFFFDE68A), fontWeight: FontWeight.w800)),
                            TextSpan(text: '${_ampm((_hourStart + _hours) % 24)}   |   $_hours ${_hours == 1 ? 'hour' : 'hours'}'),
                          ]
                        : const [
                            TextSpan(text: 'Check-in: ', style: TextStyle(color: Color(0xFFFDE68A), fontWeight: FontWeight.w800)),
                            TextSpan(text: '02:00 PM   |   '),
                            TextSpan(text: 'Check-out: ', style: TextStyle(color: Color(0xFFFDE68A), fontWeight: FontWeight.w800)),
                            TextSpan(text: '12:00 PM'),
                          ],
                  ),
                  style: const TextStyle(color: Colors.white, fontSize: 12.5, fontWeight: FontWeight.w600),
                ),
                const SizedBox(height: 4),
                Text(
                  _stay == 'exclusive'
                      ? '* Blurred/gray dates already have a booking, so the full resort cannot be reserved then.'
                      : (_hourly
                          ? '* Hourly stays are same-day and must end by closing time (${_ampm(_closingHour)}).'
                          : '* Blurred/gray dates are already fully booked. Prices are shown on the next step.'),
                  style: const TextStyle(color: Color(0xFFE0F2FE), fontSize: 11.5, fontStyle: FontStyle.italic),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          _wizardContinueButton(
            label: 'CONTINUE',
            ready: _datesValid,
            expand: true,
            onTap: () async {
              if (!_datesValid) {
                _need(_hourly ? 'Choose your stay date first.' : 'Choose your check-in and check-out dates first.');
                _openCalendarPicker(_checkIn == null);
                return;
              }
              if (_stay == 'exclusive') {
                final inIso = _isoDate(_checkIn!);
                final outIso = _isoDate(_checkOut!);
                if (_exclusiveClash(inIso, outIso)) {
                  _need('Another reservation already uses one of these dates, so the full resort cannot be booked then.');
                  _openCalendarPicker(true);
                  return;
                }
                await _goToStep(2);
                return;
              }
              if (_selectedUnit != null) {
                if (!_isUnitOpenForCurrentSelection(_selectedUnit!)) {
                  _need('${_selectedUnit!['unit_number']} is already booked for those dates. Pick another room or cottage.');
                  setState(() => _selectedUnit = null);
                  await _goToStep(2);
                  return;
                }
                await _goToStep(3);
              } else {
                await _goToStep(2);
              }
            },
          ),
        ],
      ),
    );
  }

  Widget _buildWebCalendarCard() {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final tomorrow = today.add(const Duration(days: 1));
    final maxDay = DateTime(today.year + 1, today.month, today.day);
    final minMonth = DateTime(tomorrow.year, tomorrow.month, 1);
    final maxMonth = DateTime(maxDay.year, maxDay.month, 1);
    final canPrev = _calendarMonth.isAfter(minMonth);
    final canNext = _calendarMonth.isBefore(maxMonth);
    final monthTitle = DateFormat('MMMM yyyy').format(_calendarMonth);
    final firstWeekday = DateTime(_calendarMonth.year, _calendarMonth.month, 1).weekday % 7; // 0 = Sun
    final daysInMonth = DateTime(_calendarMonth.year, _calendarMonth.month + 1, 0).day;
    final choosingOut = !_hourly && _pickingCheckOut && _checkIn != null;
    final checkInIso = _checkIn != null ? _isoDate(_checkIn!) : null;
    final checkOutIso = (!_hourly && _checkOut != null) ? _isoDate(_checkOut!) : null;

    final cells = <Widget>[];
    for (var i = 0; i < firstWeekday; i++) {
      cells.add(const SizedBox.shrink());
    }
    for (var d = 1; d <= daysInMonth; d++) {
      final date = DateTime(_calendarMonth.year, _calendarMonth.month, d);
      final key = _isoDate(date);
      final isPast = date.isBefore(tomorrow) || date.isAfter(maxDay);
      final isLockedBeforeIn = !isPast && choosingOut && checkInIso != null && key.compareTo(checkInIso) <= 0;
      final resortRange = (isPast || isLockedBeforeIn)
          ? null
          : (choosingOut && checkInIso != null ? _fullResortIn(checkInIso, key) : _fullResortOn(key));
      final isClosed = !isPast &&
          !isLockedBeforeIn &&
          resortRange == null &&
          (choosingOut && checkInIso != null ? _isRangeClosedForCheckout(_checkIn!, date) : _isNightClosedOnDate(date));

      final isStart = checkInIso != null && key == checkInIso;
      final isEnd = !_hourly && checkOutIso != null && key == checkOutIso;
      final isBetween = !_hourly && checkInIso != null && checkOutIso != null && key.compareTo(checkInIso) > 0 && key.compareTo(checkOutIso) < 0;
      final isBlurredBooked = !isPast && (resortRange != null || isClosed);

      Color bgColor = Colors.white;
      Color textColor = ResortTheme.ink;
      Border? border;
      if (isStart || isEnd) {
        bgColor = ResortTheme.navy;
        textColor = Colors.white;
      } else if (isBetween) {
        bgColor = const Color(0xFFE0F2FE);
        textColor = ResortTheme.navyDeep;
      } else if (isBlurredBooked) {
        bgColor = const Color(0xFFF1F5F9);
        textColor = const Color(0xFF94A3B8);
        border = Border.all(color: const Color(0xFFE2E8F0));
      } else if (isPast || isLockedBeforeIn) {
        bgColor = const Color(0xFFF8FAFC);
        textColor = const Color(0xFFCBD5E1);
      }

      Widget dayBox = Container(
        margin: const EdgeInsets.all(2),
        decoration: BoxDecoration(
          color: bgColor,
          borderRadius: BorderRadius.circular(10),
          border: border,
        ),
        alignment: Alignment.center,
        child: Stack(
          alignment: Alignment.center,
          children: [
            Text(
              '$d',
              style: TextStyle(
                fontSize: 13,
                fontWeight: (isStart || isEnd) ? FontWeight.w800 : FontWeight.w600,
                color: textColor,
                decoration: isBlurredBooked ? TextDecoration.lineThrough : null,
              ),
            ),
            if (isBlurredBooked)
              const Positioned(
                right: 3,
                bottom: 2,
                child: Icon(Icons.lock_rounded, size: 10, color: Color(0xFF94A3B8)),
              ),
          ],
        ),
      );

      if (isBlurredBooked) {
        dayBox = ImageFiltered(
          imageFilter: ImageFilter.blur(sigmaX: 0.55, sigmaY: 0.55),
          child: Opacity(opacity: 0.52, child: dayBox),
        );
      } else if (isPast || isLockedBeforeIn) {
        dayBox = Opacity(opacity: 0.4, child: dayBox);
      }

      cells.add(
        GestureDetector(
          onTap: () {
            if (isPast) return;
            if (isLockedBeforeIn) {
              _need('Pick a check-out date after your check-in date.');
              return;
            }
            if (resortRange != null) {
              final cin = DateTime.tryParse(resortRange['check_in']?.toString() ?? '');
              final cout = DateTime.tryParse(resortRange['check_out']?.toString() ?? '');
              final span = (cin != null && cout != null) ? 'from ${_day.format(cin)} to ${_day.format(cout)}' : 'on this day';
              setState(() {
                _calendarAlertText =
                    'Someone booked the whole resort for a private event $span. No room, cottage, or hourly stay can be booked on this day.';
              });
              return;
            }
            if (isClosed) {
              setState(() {
                _calendarAlertText = _stay == 'exclusive'
                    ? 'Someone already booked this date, so the full resort is not free. Please choose another date.'
                    : (_selectedUnit != null
                        ? '${_selectedUnit!['unit_number']} is already booked on this date. Please choose another date.'
                        : 'All rooms and cottages are already booked on this date. Please choose another date.');
              });
              return;
            }
            _selectCalendarDay(date);
          },
          child: dayBox,
        ),
      );
    }

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: const Color(0xFFF8FAFC),
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: const Color(0xFFBAE6FD), width: 1.4),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  choosingOut
                      ? 'Choose your check-out date'
                      : (_hourly ? 'Choose the day of your visit' : 'Choose your check-in date'),
                  style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: ResortTheme.navyDeep),
                ),
              ),
              IconButton(
                visualDensity: VisualDensity.compact,
                icon: const Icon(Icons.close_rounded, size: 18, color: ResortTheme.muted),
                onPressed: () => setState(() => _showCalendar = false),
              ),
            ],
          ),
          if (!_hourly) ...[
            const SizedBox(height: 6),
            Row(
              children: [
                Expanded(
                  child: _compactStyleChip(
                    '1. Check-in${_checkIn != null ? ' (${DateFormat('MM/dd/yyyy').format(_checkIn!)})' : ''}',
                    !choosingOut,
                    () => setState(() => _pickingCheckOut = false),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: _compactStyleChip(
                    '2. Check-out${_checkOut != null ? ' (${DateFormat('MM/dd/yyyy').format(_checkOut!)})' : ''}',
                    choosingOut,
                    () {
                      if (_checkIn == null) {
                        _need('Choose your check-in date first.');
                      } else {
                        setState(() => _pickingCheckOut = true);
                      }
                    },
                  ),
                ),
              ],
            ),
          ],
          const SizedBox(height: 10),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              IconButton(
                visualDensity: VisualDensity.compact,
                onPressed: canPrev
                    ? () => setState(() => _calendarMonth = DateTime(_calendarMonth.year, _calendarMonth.month - 1, 1))
                    : null,
                icon: const Icon(Icons.chevron_left_rounded),
              ),
              Text(monthTitle, style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w800, color: ResortTheme.navyDeep)),
              IconButton(
                visualDensity: VisualDensity.compact,
                onPressed: canNext
                    ? () => setState(() => _calendarMonth = DateTime(_calendarMonth.year, _calendarMonth.month + 1, 1))
                    : null,
                icon: const Icon(Icons.chevron_right_rounded),
              ),
            ],
          ),
          const Padding(
            padding: EdgeInsets.only(bottom: 6),
            child: Text(
              'Online bookings open from tomorrow up to 1 year in advance.',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 11, color: ResortTheme.muted, fontWeight: FontWeight.w600),
            ),
          ),
          const SizedBox(height: 4),
          Row(
            children: [
              for (final dow in const ['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'])
                Expanded(
                  child: Text(
                    dow,
                    textAlign: TextAlign.center,
                    style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w800, color: ResortTheme.soft),
                  ),
                ),
            ],
          ),
          const SizedBox(height: 6),
          GridView.count(
            crossAxisCount: 7,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            childAspectRatio: 1.05,
            children: cells,
          ),
          if (_calendarAlertText != null) ...[
            const SizedBox(height: 10),
            Container(
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                color: const Color(0xFFFEF2F2),
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: const Color(0xFFFECACA)),
              ),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Icon(Icons.lock_rounded, size: 16, color: Color(0xFFDC2626)),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      _calendarAlertText!,
                      style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Color(0xFF991B1B), height: 1.4),
                    ),
                  ),
                ],
              ),
            ),
          ],
          const SizedBox(height: 10),
          Wrap(
            spacing: 12,
            runSpacing: 6,
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Container(
                    width: 12,
                    height: 12,
                    decoration: BoxDecoration(
                      color: const Color(0xFFE2E8F0),
                      borderRadius: BorderRadius.circular(3),
                    ),
                  ),
                  const SizedBox(width: 5),
                  Text(
                    _stay == 'exclusive' ? 'Already booked (blurred)' : 'Fully booked (blurred)',
                    style: const TextStyle(fontSize: 11.5, color: ResortTheme.muted, fontWeight: FontWeight.w600),
                  ),
                ],
              ),
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Container(
                    width: 12,
                    height: 12,
                    decoration: BoxDecoration(
                      color: ResortTheme.navy,
                      borderRadius: BorderRadius.circular(3),
                    ),
                  ),
                  const SizedBox(width: 5),
                  const Text('Your dates', style: TextStyle(fontSize: 11.5, color: ResortTheme.muted, fontWeight: FontWeight.w600)),
                ],
              ),
              TextButton(
                style: TextButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4), minimumSize: Size.zero, tapTargetSize: MaterialTapTargetSize.shrinkWrap),
                onPressed: () => setState(() {
                  _checkIn = null;
                  _checkOut = null;
                  _pickingCheckOut = false;
                  _calendarAlertText = null;
                  _quote = null;
                }),
                child: const Text('Clear dates', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _modeSegment(String label, bool active, VoidCallback onTap) {
    return GestureDetector(
      onTap: onTap,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 180),
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: active ? ResortTheme.navy : Colors.transparent,
          borderRadius: BorderRadius.circular(999),
        ),
        child: Text(
          label,
          style: GoogleFonts.inter(
            fontSize: 12.5,
            fontWeight: FontWeight.w800,
            color: active ? Colors.white : ResortTheme.navyDeep,
          ),
        ),
      ),
    );
  }

  Widget _wizardDateField({required String label, required String value, required bool hasValue, required VoidCallback onTap}) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: GoogleFonts.inter(fontSize: 10.5, fontWeight: FontWeight.w800, letterSpacing: 0.7, color: ResortTheme.azure)),
        const SizedBox(height: 6),
        Material(
          color: Colors.white,
          borderRadius: BorderRadius.circular(14),
          child: InkWell(
            borderRadius: BorderRadius.circular(14),
            onTap: onTap,
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 13),
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: hasValue ? ResortTheme.azure : const Color(0xFFE2E8F0), width: hasValue ? 1.5 : 1),
              ),
              child: Row(
                children: [
                  const Icon(Icons.calendar_today_outlined, size: 16, color: ResortTheme.navy),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      value,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        fontSize: 13,
                        fontWeight: hasValue ? FontWeight.w700 : FontWeight.w500,
                        color: hasValue ? ResortTheme.ink : const Color(0xFF64748B),
                      ),
                    ),
                  ),
                  const Icon(Icons.keyboard_arrow_down_rounded, color: Color(0xFF94A3B8), size: 18),
                ],
              ),
            ),
          ),
        ),
      ],
    );
  }

  Widget _wizardContinueButton({required String label, required bool ready, required VoidCallback onTap, bool expand = false}) {
    return Material(
      color: ready ? ResortTheme.sand : const Color(0xFFE5CFA3),
      borderRadius: BorderRadius.circular(999),
      child: InkWell(
        borderRadius: BorderRadius.circular(999),
        onTap: onTap,
        child: Container(
          width: expand ? double.infinity : null,
          padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 13),
          child: Row(
            mainAxisSize: expand ? MainAxisSize.max : MainAxisSize.min,
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Flexible(
                child: Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: GoogleFonts.inter(
                    fontSize: 12.5,
                    fontWeight: FontWeight.w800,
                    letterSpacing: 0.5,
                    color: ready ? ResortTheme.ink : const Color(0xFF78716C),
                  ),
                ),
              ),
              const SizedBox(width: 6),
              Icon(Icons.arrow_forward_rounded, size: 16, color: ready ? ResortTheme.ink : const Color(0xFF78716C)),
            ],
          ),
        ),
      ),
    );
  }

  Widget _wizardBackButton(VoidCallback? onTap) {
    return Material(
      color: Colors.white,
      shape: const StadiumBorder(side: BorderSide(color: Color(0xFFCBD5E1), width: 1.2)),
      child: InkWell(
        customBorder: const StadiumBorder(),
        onTap: onTap,
        child: const Padding(
          padding: EdgeInsets.symmetric(horizontal: 14, vertical: 13),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(Icons.arrow_back_rounded, size: 16, color: ResortTheme.navy),
              SizedBox(width: 6),
              Text('Back', style: TextStyle(fontSize: 13, fontWeight: FontWeight.w800, color: ResortTheme.navy)),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildStep2Units() {
    final matchingUnits = _allUnits.where((u) {
      if (u['is_available'] != true) return false;
      if (_hourly && !unitAllowsHourly(u)) return false;
      if (_filterKind != 'all' && u['unit_type'] != _filterKind) return false;
      if (_filterVariant != 'all' && u['variant'] != _filterVariant) return false;
      return true;
    }).toList()
      ..sort((a, b) {
        final aOpen = _isUnitOpenForCurrentSelection(a) ? 1 : 0;
        final bOpen = _isUnitOpenForCurrentSelection(b) ? 1 : 0;
        if (aOpen != bOpen) return bOpen.compareTo(aOpen);
        return (a['unit_number']?.toString() ?? '').compareTo(b['unit_number']?.toString() ?? '');
      });

    final openCount = matchingUnits.where(_isUnitOpenForCurrentSelection).length;
    final bookedCount = matchingUnits.length - openCount;
    final kindLabel = _filterKind == 'cottage' ? 'cottages' : (_filterKind == 'room' || _hourly ? 'rooms' : 'rooms & cottages');

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(22),
        border: Border.all(color: const Color(0xFFE8EEF3)),
        boxShadow: const [BoxShadow(color: Color(0x0D082F49), blurRadius: 20, offset: Offset(0, 8))],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _buildStepHeader(2, _hourly ? 'Choose your rooms' : 'Choose your rooms & cottages'),
          const SizedBox(height: 10),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
            decoration: BoxDecoration(
              color: const Color(0xFFF8FAFC),
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: Row(
              children: [
                const Icon(Icons.calendar_today_outlined, size: 15, color: ResortTheme.azure),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    _datesSummary,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: ResortTheme.navy),
                  ),
                ),
                TextButton(
                  style: TextButton.styleFrom(padding: EdgeInsets.zero, minimumSize: const Size(52, 26), tapTargetSize: MaterialTapTargetSize.shrinkWrap),
                  onPressed: () => setState(() => _step = 1),
                  child: const Text('Change', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800)),
                ),
              ],
            ),
          ),
          const SizedBox(height: 12),
          Container(
            padding: const EdgeInsets.all(4),
            decoration: BoxDecoration(color: const Color(0xFFF1F5F9), borderRadius: BorderRadius.circular(999)),
            child: Row(
              children: [
                Expanded(child: _modeSegment('All', _filterKind == 'all', () => setState(() => _filterKind = 'all'))),
                Expanded(child: _modeSegment('Rooms', _filterKind == 'room', () => setState(() => _filterKind = 'room'))),
                if (!_hourly)
                  Expanded(child: _modeSegment('Cottages', _filterKind == 'cottage', () => setState(() => _filterKind = 'cottage'))),
              ],
            ),
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              Expanded(child: _compactStyleChip('All styles', _filterVariant == 'all', () => setState(() => _filterVariant = 'all'))),
              const SizedBox(width: 8),
              Expanded(child: _compactStyleChip('Normal', _filterVariant == 'normal', () => setState(() => _filterVariant = 'normal'))),
              const SizedBox(width: 8),
              Expanded(child: _compactStyleChip('Deluxe', _filterVariant == 'premium', () => setState(() => _filterVariant = 'premium'))),
            ],
          ),
          if (!_loadingUnits && matchingUnits.isNotEmpty) ...[
            const SizedBox(height: 12),
            Text(
              openCount > 0
                  ? 'Found $openCount open $kindLabel for your ${_hourly ? 'time' : 'dates'}${bookedCount > 0 ? ' ($bookedCount already booked and blurred below)' : ''}.'
                  : 'All $kindLabel in this filter are already booked for your selected ${_hourly ? 'time' : 'dates'}. Try another date or category.',
              style: const TextStyle(fontSize: 12.5, color: ResortTheme.muted, height: 1.45),
            ),
          ],
          const SizedBox(height: 14),
          if (_loadingUnits)
            const LoadingBlock(height: 180)
          else if (matchingUnits.isEmpty)
            const EmptyNote('No rooms or cottages match this filter. Try another category or style.', icon: Icons.search_off)
          else
            for (final unit in matchingUnits) _buildWizardUnitCard(unit),
          if (_activities.isNotEmpty) ...[
            const SizedBox(height: 8),
            Material(
              color: _showActivitiesSection || _activityChoice.ids.isNotEmpty ? ResortTheme.ocean50 : const Color(0xFFF8FAFC),
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(14),
                side: BorderSide(color: _activityChoice.ids.isNotEmpty ? ResortTheme.azure : const Color(0xFFE2E8F0)),
              ),
              child: InkWell(
                borderRadius: BorderRadius.circular(14),
                onTap: () => setState(() => _showActivitiesSection = !_showActivitiesSection),
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                  child: Row(
                    children: [
                      const Icon(Icons.waves, size: 18, color: ResortTheme.azure),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Text(
                          _activityChoice.ids.isEmpty
                              ? 'Add optional resort activities'
                              : 'Activities added (${_activityChoice.ids.length}) · ${_money.format(_activityExtra)}',
                          style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: ResortTheme.navyDeep),
                        ),
                      ),
                      Icon(_showActivitiesSection ? Icons.expand_less_rounded : Icons.expand_more_rounded, color: ResortTheme.navy),
                    ],
                  ),
                ),
              ),
            ),
            if (_showActivitiesSection) ...[
              const SizedBox(height: 10),
              ActivityPicker(
                activities: _activities,
                usage: _activityUsage,
                day: _checkIn,
                choice: _activityChoice,
                onChanged: () => setState(() {}),
              ),
            ],
          ],
          const SizedBox(height: 16),
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: const Color(0xFFF8FAFC),
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  _selectedUnit == null ? 'Nothing selected yet' : 'Selected: ${_selectedUnit!['unit_number']}',
                  style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w800, color: ResortTheme.ink),
                ),
                const SizedBox(height: 2),
                Text(
                  _selectedUnit == null ? 'Tap Select on a room or cottage above to continue.' : 'Estimated total: ${_money.format(_unitBaseCost + _activityExtra)}',
                  style: const TextStyle(fontSize: 12.5, color: ResortTheme.azure, fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(flex: 2, child: _wizardBackButton(() => setState(() => _step = 1))),
                    const SizedBox(width: 10),
                    Expanded(
                      flex: 3,
                      child: _wizardContinueButton(
                        label: 'CONTINUE',
                        ready: _selectedUnit != null,
                        expand: true,
                        onTap: () => _goToStep(3),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _compactStyleChip(String label, bool selected, VoidCallback onTap) {
    return Material(
      color: selected ? ResortTheme.navy : Colors.white,
      shape: StadiumBorder(side: BorderSide(color: selected ? ResortTheme.navy : const Color(0xFFCBD5E1), width: 1.2)),
      child: InkWell(
        customBorder: const StadiumBorder(),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 9, horizontal: 8),
          child: Text(
            label,
            textAlign: TextAlign.center,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: selected ? Colors.white : ResortTheme.navy),
          ),
        ),
      ),
    );
  }

  Widget _buildWizardUnitCard(Map<String, dynamic> unit) {
    final isOpen = _isUnitOpenForCurrentSelection(unit);
    final selected = isOpen && _selectedUnit != null && _selectedUnit!['id'] == unit['id'];
    final images = unit['images'];
    final image = images is List && images.isNotEmpty ? images.first.toString() : null;
    final videoUrl = unit['tour_video_url']?.toString() ?? '';
    final cottage = unit['unit_type'] == 'cottage';
    final nightly = _number(unit['price_per_night']);
    final hourly = _shownHourly(unit);
    final placeholder = ColoredBox(
      color: ResortTheme.navyDeep,
      child: Center(child: Icon(cottage ? Icons.cottage_outlined : Icons.meeting_room_outlined, color: const Color(0x66FFFFFF), size: 36)),
    );

    Widget photoWidget = image != null ? Image.network(image, fit: BoxFit.cover, errorBuilder: (_, __, ___) => placeholder) : placeholder;
    if (!isOpen) {
      photoWidget = ImageFiltered(
        imageFilter: ImageFilter.blur(sigmaX: 2.5, sigmaY: 2.5),
        child: ColorFiltered(
          colorFilter: const ColorFilter.mode(Color(0x660F172A), BlendMode.darken),
          child: photoWidget,
        ),
      );
    }

    return GestureDetector(
      onTap: isOpen
          ? null
          : () => _need(
                '${unit['unit_number'] ?? 'This stay'} is already booked for your selected ${_hourly ? 'date and time' : 'dates'}. Pick different dates or choose another room.',
              ),
      child: Container(
        margin: const EdgeInsets.only(bottom: 14),
        decoration: BoxDecoration(
          color: !isOpen ? const Color(0xFFF8FAFC) : (selected ? ResortTheme.ocean50 : Colors.white),
          borderRadius: BorderRadius.circular(18),
          border: Border.all(
            color: !isOpen ? const Color(0xFFCBD5E1) : (selected ? ResortTheme.azure : const Color(0xFFE2E8F0)),
            width: selected ? 2 : 1,
          ),
        ),
        clipBehavior: Clip.antiAlias,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            SizedBox(
              height: 132,
              width: double.infinity,
              child: Stack(
                fit: StackFit.expand,
                children: [
                  photoWidget,
                  Positioned(
                    top: 10,
                    left: 10,
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                      decoration: BoxDecoration(
                        color: isOpen ? Colors.white : const Color(0xE6F1F5F9),
                        borderRadius: BorderRadius.circular(999),
                      ),
                      child: Text(
                        _variantLabel(unit['variant']),
                        style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: isOpen ? ResortTheme.navy : const Color(0xFF64748B)),
                      ),
                    ),
                  ),
                  if (!isOpen)
                    Positioned(
                      top: 10,
                      right: 10,
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                        decoration: BoxDecoration(
                          color: const Color(0xE60F172A),
                          borderRadius: BorderRadius.circular(999),
                          border: Border.all(color: const Color(0x66FFFFFF)),
                        ),
                        child: const Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(Icons.lock_rounded, color: Color(0xFFFDE68A), size: 12),
                            SizedBox(width: 4),
                            Text('Booked', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: Colors.white)),
                          ],
                        ),
                      ),
                    )
                  else if (videoUrl.isNotEmpty)
                    Positioned(
                      top: 10,
                      right: 10,
                      child: Material(
                        color: const Color(0xB3082F49),
                        borderRadius: BorderRadius.circular(999),
                        child: InkWell(
                          borderRadius: BorderRadius.circular(999),
                          onTap: () => openResortTour(context, videoUrl: videoUrl),
                          child: const Padding(
                            padding: EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                            child: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Icon(Icons.threesixty, color: Colors.white, size: 13),
                                SizedBox(width: 4),
                                Text('360° video', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: Colors.white)),
                              ],
                            ),
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
            Opacity(
              opacity: isOpen ? 1.0 : 0.56,
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(unit['unit_number']?.toString() ?? 'Stay', style: ResortTheme.title(17)),
                              const SizedBox(height: 2),
                              Text('${_title(unit['unit_type'])} · up to ${partyLabel(unit)}', style: const TextStyle(fontSize: 12, color: ResortTheme.soft)),
                              if (!isOpen) ...[
                                const SizedBox(height: 4),
                                Text(
                                  _hourly ? 'Already booked for this time slot' : 'Already booked for these dates',
                                  style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700, color: Color(0xFFB91C1C)),
                                ),
                              ],
                            ],
                          ),
                        ),
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.end,
                          children: [
                            Text(
                              _hourly ? '₱${_peso.format(hourly)} / hr' : '₱${_peso.format(nightly)} ${unitRatePeriodShort(unit)}',
                              style: ResortTheme.title(16, color: ResortTheme.navy),
                            ),
                            if (!_hourly && unitAllowsHourly(unit))
                              Text('₱${_peso.format(hourly)} / hour', style: const TextStyle(fontSize: 11, color: ResortTheme.azure, fontWeight: FontWeight.w600)),
                          ],
                        ),
                      ],
                    ),
                    const SizedBox(height: 12),
                    Row(
                      children: [
                        if (isOpen) ...[
                          Expanded(
                            child: OutlinedButton(
                              style: OutlinedButton.styleFrom(
                                minimumSize: const Size(0, 42),
                                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
                              ),
                              onPressed: () => openUnit(context, unit, checkIn: _checkIn, checkOut: _checkOut, guests: _adults + _children),
                              child: const Text('View details', maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700)),
                            ),
                          ),
                          const SizedBox(width: 10),
                        ],
                        Expanded(
                          child: FilledButton.icon(
                            style: FilledButton.styleFrom(
                              minimumSize: const Size(0, 42),
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
                              backgroundColor: !isOpen ? const Color(0xFFCBD5E1) : (selected ? const Color(0xFF059669) : ResortTheme.navy),
                              foregroundColor: !isOpen ? const Color(0xFF475569) : Colors.white,
                              disabledBackgroundColor: const Color(0xFFE2E8F0),
                              disabledForegroundColor: const Color(0xFF64748B),
                            ),
                            onPressed: !isOpen
                                ? null
                                : () async {
                                    setState(() {
                                      _selectedUnit = unit;
                                      _quote = null;
                                    });
                                    await _refreshQuote();
                                  },
                            icon: Icon(!isOpen ? Icons.lock_outline_rounded : (selected ? Icons.check_circle : Icons.add_circle_outline), size: 16),
                            label: Text(
                              !isOpen ? 'Booked' : (selected ? 'Selected' : 'Select'),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildStep3FullTotal() {
    final unit = _selectedUnit;
    if (unit == null) return _buildStep2Units();
    final baseCost = _unitBaseCost;
    final extrasCost = _activityExtra;
    final totalCost = _grandTotal;

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(22),
        border: Border.all(color: const Color(0xFFE8EEF3)),
        boxShadow: const [BoxShadow(color: Color(0x0D082F49), blurRadius: 20, offset: Offset(0, 8))],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _buildStepHeader(3, 'Your full total'),
          const SizedBox(height: 10),
          Row(
            children: [
              const Icon(Icons.calendar_today_outlined, size: 15, color: ResortTheme.azure),
              const SizedBox(width: 8),
              Expanded(child: Text(_datesSummary, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: ResortTheme.navy))),
              TextButton(onPressed: () => setState(() => _step = 1), child: const Text('Edit dates')),
            ],
          ),
          const SizedBox(height: 8),
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(color: const Color(0xFFF8FAFC), borderRadius: BorderRadius.circular(14), border: Border.all(color: const Color(0xFFE2E8F0))),
            child: Row(
              children: [
                Icon(unit['unit_type'] == 'cottage' ? Icons.cottage_outlined : Icons.meeting_room_outlined, color: ResortTheme.azure),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('${unit['unit_number']} (${_variantLabel(unit['variant'])})', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14.5, color: ResortTheme.ink)),
                      Text('Up to ${partyLabel(unit)} · ${_money.format(baseCost)}', style: const TextStyle(fontSize: 12, color: ResortTheme.muted)),
                    ],
                  ),
                ),
                TextButton(onPressed: () => setState(() => _step = 2), child: const Text('Change')),
              ],
            ),
          ),
          const SizedBox(height: 16),
          Text('How many guests?', style: ResortTheme.title(16)),
          const SizedBox(height: 10),
          Row(
            children: [
              Expanded(
                child: _guestStepperBox(
                  label: 'Adults',
                  subtitle: 'Ages 18+',
                  value: _adults,
                  min: 1,
                  max: _adultCap,
                  onChanged: (v) => setState(() => _adults = v),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: _guestStepperBox(
                  label: 'Children',
                  subtitle: 'Ages 0–17',
                  value: _children,
                  min: 0,
                  max: _childCap + _adultCap - _adults,
                  onChanged: (v) => setState(() => _children = v),
                ),
              ),
            ],
          ),
          const SizedBox(height: 6),
          Text('This ${unit['unit_type'] == 'cottage' ? 'cottage' : 'room'} fits up to ${partyLabel(unit)}.', style: const TextStyle(fontSize: 12, color: ResortTheme.muted)),
          if (_partyProblem != null) ...[
            const SizedBox(height: 8),
            Container(
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(color: const Color(0xFFFFF1F2), borderRadius: BorderRadius.circular(12), border: Border.all(color: const Color(0xFFFECDD3))),
              child: Text(_partyProblem!, style: const TextStyle(color: Color(0xFF9F1239), fontWeight: FontWeight.w700, fontSize: 12.5)),
            ),
          ],
          const SizedBox(height: 16),
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: const Color(0xFFF0F9FF),
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: const Color(0xFFBAE6FD)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (_checkingQuote)
                  const Padding(
                    padding: EdgeInsets.only(bottom: 8),
                    child: Text('Checking availability and taxes…', style: TextStyle(fontSize: 12, color: ResortTheme.azure, fontWeight: FontWeight.w600)),
                  ),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Expanded(child: Text('${unit['unit_number']} (${_hourly ? '$_hours hr' : '$_nights night${_nights == 1 ? '' : 's'}'})', style: const TextStyle(fontSize: 13, color: ResortTheme.ink))),
                    Text(_money.format(baseCost), style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700)),
                  ],
                ),
                if (extrasCost > 0) ...[
                  const SizedBox(height: 6),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      const Text('Activities / add-ons', style: TextStyle(fontSize: 13, color: ResortTheme.ink)),
                      Text(_money.format(extrasCost), style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700)),
                    ],
                  ),
                ],
                if (_discountAmount > 0 && _selectedDiscount != null) ...[
                  const SizedBox(height: 6),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(
                        'Discount (${_selectedDiscount!['name']})',
                        style: const TextStyle(fontSize: 13, color: Color(0xFF047857), fontWeight: FontWeight.w600),
                      ),
                      Text(
                        '-${_money.format(_discountAmount)}',
                        style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w800, color: Color(0xFF047857)),
                      ),
                    ],
                  ),
                ],
                ...() {
                  final pb = _quote?['price_breakdown'] is Map
                      ? Map<String, dynamic>.from(_quote!['price_breakdown'] as Map)
                      : null;
                  final taxMap = pb?['tax'] is Map ? Map<String, dynamic>.from(pb!['tax'] as Map) : null;
                  double taxAmt = _number(pb?['tax_amount']);
                  double taxableAmt = _number(pb?['taxable_amount']);
                  final rate = _number(taxMap?['rate'] ?? 12);
                  final inclusive = (taxMap?['pricing_method']?.toString() ?? 'inclusive') == 'inclusive';
                  final chargesVat = taxMap != null ? (taxMap['charges_guest_vat'] == true) : (totalCost > 0);
                  if (chargesVat && taxAmt <= 0 && totalCost > 0) {
                    taxableAmt = (totalCost / (1 + rate / 100) * 100).roundToDouble() / 100;
                    taxAmt = ((totalCost - taxableAmt) * 100).roundToDouble() / 100;
                  }
                  if (!chargesVat || taxAmt <= 0) return const <Widget>[];
                  final rateLabel = rate == rate.roundToDouble() ? rate.toInt().toString() : rate.toStringAsFixed(2);
                  return [
                    const SizedBox(height: 6),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        const Text('VATable sales', style: TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
                        Text(_money.format(taxableAmt), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: ResortTheme.muted)),
                      ],
                    ),
                    const SizedBox(height: 4),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Text(
                          'VAT ($rateLabel% of VATable sales${inclusive ? ' · included' : ''})',
                          style: const TextStyle(fontSize: 12.5, color: ResortTheme.muted),
                        ),
                        Text(_money.format(taxAmt), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: ResortTheme.muted)),
                      ],
                    ),
                  ];
                }(),
                if (_quote?['tax_note'] != null) ...[
                  const SizedBox(height: 6),
                  Text(_quote!['tax_note'].toString(), style: const TextStyle(fontSize: 11.5, color: ResortTheme.muted)),
                ],
                const Divider(height: 18),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text('Full total', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w800, color: ResortTheme.navyDeep)),
                    Text(_money.format(totalCost), style: ResortTheme.title(19, color: ResortTheme.navyDeep)),
                  ],
                ),
                if (_pay.downPercent > 0) ...[
                  const SizedBox(height: 12),
                  Container(
                    padding: const EdgeInsets.all(10),
                    decoration: BoxDecoration(
                      color: const Color(0xFFF0F9FF),
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(color: const Color(0xFFBAE6FD)),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          '${_pay.downPercent}% Downpayment Policy (Before You Pay)',
                          style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: Color(0xFF0C4A6E)),
                        ),
                        const SizedBox(height: 3),
                        Text(
                          'A ${_pay.downPercent}% downpayment (${_money.format(totalCost * (_pay.downPercent / 100))}) is required to reserve. On the next step, choose either ${_pay.downPercent}% Downpayment (Pay Later for balance at resort) or Full Payment (${_money.format(totalCost)}).',
                          style: const TextStyle(fontSize: 11.5, color: Color(0xFF0369A1), height: 1.35),
                        ),
                      ],
                    ),
                  ),
                ],
              ],
            ),
          ),
          if (_discounts.isNotEmpty) ...[
            const SizedBox(height: 16),
            _buildDiscountCard(),
          ],
          const SizedBox(height: 16),
          Text('Special Request', style: ResortTheme.title(15)),
          const SizedBox(height: 8),
          TextField(
            controller: _notes,
            maxLines: 2,
            decoration: const InputDecoration(hintText: 'Special requests (optional)'),
          ),
          const SizedBox(height: 6),
          const Text('Special requests depend on availability and are not guaranteed.', style: TextStyle(fontSize: 11.5, color: ResortTheme.soft)),
          const SizedBox(height: 18),
          Row(
            children: [
              Expanded(flex: 2, child: _wizardBackButton(() => setState(() => _step = 2))),
              const SizedBox(width: 10),
              Expanded(
                flex: 3,
                child: _wizardContinueButton(
                  label: 'PAYMENT',
                  ready: _partyProblem == null && _discountProblem == null && (_quote == null || _quote!['available'] != false),
                  expand: true,
                  onTap: () {
                    if (_discountProblem != null) {
                      _need(_discountProblem!);
                      return;
                    }
                    _goToStep(4);
                  },
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildDiscountCard() {
    final selected = _selectedDiscount;
    final needsId = selected?['requires_id_proof'] == true;
    final needsPromo = selected?['is_promo'] == true;
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: const Color(0xFFF8FBFD),
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: selected != null ? ResortTheme.azure : const Color(0xFFD7E6F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(Icons.local_offer_outlined, size: 17, color: ResortTheme.azure),
              const SizedBox(width: 8),
              Expanded(child: Text('Apply Discount (Optional)', style: ResortTheme.title(14.5))),
              if (selected != null)
                TextButton(
                  style: TextButton.styleFrom(padding: EdgeInsets.zero, minimumSize: const Size(44, 24), tapTargetSize: MaterialTapTargetSize.shrinkWrap),
                  onPressed: () => setState(() {
                    _selectedDiscountId = null;
                    _promoCodeCtrl.clear();
                    _discountIdNameCtrl.clear();
                    _discountIdNumberCtrl.clear();
                    _discountIdProofPath = null;
                  }),
                  child: const Text('Clear', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                ),
            ],
          ),
          const SizedBox(height: 8),
          DropdownButtonFormField<int?>(
            initialValue: _selectedDiscountId,
            isExpanded: true,
            decoration: const InputDecoration(isDense: true, contentPadding: EdgeInsets.symmetric(horizontal: 12, vertical: 10)),
            items: [
              const DropdownMenuItem<int?>(value: null, child: Text('No discount')),
              for (final d in _discounts)
                DropdownMenuItem<int?>(
                  value: (d['id'] as num?)?.toInt(),
                  child: Text(
                    '${d['name']} (${d['summary'] ?? ''})${d['remaining_bookings'] != null ? ' · ${d['remaining_bookings']} left' : ''}',
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
            ],
            onChanged: (val) => setState(() {
              _selectedDiscountId = val;
              if (val == null) {
                _promoCodeCtrl.clear();
                _discountIdNameCtrl.clear();
                _discountIdNumberCtrl.clear();
                _discountIdProofPath = null;
              }
            }),
          ),
          if (needsPromo) ...[
            const SizedBox(height: 10),
            TextField(
              controller: _promoCodeCtrl,
              textCapitalization: TextCapitalization.characters,
              onChanged: (_) => setState(() {}),
              decoration: const InputDecoration(labelText: 'Promo code', isDense: true),
            ),
          ],
          if (needsId) ...[
            const SizedBox(height: 10),
            Container(
              padding: const EdgeInsets.all(9),
              decoration: BoxDecoration(
                color: const Color(0xFFFFFBEB),
                borderRadius: BorderRadius.circular(10),
                border: Border.all(color: const Color(0xFFFDE68A)),
              ),
              child: Text(
                '${selected!['name']} requires a valid ID for verification by our resort staff.',
                style: const TextStyle(fontSize: 11.5, color: Color(0xFF92400E), fontWeight: FontWeight.w600),
              ),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _discountIdNameCtrl,
              onChanged: (_) => setState(() {}),
              decoration: const InputDecoration(labelText: 'ID holder full name *', isDense: true),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _discountIdNumberCtrl,
              onChanged: (_) => setState(() {}),
              decoration: const InputDecoration(labelText: 'Valid ID number *', isDense: true),
            ),
            const SizedBox(height: 10),
            OutlinedButton.icon(
              onPressed: () async {
                final picked = await ImagePicker().pickImage(source: ImageSource.gallery, imageQuality: 85);
                if (picked != null && mounted) {
                  setState(() => _discountIdProofPath = picked.path);
                }
              },
              icon: Icon(_discountIdProofPath != null ? Icons.check_circle : Icons.upload_file_outlined, size: 18),
              label: Text(_discountIdProofPath != null ? 'ID photo attached (tap to change)' : 'Upload valid ID photo *'),
            ),
          ],
          if (_discountProblem != null) ...[
            const SizedBox(height: 8),
            Text(_discountProblem!, style: const TextStyle(fontSize: 12, color: Color(0xFFDC2626), fontWeight: FontWeight.w600)),
          ],
        ],
      ),
    );
  }

  Widget _guestStepperBox({
    required String label,
    required String subtitle,
    required int value,
    required int min,
    required int max,
    required ValueChanged<int> onChanged,
  }) {
    final safeMax = max < min ? min : max;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w800, color: ResortTheme.ink)),
          Text(subtitle, style: const TextStyle(fontSize: 11, color: ResortTheme.soft)),
          const SizedBox(height: 8),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              InkWell(
                customBorder: const CircleBorder(),
                onTap: value > min ? () => onChanged(value - 1) : null,
                child: Icon(Icons.remove_circle_outline, size: 24, color: value > min ? ResortTheme.azure : const Color(0xFFCBD5E1)),
              ),
              Text('$value', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
              InkWell(
                customBorder: const CircleBorder(),
                onTap: value < safeMax ? () => onChanged(value + 1) : null,
                child: Icon(Icons.add_circle_outline, size: 24, color: value < safeMax ? ResortTheme.azure : const Color(0xFFCBD5E1)),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildStep4Payment() {
    final totalCost = _grandTotal;
    final signedIn = widget.repository.token != null;

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(22),
        border: Border.all(color: const Color(0xFFE8EEF3)),
        boxShadow: const [BoxShadow(color: Color(0x0D082F49), blurRadius: 20, offset: Offset(0, 8))],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _buildStepHeader(4, 'Payment'),
          const SizedBox(height: 8),
          Text.rich(
            TextSpan(
              children: [
                const TextSpan(text: 'Total to pay: '),
                TextSpan(text: _money.format(totalCost), style: const TextStyle(fontWeight: FontWeight.w800, color: ResortTheme.navyDeep)),
                const TextSpan(text: '. Choose how you will pay, then book.'),
              ],
            ),
            style: const TextStyle(fontSize: 13, color: ResortTheme.muted, height: 1.45),
          ),
          const SizedBox(height: 14),
          ResortPaymentFields(
            draft: _pay,
            stayTotal: totalCost,
            onChanged: () => setState(() {}),
            gcashName: _gcashName,
            gcashNumber: _gcashNumber,
          ),
          const SizedBox(height: 14),
          InkWell(
            onTap: () => setState(() => _agreeTerms = !_agreeTerms),
            borderRadius: BorderRadius.circular(12),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Checkbox(
                  value: _agreeTerms,
                  onChanged: (value) => setState(() => _agreeTerms = value ?? false),
                  materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                ),
                Expanded(
                  child: Padding(
                    padding: const EdgeInsets.only(top: 10),
                    child: Wrap(
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        const Text('I agree to the ', style: TextStyle(fontSize: 12.5, height: 1.4, color: ResortTheme.ink)),
                        GestureDetector(
                          onTap: () => openSection(context, 'terms'),
                          child: const Text('Terms & Conditions', style: TextStyle(fontSize: 12.5, height: 1.4, fontWeight: FontWeight.w800, color: ResortTheme.ocean600, decoration: TextDecoration.underline)),
                        ),
                        const Text(', including cancellation and refund rules. *', style: TextStyle(fontSize: 12.5, height: 1.4, color: ResortTheme.ink)),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 18),
          Row(
            children: [
              Expanded(flex: 2, child: _wizardBackButton(_submitting ? null : () => setState(() => _step = 3))),
              const SizedBox(width: 10),
              Expanded(
                flex: 3,
                child: _wizardContinueButton(
                  label: _submitting
                      ? 'BOOKING…'
                      : (signedIn ? (_pay.isGcashAutoQr ? 'BOOK & PAY WITH GCASH' : 'BOOK NOW') : 'LOG IN TO BOOK'),
                  ready: !_submitting && _agreeTerms && _pay.validate() == null,
                  expand: true,
                  onTap: _submitting ? () {} : _submitWizardBooking,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildStep5Confirmation() {
    final res = _doneBookingResult ?? const <String, dynamic>{};
    final booking = res['booking'] is Map ? Map<String, dynamic>.from(res['booking'] as Map) : res;
    final ref = booking['reference_no']?.toString() ?? res['reference_no']?.toString() ?? 'Reserved';
    final bookingId = (booking['id'] as num?)?.toInt();
    final payState = booking['payment_state'] is Map ? Map<String, dynamic>.from(booking['payment_state'] as Map) : const <String, dynamic>{};
    final proofSubmitted = payState['step'] == 'checking' || (_pay.receiptPath != null && _pay.referenceNumber.text.trim().isNotEmpty);
    final totalAmt = _number(booking['total_amount'] ?? _quote?['total'] ?? 0);
    final taxRate = _number(booking['tax_rate'] ?? 12);
    final taxInclusive = (booking['tax_pricing_method']?.toString() ?? 'inclusive') == 'inclusive';
    double taxAmt = _number(booking['tax_amount']);
    double taxableAmt = _number(booking['taxable_amount']);
    if (taxAmt <= 0 && totalAmt > 0) {
      taxableAmt = (totalAmt / (1 + taxRate / 100) * 100).roundToDouble() / 100;
      taxAmt = ((totalAmt - taxableAmt) * 100).roundToDouble() / 100;
    }
    final rateLabel = taxRate == taxRate.roundToDouble() ? taxRate.toInt().toString() : taxRate.toStringAsFixed(2);
    final gcashRef = _pay.referenceNumber.text.trim().isNotEmpty
        ? _pay.referenceNumber.text.trim()
        : (booking['payment'] is Map ? (booking['payment']['gateway_ref']?.toString() ?? '') : '');

    return Container(
      padding: const EdgeInsets.all(22),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(22),
        border: Border.all(color: const Color(0xFFE8EEF3)),
        boxShadow: const [BoxShadow(color: Color(0x0D082F49), blurRadius: 20, offset: Offset(0, 8))],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Container(
            width: 64,
            height: 64,
            decoration: const BoxDecoration(color: Color(0xFFECFDF5), shape: BoxShape.circle),
            child: const Icon(Icons.check_circle_rounded, color: Color(0xFF059669), size: 40),
          ),
          const SizedBox(height: 14),
          Text('STEP 5 OF 5', style: GoogleFonts.inter(fontSize: 11, fontWeight: FontWeight.w800, letterSpacing: 1.2, color: ResortTheme.azure)),
          const SizedBox(height: 4),
          Text('Reservation received', style: ResortTheme.title(24), textAlign: TextAlign.center),
          const SizedBox(height: 8),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
            decoration: BoxDecoration(color: ResortTheme.ocean50, borderRadius: BorderRadius.circular(999)),
            child: Text(ref, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w900, color: ResortTheme.navyDeep, letterSpacing: 0.5)),
          ),
          if (totalAmt > 0) ...[
            const SizedBox(height: 14),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                color: const Color(0xFFF8FAFC),
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: const Color(0xFFE2E8F0)),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('RECEIPT & VAT SUMMARY', style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.w800, letterSpacing: 1.1, color: ResortTheme.soft)),
                  const SizedBox(height: 8),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      const Text('VATable sales', style: TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
                      Text(_money.format(taxableAmt), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: ResortTheme.ink)),
                    ],
                  ),
                  const SizedBox(height: 4),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text('VAT ($rateLabel%${taxInclusive ? ' included' : ''})', style: const TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
                      Text(_money.format(taxAmt), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: ResortTheme.ink)),
                    ],
                  ),
                  if (gcashRef.isNotEmpty) ...[
                    const SizedBox(height: 4),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        const Text('GCash Ref. No.', style: TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
                        Text(gcashRef, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: ResortTheme.navyDeep)),
                      ],
                    ),
                  ],
                  const Divider(height: 14),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      const Text('Total', style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: ResortTheme.navyDeep)),
                      Text(_money.format(totalAmt), style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w900, color: ResortTheme.navyDeep)),
                    ],
                  ),
                ],
              ),
            ),
          ],
          const SizedBox(height: 12),
          if (proofSubmitted)
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
              decoration: BoxDecoration(
                color: const Color(0xFFECFDF5),
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: const Color(0xFFA7F3D0)),
              ),
              child: const Row(
                children: [
                  Icon(Icons.verified_outlined, color: Color(0xFF059669), size: 20),
                  SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      'Your reference number and payment receipt were sent to the admin for verification.',
                      style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: Color(0xFF065F46), height: 1.4),
                    ),
                  ),
                ],
              ),
            )
          else
            const Text(
              'The resort desk can see this booking. Keep the reference for check-in.',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 13.5, color: ResortTheme.muted, height: 1.5),
            ),
          const SizedBox(height: 20),
          if (bookingId != null) ...[
            Pill(
              label: 'Download receipt (PDF)',
              icon: Icons.picture_as_pdf_outlined,
              tone: PillTone.sand,
              expand: true,
              onTap: () async {
                try {
                  await widget.repository.openBookingReceipt(bookingId);
                } catch (_) {
                  if (mounted) _need('Could not open the receipt PDF.');
                }
              },
            ),
            const SizedBox(height: 10),
          ],
          Pill(
            label: 'My bookings',
            icon: Icons.luggage_outlined,
            tone: PillTone.navy,
            expand: true,
            onTap: () => openSection(context, 'bookings'),
          ),
          const SizedBox(height: 10),
          Pill(
            label: 'Book another stay',
            icon: Icons.refresh_rounded,
            tone: PillTone.outline,
            expand: true,
            onTap: () => setState(() {
              _doneBookingResult = null;
              _selectedUnit = null;
              _quote = null;
              _pay.clearProofAndCard();
              _step = 1;
            }),
          ),
        ],
      ),
    );
  }
}

/// A room or cottage page (public/unit on the website).
class StayDetailPage extends StatelessWidget {
  const StayDetailPage({super.key, required this.repository, required this.unit, this.checkIn, this.checkOut, this.guests});
  final ResortRepository repository;
  final Map<String, dynamic> unit;
  final DateTime? checkIn;
  final DateTime? checkOut;
  final int? guests;

  @override
  Widget build(BuildContext context) {
    final images = unit['images'] is List ? (unit['images'] as List).map((item) => item.toString()).toList() : const <String>[];
    final cottage = unit['unit_type'] == 'cottage';
    final amenities = unit['amenities'] is List ? unit['amenities'] as List : const [];
    final available = unit['is_available'] == true;
    final name = unit['unit_number']?.toString() ?? 'Stay';
    final width = MediaQuery.of(context).size.width;
    return WebPage(
      active: cottage ? 'cottages' : 'rooms',
      title: unit['unit_number']?.toString(),
      bottomBar: ActionBar(
        label: cottage ? 'Per day' : 'Per night',
        value: '₱${_peso.format(_number(unit['price_per_night']))}',
        button: Pill(
          label: available ? 'Book now' : 'Unavailable',
          icon: available ? Icons.event_available : Icons.lock_outline,
          tone: PillTone.sand,
          expand: true,
          onTap: available ? () => bookUnit(context, unit, checkIn: checkIn, checkOut: checkOut, guests: guests) : null,
        ),
      ),
      children: [
        PageBanner(
          image: images.isEmpty ? null : images.first,
          eyebrow: cottage ? 'All cottages' : 'All rooms',
          eyebrowIcon: Icons.arrow_back,
          onEyebrow: () => Navigator.maybePop(context),
          title: name,
          lead: '${_title(unit['unit_type'])} · ${_variantLabel(unit['variant'])} · up to ${partyLabel(unit)}',
        ),
        WebSection(
          top: 26,
          bottom: 44,
          children: [
            if (images.length > 1) ...[
              SizedBox(
                height: 200,
                child: ListView.separated(
                  scrollDirection: Axis.horizontal,
                  itemCount: images.length,
                  separatorBuilder: (_, __) => const SizedBox(width: 10),
                  itemBuilder: (context, index) => ClipRRect(
                    borderRadius: BorderRadius.circular(18),
                    child: Image.network(
                      images[index],
                      height: 200,
                      width: width * 0.72,
                      fit: BoxFit.cover,
                      errorBuilder: (_, __, ___) => SizedBox(height: 200, width: width * 0.72, child: const ColoredBox(color: ResortTheme.navyDeep)),
                    ),
                  ),
                ),
              ),
              const SizedBox(height: 22),
            ],
            WebCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(child: _Rate(label: cottage ? 'Day rate' : 'Nightly rate', value: '₱${_peso.format(_number(unit['price_per_night']))}')),
                      Container(width: 1, height: 46, color: ResortTheme.line),
                      const SizedBox(width: 16),
                      Expanded(
                        child: unitAllowsHourly(unit)
                            ? _Rate(label: 'Hourly rate', value: '₱${_peso.format(_shownHourly(unit))}', note: '1 to 12 hours')
                            : const _Rate(label: 'Hourly rate', value: 'None', note: 'Cottages are booked by the day only'),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  const Text('Tax and resort access included', style: TextStyle(fontSize: 12.5, color: ResortTheme.soft)),
                ],
              ),
            ),
            const SizedBox(height: 24),
            const SectionLabel('360° virtual tour'),
            const SectionTitle('Look inside before you book', size: 26),
            const SizedBox(height: 6),
            const Text('Walk through this unit and the resort before you reserve.', style: copyStyle),
            const SizedBox(height: 12),
            Pill(
              label: 'Launch 360° video',
              icon: Icons.play_circle_outline,
              tone: PillTone.light,
              expand: true,
              onTap: () => openResortTour(context, videoUrl: unit['tour_video_url']?.toString()),
            ),
            const SizedBox(height: 24),
            const SectionLabel('Overview'),
            Text(
              unit['description']?.toString().isNotEmpty == true ? unit['description'].toString() : 'No description has been added yet.',
              style: copyStyle,
            ),
            const SizedBox(height: 26),
            const SectionLabel('Unit specifications'),
            Wrap(
              spacing: 10,
              runSpacing: 10,
              children: [
                for (final spec in [
                  ('Max occupancy', partyLabel(unit), Icons.people_outline),
                  if ((unit['bed_configuration'] ?? '').toString().isNotEmpty) ('Beds', unit['bed_configuration'].toString(), Icons.nightlight_outlined),
                  ('Floor area', unit['floor_area_sqm'] == null ? 'Spacious layout' : '${_plain(unit['floor_area_sqm'])} sqm', Icons.aspect_ratio),
                  ('Location', 'Maslug, Baybay City', Icons.place_outlined),
                  ('Resort and beach access', 'Free', Icons.beach_access_outlined),
                  ('360° orientation', 'Included', Icons.threesixty),
                ])
                  SizedBox(width: (width - 42) / 2, child: _SpecTile(label: spec.$1, value: spec.$2, icon: spec.$3)),
              ],
            ),
            if (amenities.isNotEmpty) ...[
              const SizedBox(height: 26),
              const SectionLabel('Included amenities'),
              Wrap(spacing: 8, runSpacing: 8, children: [for (final item in amenities) UnitChip(item.toString())]),
            ],
            const SizedBox(height: 30),
            WebCard(
              color: ResortTheme.paper,
              child: const Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SectionLabel('Good to know'),
                  _GoodToKnow(icon: Icons.schedule, text: 'Open daily. Hourly stays start between 8:00 AM and 8:00 PM and last 1 to 12 hours.'),
                  _GoodToKnow(icon: Icons.account_balance_wallet_outlined, text: 'Pay online with Card or GCash, then upload the reference and receipt for the resort to verify.'),
                  _GoodToKnow(icon: Icons.receipt_long_outlined, text: 'Show your booking reference and payment confirmation at reception when you arrive.'),
                ],
              ),
            ),
          ],
        ),
      ],
    );
  }
}

class _Rate extends StatelessWidget {
  const _Rate({required this.label, required this.value, this.note});
  final String label;
  final String value;
  final String? note;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label.toUpperCase(), style: GoogleFonts.inter(fontSize: 10.5, letterSpacing: 0.6, fontWeight: FontWeight.w700, color: ResortTheme.soft)),
        const SizedBox(height: 4),
        Text(value, style: ResortTheme.title(22, color: ResortTheme.navy)),
        if (note != null) Text(note!, style: const TextStyle(fontSize: 12, color: ResortTheme.azure, fontWeight: FontWeight.w600)),
      ],
    );
  }
}

class _SpecTile extends StatelessWidget {
  const _SpecTile({required this.label, required this.value, required this.icon});
  final String label;
  final String value;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(16), border: Border.all(color: const Color(0xFFE8EEF3))),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 19, color: ResortTheme.azure),
          const SizedBox(height: 8),
          Text(label, style: const TextStyle(fontSize: 11.5, color: ResortTheme.soft, fontWeight: FontWeight.w600)),
          const SizedBox(height: 2),
          Text(value, style: const TextStyle(fontWeight: FontWeight.w800, color: ResortTheme.ink, fontSize: 14)),
        ],
      ),
    );
  }
}

class _GoodToKnow extends StatelessWidget {
  const _GoodToKnow({required this.icon, required this.text});
  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 19, color: ResortTheme.azure),
          const SizedBox(width: 12),
          Expanded(child: Text(text, style: const TextStyle(color: ResortTheme.muted, height: 1.55, fontSize: 14))),
        ],
      ),
    );
  }
}

String _plain(Object? value) {
  final number = _number(value);
  return number == number.roundToDouble() ? number.toStringAsFixed(0) : number.toStringAsFixed(1);
}

String _variantLabel(Object? value) {
  switch (value?.toString()) {
    case 'premium':
      return 'Deluxe';
    case 'normal':
      return 'Normal';
    default:
      return _title(value);
  }
}

String _title(Object? value) {
  final text = value?.toString() ?? '';
  if (text.isEmpty) return '';
  return text[0].toUpperCase() + text.substring(1);
}

class ResortPayDraft {
  String method = '';
  String kind = '';
  String plan = 'full';
  String gcashMethod = 'qr';
  bool onlineGroup = true;
  List<Map<String, dynamic>> methods = const [];
  int downPercent = 50;
  bool gatewayReady = true;
  bool guestProof = true;
  List<String> cancellationRules = const [];

  final cardNumber = TextEditingController();
  final cardExpiry = TextEditingController();
  final cardCvc = TextEditingController();
  final referenceNumber = TextEditingController();
  String? receiptPath;
  String? receiptName;

  void dispose() {
    cardNumber.dispose();
    cardExpiry.dispose();
    cardCvc.dispose();
    referenceNumber.dispose();
  }

  void clearProofAndCard() {
    cardNumber.clear();
    cardExpiry.clear();
    cardCvc.clear();
    referenceNumber.clear();
    receiptPath = null;
    receiptName = null;
  }

  String get cardDigits => cardNumber.text.replaceAll(RegExp(r'\D'), '');

  String get cardLastFour {
    final digits = cardDigits;
    return digits.length >= 4 ? digits.substring(digits.length - 4) : '';
  }

  void applyInfo(Map<String, dynamic> info) {
    final percent = info['down_payment_percent'];
    if (percent is num) downPercent = percent.toInt().clamp(0, 100);
    gatewayReady = info['gateway_ready'] != false;
    guestProof = info['guest_proof'] != false;
    final rules = info['cancellation_rules'];
    cancellationRules = rules is List ? rules.map((rule) => rule.toString()).toList() : const [];
    applyMethods(info['methods'] is List ? info['methods'] as List : const []);
    if (!allowsDown) plan = 'full';
  }

  void applyMethods(List<dynamic> rows) {
    methods = rows
        .whereType<Map>()
        .map((row) => Map<String, dynamic>.from(row))
        .where((row) => row['code']?.toString() != 'cash')
        .toList();
    if (methods.isEmpty) {
      methods = [
        {'code': 'card', 'name': 'Card', 'kind': 'card'},
        {'code': 'gcash', 'name': 'GCash', 'kind': 'ewallet'},
        {'code': 'gotyme', 'name': 'GoTyme', 'kind': 'bank'},
      ];
    }
    Map<String, dynamic>? current;
    for (final row in methods) {
      if (row['code']?.toString() == method) current = row;
    }
    final chosen = current ?? methods.first;
    method = chosen['code']?.toString() ?? 'card';
    kind = chosen['kind']?.toString() ?? 'card';
    onlineGroup = method == 'card' || method == 'gcash' || method == 'gotyme';
  }

  void choose(Map<String, dynamic> row) {
    method = row['code']?.toString() ?? method;
    kind = row['kind']?.toString() ?? 'ewallet';
    onlineGroup = method == 'card' || method == 'gcash' || method == 'gotyme';
  }

  void openOnline() {
    onlineGroup = true;
    if (method == 'card' || method == 'gcash' || method == 'gotyme') return;
    final card = methodBy('card');
    final gcash = methodBy('gcash');
    final gotyme = methodBy('gotyme');
    if (card != null) {
      choose(Map<String, dynamic>.from(card));
    } else if (gcash != null) {
      choose(Map<String, dynamic>.from(gcash));
    } else if (gotyme != null) {
      choose(Map<String, dynamic>.from(gotyme));
    } else {
      method = '';
      kind = '';
    }
    onlineGroup = true;
  }

  Map<String, dynamic>? get selected {
    for (final row in methods) {
      if (row['code']?.toString() == method) return row;
    }
    return null;
  }

  Map<String, dynamic>? methodBy(String code) {
    for (final row in methods) {
      if (row['code']?.toString() == code) return row;
    }
    return null;
  }

  bool get online => kind != 'cash' && method.isNotEmpty;

  bool get allowsDown => online && downPercent > 0 && downPercent < 100;

  double dueFor(double total) {
    if (allowsDown && plan == 'down') return (total * downPercent).roundToDouble() / 100;
    return total;
  }

  bool get gateway => false;

  bool get hasAnyProofInput =>
      referenceNumber.text.trim().isNotEmpty || (receiptPath != null && receiptPath!.isNotEmpty);

  bool get isGcashAutoQr => method == 'gcash' && !hasAnyProofInput;

  String? validate() {
    if (method != 'card' && method != 'gcash' && method != 'gotyme') {
      return 'Choose Card, GCash, or GoTyme to continue.';
    }
    if (method == 'card') {
      final digits = cardDigits;
      if (digits.length < 12 || digits.length > 19) {
        return 'Enter a valid 12 to 19-digit card number.';
      }
      final expiry = cardExpiry.text.trim();
      final expMatch = RegExp(r'^(\d{2})/(\d{2})$').firstMatch(expiry);
      final month = expMatch != null ? (int.tryParse(expMatch.group(1)!) ?? 0) : 0;
      if (expMatch == null || month < 1 || month > 12) {
        return 'Enter the card expiry date as MM/YY.';
      }
      final cvc = cardCvc.text.replaceAll(RegExp(r'\D'), '');
      if (cvc.length < 3 || cvc.length > 4) {
        return 'Enter the 3 or 4-digit card CVC.';
      }
    }
    if (isGcashAutoQr) {
      return null;
    }
    if (needsProofUpload) {
      final ref = referenceNumber.text.trim();
      if (ref.isEmpty) {
        return method == 'gcash'
            ? 'Enter the 13-digit GCash transaction reference number.'
            : 'Enter the transaction reference number from your receipt.';
      }
      if (method == 'gcash') {
        final refDigits = ref.replaceAll(RegExp(r'\D'), '');
        if (refDigits.length != 13) {
          return 'Enter the 13-digit GCash transaction reference number.';
        }
      } else {
        if (!RegExp(r'^[A-Za-z0-9][A-Za-z0-9 \-]{4,38}[A-Za-z0-9]$').hasMatch(ref)) {
          return 'Enter the transaction reference from your receipt (at least 6 letters or numbers).';
        }
      }
      if (receiptPath == null || receiptPath!.isEmpty) {
        return 'Upload the payment receipt screenshot.';
      }
    }
    return null;
  }

  bool get needsProofUpload =>
      kind == 'ewallet' || kind == 'bank' || kind == 'online' || method == 'gcash' || method == 'gotyme';
}

class _CardNumberFormatter extends TextInputFormatter {
  @override
  TextEditingValue formatEditUpdate(TextEditingValue oldValue, TextEditingValue newValue) {
    final digits = newValue.text.replaceAll(RegExp(r'\D'), '');
    final clipped = digits.length > 19 ? digits.substring(0, 19) : digits;
    final buffer = StringBuffer();
    for (var i = 0; i < clipped.length; i++) {
      if (i > 0 && i % 4 == 0) buffer.write(' ');
      buffer.write(clipped[i]);
    }
    final formatted = buffer.toString();
    return TextEditingValue(
      text: formatted,
      selection: TextSelection.collapsed(offset: formatted.length),
    );
  }
}

class _CardExpiryFormatter extends TextInputFormatter {
  @override
  TextEditingValue formatEditUpdate(TextEditingValue oldValue, TextEditingValue newValue) {
    final digits = newValue.text.replaceAll(RegExp(r'\D'), '');
    final clipped = digits.length > 4 ? digits.substring(0, 4) : digits;
    String formatted;
    if (clipped.length >= 3) {
      formatted = '${clipped.substring(0, 2)}/${clipped.substring(2)}';
    } else {
      formatted = clipped;
    }
    return TextEditingValue(
      text: formatted,
      selection: TextSelection.collapsed(offset: formatted.length),
    );
  }
}

class ResortPaymentFields extends StatelessWidget {
  const ResortPaymentFields({super.key, required this.draft, required this.stayTotal, required this.onChanged, this.gcashName = '', this.gcashNumber = ''});
  final ResortPayDraft draft;
  final double stayTotal;
  final VoidCallback onChanged;
  final String gcashName;
  final String gcashNumber;

  Future<void> _pickReceiptImage() async {
    final photo = await ImagePicker().pickImage(source: ImageSource.gallery, imageQuality: 85);
    if (photo == null) return;
    draft.receiptPath = photo.path;
    draft.receiptName = photo.name;
    onChanged();
  }

  String _walletLaunchUrl(double due) {
    final code = draft.method == 'gotyme' ? 'gotyme' : 'gcash';
    final numToUse = _accountNumber.isEmpty ? '09631180498' : _accountNumber;
    return Uri.parse('${AppConfig.apiBase}/pay/open/$code').replace(
      queryParameters: {
        'amount': due.toStringAsFixed(2),
        'number': numToUse,
        'name': _accountName,
        'plan': draft.plan,
      },
    ).toString();
  }

  Future<void> _openWalletApp(BuildContext context, double due) async {
    final isGotyme = draft.method == 'gotyme';
    final numToCopy = _accountNumber.isEmpty ? '09631180498' : _accountNumber;
    await Clipboard.setData(ClipboardData(text: numToCopy));
    if (context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('${isGotyme ? 'GoTyme' : 'GCash'} number ($numToCopy) copied! Opening app…')),
      );
    }
    final schemeUri = Uri.parse(isGotyme ? 'gotyme://' : 'gcash://');
    try {
      if (await launchUrl(schemeUri, mode: LaunchMode.externalApplication)) {
        return;
      }
    } catch (_) {}
    final fallbackUri = Uri.parse(_walletLaunchUrl(due));
    await launchUrl(fallbackUri, mode: LaunchMode.externalApplication);
  }

  @override
  Widget build(BuildContext context) {
    final due = draft.dueFor(stayTotal);
    final balance = ((stayTotal - due) * 100).roundToDouble() / 100;
    final qrPayload = _walletLaunchUrl(due);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        requiredLabel('Pay with'),
        const SizedBox(height: 4),
        const Text('Choose Card, GCash, or GoTyme', style: TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
        const SizedBox(height: 8),
        ..._methodChoices(),
        if (draft.allowsDown) ...[
          const SizedBox(height: 12),
          const Text('How much to pay now', style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800)),
          const SizedBox(height: 8),
          Row(
            children: [
              Expanded(
                child: _PayChoice(
                  label: 'Full payment',
                  selected: draft.plan == 'full',
                  onTap: () {
                    draft.plan = 'full';
                    onChanged();
                  },
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: _PayChoice(
                  label: 'Down payment (${draft.downPercent}%)',
                  selected: draft.plan == 'down',
                  onTap: () {
                    draft.plan = 'down';
                    onChanged();
                  },
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(color: const Color(0xFFF8FAFC), borderRadius: BorderRadius.circular(12), border: Border.all(color: const Color(0xFFE2E8F0))),
            child: Column(
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text('Pay now', style: TextStyle(fontSize: 13, color: ResortTheme.muted, fontWeight: FontWeight.w600)),
                    Text(_money.format(due), style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w900, color: ResortTheme.navyDeep)),
                  ],
                ),
                const SizedBox(height: 4),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text('Balance at the resort', style: TextStyle(fontSize: 13, color: ResortTheme.muted, fontWeight: FontWeight.w600)),
                    Text(_money.format(balance), style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w800, color: ResortTheme.ink)),
                  ],
                ),
              ],
            ),
          ),
        ],
        if (draft.method == 'card') ...[
          const SizedBox(height: 14),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Row(
                      children: [
                        Icon(Icons.credit_card_rounded, size: 19, color: ResortTheme.azure),
                        SizedBox(width: 8),
                        Text('Card payment', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w800, color: ResortTheme.navyDeep)),
                      ],
                    ),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                      decoration: BoxDecoration(
                        color: const Color(0xFFECFDF5),
                        borderRadius: BorderRadius.circular(999),
                        border: Border.all(color: const Color(0xFFBBF7D0)),
                      ),
                      child: const Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(Icons.verified_user_rounded, size: 13, color: Color(0xFF15803D)),
                          SizedBox(width: 4),
                          Text('Auto-pay to Admin Card', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: Color(0xFF15803D))),
                        ],
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 10),
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: const Color(0xFFF8FAFC),
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: const Color(0xFFE2E8F0)),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('CREDITED TO RESORT ADMIN CARD', style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.w800, letterSpacing: 0.7, color: ResortTheme.muted)),
                      const SizedBox(height: 3),
                      Text(_accountNumber.isEmpty ? '4532 0198 7654 3210' : _accountNumber, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w900, color: ResortTheme.navyDeep, letterSpacing: 0.6)),
                      const SizedBox(height: 1),
                      Text(_accountName, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: ResortTheme.ink)),
                    ],
                  ),
                ),
                const SizedBox(height: 10),
                const Text('Amount to charge automatically', style: TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
                const SizedBox(height: 2),
                Text(_money.format(due), style: ResortTheme.title(22, color: ResortTheme.navyDeep)),
                const SizedBox(height: 14),
                requiredLabel('Card number'),
                const SizedBox(height: 6),
                TextField(
                  controller: draft.cardNumber,
                  keyboardType: TextInputType.number,
                  inputFormatters: [_CardNumberFormatter()],
                  onChanged: (_) => onChanged(),
                  decoration: const InputDecoration(
                    hintText: 'Card number',
                    prefixIcon: Icon(Icons.credit_card_outlined, size: 19),
                  ),
                ),
                const SizedBox(height: 12),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          requiredLabel('Expiry'),
                          const SizedBox(height: 6),
                          TextField(
                            controller: draft.cardExpiry,
                            keyboardType: TextInputType.number,
                            inputFormatters: [_CardExpiryFormatter()],
                            onChanged: (_) => onChanged(),
                            decoration: const InputDecoration(hintText: 'MM/YY'),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          requiredLabel('CVC'),
                          const SizedBox(height: 6),
                          TextField(
                            controller: draft.cardCvc,
                            keyboardType: TextInputType.number,
                            obscureText: true,
                            inputFormatters: [
                              FilteringTextInputFormatter.digitsOnly,
                              LengthLimitingTextInputFormatter(4),
                            ],
                            onChanged: (_) => onChanged(),
                            decoration: const InputDecoration(hintText: 'CVC'),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 10),
                const Text(
                  'Only the last 4 digits are saved with the booking. The full card number and CVC are not stored.',
                  style: TextStyle(fontSize: 12, color: ResortTheme.muted, height: 1.4),
                ),
                const SizedBox(height: 10),
                const Text('1. Enter your card number, expiry (MM/YY), and CVC.', style: TextStyle(fontSize: 12.5, color: ResortTheme.ink, height: 1.45)),
                Text('2. Tap Book now to pay ${_money.format(due)} automatically to the Admin Card ($_accountName).', style: const TextStyle(fontSize: 12.5, color: ResortTheme.ink, height: 1.45)),
              ],
            ),
          ),
        ],
        if (draft.needsProofUpload && (draft.method == 'gcash' || draft.method == 'gotyme')) ...[
          const SizedBox(height: 14),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: const Color(0xFFBAE6FD)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Icon(draft.method == 'gotyme' ? Icons.account_balance_rounded : Icons.qr_code_2_rounded, size: 18, color: const Color(0xFF007DFE)),
                    const SizedBox(width: 6),
                    Expanded(
                      child: Text(
                        draft.method == 'gotyme' ? 'GoTyme Account & QR' : 'GCash Auto-Generated QR',
                        style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w800, color: ResortTheme.navyDeep),
                      ),
                    ),
                    TextButton.icon(
                      style: TextButton.styleFrom(
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                        minimumSize: Size.zero,
                        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                        backgroundColor: ResortTheme.ocean50,
                      ),
                      onPressed: () {
                        final numToCopy = _accountNumber.isEmpty ? '09631180498' : _accountNumber;
                        Clipboard.setData(ClipboardData(text: numToCopy));
                        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(draft.method == 'gotyme' ? 'GoTyme account copied' : 'GCash number copied')));
                      },
                      icon: const Icon(Icons.copy_rounded, size: 14),
                      label: const Text('Copy', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800)),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Container(
                      padding: const EdgeInsets.all(8),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(14),
                        border: Border.all(color: const Color(0xFFE2E8F0)),
                      ),
                      child: QrImageView(
                        data: qrPayload,
                        size: 126,
                        padding: EdgeInsets.zero,
                      ),
                    ),
                    const SizedBox(width: 14),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text('FIXED AMOUNT', style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.w800, letterSpacing: 0.7, color: ResortTheme.azure)),
                          const SizedBox(height: 2),
                          Text(_money.format(due), style: ResortTheme.title(20, color: ResortTheme.navyDeep)),
                          const SizedBox(height: 10),
                          Text(draft.method == 'gotyme' ? 'GOTYME ACCOUNT' : 'GCASH NUMBER', style: const TextStyle(fontSize: 10.5, fontWeight: FontWeight.w800, letterSpacing: 0.7, color: ResortTheme.azure)),
                          const SizedBox(height: 2),
                          Text(_accountNumber.isEmpty ? '09631180498' : _accountNumber, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w900, color: Color(0xFF075985))),
                           Text(_accountName, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w800, color: ResortTheme.ink)),
                          const SizedBox(height: 8),
                          FilledButton.icon(
                            style: FilledButton.styleFrom(
                              backgroundColor: const Color(0xFF0284C7),
                              foregroundColor: Colors.white,
                              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                              minimumSize: Size.zero,
                              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                            onPressed: () => _openWalletApp(context, due),
                            icon: const Icon(Icons.open_in_new_rounded, size: 15),
                            label: Text(
                              draft.method == 'gotyme' ? 'Open GoTyme App' : 'Open GCash App',
                              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                if (draft.method == 'gotyme') ...[
                  const Text('1. Scan the QR code above with your phone camera (or tap Open GoTyme App) to automatically open GoTyme and transfer the exact amount.', style: TextStyle(fontSize: 12.5, color: ResortTheme.ink, height: 1.45)),
                  const Text('2. Enter your GoTyme transaction reference and attach your receipt below, then tap Book now.', style: TextStyle(fontSize: 12.5, color: ResortTheme.ink, height: 1.45)),
                ] else ...[
                  const Text('1. Scan the QR code above with your phone camera (or tap Open GCash App) to automatically open GCash.', style: TextStyle(fontSize: 12.5, color: ResortTheme.ink, height: 1.45)),
                  const Text('2. Or tap Book now below to open your live auto-generated QR checkout, or enter your 13-digit reference and attach your receipt.', style: TextStyle(fontSize: 12.5, color: ResortTheme.ink, height: 1.45)),
                ],
              ],
            ),
          ),
        ],
        if (draft.needsProofUpload) ...[
          const SizedBox(height: 14),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: const Color(0xFFBAE6FD), width: 1.3),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  draft.method == 'gcash'
                      ? 'ALREADY PAID? UPLOAD GCASH RECEIPT (OPTIONAL)'
                      : 'PAYMENT PROOF FOR THE ADMIN',
                  style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w800, letterSpacing: 0.7, color: Color(0xFF075985)),
                ),
                const SizedBox(height: 6),
                Text(
                  draft.method == 'gcash'
                      ? 'Leave blank to pay with the auto-generated GCash QR on the next screen — or enter your 13-digit reference and upload your receipt now.'
                      : 'Both are required. Enter the transaction reference from your receipt and upload a photo of that receipt.',
                  style: const TextStyle(fontSize: 12.5, color: ResortTheme.muted, height: 1.4),
                ),
                const SizedBox(height: 14),
                draft.method == 'gcash' && !draft.hasAnyProofInput
                    ? const Text('13-digit GCash reference number (optional)', style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w800, color: ResortTheme.ink))
                    : requiredLabel(draft.method == 'gcash' ? '13-digit GCash reference number' : 'Transaction reference number'),
                const SizedBox(height: 6),
                TextField(
                  controller: draft.referenceNumber,
                  keyboardType: draft.method == 'gcash' ? TextInputType.number : TextInputType.text,
                  inputFormatters: [
                    if (draft.method == 'gcash') ...[
                      FilteringTextInputFormatter.digitsOnly,
                      LengthLimitingTextInputFormatter(13),
                    ] else
                      LengthLimitingTextInputFormatter(40),
                  ],
                  onChanged: (_) => onChanged(),
                  decoration: InputDecoration(
                    hintText: draft.method == 'gcash' ? '13-digit GCash reference number' : 'Transaction reference number',
                    prefixIcon: const Icon(Icons.tag_rounded, size: 19),
                  ),
                ),
                const SizedBox(height: 14),
                draft.method == 'gcash' && !draft.hasAnyProofInput
                    ? const Text('Receipt screenshot (optional)', style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w800, color: ResortTheme.ink))
                    : requiredLabel('Receipt screenshot'),
                const SizedBox(height: 6),
                InkWell(
                  onTap: _pickReceiptImage,
                  borderRadius: BorderRadius.circular(14),
                  child: Container(
                    width: double.infinity,
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                    decoration: BoxDecoration(
                      color: const Color(0xFFF8FAFC),
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(
                        color: draft.receiptPath != null ? const Color(0xFF059669) : const Color(0xFFCBD5E1),
                        width: draft.receiptPath != null ? 1.5 : 1,
                      ),
                    ),
                    child: Row(
                      children: [
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
                          decoration: BoxDecoration(
                            color: Colors.white,
                            borderRadius: BorderRadius.circular(10),
                            border: Border.all(color: const Color(0xFFCBD5E1)),
                          ),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(
                                draft.receiptPath != null ? Icons.check_circle_rounded : Icons.upload_file_rounded,
                                size: 16,
                                color: draft.receiptPath != null ? const Color(0xFF059669) : ResortTheme.navy,
                              ),
                              const SizedBox(width: 6),
                              Text(
                                draft.receiptPath != null ? 'Change file' : 'Choose File',
                                style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w800, color: ResortTheme.navyDeep),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Text(
                            draft.receiptName ?? 'No file chosen',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              fontSize: 12.5,
                              fontWeight: draft.receiptName != null ? FontWeight.w700 : FontWeight.w500,
                              color: draft.receiptName != null ? const Color(0xFF065F46) : ResortTheme.muted,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                if (draft.receiptPath != null) ...[
                  const SizedBox(height: 10),
                  ClipRRect(
                    borderRadius: BorderRadius.circular(12),
                    child: SizedBox(
                      height: 120,
                      width: double.infinity,
                      child: Image.file(
                        File(draft.receiptPath!),
                        fit: BoxFit.cover,
                        errorBuilder: (_, __, ___) => const SizedBox.shrink(),
                      ),
                    ),
                  ),
                ],
              ],
            ),
          ),
        ],
        if (draft.cancellationRules.isNotEmpty) ...[
          const SizedBox(height: 12),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(color: const Color(0xFFF8FAFC), borderRadius: BorderRadius.circular(12), border: Border.all(color: const Color(0xFFF1F5F9))),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('If you cancel this reservation', style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: ResortTheme.ink)),
                const SizedBox(height: 4),
                for (final rule in draft.cancellationRules)
                  Padding(
                    padding: const EdgeInsets.only(top: 2),
                    child: Text('•  $rule', style: const TextStyle(fontSize: 12.5, height: 1.4, color: ResortTheme.muted)),
                  ),
              ],
            ),
          ),
        ],
      ],
    );
  }

  String get _accountName {
    final saved = draft.selected?['account_name']?.toString().trim() ?? '';
    if (saved.isNotEmpty) return saved;
    if ((draft.method == 'gcash' || draft.method == 'gotyme') && gcashName.trim().isNotEmpty) return gcashName.trim();
    return 'LOUIE JAY CALACAT';
  }

  String get _accountNumber {
    final saved = draft.selected?['account_number']?.toString().trim() ?? '';
    if (saved.isNotEmpty) return saved;
    if (draft.method == 'card') return '4532 0198 7654 3210';
    if (draft.method == 'gcash' || draft.method == 'gotyme') {
      final number = gcashNumber.trim();
      return number.isEmpty ? '09631180498' : number;
    }
    return '';
  }

  List<Widget> _methodChoices() {
    final card = draft.methodBy('card');
    final gcash = draft.methodBy('gcash');
    final gotyme = draft.methodBy('gotyme');
    return [
      if (card != null) ...[
        _PayChoice(
          label: 'Card',
          hint: 'Auto-pay to Admin Card',
          icon: Icons.credit_card,
          selected: draft.method == 'card',
          onTap: () {
            draft.choose(Map<String, dynamic>.from(card));
            onChanged();
          },
        ),
        const SizedBox(height: 8),
      ],
      if (gcash != null) ...[
        _PayChoice(
          label: 'GCash',
          hint: 'Resort GCash account + receipt',
          icon: Icons.phone_iphone,
          selected: draft.method == 'gcash',
          onTap: () {
            draft.choose(Map<String, dynamic>.from(gcash));
            onChanged();
          },
        ),
        const SizedBox(height: 8),
      ],
      if (gotyme != null) ...[
        _PayChoice(
          label: 'GoTyme',
          hint: 'Resort GoTyme account + receipt',
          icon: Icons.account_balance_rounded,
          selected: draft.method == 'gotyme',
          onTap: () {
            draft.choose(Map<String, dynamic>.from(gotyme));
            onChanged();
          },
        ),
        const SizedBox(height: 8),
      ],
    ];
  }
}

class _PayChoice extends StatelessWidget {
  const _PayChoice({required this.label, required this.selected, required this.onTap, this.hint, this.icon});
  final String label;
  final bool selected;
  final VoidCallback onTap;
  final String? hint;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: selected ? ResortTheme.ocean50 : Colors.white,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Container(
          width: double.infinity,
          constraints: const BoxConstraints(minHeight: 52),
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: selected ? ResortTheme.azure : const Color(0xFFE2E8F0), width: selected ? 1.6 : 1),
          ),
          child: Row(
            children: [
              if (icon != null) ...[
                Container(
                  width: 34,
                  height: 34,
                  decoration: BoxDecoration(color: selected ? Colors.white : ResortTheme.ocean50, borderRadius: BorderRadius.circular(10)),
                  child: Icon(icon, size: 19, color: ResortTheme.azure),
                ),
                const SizedBox(width: 12),
              ],
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(label, style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700, color: ResortTheme.ink)),
                    if ((hint ?? '').isNotEmpty) Text(hint!, style: const TextStyle(fontSize: 12, color: ResortTheme.muted)),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              Icon(selected ? Icons.check_circle : Icons.radio_button_off, size: 22, color: selected ? ResortTheme.azure : const Color(0xFFCBD5E1)),
            ],
          ),
        ),
      ),
    );
  }
}

class BookPage extends StatefulWidget {
  const BookPage({super.key, required this.repository, required this.unit, this.initialCheckIn, this.initialCheckOut, this.initialGuests});
  final ResortRepository repository;
  final Map<String, dynamic> unit;
  final DateTime? initialCheckIn;
  final DateTime? initialCheckOut;
  final int? initialGuests;

  @override
  State<BookPage> createState() => _BookPageState();
}

class _BookPageState extends State<BookPage> {
  String _stay = 'night';
  late DateTime? _checkIn = widget.initialCheckIn;
  late DateTime? _checkOut = widget.initialCheckOut;
  int _hourStart = 14;
  final _hours = TextEditingController(text: '1');
  late final _adults = TextEditingController(text: '${(widget.initialGuests ?? 1).clamp(1, unitAdultLimit(widget.unit))}');
  final _children = TextEditingController(text: '0');
  final _notes = TextEditingController();
  final _pay = ResortPayDraft();
  bool _busy = false;
  bool _checking = false;
  Map<String, dynamic>? _quote;
  String _gcashName = '';
  String _gcashNumber = '';
  bool _hourlyAllowed = true;
  List<int> _hourOptions = [for (var hour = 8; hour <= 20; hour++) hour];
  List<Map<String, dynamic>> _activities = [];
  Map<String, dynamic> _activityUsage = {};
  final _activityChoice = ActivityChoice();
  bool _agreeTerms = false;

  double get _nightly => _number(widget.unit['price_per_night']);
  double get _hourRate => widget.unit['hourly_rate'] == null ? _hourlyRate(widget.unit['price_per_night']) : _number(widget.unit['hourly_rate']);
  int get _adultCap => unitAdultLimit(widget.unit);
  int get _childCap => unitChildLimit(widget.unit);
  int get _adultCount => int.tryParse(_adults.text.trim()) ?? 0;
  int get _childCount => int.tryParse(_children.text.trim()) ?? 0;
  int get _guestCount => _adultCount + _childCount;
  int get _hourCount => int.tryParse(_hours.text.trim()) ?? 0;
  bool get _nightsOnly => !unitAllowsHourly(widget.unit);
  bool get _hourly => _stay == 'hour' && !_nightsOnly;
  String? get _partyProblem {
    final noun = widget.unit['unit_type'] == 'cottage' ? 'cottage' : 'room';
    if (_adultCount < 1) return 'Add at least one adult.';
    if (noun == 'cottage') return _guestCount > _adultCap + _childCap ? 'This cottage fits up to ${partyLabel(widget.unit)}.' : null;
    if (_adultCount > _adultCap) return 'This $noun allows up to $_adultCap ${_adultCap == 1 ? 'adult' : 'adults'}.';
    if (_childCount > _childCap + _adultCap - _adultCount) return 'This $noun fits ${partyLabel(widget.unit)}. Choose fewer children or another $noun.';
    return null;
  }

  bool get _guestsAllowed => _partyProblem == null;
  int get _nights => (_checkIn != null && _checkOut != null) ? _checkOut!.difference(_checkIn!).inDays : 0;
  double get _activityExtra => _activityChoice.total(_activities);
  double get _total => (_hourly ? (_hourCount >= 1 && _hourCount <= 12 ? _hourRate * _hourCount : 0) : (_nights > 0 ? _nights * _nightly : 0)) + _activityExtra;

  @override
  void initState() {
    super.initState();
    widget.repository.paymentInfo().then((info) {
      if (!mounted) return;
      setState(() {
        _gcashName = info['gcash_name']?.toString() ?? '';
        _gcashNumber = info['gcash_number']?.toString() ?? '';
        _pay.applyInfo(info);
        _hourlyAllowed = info['hourly_stays_enabled'] != false;
        if (!_hourlyAllowed) _stay = 'night';
        final hours = info['hour_options'];
        if (hours is List) {
          final parsed = hours.whereType<Map>().map((row) => int.tryParse(row['value']?.toString().split(':').first ?? '')).whereType<int>().toList();
          if (parsed.isNotEmpty) {
            _hourOptions = parsed;
            if (!_hourOptions.contains(_hourStart)) _hourStart = _hourOptions.contains(14) ? 14 : _hourOptions.first;
          }
        }
        final rows = info['activities'];
        _activities = rows is List ? rows.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList() : [];
        _activityUsage = info['activity_usage'] is Map ? Map<String, dynamic>.from(info['activity_usage'] as Map) : {};
      });
    }).catchError((_) {});
  }

  @override
  void dispose() {
    _hours.dispose();
    _adults.dispose();
    _children.dispose();
    _notes.dispose();
    _pay.dispose();
    super.dispose();
  }

  Future<void> _pick(bool checkIn) async {
    final now = DateTime.now();
    final tomorrow = DateTime(now.year, now.month, now.day).add(const Duration(days: 1));
    final maxDate = DateTime(now.year + 1, now.month, now.day);
    final initial = checkIn
        ? (_checkIn != null && !_checkIn!.isBefore(tomorrow) ? _checkIn! : tomorrow)
        : (_checkOut != null && _checkOut!.isAfter(_checkIn ?? tomorrow) ? _checkOut! : (_checkIn ?? tomorrow).add(const Duration(days: 1)));
    final picked = await showDatePicker(
      context: context,
      firstDate: tomorrow,
      lastDate: maxDate,
      initialDate: initial.isAfter(maxDate) ? maxDate : initial,
    );
    if (picked == null) return;
    setState(() {
      if (checkIn) {
        _checkIn = picked;
        if (!_hourly && (_checkOut == null || !_checkOut!.isAfter(picked))) {
          _checkOut = picked.add(const Duration(days: 1));
        }
        _activityChoice.fitTo(_activities, _activityUsage, picked);
      } else {
        _checkOut = picked;
      }
      _quote = null;
    });
    if (_checkIn != null && (_hourly || (_checkOut != null && _checkOut!.isAfter(_checkIn!)))) {
      await _checkDates();
    }
  }

  Future<void> _checkDates() async {
    if (_checkIn == null || (!_hourly && _checkOut == null)) return;
    setState(() => _checking = true);
    try {
      final quote = await widget.repository.checkStay(
        unitId: (widget.unit['id'] as num).toInt(),
        checkIn: _checkIn!,
        checkOut: _hourly ? null : _checkOut,
        stayType: _hourly ? 'hour' : 'night',
        hours: _hourly ? _hourCount : null,
        hourStart: _hourly ? _clock(_hourStart) : null,
      );
      setState(() => _quote = quote);
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _checking = false);
    }
  }

  Future<void> _submit() async {
    if (_checkIn == null || (!_hourly && _checkOut == null)) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(_hourly ? 'Select a check-in date.' : 'Select check-in and check-out dates.')),
        );
      }
      return;
    }
    if (_quote?['available'] != true) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Check availability first before booking.')),
        );
      }
      return;
    }
    if (!_guestsAllowed) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Adjust the number of guests for this unit.')),
        );
      }
      return;
    }
    if (!_agreeTerms) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Please agree to the Terms & Conditions to continue.')));
      return;
    }
    setState(() => _busy = true);
    try {
      final problem = _pay.validate();
      if (problem != null) {
        if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(problem)));
        return;
      }
      final result = await widget.repository.requestBooking(
        unitId: (widget.unit['id'] as num).toInt(),
        checkIn: _checkIn!,
        checkOut: _hourly ? null : _checkOut,
        guests: _guestCount,
        adults: _adultCount,
        children: _childCount,
        paymentMethod: _pay.method,
        stayType: _hourly ? 'hour' : 'night',
        hours: _hourly ? _hourCount : null,
        hourStart: _hourly ? _clock(_hourStart) : null,
        paymentPlan: _pay.online ? _pay.plan : 'full',
        gcashMethod: _pay.gcashMethod,
        cardLastFour: _pay.method == 'card' ? _pay.cardLastFour : null,
        referenceNumber: _pay.referenceNumber.text.trim(),
        proofPath: _pay.receiptPath,
        notes: _notes.text,
        agreeTerms: _agreeTerms,
        activityIds: _activityChoice.ids,
        activityPeople: Map.of(_activityChoice.people),
      );
      if (!mounted) return;
      await continueAfterBooking(
        context,
        widget.repository,
        result,
        doneTitle: 'Reservation received',
        doneMessage: 'Reference {ref}. Upload your payment reference and receipt so the resort can confirm the stay.',
      );
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final ready = _hourly ? (_checkIn != null && _hourCount >= 1 && _hourCount <= 12) : _nights > 0;
    final stayLabel = _hourly ? '${_hourCount >= 1 && _hourCount <= 12 ? _hourCount : 0} hour${_hourCount == 1 ? '' : 's'}' : (_nights > 0 ? '$_nights night${_nights == 1 ? '' : 's'}' : '');
    final images = widget.unit['images'];
    final image = images is List && images.isNotEmpty ? images.first.toString() : null;
    final noun = widget.unit['unit_type'] == 'cottage' ? 'cottage' : 'room';
    return WebPage(
      active: 'booking',
      title: 'Reserve this stay',
      bottomBar: ActionBar(
        label: stayLabel.isEmpty ? 'Total' : 'Total · $stayLabel',
        value: _total > 0 ? _money.format(_total) : '—',
        button: Pill(
          label: _busy ? 'Sending…' : 'Book now',
          tone: PillTone.sand,
          expand: true,
          onTap: _busy ? null : _submit,
        ),
      ),
      children: [
        PageBanner(
          image: image,
          eyebrow: 'Reservations',
          title: 'Book your stay',
          lead: '${widget.unit['unit_number'] ?? 'Stay'} · ${_title(widget.unit['unit_type'])} · ${_variantLabel(widget.unit['variant'])} · up to ${partyLabel(widget.unit)}',
        ),
        WebSection(
          top: 26,
          bottom: 96,
          children: [
            WebCard(
              padding: const EdgeInsets.all(14),
              child: Row(
                children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(14),
                    child: SizedBox(width: 84, height: 70, child: BannerPhoto(url: image)),
                  ),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(widget.unit['unit_number']?.toString() ?? 'Stay', style: ResortTheme.title(18)),
                        const SizedBox(height: 4),
                        Text(
                            _nightsOnly
                                ? '₱${_peso.format(_nightly)} ${unitRatePeriodLabel(widget.unit)} · ${unitIsCottage(widget.unit) ? 'day rate only' : 'nightly only'}'
                                : '₱${_peso.format(_nightly)} ${unitRatePeriodLabel(widget.unit)} · ₱${_peso.format(_hourRate)} per hour',
                            style: const TextStyle(fontSize: 12.5, color: ResortTheme.azure, fontWeight: FontWeight.w600)),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 26),
            SectionLabel('Book this $noun'),
            const SectionTitle('Your stay', size: 26),
            const SizedBox(height: 16),
            _bookingForm(stayLabel: stayLabel, ready: ready),
          ],
        ),
      ],
    );
  }

  Widget _bookingForm({required String stayLabel, required bool ready}) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            Expanded(
                child: _PayChoice(
                    label: unitIsCottage(widget.unit) ? 'Per day' : 'Per night',
                    selected: !_hourly,
                    onTap: () => setState(() {
                          _stay = 'night';
                          _quote = null;
                        }))),
            if (_hourlyAllowed && !_nightsOnly) ...[
              const SizedBox(width: 8),
              Expanded(
                  child: _PayChoice(
                      label: 'Per hour',
                      selected: _hourly,
                      onTap: () => setState(() {
                            _stay = 'hour';
                            _quote = null;
                          }))),
            ],
          ],
        ),
        if (_nightsOnly) ...[
          const SizedBox(height: 8),
          const Text('Cottages are booked by the night only.', style: TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
        ],
        if (_hourly) ...[
          const SizedBox(height: 8),
          Text('The hourly rate is ${_money.format(_hourRate)}. A stay can be 1 to 12 hours.', style: const TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
        ],
        const SizedBox(height: 12),
        Row(
          children: [
            Expanded(child: _DateBox(label: _hourly ? 'Stay date' : 'Check-in Date', value: _checkIn == null ? 'Select date' : _day.format(_checkIn!), onTap: () => _pick(true))),
            if (!_hourly) ...[
              const SizedBox(width: 10),
              Expanded(child: _DateBox(label: 'Check-out Date', value: _checkOut == null ? 'Select date' : _day.format(_checkOut!), onTap: () => _pick(false))),
            ],
          ],
        ),
        if (_hourly) ...[
          const SizedBox(height: 12),
          const Text('Start time', style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800)),
          const SizedBox(height: 6),
          DropdownButtonFormField<int>(
            key: ValueKey(_hourOptions.join(',')),
            initialValue: _hourOptions.contains(_hourStart) ? _hourStart : _hourOptions.first,
            items: [
              for (final hour in _hourOptions) DropdownMenuItem(value: hour, child: Text(_ampm(hour))),
            ],
            onChanged: (value) => setState(() {
              _hourStart = value ?? _hourOptions.first;
              _quote = null;
            }),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _hours,
            keyboardType: TextInputType.number,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            decoration: const InputDecoration(labelText: 'Hours'),
            onChanged: (_) => setState(() => _quote = null),
          ),
        ],
        const SizedBox(height: 10),
        if (_checking) const Text('Checking date availability...', style: TextStyle(color: ResortTheme.muted, fontSize: 13.5)),
        if (_quote != null)
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: _quote!['available'] == true ? const Color(0xFFECFDF5) : const Color(0xFFFEF2F2),
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: _quote!['available'] == true ? const Color(0xFFA7F3D0) : const Color(0xFFFECACA)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(_quote!['message']?.toString() ?? (_quote!['available'] == true ? 'Unit is available for your stay.' : 'These dates are not available.'),
                    style: TextStyle(fontWeight: FontWeight.w700, color: _quote!['available'] == true ? const Color(0xFF065F46) : const Color(0xFF991B1B), fontSize: 13.5)),
                if (_quote!['available'] == true && _quote!['total_amount'] != null) ...[
                  const SizedBox(height: 8),
                  Text('Total ${_money.format(_number(_quote!['total_amount']))}', style: ResortTheme.title(18, color: ResortTheme.navy)),
                  if (_quote!['tax_note'] != null)
                    Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Text(_quote!['tax_note'].toString(), style: const TextStyle(fontSize: 12, color: ResortTheme.muted)),
                    ),
                  if (_quote!['price_breakdown'] is Map && (_quote!['price_breakdown']['lines'] is List))
                    ...List<Widget>.from(((_quote!['price_breakdown']['lines'] as List).where((line) => line is Map && line['item_category'] != 'tax')).map((line) {
                      final row = Map<String, dynamic>.from(line as Map);
                      return Padding(
                        padding: const EdgeInsets.only(top: 4),
                        child: Row(
                          children: [
                            Expanded(child: Text('${row['description'] ?? ''}', style: const TextStyle(fontSize: 12.5, color: ResortTheme.ink))),
                            Text(_money.format(_number(row['line_subtotal'])), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700)),
                          ],
                        ),
                      );
                    })),
                ],
              ],
            ),
          ),
        const SizedBox(height: 8),
        Pill(label: _checking ? 'Checking dates' : 'Check availability', icon: Icons.event_available, tone: PillTone.outline, onTap: _checking || !ready ? null : _checkDates),
        const SizedBox(height: 26),
        const SectionLabel('Guests and requests'),
        const SizedBox(height: 4),
        requiredLabel('Number of guests (pax)'),
        const SizedBox(height: 12),
        Row(
          children: [
            Expanded(
              child: TextField(
                controller: _adults,
                keyboardType: TextInputType.number,
                inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                decoration: const InputDecoration(labelText: 'Adults', helperText: 'Ages 18 or above'),
                onChanged: (_) => setState(() {}),
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: TextField(
                controller: _children,
                keyboardType: TextInputType.number,
                inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                decoration: const InputDecoration(labelText: 'Children', helperText: 'Ages 0–17'),
                onChanged: (_) => setState(() {}),
              ),
            ),
          ],
        ),
        const SizedBox(height: 6),
        Text('This ${widget.unit['unit_type'] == 'cottage' ? 'cottage' : 'room'} allows up to ${partyLabel(widget.unit)}.', style: const TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
        if (_partyProblem != null) ...[
          const SizedBox(height: 8),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
            decoration: BoxDecoration(color: const Color(0xFFFFF1F2), borderRadius: BorderRadius.circular(12), border: Border.all(color: const Color(0xFFFECDD3))),
            child: Text(_partyProblem!, style: const TextStyle(color: Color(0xFF9F1239), fontSize: 13.5, fontWeight: FontWeight.w800)),
          ),
        ],
        const SizedBox(height: 12),
        TextField(controller: _notes, maxLines: 2, decoration: const InputDecoration(labelText: 'Special Requests (optional)', hintText: 'Special requests (optional)')),
        if (_activities.isNotEmpty) ...[
          const SizedBox(height: 16),
          ActivityPicker(
            activities: _activities,
            usage: _activityUsage,
            day: _checkIn,
            choice: _activityChoice,
            onChanged: () => setState(() {}),
          ),
        ],
        const SizedBox(height: 16),
        ResortPaymentFields(
          draft: _pay,
          stayTotal: _total,
          onChanged: () => setState(() {}),
          gcashName: _gcashName,
          gcashNumber: _gcashNumber,
        ),
        const SizedBox(height: 14),
        InkWell(
          onTap: () => setState(() => _agreeTerms = !_agreeTerms),
          borderRadius: BorderRadius.circular(12),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Checkbox(
                value: _agreeTerms,
                onChanged: (value) => setState(() => _agreeTerms = value ?? false),
                materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
              ),
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.only(top: 10),
                  child: Wrap(
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      const Text('I agree to the ', style: TextStyle(fontSize: 13, height: 1.4, color: ResortTheme.ink)),
                      GestureDetector(
                        onTap: () => openSection(context, 'terms'),
                        child: const Text('Terms & Conditions', style: TextStyle(fontSize: 13, height: 1.4, fontWeight: FontWeight.w800, color: ResortTheme.ocean600, decoration: TextDecoration.underline)),
                      ),
                      const Text(', including cancellation and refund rules. *', style: TextStyle(fontSize: 13, height: 1.4, color: ResortTheme.ink)),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 14),
        Text(
          _quote?['available'] == true
              ? (_quote?['tax_note']?.toString() ?? 'Review the price breakdown above before confirming.')
              : 'Check availability first to confirm the booking.',
          textAlign: TextAlign.center,
          style: const TextStyle(fontSize: 12.5, color: ResortTheme.soft),
        ),
      ],
    );
  }
}

class SpecialResortPage extends StatefulWidget {
  const SpecialResortPage({super.key, required this.repository, this.initialCheckIn, this.initialCheckOut, this.initialGuests});
  final ResortRepository repository;
  final DateTime? initialCheckIn;
  final DateTime? initialCheckOut;
  final int? initialGuests;

  @override
  State<SpecialResortPage> createState() => _SpecialResortPageState();
}

class _SpecialResortPageState extends State<SpecialResortPage> {
  static DateTime _tomorrow() {
    final now = DateTime.now();
    return DateTime(now.year, now.month, now.day).add(const Duration(days: 1));
  }

  late DateTime _checkIn = (widget.initialCheckIn != null && !widget.initialCheckIn!.isBefore(_tomorrow()))
      ? widget.initialCheckIn!
      : _tomorrow();
  late DateTime _checkOut = widget.initialCheckOut != null && widget.initialCheckOut!.isAfter(_checkIn) ? widget.initialCheckOut! : _checkIn.add(const Duration(days: 1));
  late int _guests = widget.initialGuests ?? 30;
  final _notes = TextEditingController();
  final _pay = ResortPayDraft();
  double _nightly = 0;
  int _unitCount = 0;
  String _gcashName = '';
  String _gcashNumber = '';
  double? _exclusiveRate;
  String _exclusiveTitle = 'Exclusive full resort';
  String _exclusiveDescription = '';
  String _exclusiveInformation = '';
  int _visitorCap = 100;
  List<String> _occasions = const [];
  String _occasion = '';
  bool _agreeTerms = false;
  List<Map<String, dynamic>> _activities = [];
  List<DateTimeRange> _busy = [];
  bool _sending = false;
  bool _showCalendar = false;
  bool _pickingCheckOut = false;
  late DateTime _calendarMonth = DateTime(_checkIn.year, _checkIn.month, 1);
  String? _calendarAlert;

  bool _isBooked(DateTime day) {
    final d = DateTime(day.year, day.month, day.day);
    return _busy.any((range) => !d.isBefore(range.start) && d.isBefore(range.end));
  }

  bool _rangeTaken(DateTime from, DateTime to) {
    for (var d = DateTime(from.year, from.month, from.day); d.isBefore(to); d = d.add(const Duration(days: 1))) {
      if (_isBooked(d)) return true;
    }
    return false;
  }

  @override
  void initState() {
    super.initState();
    widget.repository.paymentInfo().then((info) {
      if (!mounted) return;
      setState(() {
        _gcashName = info['gcash_name']?.toString() ?? '';
        _gcashNumber = info['gcash_number']?.toString() ?? '';
        _pay.applyInfo(info);
        final rate = _number(info['exclusive_nightly_rate']);
        if (rate > 0) _exclusiveRate = rate;
        final title = info['exclusive_title']?.toString().trim() ?? '';
        if (title.isNotEmpty) _exclusiveTitle = title;
        _exclusiveDescription = info['exclusive_description']?.toString().trim() ?? '';
        _exclusiveInformation = info['exclusive_information']?.toString().trim() ?? '';
        final cap = _number(info['visitor_cap']).round();
        if (cap > 0) {
          _visitorCap = cap;
          if (_guests > cap) _guests = cap;
        }
        final occasions = info['occasions'];
        _occasions = occasions is List ? occasions.map((item) => item.toString()).where((item) => item.trim().isNotEmpty).toList() : [];
        final rows = info['activities'];
        _activities = rows is List ? rows.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList() : [];
        final busy = info['exclusive_busy'];
        _busy = busy is List
            ? busy
                .whereType<Map>()
                .map((row) {
                  final start = DateTime.tryParse(row['check_in']?.toString() ?? '');
                  final end = DateTime.tryParse(row['check_out']?.toString() ?? '');
                  if (start == null || end == null) return null;
                  return DateTimeRange(start: start, end: end.isAfter(start) ? end : start.add(const Duration(days: 1)));
                })
                .whereType<DateTimeRange>()
                .toList()
            : [];
        if (_isBooked(_checkIn)) {
          var day = _checkIn;
          for (var i = 0; i < 365 && _isBooked(day); i++) {
            day = day.add(const Duration(days: 1));
          }
          _checkIn = day;
          _checkOut = day.add(const Duration(days: 1));
        }
      });
    }).catchError((_) {});
    widget.repository.units().then((units) {
      if (!mounted) return;
      final open = units.where((unit) => unit['is_available'] == true).toList();
      final total = open.fold<double>(0, (sum, unit) => sum + _number(unit['price_per_night']));
      setState(() {
        _nightly = total;
        _unitCount = open.length;
      });
    }).catchError((_) {});
  }

  @override
  void dispose() {
    _notes.dispose();
    _pay.dispose();
    super.dispose();
  }

  Future<void> _pick(bool checkIn) async {
    final now = DateTime.now();
    final tomorrow = DateTime(now.year, now.month, now.day).add(const Duration(days: 1));
    final minMonth = DateTime(tomorrow.year, tomorrow.month, 1);
    final target = checkIn ? _checkIn : _checkOut;
    final month = DateTime(target.year, target.month, 1);
    setState(() {
      _pickingCheckOut = !checkIn;
      _showCalendar = true;
      _calendarAlert = null;
      _calendarMonth = month.isBefore(minMonth) ? minMonth : month;
    });
  }

  Widget _buildExclusiveCalendar() {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final tomorrow = today.add(const Duration(days: 1));
    final maxDay = DateTime(today.year + 1, today.month, today.day);
    final minMonth = DateTime(tomorrow.year, tomorrow.month, 1);
    final maxMonth = DateTime(maxDay.year, maxDay.month, 1);
    final canPrev = _calendarMonth.isAfter(minMonth);
    final canNext = _calendarMonth.isBefore(maxMonth);
    final monthTitle = DateFormat('MMMM yyyy').format(_calendarMonth);
    final firstWeekday = DateTime(_calendarMonth.year, _calendarMonth.month, 1).weekday % 7;
    final daysInMonth = DateTime(_calendarMonth.year, _calendarMonth.month + 1, 0).day;
    final inDay = DateTime(_checkIn.year, _checkIn.month, _checkIn.day);
    final outDay = DateTime(_checkOut.year, _checkOut.month, _checkOut.day);

    final cells = <Widget>[];
    for (var i = 0; i < firstWeekday; i++) {
      cells.add(const SizedBox.shrink());
    }
    for (var d = 1; d <= daysInMonth; d++) {
      final date = DateTime(_calendarMonth.year, _calendarMonth.month, d);
      final isPast = date.isBefore(tomorrow) || date.isAfter(maxDay);
      final isLockedBeforeIn = !isPast && _pickingCheckOut && !date.isAfter(inDay);
      final isBooked = !isPast && !isLockedBeforeIn && (_pickingCheckOut ? _rangeTaken(inDay, date) : _isBooked(date));
      final isStart = date == inDay;
      final isEnd = date == outDay;
      final isBetween = date.isAfter(inDay) && date.isBefore(outDay);

      Color bgColor = Colors.white;
      Color textColor = ResortTheme.ink;
      Border? border;
      if (isStart || isEnd) {
        bgColor = ResortTheme.navy;
        textColor = Colors.white;
      } else if (isBetween) {
        bgColor = const Color(0xFFE0F2FE);
        textColor = ResortTheme.navyDeep;
      } else if (isBooked) {
        bgColor = const Color(0xFFF1F5F9);
        textColor = const Color(0xFF94A3B8);
        border = Border.all(color: const Color(0xFFE2E8F0));
      } else if (isPast || isLockedBeforeIn) {
        bgColor = const Color(0xFFF8FAFC);
        textColor = const Color(0xFFCBD5E1);
      }

      Widget dayBox = Container(
        margin: const EdgeInsets.all(2),
        decoration: BoxDecoration(
          color: bgColor,
          borderRadius: BorderRadius.circular(10),
          border: border,
        ),
        alignment: Alignment.center,
        child: Stack(
          alignment: Alignment.center,
          children: [
            Text(
              '$d',
              style: TextStyle(
                fontSize: 13,
                fontWeight: (isStart || isEnd) ? FontWeight.w800 : FontWeight.w600,
                color: textColor,
                decoration: isBooked ? TextDecoration.lineThrough : null,
              ),
            ),
            if (isBooked)
              const Positioned(
                right: 3,
                bottom: 2,
                child: Icon(Icons.lock_rounded, size: 10, color: Color(0xFF94A3B8)),
              ),
          ],
        ),
      );

      if (isBooked) {
        dayBox = ImageFiltered(
          imageFilter: ImageFilter.blur(sigmaX: 0.55, sigmaY: 0.55),
          child: Opacity(opacity: 0.52, child: dayBox),
        );
      } else if (isPast || isLockedBeforeIn) {
        dayBox = Opacity(opacity: 0.4, child: dayBox);
      }

      cells.add(
        GestureDetector(
          onTap: () {
            if (isPast || isLockedBeforeIn) return;
            if (isBooked) {
              setState(() {
                _calendarAlert = 'Someone already booked this date, so the full resort is not free. Please choose another date.';
              });
              return;
            }
            setState(() {
              _calendarAlert = null;
              if (_pickingCheckOut) {
                _checkOut = date;
                _showCalendar = false;
              } else {
                _checkIn = date;
                if (!_checkOut.isAfter(_checkIn) || _rangeTaken(_checkIn, _checkOut)) {
                  _checkOut = _checkIn.add(const Duration(days: 1));
                }
                _pickingCheckOut = true;
              }
            });
          },
          child: dayBox,
        ),
      );
    }

    return Container(
      margin: const EdgeInsets.only(top: 12),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: const Color(0xFFF8FAFC),
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: const Color(0xFFBAE6FD), width: 1.4),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  _pickingCheckOut ? 'Choose your check-out date' : 'Choose your check-in date',
                  style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: ResortTheme.navyDeep),
                ),
              ),
              IconButton(
                visualDensity: VisualDensity.compact,
                icon: const Icon(Icons.close_rounded, size: 18, color: ResortTheme.muted),
                onPressed: () => setState(() => _showCalendar = false),
              ),
            ],
          ),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              IconButton(
                visualDensity: VisualDensity.compact,
                onPressed: canPrev ? () => setState(() => _calendarMonth = DateTime(_calendarMonth.year, _calendarMonth.month - 1, 1)) : null,
                icon: const Icon(Icons.chevron_left_rounded),
              ),
              Text(monthTitle, style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w800, color: ResortTheme.navyDeep)),
              IconButton(
                visualDensity: VisualDensity.compact,
                onPressed: canNext
                    ? () => setState(() => _calendarMonth = DateTime(_calendarMonth.year, _calendarMonth.month + 1, 1))
                    : null,
                icon: const Icon(Icons.chevron_right_rounded),
              ),
            ],
          ),
          const Padding(
            padding: EdgeInsets.only(bottom: 6),
            child: Text(
              'Online bookings open from tomorrow up to 1 year in advance.',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 11, color: ResortTheme.muted, fontWeight: FontWeight.w600),
            ),
          ),
          const SizedBox(height: 4),
          Row(
            children: [
              for (final dow in const ['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'])
                Expanded(
                  child: Text(dow, textAlign: TextAlign.center, style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w800, color: ResortTheme.soft)),
                ),
            ],
          ),
          const SizedBox(height: 6),
          GridView.count(
            crossAxisCount: 7,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            childAspectRatio: 1.05,
            children: cells,
          ),
          if (_calendarAlert != null) ...[
            const SizedBox(height: 10),
            Container(
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                color: const Color(0xFFFEF2F2),
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: const Color(0xFFFECACA)),
              ),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Icon(Icons.lock_rounded, size: 16, color: Color(0xFFDC2626)),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(_calendarAlert!, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Color(0xFF991B1B), height: 1.4)),
                  ),
                ],
              ),
            ),
          ],
          const SizedBox(height: 10),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Container(width: 12, height: 12, decoration: BoxDecoration(color: const Color(0xFFE2E8F0), borderRadius: BorderRadius.circular(3))),
                  const SizedBox(width: 5),
                  const Text('Already booked (blurred)', style: TextStyle(fontSize: 11.5, color: ResortTheme.muted, fontWeight: FontWeight.w600)),
                ],
              ),
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Container(width: 12, height: 12, decoration: BoxDecoration(color: ResortTheme.navy, borderRadius: BorderRadius.circular(3))),
                  const SizedBox(width: 5),
                  const Text('Your dates', style: TextStyle(fontSize: 11.5, color: ResortTheme.muted, fontWeight: FontWeight.w600)),
                ],
              ),
            ],
          ),
        ],
      ),
    );
  }

  Future<void> _submit() async {
    if (_notes.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Tell us about the event so the resort can review the request.')));
      return;
    }
    if (!_agreeTerms) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Please agree to the Terms & Conditions to continue.')));
      return;
    }
    final problem = _pay.validate();
    if (problem != null) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(problem)));
      return;
    }
    if (_rangeTaken(_checkIn, _checkOut)) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Those dates already have a booking. Choose other dates.')));
      return;
    }
    setState(() => _sending = true);
    try {
      final result = await widget.repository.requestSpecialResort(
        checkIn: _checkIn,
        checkOut: _checkOut,
        guests: _guests,
        paymentMethod: _pay.method,
        notes: _occasion.isEmpty ? _notes.text.trim() : 'Occasion: $_occasion\n\n${_notes.text.trim()}',
        paymentPlan: _pay.online ? _pay.plan : 'full',
        gcashMethod: _pay.gcashMethod,
        cardLastFour: _pay.method == 'card' ? _pay.cardLastFour : null,
        referenceNumber: _pay.referenceNumber.text.trim(),
        proofPath: _pay.receiptPath,
        agreeTerms: _agreeTerms,
      );
      if (!mounted) return;
      await continueAfterBooking(
        context,
        widget.repository,
        result,
        doneTitle: 'Request sent',
        doneMessage: 'Exclusive booking {ref} is waiting for management to confirm the full resort.',
      );
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final nights = _checkOut.difference(DateTime(_checkIn.year, _checkIn.month, _checkIn.day)).inDays;
    final safeNights = nights < 1 ? 1 : nights;
    final nightly = (_exclusiveRate != null && _exclusiveRate! > 0) ? _exclusiveRate! : _nightly;
    final total = nightly * safeNights;
    return WebPage(
      active: 'booking',
      title: 'Exclusive booking',
      bottomBar: ActionBar(
        label: 'Exclusive rate · $safeNights night${safeNights == 1 ? '' : 's'}',
        value: _nightly == 0 && _exclusiveRate == null ? '—' : _money.format(total),
        button: Pill(
          label: _sending ? 'Sending…' : 'Request reservation',
          tone: PillTone.sand,
          expand: true,
          onTap: _sending ? null : _submit,
        ),
      ),
      children: [
        PageBanner(
          eyebrow: 'Exclusive reservation',
          title: _exclusiveTitle,
          lead: _exclusiveDescription.isEmpty ? 'Book the entire Talisay Beach Resort (${_unitCount == 1 ? '1 unit' : '$_unitCount units'}) for private events.' : _exclusiveDescription,
        ),
        WebSection(
          top: 26,
          bottom: 96,
          children: [_exclusiveForm(total: total)],
        ),
      ],
    );
  }

  Widget _freeActivities() {
    final titles = _activities.map((row) => row['title']?.toString().trim() ?? '').where((title) => title.isNotEmpty).toList();
    final names = titles.length <= 1 ? titles.join() : '${titles.sublist(0, titles.length - 1).join(', ')} and ${titles.last}';
    final heading = titles.isEmpty ? 'Activities are free' : (titles.length == 1 ? 'The activity is free' : 'All ${titles.length} activities are free');
    final body = titles.isEmpty
        ? 'No activities are open right now. Any activity added later is free on an exclusive booking.'
        : '$names ${titles.length == 1 ? 'is' : 'are'} booked for your whole group automatically at no extra cost. You only pay for the rooms and cottages.';
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(color: const Color(0xFFECFDF5), borderRadius: BorderRadius.circular(14), border: Border.all(color: const Color(0xFFA7F3D0))),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(Icons.card_giftcard, color: Color(0xFF065F46), size: 20),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(heading, style: const TextStyle(fontWeight: FontWeight.w800, color: Color(0xFF064E3B))),
                const SizedBox(height: 2),
                Text(body, style: const TextStyle(fontSize: 13, height: 1.5, color: Color(0xFF065F46))),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _exclusiveForm({required double total}) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (_exclusiveInformation.isNotEmpty) ...[
          WebCard(color: ResortTheme.paper, child: Text(_exclusiveInformation, style: const TextStyle(fontSize: 14, height: 1.6, color: ResortTheme.muted))),
          const SizedBox(height: 22),
        ],
        const SectionLabel('Your event'),
        const SectionTitle('Dates and guests', size: 26),
        const SizedBox(height: 16),
        Row(
          children: [
            Expanded(child: _DateBox(label: 'Check-in Date', value: _day.format(_checkIn), onTap: () => _pick(true))),
            const SizedBox(width: 10),
            Expanded(child: _DateBox(label: 'Check-out Date', value: _day.format(_checkOut), onTap: () => _pick(false))),
          ],
        ),
        if (_showCalendar) _buildExclusiveCalendar(),
        const SizedBox(height: 12),
        Text('Estimated Guest Count (Up to $_visitorCap guests)', style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800)),
        Row(
          children: [
            IconButton(onPressed: _guests > 1 ? () => setState(() => _guests--) : null, icon: const Icon(Icons.remove_circle_outline)),
            Text('$_guests', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
            IconButton(onPressed: _guests < _visitorCap ? () => setState(() => _guests++) : null, icon: const Icon(Icons.add_circle_outline)),
          ],
        ),
        const SizedBox(height: 12),
        if (_occasions.isNotEmpty) ...[
          DropdownButtonFormField<String>(
            initialValue: _occasion.isEmpty ? null : _occasion,
            decoration: const InputDecoration(labelText: 'What is this booking for?'),
            items: [for (final choice in _occasions) DropdownMenuItem(value: choice, child: Text(choice))],
            onChanged: (value) => setState(() => _occasion = value ?? ''),
          ),
          const SizedBox(height: 12),
        ],
        TextField(
          controller: _notes,
          maxLines: 3,
          onChanged: (_) => setState(() {}),
          decoration: const InputDecoration(
            label: Text.rich(TextSpan(children: [
              TextSpan(text: 'Event details '),
              TextSpan(text: '*', style: TextStyle(color: Color(0xFFDC2626), fontWeight: FontWeight.w800)),
            ])),
            hintText: 'Schedule, setup, food, or anything the group needs.',
          ),
        ),
        const SizedBox(height: 16),
        _freeActivities(),
        const SizedBox(height: 16),
        ResortPaymentFields(draft: _pay, stayTotal: total, onChanged: () => setState(() {}), gcashName: _gcashName, gcashNumber: _gcashNumber),
        const SizedBox(height: 14),
        InkWell(
          onTap: () => setState(() => _agreeTerms = !_agreeTerms),
          borderRadius: BorderRadius.circular(12),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Checkbox(
                value: _agreeTerms,
                onChanged: (value) => setState(() => _agreeTerms = value ?? false),
                materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
              ),
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.only(top: 10),
                  child: Wrap(
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      const Text('I agree to the ', style: TextStyle(fontSize: 13, height: 1.4, color: ResortTheme.ink)),
                      GestureDetector(
                        onTap: () => openSection(context, 'terms'),
                        child: const Text('Terms & Conditions', style: TextStyle(fontSize: 13, height: 1.4, fontWeight: FontWeight.w800, color: ResortTheme.ocean600, decoration: TextDecoration.underline)),
                      ),
                      const Text(', including cancellation and refund rules. *', style: TextStyle(fontSize: 13, height: 1.4, color: ResortTheme.ink)),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 14),
        Text(
          'The total below includes all $_unitCount open ${_unitCount == 1 ? 'room or cottage' : 'rooms and cottages'}. Activities are free.',
          textAlign: TextAlign.center,
          style: const TextStyle(fontSize: 12.5, color: ResortTheme.soft),
        ),
      ],
    );
  }
}

class _DateBox extends StatelessWidget {
  const _DateBox({required this.label, required this.value, required this.onTap});
  final String label;
  final String value;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.white,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16), side: const BorderSide(color: Color(0xFFE2E8F0))),
      child: InkWell(
        onTap: onTap,
        customBorder: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
          child: Row(
            children: [
              const Icon(Icons.calendar_month_outlined, size: 19, color: ResortTheme.azure),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(label.toUpperCase(), style: const TextStyle(fontSize: 10, letterSpacing: 0.5, fontWeight: FontWeight.w700, color: ResortTheme.soft)),
                    const SizedBox(height: 3),
                    Text(value, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 13.5, color: ResortTheme.ink)),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class TripsPage extends StatefulWidget {
  const TripsPage({super.key, required this.repository});
  final ResortRepository repository;

  @override
  State<TripsPage> createState() => _TripsPageState();
}

class _TripsPageState extends State<TripsPage> {
  late Future<List<Map<String, dynamic>>> _trips = widget.repository.bookings();
  Timer? _live;

  @override
  void initState() {
    super.initState();
    _live = Timer.periodic(const Duration(seconds: 3), (_) => _reloadQuiet());
  }

  @override
  void dispose() {
    _live?.cancel();
    super.dispose();
  }

  String _stamp = '';
  int _liveTick = 0;

  void _reload() => setState(() {
        _trips = widget.repository.bookings();
      });

  Future<void> _reloadQuiet() async {
    try {
      final pulse = await widget.repository.realtimePulse();
      final tick = int.tryParse('${pulse['tick']}') ?? 0;
      if (_liveTick > 0 && tick > 0 && tick == _liveTick) return;
      if (tick > 0) _liveTick = tick;

      final next = await widget.repository.bookings();
      if (!mounted) return;
      final stamp = next.map((trip) {
        final pay = trip['payment'] is Map ? Map<String, dynamic>.from(trip['payment'] as Map) : const <String, dynamic>{};
        final state = trip['payment_state'] is Map ? Map<String, dynamic>.from(trip['payment_state'] as Map) : const <String, dynamic>{};
        final hold = trip['hold_countdown'] is Map ? trip['hold_countdown']['remaining_seconds'] : '';
        final ext = trip['extensions'] is List ? (trip['extensions'] as List).map((row) => '${row is Map ? row['id'] : ''}:${row is Map ? row['status'] : ''}').join(',') : '';
        final sched = trip['schedule_requests'] is List ? (trip['schedule_requests'] as List).map((row) => '${row is Map ? row['id'] : ''}:${row is Map ? row['status'] : ''}').join(',') : '';
        return '${trip['id']}:${trip['status']}:${pay['status']}:${state['step']}:${trip['admin_approval_status']}:$hold:$ext:$sched:${trip['eligible_extend']}';
      }).join('|');
      if (stamp == _stamp) return;
      _stamp = stamp;
      setState(() {
        _trips = Future.value(next);
      });
    } catch (_) {}
  }

  Future<void> _changeUnit(Map<String, dynamic> trip) async {
    final units = await widget.repository.units();
    if (!mounted) return;
    final currentId = trip['accommodation_unit_id'];
    final choices = units.where((unit) => unit['id'] != currentId && unit['is_available'] == true).toList();
    if (choices.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('No other room or cottage is available.')));
      return;
    }
    int selected = (choices.first['id'] as num).toInt();
    String paymentTiming = 'pay_now';
    final notes = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Change room or cottage'),
        content: StatefulBuilder(
          builder: (context, setLocal) => Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              DropdownButtonFormField<int>(
                initialValue: selected,
                items: [
                  for (final unit in choices) DropdownMenuItem(value: (unit['id'] as num).toInt(), child: Text('${unit['unit_number']} · ${_money.format(_number(unit['price_per_night']))}${unitRatePeriodShort(unit)}')),
                ],
                onChanged: (value) => setLocal(() => selected = value ?? selected),
              ),
              const SizedBox(height: 12),
              const Text('Payment option (if balance is due)', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: ResortTheme.navy)),
              const SizedBox(height: 6),
              Row(
                children: [
                  Expanded(
                    child: ChoiceChip(
                      label: const Text('Pay Now'),
                      selected: paymentTiming == 'pay_now',
                      onSelected: (_) => setLocal(() => paymentTiming = 'pay_now'),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: ChoiceChip(
                      label: const Text('Pay Later'),
                      selected: paymentTiming == 'pay_later',
                      onSelected: (_) => setLocal(() => paymentTiming = 'pay_later'),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 4),
              Text(
                paymentTiming == 'pay_later'
                    ? 'Confirm changes now and settle any balance at the resort front desk.'
                    : 'Pay any additional balance online via Card, GCash, or GoTyme.',
                style: const TextStyle(fontSize: 11.5, color: ResortTheme.muted),
              ),
              const SizedBox(height: 8),
              TextField(controller: notes, decoration: const InputDecoration(labelText: 'Modification note (optional)')),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: Text(paymentTiming == 'pay_later' ? 'Confirm (Pay Later)' : 'Confirm Change')),
        ],
      ),
    );
    if (confirmed != true) {
      notes.dispose();
      return;
    }
    try {
      final result = await widget.repository.modifyBooking(
        bookingId: (trip['id'] as num).toInt(),
        unitId: selected,
        notes: notes.text,
        paymentTiming: paymentTiming,
      );
      notes.dispose();
      if (mounted) {
        final msg = result['message']?.toString() ?? 'Room or cottage updated.';
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
        final diff = _number(result['price_diff']);
        final updatedBooking = result['booking'];
        if (paymentTiming == 'pay_now' && diff > 0 && updatedBooking is Map) {
          await openTripPayment(context, widget.repository, Map<String, dynamic>.from(updatedBooking));
        }
        _reload();
      }
    } on ApiException catch (error) {
      notes.dispose();
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  Future<void> _payment(Map<String, dynamic> trip) async {
    final changed = await openTripPayment(context, widget.repository, trip);
    if (changed && mounted) _reload();
  }

  Future<void> _cancelTrip(Map<String, dynamic> trip) async {
    String note = 'This releases the room or cottage for other guests.';
    try {
      final preview = await widget.repository.cancellationPreview((trip['id'] as num).toInt());
      if (preview.isNotEmpty) note = preview;
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
      return;
    }
    if (!mounted) return;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text('Cancel ${trip['reference_no'] ?? 'reservation'}'),
        content: Text(note),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Keep booking')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Cancel reservation')),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    try {
      final message = await widget.repository.cancelBooking((trip['id'] as num).toInt(), '');
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
      _reload();
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  Future<void> _extendTrip(Map<String, dynamic> trip) async {
    final changed = await showExtendStaySheet(context: context, repository: widget.repository, trip: trip);
    if (changed && mounted) _reload();
  }

  Future<void> _cancelExtension(Map<String, dynamic> extension) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Cancel extension'),
        content: const Text('Cancel this extension request?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Keep')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Cancel request')),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    try {
      final message = await widget.repository.cancelExtension((extension['id'] as num).toInt());
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
      _reload();
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  Future<void> _cancelSchedule(Map<String, dynamic> schedule) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Cancel schedule request'),
        content: const Text('Cancel this early check-in or late check-out request?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Keep')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Cancel request')),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    try {
      final message = await widget.repository.cancelScheduleRequest((schedule['id'] as num).toInt());
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
      _reload();
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  Future<void> _payCharge(Map<String, dynamic>? payment) async {
    final changed = await openChargePayment(context, widget.repository, payment);
    if (changed && mounted) _reload();
  }

  @override
  Widget build(BuildContext context) {
    return WebPage(
      title: 'My bookings',
      background: ResortTheme.paper,
      onRefresh: () async {
        _reload();
        await _trips;
      },
      children: [
        WebSection(
          top: 12,
          bottom: 44,
          children: [
            Text('Pay, change a room, or extend a stay — same bookings the desk sees.', style: copyStyle),
            const SizedBox(height: 14),
            Wrap(
              spacing: 10,
              runSpacing: 10,
              children: [
                Pill(label: 'New reservation', icon: Icons.add_circle_outline, tone: PillTone.navy, dense: true, onTap: () => openSection(context, 'booking')),
                Pill(label: 'Book the full resort', icon: Icons.auto_awesome, tone: PillTone.sand, dense: true, onTap: () => openSection(context, 'exclusive')),
              ],
            ),
            const SizedBox(height: 20),
            FutureBuilder<List<Map<String, dynamic>>>(
              future: _trips,
              builder: (context, snapshot) {
                if (snapshot.hasError) return EmptyNote(snapshot.error.toString(), icon: Icons.wifi_off);
                if (snapshot.connectionState != ConnectionState.done) return const LoadingBlock(height: 240);
                final trips = snapshot.data ?? [];
                if (trips.isEmpty) {
                  return const EmptyNote('No reservations yet. When you book a room, cottage, or the whole resort, it shows up here.', icon: Icons.luggage_outlined);
                }
                return Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    SectionLabel('${trips.length} ${trips.length == 1 ? 'reservation' : 'reservations'}'),
                    for (final trip in trips) ...[
                      _ReservationCard(
                        trip: trip,
                        onOpen: () async {
                          final changed = await Navigator.push<bool>(
                              context,
                              MaterialPageRoute(
                                builder: (_) => TripPage(repository: widget.repository, trip: trip),
                              ));
                          if (changed == true && mounted) _reload();
                        },
                        onChangeUnit: () => _changeUnit(trip),
                        onExtend: () => _extendTrip(trip),
                        onPayment: () => _payment(trip),
                        onReceipt: () => _openReceipt(trip),
                        onCancel: () => _cancelTrip(trip),
                        onCancelExtension: _cancelExtension,
                        onCancelSchedule: _cancelSchedule,
                        onPayCharge: _payCharge,
                        onEarlyCheckIn: () => _scheduleRequest(trip, 'early_check_in'),
                        onLateCheckOut: () => _scheduleRequest(trip, 'late_check_out'),
                        onHousekeeping: () async {
                          final ok = await showHousekeepingRequestSheet(
                            context: context,
                            repository: widget.repository,
                            trip: trip,
                          );
                          if (ok && mounted) _reload();
                        },
                      ),
                      const SizedBox(height: 16),
                    ],
                  ],
                );
              },
            ),
          ],
        ),
      ],
    );
  }

  Future<void> _openReceipt(Map<String, dynamic> trip) async {
    final id = (trip['id'] as num?)?.toInt();
    if (id == null) return;
    try {
      final opened = await widget.repository.openBookingReceipt(id);
      if (!opened && mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Could not open the receipt.')));
      }
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Could not open the receipt.')));
    }
  }

  Future<void> _scheduleRequest(Map<String, dynamic> trip, String requestType) async {
    final ok = await showScheduleRequestSheet(
      context: context,
      repository: widget.repository,
      trip: trip,
      requestType: requestType,
    );
    if (ok && mounted) _reload();
  }
}

class _ReservationCard extends StatelessWidget {
  const _ReservationCard({
    required this.trip,
    required this.onOpen,
    required this.onChangeUnit,
    required this.onExtend,
    required this.onPayment,
    required this.onReceipt,
    required this.onCancel,
    required this.onCancelExtension,
    required this.onCancelSchedule,
    required this.onPayCharge,
    required this.onEarlyCheckIn,
    required this.onLateCheckOut,
    required this.onHousekeeping,
  });

  final Map<String, dynamic> trip;
  final VoidCallback onOpen;
  final VoidCallback onChangeUnit;
  final VoidCallback onExtend;
  final VoidCallback onPayment;
  final VoidCallback onReceipt;
  final VoidCallback onCancel;
  final Future<void> Function(Map<String, dynamic> extension) onCancelExtension;
  final Future<void> Function(Map<String, dynamic> schedule) onCancelSchedule;
  final Future<void> Function(Map<String, dynamic>? payment) onPayCharge;
  final VoidCallback onEarlyCheckIn;
  final VoidCallback onLateCheckOut;
  final VoidCallback onHousekeeping;

  @override
  Widget build(BuildContext context) {
    final exclusive = trip['booking_type'] == 'special_resort';
    final unitMap = trip['accommodation_unit'] is Map ? Map<String, dynamic>.from(trip['accommodation_unit'] as Map) : null;
    final unit = exclusive ? 'Exclusive Full-Resort Private Reservation' : (unitMap?['unit_number']?.toString() ?? 'Room / Cottage Reservation');
    final kind = exclusive ? '' : '${_variantLabel(unitMap?['variant'])} ${_title(unitMap?['unit_type'])}'.trim();
    final status = trip['status']?.toString() ?? '';
    final payment = trip['payment'] is Map ? Map<String, dynamic>.from(trip['payment'] as Map) : null;
    final payState = trip['payment_state'] is Map ? Map<String, dynamic>.from(trip['payment_state'] as Map) : const <String, dynamic>{};
    final method = payState['method_name']?.toString() ?? payment?['gateway']?.toString() ?? '';
    final hourly = trip['stay_type'] == 'hour';
    final canChange = !exclusive && ['paid', 'checked_in'].contains(status);
    final canCancel = status == 'pending' || status == 'paid';
    final canExtend = trip['eligible_extend'] == true;
    final canEarly = trip['eligible_early_check_in'] == true;
    final canLate = trip['eligible_late_check_out'] == true;
    final canHousekeeping = _canRequestHousekeeping(trip);
    final isDone = ['checked_out', 'completed'].contains(status);
    final canReview = isDone && trip['review'] == null;
    final hasReview = isDone && trip['review'] is Map;
    final step = payState['step']?.toString() ?? '';
    final hold = trip['hold_countdown'] is Map ? Map<String, dynamic>.from(trip['hold_countdown'] as Map) : null;
    final holdSeconds = (hold?['remaining_seconds'] as num?)?.toInt() ?? 0;
    final showHold = status == 'pending' && hold != null && holdSeconds > 0 && step != 'cash';
    final amount = _money.format(_number(payment?['amount']));
    final channel = (payState['channel'] ?? '').toString().replaceAll('_', ' ');

    return Container(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(22),
        boxShadow: const [BoxShadow(color: Color(0x12082F49), blurRadius: 26, offset: Offset(0, 12))],
      ),
      child: Material(
        color: Colors.white,
        borderRadius: BorderRadius.circular(22),
        child: InkWell(
          onTap: onOpen,
          borderRadius: BorderRadius.circular(22),
          child: Container(
            padding: const EdgeInsets.all(20),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(22),
              border: Border.all(color: ResortTheme.line),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                      decoration: BoxDecoration(color: ResortTheme.ocean50, borderRadius: BorderRadius.circular(6), border: Border.all(color: const Color(0xFFBAE6FD))),
                      child: Text(trip['reference_no']?.toString() ?? 'Reservation', style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: ResortTheme.ocean900)),
                    ),
                    _StatusPill(status: status),
                    if (showHold) HoldCountdownPill(countdown: hold),
                    if (method.isNotEmpty)
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(color: const Color(0xFFF1F5F9), borderRadius: BorderRadius.circular(6), border: Border.all(color: const Color(0xFFE2E8F0))),
                        child: Text(method, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: ResortTheme.muted)),
                      ),
                  ],
                ),
                const SizedBox(height: 12),
                Text(unit, style: ResortTheme.title(19)),
                if (kind.isNotEmpty) Text(kind, style: const TextStyle(fontSize: 12.5, color: ResortTheme.azure, fontWeight: FontWeight.w700)),
                StayRequestSections(
                  trip: trip,
                  onCancelExtension: onCancelExtension,
                  onCancelSchedule: onCancelSchedule,
                  onPay: onPayCharge,
                ),
                const SizedBox(height: 10),
                _Fact(
                  icon: Icons.calendar_month_outlined,
                  text: hourly
                      ? '${_stayDate(trip['check_in_date'] ?? trip['booking_date'])} · ${trip['time_slot'] ?? 'Hourly stay'}'
                      : '${_stayDate(trip['check_in_date'] ?? trip['booking_date'])} to ${_stayDate(trip['check_out_date'])}',
                ),
                const SizedBox(height: 4),
                _Fact(icon: Icons.people_outline, text: '${trip['guests_count']} ${trip['guests_count'] == 1 ? 'guest' : 'guests'}'),
                const SizedBox(height: 12),
                const Divider(height: 1, color: ResortTheme.line),
                const SizedBox(height: 12),
                Row(
                  children: [
                    const Expanded(child: Text('TOTAL COST', style: TextStyle(fontSize: 11, letterSpacing: 1.2, color: ResortTheme.soft, fontWeight: FontWeight.w700))),
                    Text(_money.format(_number(trip['total_amount'])), style: ResortTheme.title(21, color: ResortTheme.navy)),
                  ],
                ),
                if (step == 'send_again' && (payState['rejected_reason'] ?? '').toString().trim().isNotEmpty) ...[
                  const SizedBox(height: 8),
                  Container(
                    width: double.infinity,
                    padding: const EdgeInsets.all(10),
                    decoration: BoxDecoration(color: const Color(0xFFFEF2F2), borderRadius: BorderRadius.circular(12), border: Border.all(color: const Color(0xFFFECACA))),
                    child: Text('Payment not accepted: ${payState['rejected_reason']}', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: Color(0xFF991B1B))),
                  ),
                ],
                const SizedBox(height: 10),
                if (step == 'pay_now' || step == 'confirm' || step == 'send_proof' || step == 'send_again') ...[
                  SizedBox(
                    width: double.infinity,
                    child: Pill(
                      label: switch (step) {
                        'pay_now' => 'Pay now · $amount',
                        'confirm' => 'Send reference & receipt',
                        'send_again' => 'Payment not accepted · Send again',
                        _ => (payment?['gateway'] == 'gcash') ? 'Pay with GCash QR · $amount' : 'Send payment proof',
                      },
                      tone: step == 'send_again' ? PillTone.danger : PillTone.sand,
                      expand: true,
                      dense: true,
                      onTap: onPayment,
                    ),
                  ),
                  const SizedBox(height: 8),
                ],
                if (step == 'checking') ...[
                  const SizedBox(
                    width: double.infinity,
                    child: _MiniButton(label: 'Waiting for admin approval', color: Color(0xFF065F46), background: Color(0xFFECFDF5), border: Color(0xFFA7F3D0)),
                  ),
                  const SizedBox(height: 8),
                ],
                if (step == 'paid' && payState['via_xendit'] == true) ...[
                  SizedBox(
                    width: double.infinity,
                    child: _MiniButton(label: 'Paid online${channel.isEmpty ? '' : ' · $channel'}', color: const Color(0xFF065F46), background: const Color(0xFFECFDF5), border: const Color(0xFFA7F3D0)),
                  ),
                  const SizedBox(height: 8),
                ],
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    StayActionChip(label: 'View receipt', icon: Icons.picture_as_pdf_outlined, onTap: onReceipt),
                    if (canReview) StayActionChip(label: 'Write a review', icon: Icons.star_rounded, onTap: () => openSection(context, 'my-reviews')),
                    if (hasReview) StayActionChip(label: 'Reviewed (${trip['review']['rating'] ?? 5}/5)', icon: Icons.star_rounded, onTap: () => openSection(context, 'my-reviews')),
                    if (canChange) StayActionChip(label: 'Modify', icon: Icons.swap_horiz, onTap: onChangeUnit),
                    if (canExtend) StayActionChip(label: 'Extend', icon: Icons.event_available_outlined, onTap: onExtend),
                    if (canEarly) StayActionChip(label: 'Early check-in', icon: Icons.login, onTap: onEarlyCheckIn),
                    if (canLate) StayActionChip(label: 'Late check-out', icon: Icons.logout, onTap: onLateCheckOut),
                    if (canHousekeeping) StayActionChip(label: 'Request housekeeping', icon: Icons.cleaning_services_outlined, emerald: true, onTap: onHousekeeping),
                    if (canCancel) StayActionChip(label: 'Cancel', icon: Icons.cancel_outlined, muted: true, onTap: onCancel),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

bool _canRequestHousekeeping(Map<String, dynamic> trip) => false;

/// Pay now opens Xendit first; every other payment step goes to the confirm screen.
Future<bool> openTripPayment(BuildContext context, ResortRepository repository, Map<String, dynamic> trip) async {
  final payment = trip['payment'];
  if (payment is! Map || payment['id'] == null) return false;
  final paymentId = (payment['id'] as num).toInt();
  final state = trip['payment_state'] is Map ? trip['payment_state'] as Map : const {};
  if (state['step'] == 'pay_now') return payNow(context, repository, paymentId);
  final changed = await Navigator.push<bool>(
    context,
    MaterialPageRoute(builder: (_) => ConfirmPaymentPage(repository: repository, paymentId: paymentId)),
  );
  return changed ?? false;
}

class _StatusPill extends StatelessWidget {
  const _StatusPill({required this.status});
  final String status;

  @override
  Widget build(BuildContext context) {
    final colors = switch (status) {
      'pending' => (const Color(0xFFFEF3C7), const Color(0xFF92400E), const Color(0xFFFDE68A)),
      'paid' => (const Color(0xFFECFDF5), const Color(0xFF065F46), const Color(0xFFA7F3D0)),
      'checked_in' => (const Color(0xFFF0F9FF), const Color(0xFF075985), const Color(0xFFBAE6FD)),
      'cancelled' => (const Color(0xFFFEF2F2), const Color(0xFF991B1B), const Color(0xFFFECACA)),
      'expired' => (const Color(0xFFF1F5F9), const Color(0xFF64748B), const Color(0xFFCBD5E1)),
      _ => (const Color(0xFFF1F5F9), const Color(0xFF334155), const Color(0xFFE2E8F0)),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(color: colors.$1, borderRadius: BorderRadius.circular(20), border: Border.all(color: colors.$3)),
      child: Text(status.replaceAll('_', ' ').toUpperCase(), style: TextStyle(fontSize: 10, fontWeight: FontWeight.w800, letterSpacing: 0.4, color: colors.$2)),
    );
  }
}

class _MiniButton extends StatelessWidget {
  const _MiniButton({required this.label, required this.color, required this.background, required this.border});
  final String label;
  final Color color;
  final Color background;
  final Color border;

  @override
  Widget build(BuildContext context) {
    return Container(
      alignment: Alignment.center,
      constraints: const BoxConstraints(minHeight: 44),
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: border),
      ),
      child: Text(label, textAlign: TextAlign.center, style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: color)),
    );
  }
}

class TripPage extends StatefulWidget {
  const TripPage({super.key, required this.repository, required this.trip});
  final ResortRepository repository;
  final Map<String, dynamic> trip;

  @override
  State<TripPage> createState() => _TripPageState();
}

class _TripPageState extends State<TripPage> {
  final _reason = TextEditingController();
  bool _busy = false;
  late Map<String, dynamic> _trip = Map<String, dynamic>.from(widget.trip);

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  Future<void> _refreshTrip() async {
    try {
      final rows = await widget.repository.bookings();
      final id = (widget.trip['id'] as num).toInt();
      for (final row in rows) {
        if ((row['id'] as num?)?.toInt() == id) {
          if (mounted) setState(() => _trip = row);
          return;
        }
      }
    } catch (_) {}
  }

  Future<void> _cancel() async {
    setState(() => _busy = true);
    String note = 'This releases the room or cottage for other guests.';
    try {
      final preview = await widget.repository.cancellationPreview((_trip['id'] as num).toInt());
      if (preview.isNotEmpty) note = preview;
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
      if (mounted) setState(() => _busy = false);
      return;
    }
    if (!mounted) return;
    setState(() => _busy = false);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Cancel reservation'),
        content: Text(note),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Keep booking')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Cancel reservation')),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    setState(() => _busy = true);
    try {
      final message = await widget.repository.cancelBooking((_trip['id'] as num).toInt(), _reason.text.trim());
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
      Navigator.pop(context, true);
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _payment() async {
    final changed = await openTripPayment(context, widget.repository, _trip);
    if (changed && mounted) Navigator.pop(context, true);
  }

  Future<void> _openReceipt(int bookingId) async {
    try {
      final opened = await widget.repository.openBookingReceipt(bookingId);
      if (!opened && mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Could not open the receipt.')));
      }
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Could not open the receipt.')));
    }
  }

  Future<void> _modify() async {
    final units = await widget.repository.units();
    if (!mounted) return;
    final currentId = _trip['accommodation_unit_id'];
    final choices = units.where((unit) => unit['id'] != currentId && unit['is_available'] == true).toList();
    if (choices.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('No other room or cottage is available.')));
      return;
    }
    int selected = (choices.first['id'] as num).toInt();
    String paymentTiming = 'pay_now';
    final notes = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Change room or cottage'),
        content: StatefulBuilder(
          builder: (context, setLocal) => Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              DropdownButtonFormField<int>(
                initialValue: selected,
                items: [
                  for (final unit in choices) DropdownMenuItem(value: (unit['id'] as num).toInt(), child: Text('${unit['unit_number']} · ${_money.format(_number(unit['price_per_night']))}${unitRatePeriodShort(unit)}')),
                ],
                onChanged: (value) => setLocal(() => selected = value ?? selected),
              ),
              const SizedBox(height: 12),
              const Text('Payment option (if balance is due)', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: ResortTheme.navy)),
              const SizedBox(height: 6),
              Row(
                children: [
                  Expanded(
                    child: ChoiceChip(
                      label: const Text('Pay Now'),
                      selected: paymentTiming == 'pay_now',
                      onSelected: (_) => setLocal(() => paymentTiming = 'pay_now'),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: ChoiceChip(
                      label: const Text('Pay Later'),
                      selected: paymentTiming == 'pay_later',
                      onSelected: (_) => setLocal(() => paymentTiming = 'pay_later'),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 4),
              Text(
                paymentTiming == 'pay_later'
                    ? 'Confirm changes now and settle any balance at the resort front desk.'
                    : 'Pay any additional balance online via Card, GCash, or GoTyme.',
                style: const TextStyle(fontSize: 11.5, color: ResortTheme.muted),
              ),
              const SizedBox(height: 8),
              TextField(controller: notes, decoration: const InputDecoration(labelText: 'Modification note (optional)')),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: Text(paymentTiming == 'pay_later' ? 'Confirm (Pay Later)' : 'Confirm Change')),
        ],
      ),
    );
    if (confirmed != true) {
      notes.dispose();
      return;
    }
    setState(() => _busy = true);
    try {
      final result = await widget.repository.modifyBooking(
        bookingId: (_trip['id'] as num).toInt(),
        unitId: selected,
        notes: notes.text,
        paymentTiming: paymentTiming,
      );
      notes.dispose();
      final diff = _number(result['price_diff']);
      final updatedBooking = result['booking'];
      if (mounted && paymentTiming == 'pay_now' && diff > 0 && updatedBooking is Map) {
        await openTripPayment(context, widget.repository, Map<String, dynamic>.from(updatedBooking));
      }
      if (mounted) Navigator.pop(context, true);
    } on ApiException catch (error) {
      notes.dispose();
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _extend() async {
    final changed = await showExtendStaySheet(context: context, repository: widget.repository, trip: _trip);
    if (changed && mounted) {
      await _refreshTrip();
      if (mounted) Navigator.pop(context, true);
    }
  }

  Future<void> _scheduleRequest(String requestType) async {
    final changed = await showScheduleRequestSheet(
      context: context,
      repository: widget.repository,
      trip: _trip,
      requestType: requestType,
    );
    if (changed && mounted) {
      await _refreshTrip();
      if (mounted) Navigator.pop(context, true);
    }
  }

  Future<void> _cancelExtension(Map<String, dynamic> extension) async {
    try {
      final message = await widget.repository.cancelExtension((extension['id'] as num).toInt());
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
      await _refreshTrip();
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  Future<void> _cancelSchedule(Map<String, dynamic> schedule) async {
    try {
      final message = await widget.repository.cancelScheduleRequest((schedule['id'] as num).toInt());
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
      await _refreshTrip();
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  Future<void> _payCharge(Map<String, dynamic>? payment) async {
    final changed = await openChargePayment(context, widget.repository, payment);
    if (changed && mounted) {
      await _refreshTrip();
      if (mounted) Navigator.pop(context, true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final trip = _trip;
    final exclusive = trip['booking_type'] == 'special_resort';
    final unit = exclusive ? 'Exclusive Full-Resort Private Reservation' : (trip['accommodation_unit'] is Map ? trip['accommodation_unit']['unit_number']?.toString() : 'Room / Cottage');
    final payment = trip['payment'] is Map ? Map<String, dynamic>.from(trip['payment'] as Map) : null;
    final status = trip['status']?.toString() ?? '';
    final payState = trip['payment_state'] is Map ? Map<String, dynamic>.from(trip['payment_state'] as Map) : const <String, dynamic>{};
    final step = payState['step']?.toString() ?? '';
    final method = payState['method_name']?.toString() ?? payment?['gateway']?.toString() ?? '';
    final canCancel = status == 'pending' || status == 'paid';
    final canChange = !exclusive && ['paid', 'checked_in'].contains(status);
    final canExtend = trip['eligible_extend'] == true;
    final canEarly = trip['eligible_early_check_in'] == true;
    final canLate = trip['eligible_late_check_out'] == true;
    final canHousekeeping = _canRequestHousekeeping(trip);
    final hold = trip['hold_countdown'] is Map ? Map<String, dynamic>.from(trip['hold_countdown'] as Map) : null;
    final holdSeconds = (hold?['remaining_seconds'] as num?)?.toInt() ?? 0;
    final showHold = status == 'pending' && hold != null && holdSeconds > 0 && step != 'cash';
    final activities = trip['activities'] is List ? (trip['activities'] as List).whereType<Map>().toList() : const <Map>[];
    final payLabel = switch (step) {
      'pay_now' => 'Pay now · ${_money.format(_number(payment?['amount']))}',
      'confirm' => 'Confirm payment · send reference & receipt',
      'send_proof' => (payment?['gateway'] == 'gcash') ? 'Pay with GCash QR' : 'Send payment proof',
      'send_again' => 'Payment not accepted · Send again',
      _ => '',
    };

    final images = trip['accommodation_unit'] is Map && trip['accommodation_unit']['images'] is List ? trip['accommodation_unit']['images'] as List : const [];
    final plan = payment?['metadata'] is Map ? payment!['metadata'] as Map : const {};

    return WebPage(
      title: 'Booking details',
      background: ResortTheme.paper,
      children: [
        PageBanner(
          image: images.isEmpty ? null : images.first.toString(),
          eyebrow: 'My bookings',
          eyebrowIcon: Icons.arrow_back,
          onEyebrow: () => Navigator.maybePop(context),
          title: unit ?? 'Stay',
          lead: 'Booking ${trip['reference_no'] ?? ''}',
        ),
        WebSection(
          top: 24,
          bottom: 44,
          children: [
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                _StatusPill(status: status),
                if (method.isNotEmpty) UnitChip(method),
                if (showHold) HoldCountdownPill(countdown: hold),
              ],
            ),
            const SizedBox(height: 16),
            WebCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const SectionLabel('Your stay'),
                  _Fact(
                    icon: Icons.calendar_month_outlined,
                    text: trip['stay_type'] == 'hour'
                        ? '${_stayDate(trip['check_in_date'] ?? trip['booking_date'])} · ${trip['time_slot'] ?? 'Hourly stay'}'
                        : '${_stayDate(trip['check_in_date'] ?? trip['booking_date'])} to ${_stayDate(trip['check_out_date'])}',
                  ),
                  const SizedBox(height: 6),
                  _Fact(icon: Icons.people_outline, text: '${trip['guests_count']} ${trip['guests_count'] == 1 ? 'guest' : 'guests'}'),
                  const SizedBox(height: 6),
                  _Fact(
                    icon: Icons.payments_outlined,
                    text: () {
                      final pStatus = (payment?['status'] ?? 'unpaid').toString().toLowerCase();
                      final isDown = plan['payment_plan'] == 'down' || _number(plan['balance']) > 0.01;
                      final cov = (pStatus == 'success' || pStatus == 'paid')
                          ? (isDown ? '50% Downpayment' : 'Fully Paid')
                          : (isDown ? '50% Downpayment (Pending)' : 'Unpaid');
                      final timing = (payment?['is_cash_on_arrival'] == true || payment?['gateway'] == 'cash' || isDown)
                          ? 'Pay Later'
                          : 'Pay Now';
                      return 'Payment Status: $cov · $timing (${pStatus.replaceAll('_', ' ')})';
                    }(),
                  ),
                  StayRequestSections(
                    trip: trip,
                    onCancelExtension: _cancelExtension,
                    onCancelSchedule: _cancelSchedule,
                    onPay: _payCharge,
                  ),
                  if (activities.isNotEmpty) ...[
                    const SizedBox(height: 18),
                    const SectionLabel('Activities'),
                    for (final row in activities)
                      Padding(
                        padding: const EdgeInsets.only(bottom: 6),
                        child: _Fact(
                          icon: Icons.kayaking_outlined,
                          text:
                              '${row['title'] ?? 'Activity'} · ${row['quantity'] ?? 1} ${(row['quantity'] ?? 1) == 1 ? 'person' : 'people'} · ${_money.format(_number(row['price']) * _number(row['quantity'] ?? 1))}',
                        ),
                      ),
                  ],
                  const SizedBox(height: 14),
                  const Divider(height: 1, color: ResortTheme.line),
                  const SizedBox(height: 12),
                  ...() {
                    final totalVal = _number(trip['total_amount']);
                    final taxRate = _number(trip['tax_rate'] ?? 12);
                    final taxInclusive = (trip['tax_pricing_method']?.toString() ?? 'inclusive') == 'inclusive';
                    double taxAmt = _number(trip['tax_amount']);
                    double taxableAmt = _number(trip['taxable_amount']);
                    if (taxAmt <= 0 && totalVal > 0) {
                      taxableAmt = (totalVal / (1 + taxRate / 100) * 100).roundToDouble() / 100;
                      taxAmt = ((totalVal - taxableAmt) * 100).roundToDouble() / 100;
                    }
                    if (totalVal <= 0 || taxAmt <= 0) return const <Widget>[];
                    final rateLabel = taxRate == taxRate.roundToDouble() ? taxRate.toInt().toString() : taxRate.toStringAsFixed(2);
                    return [
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          const Text('VATable sales', style: TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
                          Text(_money.format(taxableAmt), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: ResortTheme.muted)),
                        ],
                      ),
                      const SizedBox(height: 4),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Text('VAT ($rateLabel% of VATable sales${taxInclusive ? ' · included' : ''})', style: const TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
                          Text(_money.format(taxAmt), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: ResortTheme.muted)),
                        ],
                      ),
                      const SizedBox(height: 8),
                    ];
                  }(),
                  Row(
                    children: [
                      const Expanded(child: Text('TOTAL COST', style: TextStyle(fontSize: 11, letterSpacing: 1.2, color: ResortTheme.soft, fontWeight: FontWeight.w700))),
                      Text(_money.format(_number(trip['total_amount'])), style: ResortTheme.title(22, color: ResortTheme.navy)),
                    ],
                  ),
                  if (plan['payment_plan'] == 'down') ...[
                    const SizedBox(height: 8),
                    Text('Pay now ${_money.format(_number(payment?['amount']))}. Balance at the resort ${_money.format(_number(plan['balance']))}.',
                        style: const TextStyle(color: ResortTheme.muted, fontSize: 13)),
                  ],
                ],
              ),
            ),
            if (step == 'checking' || (step == 'paid' && payState['via_xendit'] == true)) ...[
              const SizedBox(height: 16),
              WebCard(
                color: step == 'paid' ? const Color(0xFFECFDF5) : const Color(0xFFFFFBEB),
                borderColor: step == 'paid' ? const Color(0xFFA7F3D0) : const Color(0xFFFDE68A),
                child: Text(
                  step == 'checking'
                      ? 'The resort is checking your reference number and receipt. You will be notified once your payment is confirmed.'
                      : 'Paid online. Your payment is confirmed.',
                  style: TextStyle(fontWeight: FontWeight.w700, height: 1.5, color: step == 'paid' ? const Color(0xFF065F46) : const Color(0xFF92400E)),
                ),
              ),
            ],
            if (payLabel.isNotEmpty) ...[
              const SizedBox(height: 18),
              Pill(label: payLabel, icon: Icons.account_balance_wallet_outlined, tone: step == 'send_again' ? PillTone.danger : PillTone.sand, expand: true, onTap: _busy ? null : _payment),
            ],
            const SizedBox(height: 18),
            Pill(
              label: 'View receipt',
              icon: Icons.picture_as_pdf_outlined,
              tone: PillTone.outline,
              expand: true,
              onTap: _busy ? null : () => _openReceipt((trip['id'] as num).toInt()),
            ),
            if (['checked_out', 'completed'].contains(status) && trip['review'] == null) ...[
              const SizedBox(height: 12),
              Pill(
                label: 'Write a review',
                icon: Icons.star_rounded,
                tone: PillTone.sand,
                expand: true,
                onTap: () => openSection(context, 'my-reviews'),
              ),
            ],
            if (canChange || canExtend || canEarly || canLate || canHousekeeping) ...[
              const SizedBox(height: 18),
              const SectionLabel('Stay options'),
              if (canChange) ...[
                const SizedBox(height: 10),
                Pill(label: 'Modify booking', icon: Icons.swap_horiz, tone: PillTone.outline, expand: true, onTap: _busy ? null : _modify),
              ],
              if (canExtend) ...[
                const SizedBox(height: 10),
                Pill(label: 'Extend booking', icon: Icons.event_available_outlined, tone: PillTone.azure, expand: true, onTap: _busy ? null : _extend),
              ],
              if (canEarly) ...[
                const SizedBox(height: 10),
                Pill(label: 'Request early check-in', icon: Icons.login, tone: PillTone.outline, expand: true, onTap: _busy ? null : () => _scheduleRequest('early_check_in')),
              ],
              if (canLate) ...[
                const SizedBox(height: 10),
                Pill(label: 'Request late check-out', icon: Icons.logout, tone: PillTone.outline, expand: true, onTap: _busy ? null : () => _scheduleRequest('late_check_out')),
              ],
              if (canHousekeeping) ...[
                const SizedBox(height: 10),
                Pill(
                  label: 'Request housekeeping',
                  icon: Icons.cleaning_services_outlined,
                  tone: PillTone.outline,
                  expand: true,
                  onTap: _busy
                      ? null
                      : () async {
                          final ok = await showHousekeepingRequestSheet(
                            context: context,
                            repository: widget.repository,
                            trip: trip,
                          );
                          if (ok && mounted) await _refreshTrip();
                        },
                ),
              ],
            ],
            if (canCancel) ...[
              const SizedBox(height: 26),
              const SectionLabel('Cancel this booking'),
              TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Reason for cancelling')),
              const SizedBox(height: 12),
              Pill(label: 'Cancel reservation', tone: PillTone.danger, expand: true, onTap: _busy ? null : _cancel),
            ],
          ],
        ),
      ],
    );
  }
}

/// Asks for the 6-digit code emailed to confirm an email, phone, or password change.
/// Pops with the success message, or with nothing when the change is cancelled.
class _ChangeCodeDialog extends StatefulWidget {
  const _ChangeCodeDialog({required this.repository, required this.verification});
  final ResortRepository repository;
  final Map<String, dynamic> verification;

  @override
  State<_ChangeCodeDialog> createState() => _ChangeCodeDialogState();
}

class _ChangeCodeDialogState extends State<_ChangeCodeDialog> {
  final _code = TextEditingController();
  late Map<String, dynamic> _info = widget.verification;
  String? _error;
  String? _note;
  bool _busy = false;

  String get _purpose => _info['purpose']?.toString() ?? 'contact';

  String get _changes {
    final parts = <String>[];
    if (_purpose == 'password') parts.add('your password');
    final email = _info['new_email']?.toString() ?? '';
    if (email.isNotEmpty) parts.add('your email to $email');
    final phone = _info['new_phone'];
    if (phone != null) parts.add(phone.toString().isEmpty ? 'your phone number to none' : 'your phone number to $phone');
    return parts.join(' and ');
  }

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  Future<void> _confirm() async {
    final code = _code.text.trim();
    if (!RegExp(r'^\d{6}$').hasMatch(code)) {
      setState(() => _error = 'Enter the 6-digit code from the email.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final message = await widget.repository.confirmAccountChange(_purpose, code);
      if (mounted) Navigator.pop(context, message);
    } on ApiException catch (error) {
      if (mounted) setState(() => _error = error.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _resend() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final info = await widget.repository.resendAccountCode(_purpose);
      if (mounted) {
        setState(() {
          if (info != null) _info = info;
          _note = 'A new code was sent to ${_info['sent_to']}.';
        });
      }
    } on ApiException catch (error) {
      if (mounted) setState(() => _error = error.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _cancel() async {
    setState(() => _busy = true);
    try {
      await widget.repository.cancelAccountChange(_purpose);
    } on ApiException catch (_) {}
    if (mounted) Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Enter the code we emailed you'),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              'To change $_changes, enter the 6-digit code sent to ${_info['sent_to']}. '
              'It works for ${_info['minutes'] ?? 10} minutes. Nothing changes until the code is entered.',
              style: const TextStyle(height: 1.45),
            ),
            const SizedBox(height: 16),
            TextField(
              controller: _code,
              autofocus: true,
              keyboardType: TextInputType.number,
              maxLength: 6,
              textAlign: TextAlign.center,
              style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700, letterSpacing: 8),
              inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              onSubmitted: (_) {
                if (!_busy) _confirm();
              },
              decoration: InputDecoration(hintText: 'Verification code', counterText: '', errorText: _error, errorMaxLines: 3),
            ),
            if (_note != null)
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Text(_note!, style: const TextStyle(color: ResortTheme.muted, fontSize: 13.5)),
              ),
          ],
        ),
      ),
      actions: [
        TextButton(onPressed: _busy ? null : _cancel, child: const Text('Cancel change')),
        TextButton(onPressed: _busy ? null : _resend, child: const Text('Send new code')),
        FilledButton(onPressed: _busy ? null : _confirm, child: const Text('Confirm')),
      ],
    );
  }
}

class AccountPage extends StatefulWidget {
  const AccountPage({super.key, required this.repository});
  final ResortRepository repository;

  @override
  State<AccountPage> createState() => _AccountPageState();
}

class _AccountPageState extends State<AccountPage> {
  late final TextEditingController _name;
  late final TextEditingController _email;
  late final TextEditingController _phone;
  final _currentPassword = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  final Map<String, String?> _errors = {};
  final Map<String, Timer> _timers = {};
  final Map<String, String> _saved = {};
  bool _busy = false;
  bool _triedPassword = false;
  bool _showContact = false;
  bool _showPassword = false;

  @override
  void initState() {
    super.initState();
    final user = widget.repository.user;
    _name = TextEditingController(text: user?['name']?.toString() ?? '');
    _email = TextEditingController(text: user?['email']?.toString() ?? '');
    _phone = TextEditingController(text: user?['phone']?.toString() ?? '');
    _remember();
    _refresh();
  }

  void _remember() {
    _saved
      ..['name'] = _name.text.trim()
      ..['email'] = _email.text.trim()
      ..['phone'] = _phone.text.trim();
  }

  TextEditingController _controller(String field) => switch (field) {
        'name' => _name,
        'email' => _email,
        _ => _phone,
      };

  void _queueCheck(String field) {
    _timers[field]?.cancel();
    if (_errors[field] != null) setState(() => _errors[field] = null);
    _timers[field] = Timer(Duration(milliseconds: field == 'email' ? 900 : 600), () => _check(field));
  }

  /// Checks one profile field the same way the server does. Unchanged values are kept as they are.
  Future<bool> _check(String field) async {
    final value = _controller(field).text.trim();
    String? problem;
    if (value == _saved[field]) {
      problem = null;
    } else if (value.isEmpty) {
      problem = switch (field) {
        'name' => 'Enter your name.',
        'email' => 'Enter your email address.',
        _ => null,
      };
    } else {
      problem = await widget.repository.checkSignupField(field, value, signup: false);
    }
    if (!mounted || _controller(field).text.trim() != value) return problem == null;
    setState(() => _errors[field] = problem);
    return problem == null;
  }

  bool get _confirmLocked => _password.text.length < 8;

  String? get _currentError => _triedPassword && _currentPassword.text.isEmpty ? 'Enter your current password.' : null;

  String? get _newPasswordError {
    if (_password.text.isEmpty) return _triedPassword ? 'Enter a new password.' : null;
    return passwordProblem(_password.text);
  }

  String? get _confirmError {
    if (_confirmLocked) return null;
    if (_confirm.text.isEmpty) return _triedPassword ? 'Type the same password again.' : null;
    return _confirm.text != _password.text ? 'The passwords do not match.' : null;
  }

  @override
  void dispose() {
    for (final timer in _timers.values) {
      timer.cancel();
    }
    _name.dispose();
    _email.dispose();
    _phone.dispose();
    _currentPassword.dispose();
    _password.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _refresh() async {
    try {
      final user = await widget.repository.me();
      if (!mounted) return;
      setState(() {
        _name.text = user['name']?.toString() ?? _name.text;
        _email.text = user['email']?.toString() ?? _email.text;
        _phone.text = user['phone']?.toString() ?? '';
        _remember();
      });
    } catch (_) {}
  }

  Future<void> _save({String? avatarPath, bool nameOnly = false}) async {
    setState(() => _busy = true);
    for (final timer in _timers.values) {
      timer.cancel();
    }
    final fields = nameOnly ? ['name'] : ['name', 'email', 'phone'];
    final results = await Future.wait(fields.map(_check));
    if (!mounted) return;
    if (results.contains(false)) {
      setState(() => _busy = false);
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Some details need fixing. Check the messages under each field.')));
      return;
    }
    try {
      final verification = await widget.repository.saveProfile(
        name: _name.text.trim(),
        email: nameOnly ? (_saved['email'] ?? _email.text.trim()) : _email.text.trim(),
        phone: nameOnly ? (_saved['phone'] ?? _phone.text.trim()) : _phone.text.trim(),
        avatarPath: avatarPath,
      );
      if (!mounted) return;
      ResortScope.of(context).onAuthChanged();
      if (verification != null) {
        setState(() => _busy = false);
        await _verify(verification);
        return;
      }
      setState(_remember);
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Profile updated.')));
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _changePassword() async {
    setState(() => _triedPassword = true);
    if (_currentError != null || _newPasswordError != null || _confirmError != null) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Check the password messages before saving.')));
      return;
    }
    setState(() => _busy = true);
    try {
      final verification = await widget.repository.updatePassword(currentPassword: _currentPassword.text, password: _password.text);
      _currentPassword.clear();
      _password.clear();
      _confirm.clear();
      _triedPassword = false;
      if (!mounted) return;
      if (verification != null) {
        setState(() => _busy = false);
        await _verify(verification);
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Password updated.')));
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  /// Shows the code box, then puts the saved email and phone back in the fields.
  Future<void> _verify(Map<String, dynamic> verification) async {
    final message = await showDialog<String>(
      context: context,
      barrierDismissible: false,
      builder: (_) => _ChangeCodeDialog(repository: widget.repository, verification: verification),
    );
    if (!mounted) return;
    if (message != null) ResortScope.of(context).onAuthChanged();
    final user = widget.repository.user ?? {};
    setState(() {
      _email.text = user['email']?.toString() ?? _email.text;
      _phone.text = user['phone']?.toString() ?? '';
      _errors.remove('email');
      _errors.remove('phone');
      _remember();
    });
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message ?? 'Nothing was changed.')));
  }

  @override
  Widget build(BuildContext context) {
    final user = widget.repository.user ?? {};
    final name = user['name']?.toString() ?? 'Guest';
    final avatar = user['avatar_url']?.toString() ?? '';
    final created = DateTime.tryParse(user['created_at']?.toString() ?? '');
    final active = user['is_active'] != false && user['account_status'] != 'inactive' && user['account_status'] != 'suspended';
    return WebPage(
      title: 'My profile',
      background: ResortTheme.paper,
      children: [
        const PageBanner(
          eyebrow: 'Your account',
          title: 'My profile',
          lead: 'Keep your name and photo up to date. Email, phone, and password changes need a verification code.',
        ),
        WebSection(
          top: 24,
          bottom: 44,
          children: [
            WebCard(
              child: Column(
                children: [
                  GuestAvatar(name: name, url: avatar, size: 88),
                  const SizedBox(height: 12),
                  Text(name, textAlign: TextAlign.center, style: ResortTheme.title(21)),
                  const SizedBox(height: 2),
                  Text(user['email']?.toString() ?? '', style: const TextStyle(color: ResortTheme.muted, fontSize: 13)),
                  const SizedBox(height: 10),
                  const _Badge(text: 'TOURIST GUEST', color: ResortTheme.azure),
                  const SizedBox(height: 18),
                  Wrap(
                    spacing: 10,
                    runSpacing: 10,
                    children: [
                      for (final spec in [
                        ('Phone number', (user['phone']?.toString().isNotEmpty == true) ? user['phone'].toString() : 'Not set', Icons.phone_outlined),
                        ('Account status', active ? 'Active' : 'Inactive', Icons.verified_user_outlined),
                        ('Member since', created == null ? '—' : _memberSince.format(created), Icons.event_outlined),
                      ])
                        SizedBox(width: double.infinity, child: _SpecTile(label: spec.$1, value: spec.$2, icon: spec.$3)),
                    ],
                  ),
                  const SizedBox(height: 16),
                  Pill(
                    label: 'Change photo',
                    icon: Icons.photo_camera_outlined,
                    tone: PillTone.outline,
                    expand: true,
                    onTap: _busy
                        ? null
                        : () async {
                            final photo = await ImagePicker().pickImage(source: ImageSource.gallery, imageQuality: 80);
                            if (photo != null) await _save(avatarPath: photo.path);
                          },
                  ),
                ],
              ),
            ),
            const SizedBox(height: 20),
            WebCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const SectionLabel('Profile'),
                  Text('Your display name. Email, phone, and password are under Login & security.', style: TextStyle(color: ResortTheme.muted, fontSize: 13, height: 1.45)),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _name,
                    textCapitalization: TextCapitalization.words,
                    onChanged: (_) => _queueCheck('name'),
                    decoration: InputDecoration(labelText: 'Full name', prefixIcon: const Icon(Icons.person_outline), errorText: _errors['name'], errorMaxLines: 3),
                  ),
                  const SizedBox(height: 16),
                  Pill(label: 'Save profile', tone: PillTone.sand, expand: true, onTap: _busy ? null : () => _save(nameOnly: true)),
                ],
              ),
            ),
            const SizedBox(height: 20),
            WebCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const SectionLabel('Login & security'),
                  Text('A 6-digit code is emailed before email, phone, or password changes take effect.', style: TextStyle(color: ResortTheme.muted, fontSize: 13, height: 1.45)),
                  const SizedBox(height: 12),
                  _SecurityRow(
                    icon: Icons.badge_outlined,
                    title: 'Contact info',
                    subtitle: [_email.text.trim(), if (_phone.text.trim().isNotEmpty) _phone.text.trim()].join(' · '),
                    open: _showContact,
                    onTap: () => setState(() => _showContact = !_showContact),
                  ),
                  if (_showContact) ...[
                    const SizedBox(height: 12),
                    TextField(
                      controller: _email,
                      keyboardType: TextInputType.emailAddress,
                      onChanged: (_) => _queueCheck('email'),
                      decoration: InputDecoration(labelText: 'Email address', prefixIcon: const Icon(Icons.mail_outline), errorText: _errors['email'], errorMaxLines: 3),
                    ),
                    const SizedBox(height: 12),
                    TextField(
                      controller: _phone,
                      keyboardType: TextInputType.phone,
                      onChanged: (_) => _queueCheck('phone'),
                      decoration: InputDecoration(labelText: 'Phone number', hintText: 'Mobile number', prefixIcon: const Icon(Icons.phone_outlined), errorText: _errors['phone'], errorMaxLines: 3),
                    ),
                    const SizedBox(height: 8),
                    Text('Nothing changes until you enter the code we email you.', style: TextStyle(color: ResortTheme.muted, fontSize: 13.5, height: 1.4)),
                    const SizedBox(height: 12),
                    Pill(label: 'Send verification code', tone: PillTone.navy, expand: true, onTap: _busy ? null : () => _save()),
                  ],
                  const SizedBox(height: 10),
                  _SecurityRow(
                    icon: Icons.key_outlined,
                    title: 'Change password',
                    subtitle: 'Use a strong password you do not reuse elsewhere',
                    open: _showPassword,
                    onTap: () => setState(() => _showPassword = !_showPassword),
                  ),
                  if (_showPassword) ...[
                    const SizedBox(height: 12),
                    TextField(
                      controller: _currentPassword,
                      obscureText: true,
                      onChanged: (_) => setState(() {}),
                      decoration: InputDecoration(labelText: 'Current password', prefixIcon: const Icon(Icons.lock_outline), errorText: _currentError),
                    ),
                    const SizedBox(height: 12),
                    TextField(
                      controller: _password,
                      obscureText: true,
                      onChanged: (_) => setState(() {
                        if (_confirmLocked) _confirm.clear();
                      }),
                      decoration: InputDecoration(
                        labelText: 'New password',
                        helperText: '8+ characters with letters and numbers',
                        prefixIcon: const Icon(Icons.lock_reset),
                        errorText: _newPasswordError,
                        errorMaxLines: 2,
                      ),
                    ),
                    const SizedBox(height: 12),
                    TextField(
                      controller: _confirm,
                      obscureText: true,
                      readOnly: _confirmLocked,
                      onChanged: (_) => setState(() {}),
                      decoration: InputDecoration(
                        labelText: 'Confirm new password',
                        hintText: _confirmLocked ? 'Fill in your new password first' : null,
                        filled: _confirmLocked,
                        fillColor: const Color(0xFFF1F5F9),
                        prefixIcon: const Icon(Icons.lock_reset),
                        errorText: _confirmError,
                        helperText: !_confirmLocked && _confirm.text.isNotEmpty && _confirmError == null ? 'Passwords match.' : null,
                      ),
                    ),
                    const SizedBox(height: 8),
                    Text('We email a 6-digit code before the new password is saved.', style: TextStyle(color: ResortTheme.muted, fontSize: 13.5, height: 1.4)),
                    const SizedBox(height: 12),
                    Pill(label: 'Send verification code', tone: PillTone.navy, expand: true, onTap: _busy ? null : _changePassword),
                  ],
                ],
              ),
            ),
            const SizedBox(height: 20),
            WebCard(
              padding: const EdgeInsets.symmetric(vertical: 6),
              child: Column(
                children: [
                  _AccountLink(icon: Icons.luggage_outlined, label: 'My bookings', onTap: () => openSection(context, 'bookings')),
                  _AccountLink(icon: Icons.star_outline, label: 'My reviews', onTap: () => openSection(context, 'my-reviews')),
                  _AccountLink(icon: Icons.notifications_none, label: 'Notifications', onTap: () => openSection(context, 'notifications')),
                  _AccountLink(icon: Icons.logout, label: 'Log out', danger: true, onTap: () => signOut(context)),
                ],
              ),
            ),
          ],
        ),
      ],
    );
  }
}

class _SecurityRow extends StatelessWidget {
  const _SecurityRow({required this.icon, required this.title, required this.subtitle, required this.open, required this.onTap});
  final IconData icon;
  final String title;
  final String subtitle;
  final bool open;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: const Color(0xFFF8FBFD),
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
          child: Row(
            children: [
              Container(
                width: 42,
                height: 42,
                decoration: BoxDecoration(color: const Color(0xFFE0F2FE), borderRadius: BorderRadius.circular(12)),
                child: Icon(icon, color: ResortTheme.azure, size: 22),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(title, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15, color: ResortTheme.navy)),
                    const SizedBox(height: 2),
                    Text(subtitle, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: ResortTheme.muted, fontSize: 12)),
                  ],
                ),
              ),
              Icon(open ? Icons.expand_less : Icons.chevron_right, color: const Color(0xFF94A3B8)),
            ],
          ),
        ),
      ),
    );
  }
}

class _AccountLink extends StatelessWidget {
  const _AccountLink({required this.icon, required this.label, required this.onTap, this.danger = false});
  final IconData icon;
  final String label;
  final VoidCallback onTap;
  final bool danger;

  @override
  Widget build(BuildContext context) {
    final color = danger ? const Color(0xFFBE123C) : ResortTheme.navy;
    return Material(
      type: MaterialType.transparency,
      child: ListTile(
        leading: Icon(icon, color: danger ? color : ResortTheme.azure),
        title: Text(label, style: TextStyle(fontWeight: FontWeight.w700, color: color)),
        trailing: Icon(Icons.chevron_right, color: color.withValues(alpha: 0.6)),
        onTap: onTap,
      ),
    );
  }
}

class ReviewsPage extends StatefulWidget {
  const ReviewsPage({super.key, required this.repository});
  final ResortRepository repository;

  @override
  State<ReviewsPage> createState() => _ReviewsPageState();
}

class _ReviewsPageState extends State<ReviewsPage> {
  late Future<List<Map<String, dynamic>>> _reviews = widget.repository.reviews();
  late Future<List<Map<String, dynamic>>> _trips = widget.repository.bookings();
  int _rating = 5;
  int? _bookingId;
  bool _sending = false;
  final _comment = TextEditingController();

  @override
  void dispose() {
    _comment.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    if (_bookingId == null || _comment.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Choose a completed stay and write a short comment first.')));
      return;
    }
    setState(() => _sending = true);
    try {
      await widget.repository.submitReview(bookingId: _bookingId!, rating: _rating, comment: _comment.text.trim());
      _comment.clear();
      if (!mounted) return;
      setState(() {
        _bookingId = null;
        _reviews = widget.repository.reviews();
        _trips = widget.repository.bookings();
      });
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Thank you! Your review was sent.')));
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return WebPage(
      title: 'My reviews',
      background: ResortTheme.paper,
      children: [
        const PageBanner(eyebrow: 'Your reviews', title: 'Rate your stay', lead: 'Tell other guests how your stay went. Reviews show on the resort website once they are posted.'),
        WebSection(
          top: 24,
          bottom: 44,
          children: [
            WebCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const SectionLabel('Write a review'),
                  FutureBuilder<List<Map<String, dynamic>>>(
                    future: _trips,
                    builder: (context, snapshot) {
                      if (snapshot.connectionState != ConnectionState.done) {
                        return const LoadingBlock(height: 110);
                      }
                      final trips = (snapshot.data ?? [])
                          .where((trip) => ['checked_out', 'completed'].contains(trip['status']) && trip['review'] == null)
                          .toList();
                      if (trips.isEmpty) {
                        return Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Container(
                              padding: const EdgeInsets.all(14),
                              decoration: BoxDecoration(
                                color: const Color(0xFFF0F9FF),
                                borderRadius: BorderRadius.circular(14),
                                border: Border.all(color: const Color(0xFFBAE6FD)),
                              ),
                              child: const Row(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Icon(Icons.info_outline_rounded, color: ResortTheme.azure, size: 20),
                                  SizedBox(width: 10),
                                  Expanded(
                                    child: Text(
                                      'You can only write a review once your booking is already done (checked out / completed).',
                                      style: TextStyle(color: ResortTheme.navy, fontSize: 13.5, fontWeight: FontWeight.w600, height: 1.45),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            const SizedBox(height: 14),
                            Pill(
                              label: 'View my bookings',
                              icon: Icons.luggage_outlined,
                              tone: PillTone.outline,
                              expand: true,
                              onTap: () => openSection(context, 'bookings'),
                            ),
                          ],
                        );
                      }
                      final validIds = trips.map((t) => (t['id'] as num).toInt()).toList();
                      final activeBookingId = (_bookingId != null && validIds.contains(_bookingId)) ? _bookingId : validIds.first;
                      if (_bookingId != activeBookingId) {
                        WidgetsBinding.instance.addPostFrameCallback((_) {
                          if (mounted && _bookingId != activeBookingId) {
                            setState(() => _bookingId = activeBookingId);
                          }
                        });
                      }
                      return Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          DropdownButtonFormField<int>(
                            initialValue: activeBookingId,
                            decoration: const InputDecoration(labelText: 'Which completed stay?', prefixIcon: Icon(Icons.luggage_outlined)),
                            items: [
                              for (final trip in trips)
                                DropdownMenuItem(
                                  value: (trip['id'] as num).toInt(),
                                  child: Text(
                                    '${trip['reference_no'] ?? 'Stay'} · ${trip['accommodation_unit'] is Map ? trip['accommodation_unit']['unit_number'] : 'Full resort'}',
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                ),
                            ],
                            onChanged: (value) => setState(() => _bookingId = value),
                          ),
                          const SizedBox(height: 14),
                          const Text('Your rating', style: TextStyle(fontWeight: FontWeight.w700, color: ResortTheme.navy)),
                          Row(
                            children: List.generate(5, (index) {
                              return IconButton(
                                onPressed: () => setState(() => _rating = index + 1),
                                icon: Icon(index < _rating ? Icons.star_rounded : Icons.star_outline_rounded, color: ResortTheme.sand, size: 32),
                              );
                            }),
                          ),
                          TextField(controller: _comment, maxLines: 4, decoration: const InputDecoration(labelText: 'Your comment', hintText: 'What did you enjoy most?')),
                          const SizedBox(height: 16),
                          Pill(label: _sending ? 'Sending' : 'Submit review', tone: PillTone.sand, expand: true, onTap: _sending ? null : _send),
                        ],
                      );
                    },
                  ),
                ],
              ),
            ),
            const SizedBox(height: 28),
            const SectionLabel('Your posted reviews'),
            FutureBuilder<List<Map<String, dynamic>>>(
              future: _reviews,
              builder: (context, snapshot) {
                if (snapshot.connectionState != ConnectionState.done) return const LoadingBlock(height: 120);
                final reviews = snapshot.data ?? [];
                if (reviews.isEmpty) return const EmptyNote('You have not posted a review yet.', icon: Icons.rate_review_outlined);
                return Column(
                  children: [
                    for (final review in reviews)
                      WebCard(
                        margin: const EdgeInsets.only(bottom: 12),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Stars(((review['rating'] as num?) ?? 0).toInt(), size: 18),
                            const SizedBox(height: 8),
                            Text(
                              review['is_comment_blocked'] == true ? 'Comment hidden by the resort' : '"${review['comment'] ?? ''}"',
                              style: const TextStyle(fontSize: 14.5, color: ResortTheme.ink, fontStyle: FontStyle.italic, height: 1.5),
                            ),
                          ],
                        ),
                      ),
                  ],
                );
              },
            ),
          ],
        ),
      ],
    );
  }
}

class NotificationsPage extends StatefulWidget {
  const NotificationsPage({super.key, required this.repository});
  final ResortRepository repository;

  @override
  State<NotificationsPage> createState() => _NotificationsPageState();
}

class _NotificationsPageState extends State<NotificationsPage> {
  late Future<List<Map<String, dynamic>>> _items = widget.repository.notifications();
  Timer? _live;

  @override
  void initState() {
    super.initState();
    _live = Timer.periodic(const Duration(seconds: 3), (_) async {
      try {
        final next = await widget.repository.notifications();
        if (!mounted) return;
        setState(() {
          _items = Future.value(next);
        });
      } catch (_) {}
    });
  }

  @override
  void dispose() {
    _live?.cancel();
    super.dispose();
  }

  Future<void> _markAll() async {
    try {
      await widget.repository.markAllNotificationsRead();
      if (!mounted) return;
      setState(() {
        _items = widget.repository.notifications();
      });
      ResortScope.of(context).onAuthChanged();
    } on ApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    return WebPage(
      title: 'Notifications',
      background: ResortTheme.paper,
      onRefresh: () async {
        final next = widget.repository.notifications();
        setState(() {
          _items = next;
        });
        await next;
      },
      children: [
        const PageBanner(eyebrow: 'Updates', title: 'Notifications', lead: 'Booking confirmations, payment checks, and messages from the resort desk.'),
        WebSection(
          top: 24,
          bottom: 44,
          children: [
            FutureBuilder<List<Map<String, dynamic>>>(
              future: _items,
              builder: (context, snapshot) {
                if (snapshot.hasError) return EmptyNote(snapshot.error.toString(), icon: Icons.wifi_off);
                if (snapshot.connectionState != ConnectionState.done) return const LoadingBlock(height: 200);
                final items = snapshot.data ?? [];
                if (items.isEmpty) return const EmptyNote('No notifications yet.', icon: Icons.notifications_none);
                final unread = items.where((item) => item['read_at'] == null).length;
                return Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Row(
                      children: [
                        Expanded(child: SectionLabel(unread == 0 ? 'All caught up' : '$unread unread')),
                        if (unread > 0) Pill(label: 'Mark all read', icon: Icons.done_all, tone: PillTone.outline, dense: true, onTap: _markAll),
                      ],
                    ),
                    const SizedBox(height: 8),
                    for (final item in items)
                      WebCard(
                        margin: const EdgeInsets.only(bottom: 12),
                        padding: const EdgeInsets.all(16),
                        color: item['read_at'] == null ? const Color(0xFFF0F9FF) : Colors.white,
                        borderColor: item['read_at'] == null ? const Color(0xFFBAE6FD) : ResortTheme.line,
                        child: Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            const InfoIcon(Icons.notifications_none, size: 42),
                            const SizedBox(width: 14),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(item['title']?.toString() ?? 'Update', style: const TextStyle(fontWeight: FontWeight.w800, color: ResortTheme.navyDeep, fontSize: 14.5)),
                                  const SizedBox(height: 4),
                                  Text(item['message']?.toString() ?? item['body']?.toString() ?? '', style: const TextStyle(color: ResortTheme.muted, height: 1.5, fontSize: 13.5)),
                                  if ((item['created_at'] ?? '').toString().isNotEmpty) ...[
                                    const SizedBox(height: 6),
                                    Text(_stayDate(item['created_at']), style: const TextStyle(color: ResortTheme.soft, fontSize: 11.5)),
                                  ],
                                ],
                              ),
                            ),
                          ],
                        ),
                      ),
                  ],
                );
              },
            ),
          ],
        ),
      ],
    );
  }
}

class ChatPage extends StatefulWidget {
  const ChatPage({super.key, required this.repository, this.isModal = false});
  final ResortRepository repository;
  final bool isModal;

  @override
  State<ChatPage> createState() => _ChatPageState();
}

class _ChatPageState extends State<ChatPage> {
  final _input = TextEditingController();
  final _scroll = ScrollController();
  late final _messages = <Map<String, String>>[
    {'role': 'bot', 'text': _welcomeText},
  ];
  bool _busy = false;
  bool _showHistory = false;
  bool _loadingHistory = false;
  int? _conversationId;
  String _title = 'Bobords';
  List<Map<String, dynamic>> _history = [];
  late List<String> _suggestions = List<String>.from(_defaultChips);

  static const _guestSuggestions = ['Room Rates', 'Check Availability', 'Operating Hours', 'Directions', '360° Tour'];
  static const _touristSuggestions = ['My Bookings', 'Room Rates', 'Payment Options', '360° Tour'];

  bool get _signedIn => widget.repository.token != null;

  List<String> get _defaultChips => _signedIn ? _touristSuggestions : _guestSuggestions;

  String get _welcomeText {
    final name = (widget.repository.user?['name']?.toString() ?? '').trim();
    final first = name.isEmpty ? '' : name.split(RegExp(r'\s+')).first;
    if (_signedIn && first.isNotEmpty) {
      return 'Hello $first! Welcome back to Talisay Beach Resort.\nI\'m Bobords — ask about your bookings, room rates, payment options, or virtual tour.';
    }
    return 'Hello! Welcome to Talisay Beach Resort.\nI\'m Bobords, your virtual guide! How can I help you plan your visit today?';
  }

  @override
  void dispose() {
    _input.dispose();
    _scroll.dispose();
    super.dispose();
  }

  void _toBottom() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scroll.hasClients) _scroll.animateTo(_scroll.position.maxScrollExtent, duration: const Duration(milliseconds: 250), curve: Curves.easeOut);
    });
  }

  void _newChat() {
    setState(() {
      _conversationId = null;
      _title = 'Bobords';
      _showHistory = false;
      _suggestions = List<String>.from(_defaultChips);
      _messages
        ..clear()
        ..add({'role': 'bot', 'text': _welcomeText});
    });
  }

  Future<void> _toggleHistory() async {
    if (!_signedIn) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Log in to save and reopen chat history.')));
      return;
    }
    if (_showHistory) {
      setState(() => _showHistory = false);
      return;
    }
    setState(() {
      _showHistory = true;
      _loadingHistory = true;
    });
    try {
      final rows = await widget.repository.chatConversations();
      if (!mounted) return;
      setState(() {
        _history = rows;
        _loadingHistory = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _history = [];
        _loadingHistory = false;
      });
    }
  }

  Future<void> _openConversation(int id) async {
    setState(() => _busy = true);
    try {
      final data = await widget.repository.chatConversation(id);
      final msgs = <Map<String, String>>[];
      final raw = data['messages'];
      if (raw is List) {
        for (final item in raw) {
          if (item is! Map) continue;
          msgs.add({
            'role': item['sender']?.toString() == 'user' ? 'user' : 'bot',
            'text': item['content']?.toString() ?? '',
          });
        }
      }
      if (!mounted) return;
      setState(() {
        _conversationId = (data['id'] as num?)?.toInt() ?? id;
        _title = data['title']?.toString() ?? 'Bobords';
        _showHistory = false;
        _messages
          ..clear()
          ..addAll(msgs.isEmpty ? [{'role': 'bot', 'text': _welcomeText}] : msgs);
        _busy = false;
      });
      _toBottom();
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _messages.add({'role': 'bot', 'text': error.message});
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _busy = false);
    }
  }

  Future<void> _deleteConversation(int id) async {
    try {
      await widget.repository.deleteChatConversation(id);
      if (!mounted) return;
      setState(() {
        _history.removeWhere((row) => (row['id'] as num?)?.toInt() == id);
        if (_conversationId == id) _newChat();
      });
    } catch (_) {}
  }

  Future<void> _send([String? preset]) async {
    final text = (preset ?? _input.text).trim();
    if (text.isEmpty || _busy) return;
    setState(() {
      _busy = true;
      _messages.add({'role': 'user', 'text': text});
      _input.clear();
    });
    _toBottom();
    try {
      final result = await widget.repository.chat(text, conversationId: _signedIn ? _conversationId : null);
      if (!mounted) return;
      setState(() {
        _messages.add({'role': 'bot', 'text': result['response']?.toString() ?? 'No answer was returned.'});
        final cid = result['conversation_id'];
        if (_signedIn && cid is num) _conversationId = cid.toInt();
        final title = result['title']?.toString();
        if (title != null && title.isNotEmpty) _title = title;
        final chips = result['chips'];
        if (chips is List && chips.isNotEmpty) {
          _suggestions = chips.map((c) => c.toString()).where((c) => c.isNotEmpty).take(6).toList();
        }
      });
    } on ApiException catch (error) {
      setState(() => _messages.add({'role': 'bot', 'text': error.message}));
    } catch (_) {
      setState(() => _messages.add({'role': 'bot', 'text': 'Cannot reach the resort server at ${AppConfig.apiBase}. Check your internet connection and try again.'}));
    } finally {
      if (mounted) setState(() => _busy = false);
      _toBottom();
    }
  }

  @override
  Widget build(BuildContext context) {
    final modeBadge = _signedIn ? 'TOURIST ASSISTANT' : 'RESORT ASSISTANT';
    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      body: Column(
        children: [
          Container(
            padding: const EdgeInsets.fromLTRB(16, 14, 10, 14),
            decoration: const BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [Color(0xFF0C4A6E), Color(0xFF075985), Color(0xFF0284C7)],
                stops: [0.0, 0.6, 1.0],
              ),
            ),
            child: SafeArea(
              bottom: false,
              top: !widget.isModal,
              child: Row(
                children: [
                  Container(
                    width: 40,
                    height: 40,
                    decoration: BoxDecoration(
                      color: const Color(0x26FFFFFF),
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: const Color(0x40FFFFFF)),
                    ),
                    child: const Icon(Icons.smart_toy_outlined, color: Colors.white, size: 22),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Text(
                          'Bobords',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: Colors.white, height: 1.15),
                        ),
                        const SizedBox(height: 3),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                          decoration: BoxDecoration(
                            color: const Color(0x38FFFFFF),
                            borderRadius: BorderRadius.circular(20),
                          ),
                          child: Text(
                            _conversationId != null && _title != 'Bobords' ? '$modeBadge · $_title' : modeBadge,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(fontSize: 9.5, fontWeight: FontWeight.w800, letterSpacing: 0.6, color: Color(0xFFE0F2FE)),
                          ),
                        ),
                      ],
                    ),
                  ),
                  IconButton(
                    tooltip: 'History',
                    onPressed: _busy ? null : _toggleHistory,
                    icon: Icon(_showHistory ? Icons.chat_bubble_outline : Icons.history, color: Colors.white, size: 20),
                  ),
                  IconButton(
                    tooltip: 'New chat',
                    onPressed: _busy ? null : _newChat,
                    icon: const Icon(Icons.add_rounded, color: Colors.white, size: 22),
                  ),
                  IconButton(
                    tooltip: 'Close',
                    onPressed: () => Navigator.maybePop(context),
                    icon: const Icon(Icons.close_rounded, color: Colors.white, size: 22),
                  ),
                ],
              ),
            ),
          ),
          if (!_signedIn)
            Material(
              color: ResortTheme.ocean50,
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                child: Row(
                  children: [
                    const Expanded(
                      child: Text('Ask Bobords anything. Log in to save chat history across devices.', style: TextStyle(fontSize: 12, color: ResortTheme.navy, fontWeight: FontWeight.w600)),
                    ),
                    TextButton(onPressed: () => ensureSignedIn(context), child: const Text('Log in')),
                  ],
                ),
              ),
            ),
          if (_showHistory)
            Container(
              constraints: const BoxConstraints(maxHeight: 220),
              decoration: const BoxDecoration(color: Colors.white, border: Border(bottom: BorderSide(color: ResortTheme.line))),
              child: _loadingHistory
                  ? const Padding(padding: EdgeInsets.all(16), child: Center(child: CircularProgressIndicator()))
                  : _history.isEmpty
                      ? const Padding(
                          padding: EdgeInsets.all(16),
                          child: Text('No saved chats yet.', style: TextStyle(color: ResortTheme.soft)),
                        )
                      : ListView.separated(
                          shrinkWrap: true,
                          itemCount: _history.length,
                          separatorBuilder: (_, __) => const Divider(height: 1),
                          itemBuilder: (context, index) {
                            final row = _history[index];
                            final id = (row['id'] as num?)?.toInt();
                            if (id == null) return const SizedBox.shrink();
                            return ListTile(
                              contentPadding: const EdgeInsets.symmetric(horizontal: 16),
                              minVerticalPadding: 10,
                              title: Text(row['title']?.toString() ?? 'Conversation', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
                              subtitle: Text(
                                '${row['message_count'] ?? 0} messages · ${row['preview'] ?? ''}',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(fontSize: 12),
                              ),
                              onTap: () => _openConversation(id),
                              trailing: IconButton(
                                icon: const Icon(Icons.delete_outline, size: 20),
                                onPressed: () => _deleteConversation(id),
                              ),
                            );
                          },
                        ),
            ),
          Expanded(
            child: ListView.builder(
              controller: _scroll,
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 8),
              itemCount: _messages.length + (_busy ? 1 : 0),
              itemBuilder: (context, index) {
                if (index == _messages.length) {
                  return Align(
                    alignment: Alignment.centerLeft,
                    child: Container(
                      margin: const EdgeInsets.only(bottom: 10),
                      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: const BorderRadius.only(
                          topLeft: Radius.circular(16),
                          topRight: Radius.circular(16),
                          bottomLeft: Radius.circular(4),
                          bottomRight: Radius.circular(16),
                        ),
                        border: Border.all(color: const Color(0xFFE2E8F0)),
                      ),
                      child: const Text('Bobords is typing…', style: TextStyle(color: ResortTheme.soft, fontStyle: FontStyle.italic, fontSize: 13)),
                    ),
                  );
                }
                final message = _messages[index];
                final mine = message['role'] == 'user';
                return Align(
                  alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
                  child: Container(
                    margin: const EdgeInsets.only(bottom: 10),
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
                    constraints: BoxConstraints(maxWidth: MediaQuery.of(context).size.width * 0.82),
                    decoration: BoxDecoration(
                      color: mine ? const Color(0xFF0C4A6E) : Colors.white,
                      borderRadius: BorderRadius.only(
                        topLeft: const Radius.circular(16),
                        topRight: const Radius.circular(16),
                        bottomLeft: Radius.circular(mine ? 16 : 4),
                        bottomRight: Radius.circular(mine ? 4 : 16),
                      ),
                      border: mine ? null : Border.all(color: const Color(0xFFE2E8F0)),
                      boxShadow: [
                        BoxShadow(
                          color: mine ? const Color(0x330C4A6E) : const Color(0x08000000),
                          blurRadius: 6,
                          offset: const Offset(0, 2),
                        ),
                      ],
                    ),
                    child: Text(message['text'] ?? '', style: TextStyle(color: mine ? Colors.white : const Color(0xFF1E293B), height: 1.5, fontSize: 13.5)),
                  ),
                );
              },
            ),
          ),
          Container(
            padding: const EdgeInsets.fromLTRB(12, 6, 12, 6),
            child: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  for (final chip in _suggestions)
                    Padding(
                      padding: const EdgeInsets.only(right: 6),
                      child: Material(
                        color: const Color(0xFFF0F9FF),
                        shape: const StadiumBorder(side: BorderSide(color: Color(0xFFBAE6FD))),
                        child: InkWell(
                          customBorder: const StadiumBorder(),
                          onTap: _busy ? null : () => _send(chip),
                          child: Padding(
                            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
                            child: Text(chip, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: Color(0xFF0369A1))),
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),
          Container(
            decoration: const BoxDecoration(
              color: Colors.white,
              border: Border(top: BorderSide(color: Color(0xFFE2E8F0))),
            ),
            child: SafeArea(
              top: false,
              child: Padding(
                padding: EdgeInsets.fromLTRB(12, 10, 12, 10 + MediaQuery.viewInsetsOf(context).bottom),
                child: Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _input,
                        textInputAction: TextInputAction.send,
                        onSubmitted: (_) => _send(),
                        decoration: InputDecoration(
                          hintText: 'Type your message to Bobords...',
                          contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 11),
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(24), borderSide: const BorderSide(color: Color(0xFFCBD5E1))),
                          enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(24), borderSide: const BorderSide(color: Color(0xFFCBD5E1))),
                          focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(24), borderSide: const BorderSide(color: Color(0xFF0284C7), width: 1.5)),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Material(
                      color: const Color(0xFF0284C7),
                      shape: const CircleBorder(),
                      child: InkWell(
                        customBorder: const CircleBorder(),
                        onTap: _busy ? null : _send,
                        child: const SizedBox(
                          width: 44,
                          height: 44,
                          child: Icon(Icons.send_rounded, color: Colors.white, size: 19),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

double _number(Object? value) {
  if (value is num) return value.toDouble();
  return double.tryParse(value?.toString() ?? '') ?? 0;
}

double _hourlyRate(Object? nightly) => (_number(nightly) / 12 * 100).roundToDouble() / 100;

bool unitAllowsHourly(Map unit) => unit['allows_hourly'] is bool ? unit['allows_hourly'] as bool : unit['unit_type'] != 'cottage';

bool unitIsCottage(Map unit) => unit['unit_type'] == 'cottage';

String unitRatePeriodLabel(Map unit) => unitIsCottage(unit) ? 'per day' : 'per night';

String unitRatePeriodShort(Map unit) => unitIsCottage(unit) ? '/day' : '/night';

int unitAdultLimit(Map unit) {
  final adults = (unit['max_adults'] as num?)?.toInt() ?? (unit['max_occupancy'] as num?)?.toInt() ?? 1;
  return adults < 1 ? 1 : adults;
}

int unitChildLimit(Map unit) => (unit['max_children'] as num?)?.toInt() ?? 0;

String partyLabel(Map unit) {
  final adults = unitAdultLimit(unit);
  final children = unitChildLimit(unit);
  if (unit['unit_type'] == 'cottage') {
    final guests = adults + children;
    return '$guests ${guests == 1 ? 'guest' : 'guests'}';
  }
  final label = '$adults ${adults == 1 ? 'adult' : 'adults'}';
  return children > 0 ? '$label · $children ${children == 1 ? 'child' : 'children'}' : label;
}

double _shownHourly(Map unit) {
  final stored = unit['hourly_rate'];
  if (stored != null) return _number(stored);
  return _hourlyRate(unit['price_per_night']);
}

String _clock(int hour) => '${hour.toString().padLeft(2, '0')}:00';

String _ampm(int hour) {
  final suffix = hour >= 12 ? 'PM' : 'AM';
  final face = hour % 12 == 0 ? 12 : hour % 12;
  return '$face:00 $suffix';
}

String _stayDate(Object? value) {
  final text = value?.toString() ?? '';
  if (text.length >= 10) return text.substring(0, 10);
  return text.isEmpty ? '—' : text;
}
