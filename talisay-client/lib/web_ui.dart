import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:http/http.dart' as http;
import 'package:talisay_client/auth.dart';
import 'package:talisay_client/config.dart';
import 'package:talisay_client/pages.dart';
import 'package:talisay_client/repository.dart';
import 'package:talisay_client/site.dart';
import 'package:talisay_client/theme.dart';

/// Lets the guest paste the resort website address when the free tunnel address changes.
Future<void> editServerAddress(BuildContext context) async {
  final field = TextEditingController(text: AppConfig.apiBase);
  String? problem;
  var checking = false;
  final saved = await showDialog<bool>(
    context: context,
    builder: (dialogContext) => StatefulBuilder(
      builder: (dialogContext, setLocal) {
        Future<void> save() async {
          var value = field.text.trim();
          while (value.endsWith('/')) {
            value = value.substring(0, value.length - 1);
          }
          final uri = Uri.tryParse(value);
          if (uri == null || !(uri.scheme == 'https' || uri.scheme == 'http') || uri.host.isEmpty) {
            setLocal(() => problem = 'Paste the full website address, starting with https://');
            return;
          }
          setLocal(() {
            checking = true;
            problem = null;
          });
          try {
            final response = await http.get(Uri.parse('$value/api/mobile/site'), headers: {'Accept': 'application/json'}).timeout(const Duration(seconds: 20));
            if (response.statusCode != 200) throw Exception();
            await ResortRepository.saveServer(value);
            if (dialogContext.mounted) Navigator.pop(dialogContext, true);
          } catch (_) {
            setLocal(() {
              checking = false;
              problem = 'The resort did not answer at that address. Check it and try again.';
            });
          }
        }

        return AlertDialog(
          title: Text('Resort server address', style: ResortTheme.title(18)),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text('If the app cannot load, ask the resort for the current guest website link and paste it here.', style: TextStyle(color: ResortTheme.muted, height: 1.5, fontSize: 13.5)),
              const SizedBox(height: 14),
              TextField(
                controller: field,
                keyboardType: TextInputType.url,
                autocorrect: false,
                decoration: InputDecoration(labelText: 'Website address', hintText: 'https://….trycloudflare.com', errorText: problem, errorMaxLines: 3),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: checking ? null : () => Navigator.pop(dialogContext, false), child: const Text('Cancel')),
            FilledButton(onPressed: checking ? null : save, child: Text(checking ? 'Checking…' : 'Save')),
          ],
        );
      },
    ),
  );
  field.dispose();
  if (saved == true && context.mounted) {
    ResortScope.of(context).onAuthChanged();
    shellTab.value = 0;
    await Navigator.of(context).pushAndRemoveUntil(MaterialPageRoute<void>(builder: (_) => const GuestLanding()), (_) => false);
  }
}

/// The signed-in guest and the sign-in/out callback, shared by every page like the website layout.
class ResortScope extends InheritedWidget {
  const ResortScope({
    super.key,
    required this.repository,
    required this.onAuthChanged,
    required this.version,
    required super.child,
  });

  final ResortRepository repository;
  final VoidCallback onAuthChanged;
  final int version;

  static ResortScope of(BuildContext context) => context.dependOnInheritedWidgetOfExactType<ResortScope>()!;

  @override
  bool updateShouldNotify(ResortScope oldWidget) => oldWidget.version != version;
}

const navItems = [
  ('home', 'Home', Icons.home_outlined),
  ('about', 'About', Icons.info_outline),
  ('tour', 'Tour', Icons.threesixty),
  ('rooms', 'Rooms', Icons.meeting_room_outlined),
  ('cottages', 'Cottages', Icons.cottage_outlined),
  ('activities', 'Activities', Icons.waves),
  ('booking', 'Booking', Icons.event_available_outlined),
  ('reviews', 'Reviews', Icons.format_quote_outlined),
  ('contact', 'Contact', Icons.mail_outline),
];

const pageTitles = {
  'terms': 'Terms & policies',
  'home': 'Home',
  'about': 'About the resort',
  'rooms': 'Rooms',
  'cottages': 'Cottages',
  'activities': 'Activities',
  'booking': 'Book a stay',
  'reviews': 'Guest reviews',
  'contact': 'Contact us',
};

