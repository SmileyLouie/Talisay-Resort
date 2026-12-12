import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:intl/intl.dart';
import 'package:talisay_client/auth.dart';
import 'package:talisay_client/config.dart';
import 'package:talisay_client/pages.dart';
import 'package:talisay_client/repository.dart';
import 'package:talisay_client/theme.dart';
import 'package:talisay_client/web_ui.dart';
import 'package:url_launcher/url_launcher.dart';

final _peso = NumberFormat('#,##0', 'en_US');

/// The app shell: Home, Rooms, Cottages, Booking, and Account tabs along the bottom, with Bobords floating on the side.
class GuestLanding extends StatefulWidget {
  const GuestLanding({super.key});

  @override
  State<GuestLanding> createState() => _GuestLandingState();
}

class _GuestLandingState extends State<GuestLanding> {
  final _opened = <int>{};

  @override
  Widget build(BuildContext context) {
    final repo = ResortScope.of(context).repository;
    return ValueListenableBuilder<int>(
      valueListenable: shellTab,
      builder: (context, rawTab, _) {
        final tab = rawTab.clamp(0, 4);
        _opened.add(tab);
        final tabs = <Widget>[
          const HomeTab(),
          StaysPage(repository: repo, kind: 'room'),
          StaysPage(repository: repo, kind: 'cottage'),
          MobileBookingWizardPage(repository: repo),
          const AccountTab(),
        ];
        return PopScope(
          canPop: tab == 0,
          onPopInvokedWithResult: (didPop, _) {
            if (!didPop) shellTab.value = 0;
          },
          child: Scaffold(
            body: IndexedStack(
              index: tab,
              children: [for (var i = 0; i < tabs.length; i++) _opened.contains(i) ? tabs[i] : const SizedBox.shrink()],
            ),
            bottomNavigationBar: DecoratedBox(
              decoration: BoxDecoration(
                color: Colors.white,
                border: Border(top: BorderSide(color: ResortTheme.line.withValues(alpha: 0.9))),
                boxShadow: const [BoxShadow(color: Color(0x0A082F49), blurRadius: 16, offset: Offset(0, -3))],
              ),
              child: SafeArea(
                top: false,
                minimum: const EdgeInsets.only(bottom: 4),
                child: NavigationBar(
                  height: 66,
                  selectedIndex: tab,
                  onDestinationSelected: (index) => shellTab.value = index,
                  elevation: 0,
                  backgroundColor: Colors.white,
                  surfaceTintColor: Colors.transparent,
                  indicatorColor: ResortTheme.ocean100,
                  indicatorShape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
                  overlayColor: WidgetStateProperty.all(Colors.transparent),
                  labelBehavior: NavigationDestinationLabelBehavior.alwaysShow,
                  animationDuration: const Duration(milliseconds: 200),
                  destinations: const [
                    NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home_rounded), label: 'Home'),
                    NavigationDestination(icon: Icon(Icons.meeting_room_outlined), selectedIcon: Icon(Icons.meeting_room), label: 'Rooms'),
                    NavigationDestination(icon: Icon(Icons.cottage_outlined), selectedIcon: Icon(Icons.cottage), label: 'Cottages'),
                    NavigationDestination(icon: Icon(Icons.event_available_outlined), selectedIcon: Icon(Icons.event_available), label: 'Booking'),
                    NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Account'),
                  ],
                ),
              ),
            ),
          ),
        );
      },
    );
  }
}

/// A tab that needs an account: the page once the guest is signed in, a log in card before that.
class SignedInTab extends StatelessWidget {
  const SignedInTab({super.key, required this.title, required this.icon, required this.heading, required this.message, required this.builder});
  final String title;
  final IconData icon;
  final String heading;
  final String message;
  final Widget Function(ResortRepository repository) builder;

  @override
  Widget build(BuildContext context) {
    final repo = ResortScope.of(context).repository;
    if (repo.token != null) return builder(repo);
    return Scaffold(
      backgroundColor: _appBackground,
      appBar: WebHeader(title: title),
      floatingActionButton: const BobordsFloatingButton(),
      floatingActionButtonLocation: FloatingActionButtonLocation.endFloat,
      body: Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(28),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 78,
                height: 78,
                decoration: const BoxDecoration(shape: BoxShape.circle, color: ResortTheme.ocean100),
                child: Icon(icon, color: ResortTheme.azure, size: 36),
              ),
              const SizedBox(height: 18),
              Text(heading, textAlign: TextAlign.center, style: ResortTheme.title(20)),
              const SizedBox(height: 8),
              Text(message, textAlign: TextAlign.center, style: copyStyle),
              const SizedBox(height: 22),
              Pill(label: 'Log in', icon: Icons.login, tone: PillTone.sand, expand: true, onTap: () => ensureSignedIn(context)),
              const SizedBox(height: 10),
              Pill(label: 'Create an account', icon: Icons.person_add_alt, tone: PillTone.outline, expand: true, onTap: () => openSection(context, 'register')),
            ],
          ),
        ),
      ),
    );
  }
}

const _appBackground = ResortTheme.canvas;

/// The Home tab: the resort's landing page as phone cards and swipeable rows.
class HomeTab extends StatefulWidget {
  const HomeTab({super.key});

  @override
  State<HomeTab> createState() => _HomeTabState();
}

class _HomeTabState extends State<HomeTab> {
  Future<List<Object>>? _data;

  ResortRepository get _repo => ResortScope.of(context).repository;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _data ??= _load();
  }

  Future<List<Object>> _load() => Future.wait<Object>([_repo.site(), _repo.units()]);

  Future<void> _reload() async {
    final next = _load();
    setState(() {
      _data = next;
    });
    await next;
  }

  @override
  Widget build(BuildContext context) {
    final user = _repo.user;
    return WebPage(
      active: 'home',
      background: _appBackground,
      onRefresh: _reload,
      children: [
        FutureBuilder<List<Object>>(
          future: _data,
          builder: (context, snapshot) {
            final site = snapshot.data == null ? (_repo.cachedSite ?? <String, dynamic>{}) : Map<String, dynamic>.from(snapshot.data![0] as Map);
            final units = snapshot.data == null ? <Map<String, dynamic>>[] : (snapshot.data![1] as List).cast<Map<String, dynamic>>();
            final resort = _map(site['resort']);
            final activities = _maps(site['activities']);
            final reviews = _maps(site['reviews']);
            final rooms = units.where((unit) => unit['unit_type'] == 'room' && unit['is_available'] == true).toList();
            final cottages = units.where((unit) => unit['unit_type'] == 'cottage' && unit['is_available'] == true).toList();
            final loading = snapshot.connectionState != ConnectionState.done;
            final count = (site['review_count'] as num?)?.toInt() ?? 0;
            final average = (site['average_rating'] as num?)?.toDouble() ?? 0;
            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                _HomeHero(hero: _map(site['hero']), guestName: user?['name']?.toString()),
                const Padding(padding: EdgeInsets.fromLTRB(16, 14, 16, 0), child: SmartSearch(flat: true)),
                if (snapshot.hasError)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
                    child: Column(
                      children: [
                        const EmptyNote('The resort details could not be loaded. Pull down to try again, or update the server address if the resort sent you a new link.', icon: Icons.wifi_off),
                        const SizedBox(height: 12),
                        Pill(label: 'Server address', icon: Icons.dns_outlined, tone: PillTone.outline, onTap: () => editServerAddress(context)),
                      ],
                    ),
                  ),
                const _QuickActions(),
                _HomeSection(
                  title: 'Rooms',
                  subtitle: 'Quiet rooms a short walk from the sand',
                  onSeeAll: () => openSection(context, 'rooms'),
                  child: loading && rooms.isEmpty
                      ? const LoadingBlock(height: 120)
                      : _StayRail(units: rooms, icon: Icons.meeting_room_outlined, empty: 'Rooms will appear here as soon as they are added by the resort.'),
                ),
                _HomeSection(
                  title: 'Cottages',
                  subtitle: 'Open-air cottages on the beachfront',
                  onSeeAll: () => openSection(context, 'cottages'),
                  child: loading && cottages.isEmpty
                      ? const LoadingBlock(height: 120)
                      : _StayRail(units: cottages, icon: Icons.cottage_outlined, empty: 'Cottages will appear here as soon as they are added by the resort.'),
                ),
                if (activities.isNotEmpty)
                  _HomeSection(
                    title: 'Activities',
                    subtitle: 'Add one when you book a room or cottage',
                    onSeeAll: () => openSection(context, 'activities'),
                    child: _ActivityRail(activities: activities),
                  ),
                if (_maps(site['strip_gallery']).isNotEmpty) ...[
                  const SizedBox(height: 18),
                  _HomeGalleryStrip(photos: _maps(site['strip_gallery'])),
                ],
                _TourCard(
                  videoUrl: site['tour_video_url']?.toString(),
                  backgroundUrl: (_map(site['hero'])['images'] is List && (_map(site['hero'])['images'] as List).isNotEmpty)
                      ? (_map(site['hero'])['images'] as List).first.toString()
                      : null,
                ),
                const _ExclusiveCard(),
                _HomeSection(
                  title: 'About the resort',
                  onSeeAll: () => openSection(context, 'about'),
                  seeAllLabel: 'Read more',
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 16),
                    child: WebCard(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            '${resort['name'] ?? AppConfig.resortName} sits on the shore of ${resort['address'] ?? AppConfig.location}. Stay overnight in a room or cottage, spend a few hours by the water, and take a 360° tour of the grounds before you arrive.',
                            style: copyStyle,
                          ),
                          const SizedBox(height: 14),
                          Pill(
                            label: 'More about the resort',
                            trailing: Icons.arrow_forward_rounded,
                            tone: PillTone.navy,
                            dense: true,
                            onTap: () => openSection(context, 'about'),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
                _HomeSection(
                  title: 'Good to know',
                  subtitle: 'Arrival, hours, payment, and cancellations',
                  child: _GoodToKnow(resort: resort, policies: _map(site['policies'])),
                ),
                _HomeSection(
                  title: 'Guest reviews',
                  subtitle: count > 0 ? '${average.toStringAsFixed(1)} out of 5 from $count ${count == 1 ? 'guest' : 'guests'}' : 'Written by guests after their stay',
                  onSeeAll: () => openSection(context, 'reviews'),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      _ReviewRail(reviews: reviews),
                      Padding(
                        padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
                        child: Pill(
                          label: 'Write a review',
                          icon: Icons.rate_review_outlined,
                          tone: PillTone.outline,
                          dense: true,
                          expand: true,
                          onTap: () => openSection(context, 'my-reviews'),
                        ),
                      ),
                    ],
                  ),
                ),
                _HomeSection(
                  title: 'How to get here',
                  subtitle: resort['address']?.toString() ?? AppConfig.location,
                  child: _HowToGetHereCard(resort: resort),
                ),
              ],
            );
          },
        ),
      ],
    );
  }
}