/// The bottom tab the app shell shows: 0 Home, 1 Rooms, 2 Cottages, 3 Booking, 4 Account.
final shellTab = ValueNotifier<int>(0);

/// Closes any open pages and shows one of the bottom tabs.
void openTab(BuildContext context, int index) {
  Navigator.of(context).popUntil((route) => route.isFirst);
  shellTab.value = index.clamp(0, 4);
}

/// A phone screen: the app bar, then the scrolling content, plus the floating Bobords chat button on the side.
/// Default scroll body background for tab and inner pages.
const pageCanvas = ResortTheme.canvas;

class WebPage extends StatelessWidget {
  const WebPage({
    super.key,
    required this.children,
    this.active = '',
    this.title,
    this.onRefresh,
    this.background = pageCanvas,
    this.bottomBar,
    this.showBobords = true,
  });

  final List<Widget> children;
  final String active;
  final String? title;
  final Future<void> Function()? onRefresh;
  final Color background;

  /// Stays pinned to the bottom of the screen while the content scrolls, such as an [ActionBar].
  final Widget? bottomBar;

  /// Shows the floating Bobords chatbot button on the bottom-right side of the screen.
  final bool showBobords;

  @override
  Widget build(BuildContext context) {
    final inset = MediaQuery.paddingOf(context).bottom;
    final list = ListView(
      padding: EdgeInsets.only(bottom: 88 + inset),
      physics: const AlwaysScrollableScrollPhysics(),
      children: children,
    );
    return Scaffold(
      backgroundColor: background,
      appBar: WebHeader(title: title ?? pageTitles[active], active: active),
      body: onRefresh == null ? list : RefreshIndicator(onRefresh: onRefresh!, child: list),
      floatingActionButton: showBobords ? const BobordsFloatingButton() : null,
      floatingActionButtonLocation: FloatingActionButtonLocation.endFloat,
      bottomNavigationBar: bottomBar,
    );
  }
}

/// Floating circular ocean-blue chatbot button on the right side of the mobile screen ("Bobords").
class BobordsFloatingButton extends StatelessWidget {
  const BobordsFloatingButton({super.key});

  @override
  Widget build(BuildContext context) {
    return Tooltip(
      message: 'Ask Bobords',
      child: Material(
        color: Colors.transparent,
        shape: const CircleBorder(),
        elevation: 0,
        child: InkWell(
          customBorder: const CircleBorder(),
          onTap: () => openBobordsChat(context),
          child: Container(
            width: 56,
            height: 56,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              gradient: const LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [Color(0xFF0C4A6E), Color(0xFF075985), Color(0xFF0284C7)],
                stops: [0.0, 0.6, 1.0],
              ),
              border: Border.all(color: const Color(0x59FFFFFF), width: 2),
              boxShadow: const [
                BoxShadow(
                  color: Color(0x730C4A6E),
                  blurRadius: 24,
                  offset: Offset(0, 8),
                ),
              ],
            ),
            alignment: Alignment.center,
            child: SizedBox(
              width: 28,
              height: 28,
              child: Stack(
                alignment: Alignment.center,
                children: [
                  const Icon(Icons.chat_bubble_rounded, color: Colors.white, size: 26),
                  Padding(
                    padding: const EdgeInsets.only(bottom: 3),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        for (var i = 0; i < 3; i++)
                          Container(
                            width: 3.4,
                            height: 3.4,
                            margin: const EdgeInsets.symmetric(horizontal: 1.4),
                            decoration: const BoxDecoration(
                              color: Color(0xFF075985),
                              shape: BoxShape.circle,
                            ),
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Mobile checkout bar: total row, then a full-width action button.
class ActionBar extends StatelessWidget {
  const ActionBar({super.key, required this.label, required this.value, required this.button});
  final String label;
  final String value;
  final Widget button;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: Colors.white,
        border: Border(top: BorderSide(color: ResortTheme.line.withValues(alpha: 0.9))),
        boxShadow: const [BoxShadow(color: Color(0x0F082F49), blurRadius: 16, offset: Offset(0, -4))],
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12, color: ResortTheme.soft, fontWeight: FontWeight.w600)),
                  ),
                  Text(value, maxLines: 1, overflow: TextOverflow.ellipsis, style: ResortTheme.title(18, color: ResortTheme.navy)),
                ],
              ),
              const SizedBox(height: 10),
              SizedBox(width: double.infinity, child: button),
            ],
          ),
        ),
      ),
    );
  }
}

/// The app bar: the resort logo on a tab, or a back arrow and the page title on an inner page, plus the web menu links strip.
class WebHeader extends StatelessWidget implements PreferredSizeWidget {
  const WebHeader({super.key, this.title, this.active = ''});
  final String? title;
  final String active;

  @override
  Size get preferredSize => const Size.fromHeight(96);

  @override
  Widget build(BuildContext context) {
    final repository = ResortScope.of(context).repository;
    final signedIn = repository.token != null;
    final user = repository.user;
    final back = !(ModalRoute.of(context)?.isFirst ?? true);
    final name = repository.cachedSite?['resort'] is Map ? (repository.cachedSite!['resort'] as Map)['name']?.toString() : null;
    final isHome = !back && (title == null || title == pageTitles['home'] || active == 'home');
    final brand = Row(
      children: [
        Container(
          width: 34,
          height: 34,
          padding: const EdgeInsets.all(2),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(10),
            border: Border.all(color: const Color(0xFFE2E8F0)),
          ),
          child: Image.asset('assets/images/logo.png', height: 28, width: 28),
        ),
        const SizedBox(width: 10),
        Flexible(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                name ?? AppConfig.resortName,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: GoogleFonts.playfairDisplay(fontSize: 15.5, fontWeight: FontWeight.w800, color: ResortTheme.navyDeep, height: 1.15),
              ),
              Text(
                'SMART TOURISM SYSTEM',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: GoogleFonts.inter(fontSize: 8.5, fontWeight: FontWeight.w700, color: ResortTheme.soft, letterSpacing: 1.1),
              ),
            ],
          ),
        ),
      ],
    );
    final menuLinks = <(String, String)>[
      ('home', 'Home'),
      ('about', 'About'),
      ('tour', 'Tour'),
      ('rooms', 'Rooms'),
      ('cottages', 'Cottages'),
      ('activities', 'Activities'),
      ('booking', 'Booking'),
      ('reviews', 'Reviews'),
      ('contact', 'Contact'),
      if (signedIn) ('bookings', 'My Bookings'),
    ];
    return AppBar(
      toolbarHeight: 56,
      backgroundColor: Colors.white,
      surfaceTintColor: Colors.transparent,
      automaticallyImplyLeading: false,
      titleSpacing: back ? 0 : 14,
      shape: const Border(bottom: BorderSide(color: Color(0xFFE8EEF3))),
      leading: back
          ? IconButton(tooltip: 'Back', icon: const Icon(Icons.arrow_back_ios_new_rounded, size: 20), onPressed: () => Navigator.maybePop(context))
          : null,
      title: !isHome && title != null
          ? Text(title!,
              maxLines: 1, overflow: TextOverflow.ellipsis, style: GoogleFonts.inter(fontSize: 17, fontWeight: FontWeight.w800, color: ResortTheme.navyDeep, letterSpacing: -0.2))
          : brand,
      actions: [
        if (signedIn) ...[
          IconButton(
            tooltip: 'My Bookings',
            onPressed: () => openSection(context, 'bookings'),
            icon: const Icon(Icons.luggage_outlined, color: ResortTheme.navy, size: 22),
          ),
          const _BellButton(),
          Padding(
            padding: const EdgeInsets.only(right: 12),
            child: InkWell(
              customBorder: const CircleBorder(),
              onTap: () => openSection(context, 'profile'),
              child: GuestAvatar(
                name: user?['name']?.toString() ?? 'Guest',
                url: user?['avatar_url']?.toString() ?? '',
                size: 32,
              ),
            ),
          ),
        ] else
          Padding(
            padding: const EdgeInsets.only(right: 12),
            child: Material(
              color: ResortTheme.sand,
              borderRadius: BorderRadius.circular(999),
              child: InkWell(
                borderRadius: BorderRadius.circular(999),
                onTap: () => ensureSignedIn(context),
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      const Icon(Icons.login_rounded, size: 16, color: ResortTheme.ink),
                      const SizedBox(width: 5),
                      Text('Log in', style: GoogleFonts.inter(fontSize: 13, fontWeight: FontWeight.w800, color: ResortTheme.ink)),
                    ],
                  ),
                ),
              ),
            ),
          ),
      ],
      bottom: PreferredSize(
        preferredSize: const Size.fromHeight(40),
        child: Container(
          height: 40,
          width: double.infinity,
          decoration: const BoxDecoration(
            color: Colors.white,
            border: Border(top: BorderSide(color: Color(0xFFF1F5F9))),
          ),
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 14),
            itemCount: menuLinks.length,
            separatorBuilder: (_, __) => const SizedBox(width: 18),
            itemBuilder: (context, index) {
              final item = menuLinks[index];
              final isSelected = active == item.$1;
              return InkWell(
                onTap: () => openSection(context, item.$1),
                child: Container(
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    border: Border(
                      bottom: BorderSide(
                        color: isSelected ? ResortTheme.sand : Colors.transparent,
                        width: 2.5,
                      ),
                    ),
                  ),
                  child: Text(
                    item.$2,
                    style: GoogleFonts.inter(
                      fontSize: 13,
                      fontWeight: isSelected ? FontWeight.w800 : FontWeight.w600,
                      color: isSelected ? ResortTheme.navyDeep : const Color(0xFF475569),
                    ),
                  ),
                ),
              );
            },
          ),
        ),
      ),
    );
  }
}