/// The photo card at the top of Home: greeting, title, and the main buttons.
class _HomeHero extends StatefulWidget {
  const _HomeHero({required this.hero, this.guestName});
  final Map<String, dynamic> hero;
  final String? guestName;

  @override
  State<_HomeHero> createState() => _HomeHeroState();
}

class _HomeHeroState extends State<_HomeHero> {
  int _slide = 0;
  Timer? _timer;

  List<String> get _images => widget.hero['images'] is List ? (widget.hero['images'] as List).map((item) => item.toString()).where((item) => item.isNotEmpty).toList() : const [];

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(const Duration(seconds: 6), (_) {
      if (mounted && _images.length > 1) setState(() => _slide = (_slide + 1) % _images.length);
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final images = _images;
    final first = (widget.guestName ?? '').trim().split(RegExp(r'\s+')).first;
    final signedIn = first.isNotEmpty;
    final eyebrow = signedIn ? 'Hello, $first!' : (widget.hero['eyebrow']?.toString() ?? 'Baybay City, Leyte');
    final title = widget.hero['title']?.toString() ?? 'Welcome to Talisay';
    final accent = widget.hero['title_accent']?.toString() ?? 'Beach Resort.';
    final lead = widget.hero['lead']?.toString() ?? 'Rooms and cottages by the beach. Book by the night or by the hour.';
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 0),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(24),
        child: Stack(
          children: [
            Positioned.fill(
              child: AnimatedSwitcher(
                duration: const Duration(milliseconds: 1000),
                child: KeyedSubtree(
                  key: ValueKey(images.isEmpty ? -1 : _slide % images.length),
                  child: BannerPhoto(url: images.isEmpty ? null : images[_slide % images.length]),
                ),
              ),
            ),
            const Positioned.fill(
              child: DecoratedBox(
                decoration: BoxDecoration(
                  gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [Color(0x33082F49), Color(0xE6082F49)]),
                ),
              ),
            ),
            if (images.length > 1)
              Positioned(
                top: 14,
                right: 14,
                child: Row(
                  children: [
                    for (var i = 0; i < images.length; i++)
                      AnimatedContainer(
                        duration: const Duration(milliseconds: 250),
                        margin: const EdgeInsets.only(left: 5),
                        width: i == _slide % images.length ? 20 : 8,
                        height: 8,
                        decoration: BoxDecoration(color: i == _slide % images.length ? ResortTheme.sand : const Color(0x99FFFFFF), borderRadius: BorderRadius.circular(8)),
                      ),
                  ],
                ),
              ),
            Padding(
              padding: const EdgeInsets.fromLTRB(18, 56, 18, 18),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Eyebrow(eyebrow),
                  const SizedBox(height: 8),
                  Text.rich(
                    TextSpan(
                      children: [
                        TextSpan(text: '$title '),
                        TextSpan(text: accent, style: ResortTheme.serif(27, color: ResortTheme.gold, italic: true, height: 1.12)),
                      ],
                    ),
                    style: ResortTheme.serif(27, color: Colors.white, height: 1.12),
                  ),
                  const SizedBox(height: 8),
                  Text(lead, maxLines: 3, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Color(0xE6FFFFFF), fontSize: 13, height: 1.45)),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Round shortcut buttons under the search card.
class _QuickActions extends StatelessWidget {
  const _QuickActions();

  static const _items = [
    ('rooms', 'Rooms', Icons.meeting_room_outlined),
    ('cottages', 'Cottages', Icons.cottage_outlined),
    ('exclusive', 'Full resort', Icons.auto_awesome_outlined),
    ('activities', 'Activities', Icons.waves),
    ('tour', '360° tour', Icons.threesixty),
    ('reviews', 'Reviews', Icons.star_outline_rounded),
    ('about', 'About', Icons.info_outline),
    ('booking', 'Book stay', Icons.event_available_outlined),
  ];

  @override
  Widget build(BuildContext context) {
    Widget item((String, String, IconData) entry) => Expanded(
          child: InkWell(
            borderRadius: BorderRadius.circular(14),
            onTap: () => openSection(context, entry.$1),
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 8),
              child: Column(
                children: [
                  Container(
                    width: 48,
                    height: 48,
                    decoration: BoxDecoration(color: ResortTheme.ocean50, borderRadius: BorderRadius.circular(16), border: Border.all(color: ResortTheme.ocean100)),
                    child: Icon(entry.$3, color: ResortTheme.azure, size: 23),
                  ),
                  const SizedBox(height: 6),
                  Text(entry.$2, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: ResortTheme.ink)),
                ],
              ),
            ),
          ),
        );
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 0),
      child: WebCard(
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 8),
        child: Column(
          children: [
            Row(children: [for (final entry in _items.take(4)) item(entry)]),
            Row(children: [for (final entry in _items.skip(4)) item(entry)]),
          ],
        ),
      ),
    );
  }
}

/// A Home section: a bold title, a short line, and a See all link.
class _HomeSection extends StatelessWidget {
  const _HomeSection({required this.title, required this.child, this.subtitle, this.onSeeAll, this.seeAllLabel = 'See all'});
  final String title;
  final String? subtitle;
  final VoidCallback? onSeeAll;
  final String seeAllLabel;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(top: 24),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 6, 10),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(title, style: GoogleFonts.inter(fontSize: 18, fontWeight: FontWeight.w800, color: ResortTheme.navyDeep)),
                      if (subtitle != null) ...[
                        const SizedBox(height: 2),
                        Text(subtitle!, style: const TextStyle(fontSize: 12.5, color: ResortTheme.soft)),
                      ],
                    ],
                  ),
                ),
                if (onSeeAll != null) TextButton(onPressed: onSeeAll, child: Text(seeAllLabel)),
              ],
            ),
          ),
          child,
        ],
      ),
    );
  }
}

/// A sideways row of room or cottage cards.
class _StayRail extends StatelessWidget {
  const _StayRail({required this.units, required this.icon, required this.empty});
  final List<Map<String, dynamic>> units;
  final IconData icon;
  final String empty;

  @override
  Widget build(BuildContext context) {
    if (units.isEmpty) return Padding(padding: const EdgeInsets.symmetric(horizontal: 16), child: EmptyNote(empty, icon: icon));
    final ordered = [...units]..sort((a, b) => (_firstImage(a) == null ? 1 : 0).compareTo(_firstImage(b) == null ? 1 : 0));
    return SizedBox(
      height: 168 + MediaQuery.textScalerOf(context).scale(112),
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: 16),
        itemCount: ordered.length,
        separatorBuilder: (_, __) => const SizedBox(width: 12),
        itemBuilder: (context, index) => _StayCard(unit: ordered[index], icon: icon),
      ),
    );
  }
}

class _StayCard extends StatelessWidget {
  const _StayCard({required this.unit, required this.icon});
  final Map<String, dynamic> unit;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final image = _firstImage(unit);
    final videoUrl = unit['tour_video_url']?.toString() ?? '';
    final hasVideo = videoUrl.isNotEmpty;
    final hourly = _num(unit['hourly_rate'] ?? (_num(unit['price_per_night']) / 12));
    final placeholder = ColoredBox(color: ResortTheme.navyDeep, child: Center(child: Icon(icon, color: const Color(0x66FFFFFF), size: 40)));
    return SizedBox(
      width: 248,
      child: Material(
        color: Colors.white,
        clipBehavior: Clip.antiAlias,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18), side: const BorderSide(color: Color(0xFFE8EEF3))),
        child: InkWell(
          onTap: () => openUnit(context, unit),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              SizedBox(
                height: 128,
                width: double.infinity,
                child: Stack(
                  fit: StackFit.expand,
                  children: [
                    if (image != null) Image.network(image, fit: BoxFit.cover, errorBuilder: (_, __, ___) => placeholder) else placeholder,
                    Positioned(
                      top: 10,
                      left: 10,
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                        decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(999)),
                        child: Text(variantLabel(unit['variant']), style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: ResortTheme.navy)),
                      ),
                    ),
                    if (hasVideo)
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
                              padding: EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                              child: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Icon(Icons.threesixty, color: Colors.white, size: 13),
                                  SizedBox(width: 4),
                                  Text('360° video', style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.w700, color: Colors.white)),
                                ],
                              ),
                            ),
                          ),
                        ),
                      ),
                  ],
                ),
              ),
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(unit['unit_number']?.toString() ?? 'Stay',
                              maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 15.5, fontWeight: FontWeight.w800, color: ResortTheme.ink)),
                          const SizedBox(height: 2),
                          Text('${typeLabel(unit['unit_type'])} · up to ${partyLabel(unit)}',
                              maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12, color: ResortTheme.soft)),
                        ],
                      ),
                      Text.rich(
                        TextSpan(
                          children: [
                            TextSpan(text: '₱${_peso.format(_num(unit['price_per_night']))}', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: ResortTheme.azure)),
                            TextSpan(text: unit['unit_type'] == 'cottage' ? ' / day' : ' / night'),
                            TextSpan(text: unitAllowsHourly(unit) ? '  ·  ₱${_peso.format(hourly)} / hr' : (unit['unit_type'] == 'cottage' ? '  ·  day rate' : '  ·  nightly')),
                          ],
                        ),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(fontSize: 11.5, color: ResortTheme.soft),
                      ),
                      Row(
                        children: [
                          Expanded(
                            child: OutlinedButton(
                              onPressed: () => openUnit(context, unit),
                              style: OutlinedButton.styleFrom(
                                padding: const EdgeInsets.symmetric(vertical: 6),
                                minimumSize: const Size(0, 34),
                                side: const BorderSide(color: Color(0xFFCBD5E1)),
                                foregroundColor: ResortTheme.navy,
                                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                textStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
                              ),
                              child: const Text('Details'),
                            ),
                          ),
                          const SizedBox(width: 8),
                          Expanded(
                            child: FilledButton(
                              onPressed: () => bookUnit(context, unit),
                              style: FilledButton.styleFrom(
                                padding: const EdgeInsets.symmetric(vertical: 6),
                                minimumSize: const Size(0, 34),
                                backgroundColor: ResortTheme.navy,
                                foregroundColor: Colors.white,
                                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                textStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
                              ),
                              child: const Text('Book'),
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
      ),
    );
  }
}

class _ActivityRail extends StatelessWidget {
  const _ActivityRail({required this.activities});
  final List<Map<String, dynamic>> activities;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 108 + MediaQuery.textScalerOf(context).scale(66),
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: 16),
        itemCount: activities.length,
        separatorBuilder: (_, __) => const SizedBox(width: 12),
        itemBuilder: (context, index) {
          final activity = activities[index];
          final image = activity['image']?.toString() ?? '';
          const placeholder = ColoredBox(color: ResortTheme.navyDeep, child: Center(child: Icon(Icons.waves, color: Color(0x66FFFFFF), size: 34)));
          return SizedBox(
            width: 180,
            child: Material(
              color: Colors.white,
              clipBehavior: Clip.antiAlias,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16), side: const BorderSide(color: Color(0xFFE8EEF3))),
              child: InkWell(
                onTap: () => openActivity(context, activity),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    SizedBox(
                      height: 104,
                      width: double.infinity,
                      child: image.isEmpty ? placeholder : Image.network(image, fit: BoxFit.cover, errorBuilder: (_, __, ___) => placeholder),
                    ),
                    Expanded(
                      child: Padding(
                        padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Text(activity['title']?.toString() ?? 'Activity',
                                maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w800, color: ResortTheme.ink)),
                            Text(
                              activity['price'] == null ? 'Included with stay' : '₱${_peso.format(_num(activity['price']))} per guest',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: ResortTheme.azure),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          );
        },
      ),
    );
  }
}

class _TourCard extends StatelessWidget {
  const _TourCard({this.videoUrl, this.backgroundUrl});
  final String? videoUrl;
  final String? backgroundUrl;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 24, 16, 0),
      child: Material(
        clipBehavior: Clip.antiAlias,
        borderRadius: BorderRadius.circular(20),
        child: InkWell(
          onTap: () => openResortTour(context, videoUrl: videoUrl),
          child: SizedBox(
            height: 176,
            child: Stack(
              children: [
                Positioned.fill(child: BannerPhoto(url: backgroundUrl)),
                const Positioned.fill(
                  child: DecoratedBox(
                    decoration: BoxDecoration(gradient: LinearGradient(colors: [Color(0xF2082F49), Color(0x66082F49)])),
                  ),
                ),
                Padding(
                  padding: const EdgeInsets.all(18),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Eyebrow('Tour the resort', icon: Icons.threesixty),
                          const SizedBox(height: 6),
                          Text('Walk the resort before you arrive', maxLines: 1, overflow: TextOverflow.ellipsis, style: ResortTheme.title(18, color: Colors.white, height: 1.15)),
                          const SizedBox(height: 4),
                          const Text('Look around every scene in 360° from your screen before you reserve.', maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(color: Color(0xD9FFFFFF), fontSize: 12.5, height: 1.35)),
                        ],
                      ),
                      Row(
                        children: [
                          Pill(
                            label: 'Book a stay',
                            icon: Icons.event_available,
                            tone: PillTone.sand,
                            dense: true,
                            onTap: () => openSection(context, 'booking'),
                          ),
                          const SizedBox(width: 8),
                          Pill(
                            label: 'Full 360° tour',
                            icon: Icons.threesixty,
                            tone: PillTone.ghost,
                            dense: true,
                            onTap: () => openResortTour(context),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _ExclusiveCard extends StatelessWidget {
  const _ExclusiveCard();

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 0),
      child: Material(
        color: ResortTheme.sandSoft,
        borderRadius: BorderRadius.circular(20),
        child: InkWell(
          borderRadius: BorderRadius.circular(20),
          onTap: () => openSection(context, 'exclusive'),
          child: const Padding(
            padding: EdgeInsets.all(16),
            child: Row(
              children: [
                CircleAvatar(radius: 24, backgroundColor: ResortTheme.sand, child: Icon(Icons.auto_awesome, color: Colors.white)),
                SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Book the whole resort', style: TextStyle(fontSize: 15.5, fontWeight: FontWeight.w800, color: ResortTheme.ink)),
                      SizedBox(height: 2),
                      Text('Every room and cottage for one group: weddings, reunions, and outings.', style: TextStyle(fontSize: 12.5, color: Color(0xFF78350F), height: 1.4)),
                    ],
                  ),
                ),
                Icon(Icons.chevron_right_rounded, color: Color(0xFF92400E)),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Arrival, hours, payment, and cancellation notes as tap-to-open rows.
class _GoodToKnow extends StatelessWidget {
  const _GoodToKnow({required this.resort, required this.policies});
  final Map<String, dynamic> resort;
  final Map<String, dynamic> policies;

  @override
  Widget build(BuildContext context) {
    final late = resort['late_refund'] ?? 50;
    final same = resort['same_day'] ?? 0;
    final cancellation = policies['cancellation']?.toString() ??
        'Cancel 48 hours or more before your stay for a full refund of a confirmed payment. Between 24 and 48 hours, $late% is refunded. Within 24 hours, ${same == 0 ? 'the payment is no longer refundable' : '$same% is refunded'}.';
    final payment = policies['payment']?.toString() ??
        'Pay online with GCash or a card, either in full or with a down payment, and settle the balance at the desk.';
    final checkIn = resort['check_in']?.toString() ?? '2:00 PM';
    final checkOut = resort['check_out']?.toString() ?? '12:00 PM';
    final opens = resort['opens']?.toString() ?? '6:00 AM';
    final closes = resort['closes']?.toString() ?? '10:00 PM';
    final hourlyEnabled = resort['hourly_enabled'] != false;
    final hourlyRange = resort['hourly_range']?.toString() ?? '$opens to $closes';
    final items = [
      (
        Icons.receipt_long_outlined,
        'Bring your booking reference',
        'Show your reservation reference and payment confirmation at the front desk when you arrive. Standard check-in starts at $checkIn and check-out is at $checkOut.',
      ),
      (
        Icons.history,
        'Opening & stay hours',
        'The resort welcomes guests daily from $opens to $closes.${hourlyEnabled ? ' Hourly stays can start between $hourlyRange and end by $closes.' : ''} Online reservations are open from tomorrow up to 1 year in advance.',
      ),
      (Icons.account_balance_wallet_outlined, 'Payment options', payment),
      (Icons.undo, 'Changes and cancellations', cancellation),
    ];
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16),
      child: Container(
        clipBehavior: Clip.antiAlias,
        decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(18), border: Border.all(color: const Color(0xFFE8EEF3))),
        child: Column(
          children: [
            for (var i = 0; i < items.length; i++)
              Container(
                decoration: BoxDecoration(border: i == items.length - 1 ? null : const Border(bottom: BorderSide(color: Color(0xFFF1F5F9)))),
                child: ExpansionTile(
                  shape: const Border(),
                  collapsedShape: const Border(),
                  tilePadding: const EdgeInsets.symmetric(horizontal: 14),
                  childrenPadding: const EdgeInsets.fromLTRB(64, 0, 16, 14),
                  expandedCrossAxisAlignment: CrossAxisAlignment.start,
                  leading: Container(
                    width: 36,
                    height: 36,
                    decoration: BoxDecoration(color: ResortTheme.ocean50, borderRadius: BorderRadius.circular(11)),
                    child: Icon(items[i].$1, size: 19, color: ResortTheme.azure),
                  ),
                  title: Text(items[i].$2, style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700, color: ResortTheme.ink)),
                  children: [
                    Text(items[i].$3, style: const TextStyle(color: ResortTheme.muted, fontSize: 13.5, height: 1.55)),
                    if (i == items.length - 1)
                      TextButton(
                        style: TextButton.styleFrom(padding: EdgeInsets.zero),
                        onPressed: () => openSection(context, 'terms'),
                        child: const Text('Read the full terms'),
                      ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _ReviewRail extends StatelessWidget {
  const _ReviewRail({required this.reviews});
  final List<Map<String, dynamic>> reviews;

  @override
  Widget build(BuildContext context) {
    if (reviews.isEmpty) {
      return const Padding(
        padding: EdgeInsets.symmetric(horizontal: 16),
        child: EmptyNote('Guest reviews appear here after a stay is completed and the guest leaves a comment.', icon: Icons.format_quote),
      );
    }
    return SizedBox(
      height: 110 + MediaQuery.textScalerOf(context).scale(96),
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: 16),
        itemCount: reviews.length,
        separatorBuilder: (_, __) => const SizedBox(width: 12),
        itemBuilder: (context, index) => SizedBox(width: 280, child: ReviewCard(review: reviews[index], fixedHeight: true)),
      ),
    );
  }
}

class AccountTab extends StatelessWidget {
  const AccountTab({super.key});

  @override
  Widget build(BuildContext context) {
    final repo = ResortScope.of(context).repository;
    final user = repo.user;
    final signedIn = repo.token != null;
    final resort = _map(repo.cachedSite?['resort']);
    final name = user?['name']?.toString() ?? 'Guest';
    final resortName = resort['name']?.toString() ?? AppConfig.resortName;
    void go(String section) => openSection(context, section);
    return WebPage(
      title: 'Account',
      background: _appBackground,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
          child: Container(
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(22),
              gradient: const LinearGradient(colors: [ResortTheme.navyDeep, ResortTheme.navy], begin: Alignment.topLeft, end: Alignment.bottomRight),
            ),
            child: signedIn
                ? Row(
                    children: [
                      GuestAvatar(name: name, url: user?['avatar_url']?.toString() ?? '', size: 58),
                      const SizedBox(width: 14),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(name, maxLines: 1, overflow: TextOverflow.ellipsis, style: ResortTheme.title(18, color: Colors.white)),
                            const SizedBox(height: 2),
                            Text(user?['email']?.toString() ?? '', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Color(0xBFFFFFFF), fontSize: 12.5)),
                          ],
                        ),
                      ),
                      Pill(label: 'Edit', icon: Icons.edit_outlined, tone: PillTone.ghost, dense: true, onTap: () => go('profile')),
                    ],
                  )
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Welcome, guest', style: ResortTheme.title(20, color: Colors.white)),
                      const SizedBox(height: 4),
                      const Text('Log in to book, pay, and keep track of your stays. Chat works without an account.', style: TextStyle(color: Color(0xD9FFFFFF), fontSize: 13, height: 1.45)),
                      const SizedBox(height: 14),
                      Row(
                        children: [
                          Expanded(child: Pill(label: 'Log in', tone: PillTone.sand, dense: true, onTap: () => go('login'))),
                          const SizedBox(width: 10),
                          Expanded(child: Pill(label: 'Create account', tone: PillTone.light, dense: true, onTap: () => go('register'))),
                        ],
                      ),
                    ],
                  ),
          ),
        ),
        if (signedIn)
          MenuGroup(
            title: 'My account',
            children: [
              MenuTile(icon: Icons.person_outline, label: 'My profile', subtitle: 'Name, phone, photo, and password', onTap: () => go('profile')),
              MenuTile(icon: Icons.luggage_outlined, label: 'My bookings', onTap: () => go('bookings')),
              MenuTile(icon: Icons.notifications_none, label: 'Notifications', onTap: () => go('notifications')),
              MenuTile(icon: Icons.star_outline_rounded, label: 'My reviews', last: true, onTap: () => go('my-reviews')),
            ],
          ),
        MenuGroup(
          title: 'Explore the resort',
          children: [
            MenuTile(icon: Icons.info_outline, label: 'About the resort', onTap: () => go('about')),
            MenuTile(icon: Icons.meeting_room_outlined, label: 'Rooms', onTap: () => go('rooms')),
            MenuTile(icon: Icons.cottage_outlined, label: 'Cottages', onTap: () => go('cottages')),
            MenuTile(icon: Icons.auto_awesome_outlined, label: 'Exclusive full resort', onTap: () => go('exclusive')),
            MenuTile(icon: Icons.waves, label: 'Activities', onTap: () => go('activities')),
            MenuTile(icon: Icons.threesixty, label: '360° virtual tour', onTap: () => go('tour')),
            MenuTile(icon: Icons.format_quote_outlined, label: 'Guest reviews', last: true, onTap: () => go('reviews')),
          ],
        ),
        MenuGroup(
          title: 'Help',
          children: [
            MenuTile(icon: Icons.smart_toy_outlined, label: 'Ask Bobords', subtitle: 'AI resort assistant for rates, stays, and questions', onTap: () => openBobordsChat(context)),
            MenuTile(icon: Icons.description_outlined, label: 'Terms & policies', onTap: () => go('terms')),
            MenuTile(icon: Icons.dns_outlined, label: 'Server address', subtitle: AppConfig.apiBase, last: true, onTap: () => editServerAddress(context)),
          ],
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 20, 16, 0),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              for (final social in _accountSocialLinks(repo.cachedSite))
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 6),
                  child: Material(
                    color: social.$3,
                    shape: const CircleBorder(),
                    child: InkWell(
                      customBorder: const CircleBorder(),
                      onTap: () => launchUrl(Uri.parse(social.$1), mode: LaunchMode.externalApplication),
                      child: SizedBox(width: 48, height: 48, child: Icon(social.$2, color: Colors.white, size: 22)),
                    ),
                  ),
                ),
            ],
          ),
        ),
        if (signedIn)
          MenuGroup(
            title: 'Session',
            children: [MenuTile(icon: Icons.logout, label: 'Log out', danger: true, last: true, onTap: () => signOut(context))],
          ),
        Padding(
          padding: const EdgeInsets.only(top: 22),
          child: Text('© $resortName · Smart Tourism System', textAlign: TextAlign.center, style: const TextStyle(color: Color(0xFF94A3B8), fontSize: 12)),
        ),
      ],
    );
  }
}