class _BellButton extends StatefulWidget {
  const _BellButton();

  @override
  State<_BellButton> createState() => _BellButtonState();
}

class _BellButtonState extends State<_BellButton> {
  int _unread = 0;
  int _liveTick = 0;
  bool _loaded = false;
  Timer? _live;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_loaded) return;
    _loaded = true;
    _refreshUnread();
    _live = Timer.periodic(const Duration(seconds: 3), (_) => _refreshUnread());
  }

  @override
  void dispose() {
    _live?.cancel();
    super.dispose();
  }

  Future<void> _refreshUnread() async {
    try {
      final pulse = await ResortScope.of(context).repository.realtimePulse();
      if (!mounted) return;
      final tick = int.tryParse('${pulse['tick']}') ?? 0;
      final unread = int.tryParse('${pulse['unread']}') ?? 0;
      if (_liveTick > 0 && tick > 0 && tick == _liveTick && unread == _unread) return;
      if (tick > 0) _liveTick = tick;
      setState(() => _unread = unread);
    } catch (_) {}
  }

  @override
  Widget build(BuildContext context) {
    return IconButton(
      tooltip: 'Notifications',
      onPressed: () async {
        await openSection(context, 'notifications');
        if (mounted) {
          await _refreshUnread();
        }
      },
      icon: Badge(
        isLabelVisible: _unread > 0,
        backgroundColor: const Color(0xFFE11D48),
        label: Text('$_unread'),
        child: const Icon(Icons.notifications, color: ResortTheme.navy),
      ),
    );
  }
}

/// One row in the Account tab's menu.
class MenuTile extends StatelessWidget {
  const MenuTile({super.key, required this.icon, required this.label, required this.onTap, this.subtitle, this.danger = false, this.last = false});
  final IconData icon;
  final String label;
  final String? subtitle;
  final VoidCallback onTap;
  final bool danger;
  final bool last;