/// The website's search bar under the hero: stay type, dates, and party size.
class SmartSearch extends StatefulWidget {
  const SmartSearch({super.key, this.flat = false, this.initialKind = 'all', this.initialCheckIn, this.initialCheckOut, this.initialGuests, this.initialRooms = 1});
  final bool flat;
  final String initialKind;
  final DateTime? initialCheckIn;
  final DateTime? initialCheckOut;
  final int? initialGuests;
  final int initialRooms;

  @override
  State<SmartSearch> createState() => _SmartSearchState();
}

class _SmartSearchState extends State<SmartSearch> {
  late String _kind = widget.initialKind;
  late DateTime? _checkIn = widget.initialCheckIn;
  late DateTime? _checkOut = widget.initialCheckOut;
  late int _adults = widget.initialGuests ?? 2;
  int _children = 0;
  late int _rooms = widget.initialRooms;

  static const _kinds = [
    ('all', 'Rooms & cottages', 'Show every place that fits your dates and guests'),
    ('room', 'Rooms only', 'Indoor rooms by the shore'),
    ('cottage', 'Cottages only', 'Open-air cottages on the beachfront'),
    ('exclusive', 'Exclusive full resort', 'Private stay for one group across every room and cottage'),
  ];

  String _pretty(DateTime? day) => day == null ? 'Add date' : DateFormat('MM/dd/yyyy').format(day);

  String get _party {
    final bits = ['$_adults ${_adults == 1 ? 'adult' : 'adults'}'];
    if (_children > 0) bits.add('$_children ${_children == 1 ? 'child' : 'children'}');
    return '${bits.join(', ')}, $_rooms ${_rooms == 1 ? 'room' : 'rooms'}';
  }

  Future<void> _pickKind() async {
    final picked = await showModalBottomSheet<String>(
      context: context,
      showDragHandle: true,
      backgroundColor: Colors.white,
      builder: (context) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              for (final kind in _kinds)
                Padding(
                  padding: const EdgeInsets.only(bottom: 6),
                  child: Material(
                    color: _kind == kind.$1 ? ResortTheme.ocean50 : Colors.white,
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14), side: BorderSide(color: _kind == kind.$1 ? ResortTheme.sky200 : Colors.transparent)),
                    child: InkWell(
                      borderRadius: BorderRadius.circular(14),
                      onTap: () => Navigator.pop(context, kind.$1),
                      child: Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                        child: Row(
                          children: [
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(kind.$2, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: ResortTheme.ink)),
                                  const SizedBox(height: 2),
                                  Text(kind.$3, style: const TextStyle(fontSize: 12, color: ResortTheme.soft)),
                                ],
                              ),
                            ),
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
    );
    if (picked != null) setState(() => _kind = picked);
  }

  Future<bool> _pickDates() async {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final tomorrow = today.add(const Duration(days: 1));
    final maxDate = DateTime(today.year + 1, today.month, today.day);
    final range = await showDateRangePicker(
      context: context,
      firstDate: tomorrow,
      lastDate: maxDate,
      initialDateRange: _checkIn != null && _checkOut != null && !_checkIn!.isBefore(tomorrow)
          ? DateTimeRange(start: _checkIn!, end: _checkOut!.isAfter(maxDate) ? maxDate : _checkOut!)
          : null,
      helpText: 'Check-in (from tomorrow) and check-out',
      saveText: 'Select',
    );
    if (range == null) return false;
    if (!range.end.isAfter(range.start)) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Check-out must be at least one night after check-in.')));
      return false;
    }
    setState(() {
      _checkIn = range.start;
      _checkOut = range.end;
    });
    return true;
  }

  Future<void> _pickGuests() async {
    await showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      backgroundColor: Colors.white,
      builder: (context) => StatefulBuilder(
        builder: (context, setLocal) {
          void change(void Function() update) {
            setState(update);
            setLocal(() {});
          }

          return SafeArea(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(22, 0, 22, 20),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  _Counter(title: 'Room', value: _rooms, min: 1, max: 10, onChanged: (v) => change(() => _rooms = v)),
                  _Counter(title: 'Adults', subtitle: 'Ages 18 or above', value: _adults, min: 1, max: 100 - _children, onChanged: (v) => change(() => _adults = v)),
                  _Counter(title: 'Children', subtitle: 'Ages 0–17', value: _children, min: 0, max: 100 - _adults, onChanged: (v) => change(() => _children = v)),
                  const SizedBox(height: 8),
                  const Text(
                    'Adults and children are counted together for occupancy. Each booking reserves one room or cottage; raise Rooms to prefer larger units that can cover that party size, then book extra units separately if you still need more space.',
                    style: TextStyle(color: ResortTheme.soft, fontSize: 12, height: 1.45),
                  ),
                  const SizedBox(height: 14),
                  Pill(label: 'Done', tone: PillTone.navy, expand: true, onTap: () => Navigator.pop(context)),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  Future<void> _search() async {
    if (_checkIn == null || _checkOut == null) {
      final ok = await _pickDates();
      if (!ok || !mounted) return;
    }
    await openSearch(
      context,
      kind: _kind,
      checkIn: _checkIn!,
      checkOut: _checkOut!,
      guests: _adults + _children,
      rooms: _rooms,
    );
  }

  @override
  Widget build(BuildContext context) {
    final card = Container(
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: const Color(0x0F0F172A)),
        boxShadow: widget.flat ? null : const [BoxShadow(color: Color(0x38082F49), blurRadius: 50, offset: Offset(0, 18))],
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        children: [
          _SearchField(icon: Icons.search, label: 'Stay type', value: _kinds.firstWhere((kind) => kind.$1 == _kind).$2, onTap: _pickKind, chevron: true),
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Expanded(child: _SearchField(icon: Icons.login_rounded, label: 'Check-in', value: _pretty(_checkIn), onTap: _pickDates)),
                const VerticalDivider(width: 1, color: Color(0xFFE8EEF3)),
                Expanded(child: _SearchField(icon: Icons.logout_rounded, label: 'Check-out', value: _pretty(_checkOut), onTap: _pickDates)),
              ],
            ),
          ),
          _SearchField(icon: Icons.people_outline, label: 'Guests & rooms', value: _party, onTap: _pickGuests, chevron: true),
          Padding(
            padding: const EdgeInsets.all(12),
            child: Material(
              color: ResortTheme.azure,
              borderRadius: BorderRadius.circular(14),
              child: InkWell(
                borderRadius: BorderRadius.circular(14),
                onTap: _search,
                child: SizedBox(
                  height: 48,
                  width: double.infinity,
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      const Icon(Icons.search, color: Colors.white, size: 20),
                      const SizedBox(width: 8),
                      Text('Search stays', style: GoogleFonts.inter(color: Colors.white, fontSize: 15, fontWeight: FontWeight.w800)),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
    return Padding(padding: EdgeInsets.symmetric(horizontal: widget.flat ? 0 : 18), child: card);
  }
}

class _SearchField extends StatelessWidget {
  const _SearchField({required this.icon, required this.label, required this.value, required this.onTap, this.chevron = false});
  final IconData icon;
  final String label;
  final String value;
  final VoidCallback onTap;
  final bool chevron;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Container(
        constraints: const BoxConstraints(minHeight: 58),
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: Color(0xFFE8EEF3)))),
        child: Row(
          children: [
            Icon(icon, color: ResortTheme.azure, size: 20),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(label.toUpperCase(), style: GoogleFonts.inter(fontSize: 10.5, fontWeight: FontWeight.w700, letterSpacing: 0.9, color: ResortTheme.soft)),
                  const SizedBox(height: 2),
                  Text(value, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: ResortTheme.ink)),
                ],
              ),
            ),
            if (chevron) const Icon(Icons.keyboard_arrow_down, color: Color(0xFF94A3B8), size: 20),
          ],
        ),
      ),
    );
  }
}

class _Counter extends StatelessWidget {
  const _Counter({required this.title, this.subtitle, required this.value, required this.min, required this.max, required this.onChanged});
  final String title;
  final String? subtitle;
  final int value;
  final int min;
  final int max;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context) {
    Widget button(IconData icon, bool enabled, int next) => SizedBox(
          width: 36,
          height: 36,
          child: OutlinedButton(
            style: OutlinedButton.styleFrom(
              padding: EdgeInsets.zero,
              minimumSize: const Size(36, 36),
              side: const BorderSide(color: Color(0xFFCBD5E1)),
              foregroundColor: ResortTheme.azure,
              shape: const CircleBorder(),
            ),
            onPressed: enabled ? () => onChanged(next) : null,
            child: Icon(icon, size: 18),
          ),
        );
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 12),
      decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: Color(0xFFF1F5F9)))),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: ResortTheme.ink)),
                if (subtitle != null) Text(subtitle!, style: const TextStyle(fontSize: 12, color: Color(0xFF94A3B8))),
              ],
            ),
          ),
          button(Icons.remove, value > min, value - 1),
          SizedBox(width: 40, child: Text('$value', textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16))),
          button(Icons.add, value < max, value + 1),
        ],
      ),
    );
  }
}

/// The light blue pill used for unit and activity names (lp-unit-list).
class UnitChip extends StatelessWidget {
  const UnitChip(this.text, {super.key});
  final String text;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 7),
      decoration: BoxDecoration(color: ResortTheme.ocean100, borderRadius: BorderRadius.circular(999)),
      child: Text(text, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: ResortTheme.navy)),
    );
  }
}

class Stars extends StatelessWidget {
  const Stars(this.count, {super.key, this.size = 14});
  final int count;
  final double size;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [for (var i = 0; i < count.clamp(0, 5); i++) Icon(Icons.star_rounded, size: size + 2, color: ResortTheme.sand)],
    );
  }
}

/// A guest review card (lp-review).
class ReviewCard extends StatelessWidget {
  const ReviewCard({super.key, required this.review, this.fixedHeight = false});
  final Map<String, dynamic> review;
  final bool fixedHeight;

  @override
  Widget build(BuildContext context) {
    final name = review['name']?.toString() ?? 'Resort guest';
    final stars = (review['rating'] as num?)?.toInt() ?? 0;
    final unit = review['unit']?.toString() ?? '';
    final comment = Text(
      review['comment']?.toString() ?? '',
      maxLines: fixedHeight ? 5 : null,
      overflow: fixedHeight ? TextOverflow.ellipsis : null,
      style: const TextStyle(color: Color(0xFF334155), height: 1.75, fontSize: 14),
    );
    return Container(
      width: double.infinity,
      margin: fixedHeight ? null : const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: const Color(0xFFE8EEF3)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 46,
                height: 46,
                alignment: Alignment.center,
                decoration: const BoxDecoration(shape: BoxShape.circle, color: ResortTheme.ocean100),
                child: Text(name.isEmpty ? 'G' : name[0].toUpperCase(), style: const TextStyle(color: ResortTheme.navy, fontWeight: FontWeight.w800, fontSize: 18)),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700, color: ResortTheme.ink)),
                    if ((review['when'] ?? '').toString().isNotEmpty) Text(review['when'].toString(), style: const TextStyle(fontSize: 12, color: ResortTheme.soft)),
                  ],
                ),
              ),
              Stars(stars),
            ],
          ),
          const SizedBox(height: 14),
          if (fixedHeight) Expanded(child: comment) else comment,
          if (unit.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text('Stayed in $unit', style: const TextStyle(fontSize: 12, color: ResortTheme.azure, fontWeight: FontWeight.w700)),
          ],
        ],
      ),
    );
  }
}

/// Address, phone, email, and hours rows (lp-contact-card).
class ContactCards extends StatelessWidget {
  const ContactCards({super.key, required this.resort});
  final Map<String, dynamic> resort;

  @override
  Widget build(BuildContext context) {
    final address = resort['address']?.toString() ?? AppConfig.location;
    final phone = resort['phone']?.toString() ?? '';
    final email = resort['email']?.toString() ?? '';
    final map = Uri.parse('https://www.google.com/maps/search/?api=1&query=${Uri.encodeComponent('${resort['name'] ?? AppConfig.resortName}, $address')}');
    return Column(
      children: [
        _ContactRow(icon: Icons.place, title: 'Address', value: address, onTap: () => launchUrl(map, mode: LaunchMode.externalApplication)),
        if (phone.isNotEmpty) _ContactRow(icon: Icons.phone, title: 'Phone', value: phone, onTap: () => launchUrl(Uri.parse('tel:${phone.replaceAll(RegExp(r'[^0-9+]'), '')}'))),
        if (email.isNotEmpty) _ContactRow(icon: Icons.email, title: 'Email', value: email, onTap: () => launchUrl(Uri.parse('mailto:$email'))),
        _ContactRow(icon: Icons.schedule, title: 'Open daily', value: '${resort['opens'] ?? '6:00 AM'} – ${resort['closes'] ?? '10:00 PM'}'),
      ],
    );
  }
}

class _ContactRow extends StatelessWidget {
  const _ContactRow({required this.icon, required this.title, required this.value, this.onTap});
  final IconData icon;
  final String title;
  final String value;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 18),
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: ResortTheme.line))),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(icon, color: ResortTheme.azure, size: 21),
            const SizedBox(width: 16),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title.toUpperCase(), style: GoogleFonts.inter(fontSize: 11, letterSpacing: 1.5, color: ResortTheme.soft, fontWeight: FontWeight.w700)),
                  const SizedBox(height: 4),
                  Text(value, style: const TextStyle(color: ResortTheme.ink, fontWeight: FontWeight.w600, fontSize: 15)),
                ],
              ),
            ),
            if (onTap != null) const Icon(Icons.north_east, size: 16, color: Color(0xFF94A3B8)),
          ],
        ),
      ),
    );
  }
}