  @override
  Widget build(BuildContext context) {
    final color = danger ? const Color(0xFFBE123C) : ResortTheme.ink;
    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        child: Container(
          constraints: const BoxConstraints(minHeight: 52),
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
          decoration: BoxDecoration(border: last ? null : const Border(bottom: BorderSide(color: Color(0xFFE8EEF3), width: 0.5))),
          child: Row(
            children: [
              Container(
                width: 32,
                height: 32,
                decoration: BoxDecoration(color: danger ? const Color(0xFFFFF1F2) : ResortTheme.ocean50, borderRadius: BorderRadius.circular(8)),
                child: Icon(icon, size: 18, color: danger ? color : ResortTheme.azure),
              ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(label, style: TextStyle(fontSize: 15, fontWeight: FontWeight.w600, color: color)),
                  if (subtitle != null) Text(subtitle!, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12, color: ResortTheme.soft)),
                ],
              ),
            ),
              Icon(Icons.chevron_right_rounded, size: 20, color: danger ? color.withValues(alpha: 0.6) : const Color(0xFFCBD5E1)),
            ],
          ),
        ),
      ),
    );
  }
}

/// A white rounded group of menu rows with a small heading above it.
class MenuGroup extends StatelessWidget {
  const MenuGroup({super.key, required this.title, required this.children});
  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.only(left: 18, bottom: 6),
            child: Text(title.toUpperCase(), style: GoogleFonts.inter(fontSize: 12, letterSpacing: 0.6, fontWeight: FontWeight.w600, color: ResortTheme.soft)),
          ),
          Container(
            clipBehavior: Clip.antiAlias,
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(12),
              boxShadow: const [BoxShadow(color: Color(0x08082F49), blurRadius: 8, offset: Offset(0, 1))],
            ),
            child: Column(children: children),
          ),
        ],
      ),
    );
  }
}

class GuestAvatar extends StatelessWidget {
  const GuestAvatar({super.key, required this.name, this.url = '', this.size = 44});
  final String name;
  final String url;
  final double size;

  @override
  Widget build(BuildContext context) {
    final initial = name.trim().isEmpty ? 'G' : name.trim()[0].toUpperCase();
    return Container(
      width: size,
      height: size,
      clipBehavior: Clip.antiAlias,
      decoration: const BoxDecoration(shape: BoxShape.circle, color: ResortTheme.sand),
      alignment: Alignment.center,
      child: url.isNotEmpty ? Image.network(url, width: size, height: size, fit: BoxFit.cover, errorBuilder: (_, __, ___) => _letter(initial)) : _letter(initial),
    );
  }

  Widget _letter(String initial) => Text(initial, style: ResortTheme.title(size * 0.42, color: ResortTheme.ink));
}

/// Go back to the Home tab.
void goHome(BuildContext context) => openTab(context, 0);

/// The header at the top of an inner screen: the unit or activity photo when there is one, then a large title and one short line.
class PageBanner extends StatelessWidget {
  const PageBanner({
    super.key,
    required this.eyebrow,
    required this.title,
    this.lead,
    this.image,
    this.onEyebrow,
    this.eyebrowIcon,
  });

  final String eyebrow;
  final String title;
  final String? lead;
  final String? image;
  final VoidCallback? onEyebrow;
  final IconData? eyebrowIcon;

  @override
  Widget build(BuildContext context) {
    final photo = image != null && image!.isNotEmpty;
    // A back-link eyebrow is left out: the app bar above already has the back arrow.
    final caption = onEyebrow == null && eyebrow.trim().isNotEmpty;
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (photo) ...[
            ClipRRect(
              borderRadius: BorderRadius.circular(20),
              child: AspectRatio(aspectRatio: 16 / 9, child: BannerPhoto(url: image)),
            ),
            const SizedBox(height: 14),
          ],
          if (caption) ...[
            Text(eyebrow.toUpperCase(), style: GoogleFonts.inter(fontSize: 11.5, letterSpacing: 0.8, fontWeight: FontWeight.w700, color: ResortTheme.azure)),
            const SizedBox(height: 4),
          ],
          Text(title, style: ResortTheme.title(24)),
          if (lead != null && lead!.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(lead!, style: const TextStyle(fontSize: 13.5, height: 1.45, color: ResortTheme.muted)),
          ],
        ],
      ),
    );
  }
}

/// A resort photo from the server, or the website's beach photo when there is none.
class BannerPhoto extends StatelessWidget {
  const BannerPhoto({super.key, this.url, this.alignment = Alignment.center});
  final String? url;
  final Alignment alignment;