/// A future-backed website page: banner first, then the content once the site details load.
class _SitePage extends StatefulWidget {
  const _SitePage({required this.active, required this.banner, required this.builder});
  final String active;
  final Widget banner;
  final List<Widget> Function(BuildContext context, Map<String, dynamic> site) builder;

  @override
  State<_SitePage> createState() => _SitePageState();
}

class _SitePageState extends State<_SitePage> {
  Future<Map<String, dynamic>>? _site;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _site ??= ResortScope.of(context).repository.site();
  }

  @override
  Widget build(BuildContext context) {
    return WebPage(
      active: widget.active,
      onRefresh: () async {
        final next = ResortScope.of(context).repository.site();
        setState(() {
          _site = next;
        });
        await next;
      },
      children: [
        widget.banner,
        FutureBuilder<Map<String, dynamic>>(
          future: _site,
          builder: (context, snapshot) {
            if (snapshot.hasError) {
              return const Padding(padding: EdgeInsets.all(22), child: EmptyNote('This page could not be loaded. Pull down to try again.', icon: Icons.wifi_off));
            }
            if (!snapshot.hasData) return const LoadingBlock(height: 240);
            return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: widget.builder(context, snapshot.data!));
          },
        ),
      ],
    );
  }
}

class AboutPage extends StatelessWidget {
  const AboutPage({super.key});

  @override
  Widget build(BuildContext context) {
    final cached = ResortScope.of(context).repository.cachedSite;
    final resort = _map(cached?['resort']);
    return _SitePage(
      active: 'about',
      banner: PageBanner(
        eyebrow: resort['address']?.toString() ?? AppConfig.location,
        title: 'About ${resort['name'] ?? AppConfig.resortName}',
        lead: 'Our story, what we stand for, and a look around the resort before you arrive.',
      ),
      builder: (context, site) {
        final about = _map(site['about']);
        final gallery = _maps(site['gallery']);
        final paragraphs = about['story_paragraphs'] is List
            ? (about['story_paragraphs'] as List).map((e) => e.toString()).where((e) => e.trim().isNotEmpty).toList()
            : [if ((about['story']?.toString() ?? '').trim().isNotEmpty) about['story'].toString()];
        return [
          WebSection(
            children: [
              const SectionLabel('Our story'),
              const SectionTitle('A beach stay the way it should be'),
              const SizedBox(height: 14),
              for (var i = 0; i < paragraphs.length; i++) ...[
                Text(paragraphs[i], style: copyStyle),
                if (i < paragraphs.length - 1) const SizedBox(height: 12),
              ],
            ],
          ),
          WebSection(
            top: 40,
            bottom: 8,
            children: [
              _VmCard(icon: Icons.visibility_outlined, title: 'Vision', body: about['vision']?.toString() ?? ''),
              const SizedBox(height: 16),
              _VmCard(icon: Icons.explore_outlined, title: 'Mission', body: about['mission']?.toString() ?? ''),
            ],
          ),
          WebSection(
            top: 40,
            bottom: 48,
            children: [
              const SectionLabel('Gallery'),
              const SectionTitle('Around the resort'),
              const SizedBox(height: 18),
              if (gallery.isEmpty)
                const EmptyNote('Photos of the views and attractions will appear here once the resort adds them.', icon: Icons.photo_library_outlined)
              else
                GridView.count(
                  crossAxisCount: 2,
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  mainAxisSpacing: 12,
                  crossAxisSpacing: 12,
                  children: [for (final photo in gallery) _GalleryTile(photo: photo)],
                ),
            ],
          ),
        ];
      },
    );
  }
}

class _VmCard extends StatelessWidget {
  const _VmCard({required this.icon, required this.title, required this.body});
  final IconData icon;
  final String title;
  final String body;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(26),
      decoration: BoxDecoration(color: ResortTheme.paper, borderRadius: BorderRadius.circular(24), border: Border.all(color: ResortTheme.line)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          InfoIcon(icon),
          const SizedBox(height: 16),
          SectionTitle(title, size: 28),
          const SizedBox(height: 10),
          Text(body, style: copyStyle),
        ],
      ),
    );
  }
}

class _GalleryTile extends StatelessWidget {
  const _GalleryTile({required this.photo});
  final Map<String, dynamic> photo;