  @override
  Widget build(BuildContext context) {
    const fallback = Image(image: AssetImage('assets/images/hero-landing.jpg'), fit: BoxFit.cover);
    if (url == null || url!.isEmpty) return const SizedBox.expand(child: fallback);
    return SizedBox.expand(
      child: Image.network(
        url!,
        fit: BoxFit.cover,
        alignment: alignment,
        errorBuilder: (_, __, ___) => const SizedBox.expand(child: fallback),
        loadingBuilder: (context, child, progress) => progress == null ? child : const SizedBox.expand(child: fallback),
      ),
    );
  }
}

/// Small gold caption above a title that sits on a photo.
class Eyebrow extends StatelessWidget {
  const Eyebrow(this.text, {super.key, this.center = false, this.icon});
  final String text;
  final bool center;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        if (icon != null) ...[Icon(icon, size: 14, color: ResortTheme.gold), const SizedBox(width: 6)],
        Flexible(
          child: Text(
            text.toUpperCase(),
            textAlign: center ? TextAlign.center : TextAlign.start,
            style: GoogleFonts.inter(fontSize: 11, letterSpacing: 1, fontWeight: FontWeight.w700, color: ResortTheme.gold),
          ),
        ),
      ],
    );
  }
}

/// Small caption above a group of content, like the group headings in a phone's settings.
class SectionLabel extends StatelessWidget {
  const SectionLabel(this.text, {super.key, this.light = false, this.center = false});
  final String text;
  final bool light;
  final bool center;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Text(
        text.toUpperCase(),
        textAlign: center ? TextAlign.center : TextAlign.start,
        style: GoogleFonts.inter(fontSize: 11.5, letterSpacing: 0.8, fontWeight: FontWeight.w700, color: light ? ResortTheme.gold : ResortTheme.azure),
      ),
    );
  }
}

class SectionTitle extends StatelessWidget {
  const SectionTitle(this.text, {super.key, this.light = false, this.size = 23, this.center = false});
  final String text;
  final bool light;

  /// Sizes were picked for the old serif font; the bold sans reads the same about 15% smaller.
  final double size;
  final bool center;

  @override
  Widget build(BuildContext context) {
    return Text(
      text,
      textAlign: center ? TextAlign.center : TextAlign.start,
      style: ResortTheme.title((size * 0.85).roundToDouble(), color: light ? Colors.white : ResortTheme.navyDeep),
    );
  }
}

const copyStyle = TextStyle(color: ResortTheme.muted, fontSize: 14, height: 1.6);

/// A content section with the usual side padding.
class WebSection extends StatelessWidget {
  const WebSection({super.key, required this.children, this.color, this.top = 20, this.bottom = 12, this.center = false});
  final List<Widget> children;
  final Color? color;
  final double top;
  final double bottom;
  final bool center;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      color: color,
      padding: EdgeInsets.fromLTRB(16, top.clamp(0, 24), 16, bottom.clamp(0, 24)),
      child: Column(crossAxisAlignment: center ? CrossAxisAlignment.center : CrossAxisAlignment.start, children: children),
    );
  }
}

enum PillTone { sand, sandSolid, navy, ghost, outline, azure, light, danger }

/// The website's rounded pill buttons (lp-btn).
class Pill extends StatelessWidget {
  const Pill({
    super.key,
    required this.label,
    this.icon,
    this.trailing,
    this.onTap,
    this.tone = PillTone.sand,
    this.expand = false,
    this.dense = false,
  });