  @override
  Widget build(BuildContext context) {
    final image = photo['image']?.toString() ?? '';
    final title = photo['title']?.toString() ?? '';
    return GestureDetector(
      onTap: image.isEmpty
          ? null
          : () => showDialog<void>(
                context: context,
                builder: (context) => Dialog(
                  backgroundColor: Colors.transparent,
                  insetPadding: const EdgeInsets.all(16),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Image.network(image, fit: BoxFit.contain),
                      if (title.isNotEmpty || (photo['caption'] ?? '').toString().isNotEmpty) ...[
                        const SizedBox(height: 10),
                        Text([title, photo['caption'] ?? ''].where((part) => part.toString().isNotEmpty).join(' · '),
                            textAlign: TextAlign.center, style: const TextStyle(color: Colors.white, fontSize: 15)),
                      ],
                    ],
                  ),
                ),
              ),
      child: ClipRRect(
        borderRadius: BorderRadius.zero,
        child: Stack(
          fit: StackFit.expand,
          children: [
            if (image.isNotEmpty)
              Image.network(image, fit: BoxFit.cover, errorBuilder: (_, __, ___) => const ColoredBox(color: ResortTheme.navyDeep))
            else
              const ColoredBox(color: ResortTheme.navyDeep),
            if (title.isNotEmpty)
              Positioned(
                left: 0,
                right: 0,
                bottom: 0,
                child: Container(
                  padding: const EdgeInsets.fromLTRB(10, 18, 10, 8),
                  decoration: const BoxDecoration(gradient: LinearGradient(begin: Alignment.bottomCenter, end: Alignment.topCenter, colors: [Color(0xCC082F49), Color(0x00082F49)])),
                  child: Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 12.5)),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _HomeGalleryStrip extends StatefulWidget {
  const _HomeGalleryStrip({required this.photos});
  final List<Map<String, dynamic>> photos;

  @override
  State<_HomeGalleryStrip> createState() => _HomeGalleryStripState();
}

class _HomeGalleryStripState extends State<_HomeGalleryStrip> {
  final _ctrl = ScrollController();
  Timer? _timer;
  bool _paused = false;

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(const Duration(milliseconds: 30), (_) {
      if (_paused || !_ctrl.hasClients) return;
      final max = _ctrl.position.maxScrollExtent;
      if (max <= 0) return;
      final next = _ctrl.offset + 0.9;
      if (next >= max) {
        _ctrl.jumpTo(0);
      } else {
        _ctrl.jumpTo(next);
      }
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _ctrl.dispose();
    super.dispose();
  }

  Future<void> _openFull(BuildContext context, String imageUrl) async {
    setState(() => _paused = true);
    await showDialog<void>(
      context: context,
      barrierColor: Colors.transparent,
      builder: (ctx) => Dialog(
        backgroundColor: Colors.transparent,
        elevation: 0,
        insetPadding: const EdgeInsets.all(16),
        child: Stack(
          alignment: Alignment.topRight,
          children: [
            AspectRatio(
              aspectRatio: 16 / 10,
              child: Image.network(imageUrl, fit: BoxFit.cover),
            ),
            Padding(
              padding: const EdgeInsets.all(8),
              child: IconButton(
                style: IconButton.styleFrom(backgroundColor: const Color(0xAA082F49), foregroundColor: Colors.white),
                onPressed: () => Navigator.of(ctx).pop(),
                icon: const Icon(Icons.close_rounded, size: 20),
              ),
            ),
          ],
        ),
      ),
    );
    if (mounted) setState(() => _paused = false);
  }

  @override
  Widget build(BuildContext context) {
    final urls = widget.photos.map((p) => p['image']?.toString() ?? '').where((u) => u.isNotEmpty).toList();
    if (urls.isEmpty) return const SizedBox.shrink();
    final items = [...urls, ...urls];
    return SizedBox(
      height: 195,
      child: ListView.builder(
        controller: _ctrl,
        scrollDirection: Axis.horizontal,
        itemCount: items.length,
        itemBuilder: (context, idx) {
          final url = items[idx];
          return GestureDetector(
            onTap: () => _openFull(context, url),
            child: SizedBox(
              width: 240,
              height: 195,
              child: Image.network(
                url,
                fit: BoxFit.cover,
                errorBuilder: (_, __, ___) => const ColoredBox(color: ResortTheme.navyDeep),
              ),
            ),
          );
        },
      ),
    );
  }
}

class _HowToGetHereCard extends StatelessWidget {
  const _HowToGetHereCard({required this.resort});
  final Map<String, dynamic> resort;

  @override
  Widget build(BuildContext context) {
    final name = resort['name']?.toString() ?? AppConfig.resortName;
    final address = resort['address']?.toString() ?? AppConfig.location;
    final mapUri = Uri.parse('https://www.google.com/maps/search/?api=1&query=${Uri.encodeComponent('$name, $address')}');
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16),
      child: WebCard(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Container(
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                color: const Color(0xFFF0F9FF),
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: const Color(0xFFBAE6FD)),
              ),
              child: Row(
                children: [
                  Container(
                    width: 44,
                    height: 44,
                    decoration: BoxDecoration(
                      color: ResortTheme.navy,
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: const Icon(Icons.map_outlined, color: Colors.white, size: 22),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(name, style: const TextStyle(fontWeight: FontWeight.w800, color: ResortTheme.navyDeep, fontSize: 14)),
                        const SizedBox(height: 2),
                        Text(address, style: const TextStyle(fontSize: 12.5, color: ResortTheme.muted)),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 12),
            Text(
              'The resort is in $address. Tricycles and habal-habal from Baybay City proper know the way to Maslug beach.',
              style: copyStyle,
            ),
            const SizedBox(height: 14),
            Row(
              children: [
                Expanded(
                  child: Pill(
                    label: 'Open in Maps',
                    icon: Icons.directions_outlined,
                    tone: PillTone.navy,
                    dense: true,
                    expand: true,
                    onTap: () => launchUrl(mapUri, mode: LaunchMode.externalApplication),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Pill(
                    label: '360° Tour',
                    icon: Icons.threesixty,
                    tone: PillTone.outline,
                    dense: true,
                    expand: true,
                    onTap: () => openSection(context, 'tour'),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class ActivitiesPage extends StatelessWidget {
  const ActivitiesPage({super.key});

  @override
  Widget build(BuildContext context) {
    return _SitePage(
      active: 'activities',
      banner: const PageBanner(
        eyebrow: 'Things to do',
        title: 'Activities',
        lead: 'Snorkeling, island hopping, and other activities you can add to a room or cottage booking.',
      ),
      builder: (context, site) {
        final activities = _maps(site['activities']);
        return [
          WebSection(
            bottom: 40,
            children: [
              SectionLabel('${activities.length} ${activities.length == 1 ? 'activity' : 'activities'}'),
              const SectionTitle('Plan your day by the water'),
              const SizedBox(height: 12),
              const Text('Add an activity when you book a room or cottage. Spots are limited each day.', style: copyStyle),
              const SizedBox(height: 22),
              if (activities.isEmpty)
                const EmptyNote('Activities will appear here as soon as the resort adds them.', icon: Icons.waves)
              else
                for (final activity in activities) ActivityCard(activity: activity),
            ],
          ),
        ];
      },
    );
  }
}

class ActivityCard extends StatelessWidget {
  const ActivityCard({super.key, required this.activity});
  final Map<String, dynamic> activity;

  @override
  Widget build(BuildContext context) {
    final image = activity['image']?.toString() ?? '';
    final facts = <(IconData, String)>[
      if ((activity['schedule'] ?? '').toString().isNotEmpty) (Icons.schedule, activity['schedule'].toString()),
      if ((activity['duration'] ?? '').toString().isNotEmpty) (Icons.timelapse, activity['duration'].toString()),
      if (activity['max_guests'] != null) (Icons.people_outline, 'Up to ${activity['max_guests']} guests'),
    ];
    return Container(
      margin: const EdgeInsets.only(bottom: 18),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(24),
        border: Border.all(color: ResortTheme.line),
        boxShadow: const [BoxShadow(color: Color(0x0F082F49), blurRadius: 24, offset: Offset(0, 10))],
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          GestureDetector(
            onTap: () => openActivity(context, activity),
            child: AspectRatio(
              aspectRatio: 16 / 10,
              child: Stack(
                fit: StackFit.expand,
                children: [
                  if (image.isNotEmpty)
                    Image.network(image, fit: BoxFit.cover, errorBuilder: (_, __, ___) => const ColoredBox(color: ResortTheme.navyDeep, child: Icon(Icons.waves, color: Color(0x66FFFFFF), size: 48)))
                  else
                    const ColoredBox(color: ResortTheme.navyDeep, child: Icon(Icons.waves, color: Color(0x66FFFFFF), size: 48)),
                  Positioned(
                    top: 14,
                    right: 14,
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                      decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(999)),
                      child: Text(
                        activity['price'] == null ? 'Included' : '₱${_peso.format(_num(activity['price']))} / guest',
                        style: const TextStyle(fontWeight: FontWeight.w800, color: ResortTheme.navy, fontSize: 12.5),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(activity['title']?.toString() ?? 'Activity', style: ResortTheme.title(18)),
                if ((activity['description'] ?? '').toString().isNotEmpty) ...[
                  const SizedBox(height: 8),
                  Text(activity['description'].toString(), style: const TextStyle(color: ResortTheme.muted, height: 1.65, fontSize: 14)),
                ],
                if (facts.isNotEmpty) ...[
                  const SizedBox(height: 12),
                  Wrap(
                    spacing: 14,
                    runSpacing: 6,
                    children: [
                      for (final fact in facts)
                        Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(fact.$1, size: 15, color: ResortTheme.azure),
                            const SizedBox(width: 5),
                            Text(fact.$2, style: const TextStyle(fontSize: 12.5, color: ResortTheme.navy, fontWeight: FontWeight.w600)),
                          ],
                        ),
                    ],
                  ),
                ],
                const SizedBox(height: 16),
                Wrap(
                  spacing: 10,
                  runSpacing: 10,
                  children: [
                    Pill(label: 'View details', icon: Icons.info_outline, tone: PillTone.outline, dense: true, onTap: () => openActivity(context, activity)),
                    if (activity['is_bookable'] == true)
                      Pill(label: 'Add to a booking', icon: Icons.add_circle_outline, tone: PillTone.navy, dense: true, onTap: () => openSection(context, 'booking')),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

Future<void> openActivity(BuildContext context, Map<String, dynamic> activity) => Navigator.push<void>(context, MaterialPageRoute(builder: (_) => ActivityDetailPage(activity: activity)));

class ActivityDetailPage extends StatelessWidget {
  const ActivityDetailPage({super.key, required this.activity});
  final Map<String, dynamic> activity;

  String _text(String key) => (activity[key] ?? '').toString().trim();

  @override
  Widget build(BuildContext context) {
    final image = _text('image');
    final title = _text('title').isEmpty ? 'Activity' : _text('title');
    final schedule = _text('schedule').isEmpty ? 'By arrangement' : _text('schedule');
    final hasPrice = activity['price'] != null;
    final price = hasPrice ? '₱${_peso.format(_num(activity['price']))}' : 'Included';
    final bookable = activity['is_bookable'] == true;
    final facts = <(IconData, String, String)>[
      (Icons.schedule, 'Schedule', schedule),
      if (_text('duration').isNotEmpty) (Icons.timelapse, 'Duration', _text('duration')),
      if (activity['max_guests'] != null) (Icons.people_outline, 'Group size', 'Up to ${activity['max_guests']} people per booking'),
      if (activity['daily_limit'] != null) (Icons.event_available, 'Spots each day', '${activity['daily_limit']} people'),
      if (_text('meeting_point').isNotEmpty) (Icons.place_outlined, 'Meeting point', _text('meeting_point')),
    ];
    return WebPage(
      active: 'activities',
      title: title,
      children: [
        PageBanner(
          image: image.isEmpty ? null : image,
          eyebrow: 'All activities',
          eyebrowIcon: Icons.arrow_back,
          onEyebrow: () => Navigator.maybePop(context),
          title: title,
          lead: '$schedule · ${hasPrice ? '$price per person' : 'Included with your stay'}',
        ),
        WebSection(
          top: 26,
          bottom: 44,
          children: [
            WebCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Text(price, style: ResortTheme.title(24)),
                      const SizedBox(width: 8),
                      Padding(
                        padding: const EdgeInsets.only(bottom: 5),
                        child: Text(hasPrice ? 'per person' : 'with your stay', style: const TextStyle(fontSize: 12.5, color: ResortTheme.soft, fontWeight: FontWeight.w600)),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  Text(
                    bookable ? 'Add it when you book a room or cottage. It is booked for your check-in day.' : 'This activity is arranged at the resort. Ask the front desk to reserve a slot.',
                    style: const TextStyle(fontSize: 13, color: ResortTheme.muted, height: 1.5),
                  ),
                  const SizedBox(height: 16),
                  Pill(
                    label: bookable ? 'Add to a booking' : 'Ask the resort',
                    icon: bookable ? Icons.add_circle_outline : Icons.chat_bubble_outline,
                    tone: PillTone.sand,
                    expand: true,
                    onTap: () => openSection(context, bookable ? 'booking' : 'contact'),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 30),
            const SectionLabel('About this activity'),
            Text(
              _text('description').isEmpty ? 'An activity arranged by the resort staff. Ask the front desk for more about it.' : _text('description'),
              style: copyStyle,
            ),
            const SizedBox(height: 26),
            const SectionLabel('Details'),
            for (final fact in facts) _ActivityFact(icon: fact.$1, label: fact.$2, value: fact.$3),
            if (_text('included').isNotEmpty) ...[
              const SizedBox(height: 22),
              const SectionLabel('What is included'),
              Text(_text('included'), style: copyStyle),
            ],
            if (_text('what_to_bring').isNotEmpty) ...[
              const SizedBox(height: 22),
              const SectionLabel('What to bring'),
              Text(_text('what_to_bring'), style: copyStyle),
            ],
            const SizedBox(height: 22),
            const SectionLabel('Good to know'),
            if (bookable) ...[
              const _ActivityFact(icon: Icons.house_outlined, label: 'Booking', value: 'Choose your dates and a room or cottage first, then add this activity.'),
              _ActivityFact(icon: Icons.payments_outlined, label: 'Price', value: hasPrice ? 'Per person, added to your booking total.' : 'Included at no extra cost.'),
            ],
            const _ActivityFact(icon: Icons.cloud_outlined, label: 'Weather', value: 'Water activities may move or stop in bad weather. The staff will tell you on the day.'),
          ],
        ),
      ],
    );
  }
}

class _ActivityFact extends StatelessWidget {
  const _ActivityFact({required this.icon, required this.label, required this.value});
  final IconData icon;
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: WebCard(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(icon, size: 20, color: ResortTheme.azure),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(label, style: const TextStyle(fontSize: 12, color: ResortTheme.soft, fontWeight: FontWeight.w700)),
                  const SizedBox(height: 2),
                  Text(value, style: const TextStyle(fontSize: 14, color: ResortTheme.ink, fontWeight: FontWeight.w600, height: 1.4)),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class TermsPoliciesPage extends StatelessWidget {
  const TermsPoliciesPage({super.key});

  @override
  Widget build(BuildContext context) {
    return _SitePage(
      active: 'terms',
      banner: const PageBanner(
        eyebrow: 'Policies',
        title: 'Terms & policies',
        lead: 'Cancellation and payment rules for rooms, cottages, and exclusive bookings.',
      ),
      builder: (context, site) {
        final policies = _map(site['policies']);
        final cancellation = policies['cancellation']?.toString().trim() ?? '';
        final payment = policies['payment']?.toString().trim() ?? '';
        final links = _map(site['links']);
        final webTerms = links['terms']?.toString() ?? '';
        return [
          WebSection(
            bottom: 40,
            children: [
              const SectionLabel('Before you book'),
              const SectionTitle('Guest policies'),
              const SizedBox(height: 14),
              WebCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Cancellation', style: ResortTheme.title(16)),
                    const SizedBox(height: 8),
                    Text(
                      cancellation.isEmpty ? 'Full refund when you cancel early enough before check-in. Ask the desk for the exact window.' : cancellation,
                      style: copyStyle,
                    ),
                    const SizedBox(height: 18),
                    Text('Payment', style: ResortTheme.title(16)),
                    const SizedBox(height: 8),
                    Text(
                      payment.isEmpty ? 'Pay online with Card or GCash, then send the reference and receipt for verification.' : payment,
                      style: copyStyle,
                    ),
                  ],
                ),
              ),
              if (webTerms.isNotEmpty) ...[
                const SizedBox(height: 16),
                Pill(
                  label: 'Open full terms on the website',
                  icon: Icons.open_in_new,
                  tone: PillTone.outline,
                  expand: true,
                  onTap: () => launchUrl(Uri.parse(webTerms), mode: LaunchMode.externalApplication),
                ),
              ],
            ],
          ),
        ];
      },
    );
  }
}

class ContactPage extends StatelessWidget {
  const ContactPage({super.key});

  @override
  Widget build(BuildContext context) {
    return _SitePage(
      active: 'contact',
      banner: const PageBanner(
        eyebrow: 'We are here to help',
        title: 'Contact Us',
        lead: 'Questions about a stay, a group booking, or the resort itself? Call or email the front desk.',
      ),
      builder: (context, site) {
        final resort = _map(site['resort']);
        final address = resort['address']?.toString() ?? AppConfig.location;
        final map = Uri.parse('https://www.google.com/maps/search/?api=1&query=${Uri.encodeComponent('${resort['name'] ?? AppConfig.resortName}, $address')}');
        return [
          WebSection(
            children: [
              const SectionLabel('Contact details'),
              const SectionTitle('Reach us'),
              const SizedBox(height: 12),
              const Text('The front desk answers during opening hours. To reserve a room, a cottage, or the whole resort, use Booking.', style: copyStyle),
              const SizedBox(height: 6),
              ContactCards(resort: resort),
            ],
          ),
          WebSection(
            top: 36,
            bottom: 48,
            children: [
              const SectionLabel('Find us'),
              const SectionTitle('How to get here'),
              const SizedBox(height: 12),
              Text('The resort is in $address. Tricycles and habal-habal from Baybay City proper know the way to Maslug beach.', style: copyStyle),
              const SizedBox(height: 20),
              Wrap(
                spacing: 10,
                runSpacing: 10,
                children: [
                  Pill(label: 'Open in Google Maps', icon: Icons.map_outlined, tone: PillTone.navy, onTap: () => launchUrl(map, mode: LaunchMode.externalApplication)),
                  Pill(label: 'Open the 360° tour', icon: Icons.threesixty, tone: PillTone.outline, onTap: () => openSection(context, 'tour')),
                  Pill(label: 'Book a stay', icon: Icons.event_available, tone: PillTone.sand, onTap: () => openSection(context, 'booking')),
                ],
              ),
            ],
          ),
        ];
      },
    );
  }
}

class PublicReviewsPage extends StatefulWidget {
  const PublicReviewsPage({super.key});

  @override
  State<PublicReviewsPage> createState() => _PublicReviewsPageState();
}

class _PublicReviewsPageState extends State<PublicReviewsPage> {
  int? _stars;

  @override
  Widget build(BuildContext context) {
    return _SitePage(
      active: 'reviews',
      banner: const PageBanner(
        eyebrow: 'Testimonials',
        title: 'Guest Reviews',
        lead: 'Honest words from guests who stayed in our rooms and cottages.',
      ),
      builder: (context, site) {
        final reviews = _maps(site['reviews']);
        final count = (site['review_count'] as num?)?.toInt() ?? 0;
        final average = (site['average_rating'] as num?)?.toDouble() ?? 0;
        final filtered = _stars == null ? reviews : reviews.where((row) => (row['rating'] as num?)?.toInt() == _stars).toList();
        return [
          WebSection(
            bottom: 40,
            children: [
              const SectionLabel('What guests say'),
              SectionTitle(count == 0 ? 'No reviews yet' : '${average.toStringAsFixed(1)} out of 5'),
              const SizedBox(height: 10),
              if (count > 0)
                Row(
                  children: [
                    Stars(average.round(), size: 18),
                    const SizedBox(width: 10),
                    Text('from $count ${count == 1 ? 'guest' : 'guests'}', style: const TextStyle(color: ResortTheme.muted, fontWeight: FontWeight.w600)),
                  ],
                ),
              const SizedBox(height: 16),
              SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                child: Row(
                  children: [
                    _ReviewFilterChip(label: 'All', selected: _stars == null, onTap: () => setState(() => _stars = null)),
                    for (var star = 5; star >= 1; star--) ...[
                      const SizedBox(width: 8),
                      _ReviewFilterChip(
                        label: '$star★',
                        selected: _stars == star,
                        onTap: () => setState(() => _stars = star),
                      ),
                    ],
                  ],
                ),
              ),
              const SizedBox(height: 18),
              if (filtered.isEmpty)
                EmptyNote(
                  reviews.isEmpty
                      ? 'Guest reviews appear here automatically after a stay is completed and the guest leaves a comment on My Bookings.'
                      : 'No $_stars-star reviews yet. Try another filter.',
                  icon: Icons.format_quote,
                )
              else
                for (final review in filtered) ReviewCard(review: review),
              const SizedBox(height: 10),
              _PublicWriteReviewAction(),
            ],
          ),
        ];
      },
    );
  }
}

class _PublicWriteReviewAction extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    final repo = ResortScope.of(context).repository;
    if (repo.token == null) {
      return Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: const Color(0xFFF8FAFC),
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: ResortTheme.line),
        ),
        child: const Text(
          'Guest reviews can only be written after your booking is completed (checked out).',
          textAlign: TextAlign.center,
          style: TextStyle(color: ResortTheme.muted, fontSize: 13, fontWeight: FontWeight.w600, height: 1.45),
        ),
      );
    }
    return FutureBuilder<List<Map<String, dynamic>>>(
      future: repo.bookings(),
      builder: (context, snapshot) {
        final trips = snapshot.data ?? const [];
        final canReview = trips.any((trip) => ['checked_out', 'completed'].contains(trip['status']) && trip['review'] == null);
        if (canReview) {
          return Pill(
            label: 'Write a review',
            icon: Icons.rate_review_outlined,
            tone: PillTone.navy,
            expand: true,
            onTap: () => openSection(context, 'my-reviews'),
          );
        }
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
              child: const Text(
                'You can only write a review once your booking is already done (checked out / completed).',
                textAlign: TextAlign.center,
                style: TextStyle(color: ResortTheme.navy, fontSize: 13, fontWeight: FontWeight.w600, height: 1.45),
              ),
            ),
            const SizedBox(height: 10),
            Pill(
              label: 'My reviews',
              icon: Icons.star_outline_rounded,
              tone: PillTone.outline,
              expand: true,
              onTap: () => openSection(context, 'my-reviews'),
            ),
          ],
        );
      },
    );
  }
}

class _ReviewFilterChip extends StatelessWidget {
  const _ReviewFilterChip({required this.label, required this.selected, required this.onTap});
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

List<(String, IconData, Color)> _accountSocialLinks(Map<String, dynamic>? site) {
  final links = site?['links'];
  final map = links is Map ? Map<String, dynamic>.from(links) : const <String, dynamic>{};
  String url(String key, String fallback) {
    final value = map[key]?.toString().trim() ?? '';
    return value.isNotEmpty ? value : fallback;
  }

  return [
    (url('facebook', 'https://www.facebook.com'), Icons.facebook, const Color(0xFF1877F2)),
    (url('twitter', 'https://twitter.com'), Icons.alternate_email, const Color(0xFF1DA1F2)),
    (url('youtube', 'https://www.youtube.com'), Icons.play_arrow_rounded, const Color(0xFFFF0000)),
    (url('instagram', 'https://www.instagram.com'), Icons.camera_alt_outlined, const Color(0xFFD62976)),
  ];
}

Map<String, dynamic> _map(Object? value) => value is Map ? Map<String, dynamic>.from(value) : <String, dynamic>{};

List<Map<String, dynamic>> _maps(Object? value) {
  if (value is! List) return [];
  return value.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
}

String? _firstImage(Map<String, dynamic> unit) {
  final images = unit['images'];
  return images is List && images.isNotEmpty ? images.first.toString() : null;
}

double _num(Object? value) => value is num ? value.toDouble() : double.tryParse('$value') ?? 0;

String variantLabel(Object? value) {
  switch (value?.toString()) {
    case 'premium':
      return 'Deluxe';
    case 'normal':
      return 'Normal';
    default:
      final text = value?.toString() ?? '';
      return text.isEmpty ? '' : text[0].toUpperCase() + text.substring(1);
  }
}

String typeLabel(Object? value) => value?.toString() == 'cottage' ? 'Cottage' : 'Room';