  final String label;
  final IconData? icon;
  final IconData? trailing;
  final VoidCallback? onTap;
  final PillTone tone;
  final bool expand;
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final (Color bg, Color fg, Color? border) = switch (tone) {
      PillTone.sand => (ResortTheme.sand, ResortTheme.ink, null),
      PillTone.sandSolid => (ResortTheme.sand, Colors.white, null),
      PillTone.navy => (ResortTheme.navy, Colors.white, null),
      PillTone.azure => (ResortTheme.azure, Colors.white, null),
      PillTone.ghost => (const Color(0x1FFFFFFF), Colors.white, const Color(0x80FFFFFF)),
      PillTone.outline => (Colors.white, ResortTheme.navy, ResortTheme.navy),
      PillTone.light => (ResortTheme.ocean100, ResortTheme.navy, null),
      PillTone.danger => (const Color(0xFFFFF1F2), const Color(0xFFBE123C), const Color(0xFFFECDD3)),
    };
    final enabled = onTap != null;
    final content = Row(
      mainAxisSize: expand ? MainAxisSize.max : MainAxisSize.min,
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        if (icon != null) ...[Icon(icon, size: dense ? 16 : 18, color: fg), SizedBox(width: dense ? 6 : 8)],
        Flexible(
          child: Text(
            label,
            maxLines: 2,
            textAlign: TextAlign.center,
            overflow: TextOverflow.ellipsis,
            style: GoogleFonts.inter(fontSize: dense ? 13 : 14.5, fontWeight: FontWeight.w700, color: fg),
          ),
        ),
        if (trailing != null) ...[SizedBox(width: dense ? 6 : 8), Icon(trailing, size: dense ? 16 : 18, color: fg)],
      ],
    );
    final minH = dense ? 48.0 : 54.0;
    final button = Opacity(
      opacity: enabled ? 1 : 0.45,
      child: Material(
        color: bg,
        elevation: 0,
        shadowColor: Colors.transparent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(dense ? 14 : 16),
          side: border == null ? BorderSide.none : BorderSide(color: border, width: tone == PillTone.outline ? 1.5 : 1),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: ConstrainedBox(
            constraints: BoxConstraints(minHeight: minH, minWidth: expand ? double.infinity : 0),
            child: Padding(
              padding: dense ? const EdgeInsets.symmetric(horizontal: 14, vertical: 12) : const EdgeInsets.symmetric(horizontal: 18, vertical: 14),
              child: content,
            ),
          ),
        ),
      ),
    );
    return expand ? SizedBox(width: double.infinity, child: button) : button;
  }
}

/// White rounded card with the website's light border.
class WebCard extends StatelessWidget {
  const WebCard({super.key, required this.child, this.padding = const EdgeInsets.all(16), this.color = Colors.white, this.radius = 16, this.borderColor = const Color(0xFFE8EEF3), this.margin});
  final Widget child;
  final EdgeInsets padding;
  final Color color;
  final double radius;
  final Color borderColor;
  final EdgeInsets? margin;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      margin: margin,
      padding: padding,
      decoration: BoxDecoration(
        color: color,
        borderRadius: BorderRadius.circular(radius),
        border: Border.all(color: borderColor.withValues(alpha: 0.65)),
        boxShadow: const [BoxShadow(color: Color(0x08082F49), blurRadius: 12, offset: Offset(0, 4))],
      ),
      child: child,
    );
  }
}

/// Icon tile used on the website's info rows (lp-info-icon).
class InfoIcon extends StatelessWidget {
  const InfoIcon(this.icon, {super.key, this.size = 54});
  final IconData icon;
  final double size;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        boxShadow: const [BoxShadow(color: Color(0x1A082F49), blurRadius: 18, offset: Offset(0, 8))],
      ),
      child: Icon(icon, color: ResortTheme.azure, size: size * 0.44),
    );
  }
}

class LoadingBlock extends StatelessWidget {
  const LoadingBlock({super.key, this.height = 160});
  final double height;

  @override
  Widget build(BuildContext context) => SizedBox(height: height, child: const Center(child: CircularProgressIndicator()));
}

class EmptyNote extends StatelessWidget {
  const EmptyNote(this.text, {super.key, this.icon = Icons.info_outline});
  final String text;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(22),
      decoration: BoxDecoration(color: ResortTheme.paper, borderRadius: BorderRadius.circular(22), border: Border.all(color: ResortTheme.line)),
      child: Column(
        children: [
          Icon(icon, color: ResortTheme.azure, size: 30),
          const SizedBox(height: 10),
          Text(text, textAlign: TextAlign.center, style: copyStyle),
        ],
      ),
    );
  }
}
