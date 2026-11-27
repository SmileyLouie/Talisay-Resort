import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:talisay_client/auth.dart';
import 'package:talisay_client/pages.dart';
import 'package:talisay_client/repository.dart';
import 'package:talisay_client/site.dart';
import 'package:talisay_client/theme.dart';
import 'package:talisay_client/web_ui.dart';

final _unit = <String, dynamic>{
  'id': 1,
  'unit_number': 'ROOM 2',
  'unit_type': 'room',
  'variant': 'premium',
  'max_occupancy': 4,
  'price_per_night': 1500,
  'hourly_rate': 125,
  'floor_area_sqm': 24,
  'bed_configuration': '1 queen bed',
  'description': 'A quiet room near the beach with air conditioning and a private bath.',
  'amenities': ['Aircon', 'Wi-Fi', 'Private bath', 'TV'],
  'images': <String>[],
  'is_available': true,
  'tour_video_url': '',
};

final _trip = <String, dynamic>{
  'id': 9,
  'reference_no': 'TBR-0009',
  'status': 'pending',
  'booking_type': 'regular',
  'stay_type': 'night',
  'check_in_date': '2026-12-01',
  'check_out_date': '2026-12-03',
  'guests_count': 2,
  'total_amount': 3000,
  'accommodation_unit_id': 1,
  'accommodation_unit': _unit,
  'payment': {'id': 4, 'amount': 3000, 'status': 'pending', 'metadata': {}},
  'payment_state': {'step': 'confirm', 'method_name': 'QR Ph'},
  'hold_countdown': null,
  'eligible_extend': false,
  'eligible_early_check_in': false,
  'eligible_late_check_out': false,
  'extensions': <Map<String, dynamic>>[],
  'schedule_requests': <Map<String, dynamic>>[],
  'extensions_countdown': <Map<String, dynamic>>[],
  'activities': [
    {'title': 'Snorkeling', 'quantity': 2, 'price': 200},
  ],
};

class FakeRepository extends ResortRepository {
  FakeRepository() : super('token') {
    user = {'name': 'Louie Jay', 'email': 'guest@example.com', 'phone': '09000000000', 'created_at': '2026-01-01'};
  }

  @override
  Future<Map<String, dynamic>> site() async {
    final data = {
      'resort': {'name': 'Talisay Beach Resort', 'phone': '09058895075', 'email': 'jnetdio79@gmail.com', 'address': 'Purok 2 Barangay Maslug'},
      'hero': {'title': 'Talisay Beach Resort', 'images': <String>[]},
      'reviews': [
        {'name': 'Ana', 'rating': 5, 'comment': 'Great stay', 'unit': 'ROOM 2'},
        {'name': 'Ben', 'rating': 4, 'comment': 'Nice beach', 'unit': 'Cottage A'},
      ],
      'activities': [
        {'id': 1, 'title': 'Snorkeling', 'price': 200, 'description': 'See the reef.'},
      ],
      'policies': {'cancellation': 'Full refund 48 hours before.', 'payment': 'Pay online or in cash.'},
      'social_login': {'google': false, 'facebook': false},
      'links': {'terms': 'https://example.com/terms'},
    };
    cachedSite = data;
    return data;
  }

  @override
  Future<List<Map<String, dynamic>>> units() async => [_unit, {..._unit, 'id': 2, 'unit_number': 'Cottage A', 'unit_type': 'cottage', 'variant': 'normal', 'max_occupancy': 10}];

  @override
  Future<Map<String, dynamic>> paymentInfo() async => {
        'gcash_name': 'LOUIE JAY CALACAT',
        'gcash_number': '09631180498',
        'activities': [
          {'id': 1, 'title': 'Snorkeling', 'price': 200, 'max_guests': 5, 'daily_limit': 3},
        ],
        'activity_usage': {},
        'hour_options': [
          {'value': '08:00'},
          {'value': '14:00'},
        ],
        'occasions': ['Wedding', 'Reunion'],
        'visitor_cap': 100,
      };

  @override
  Future<List<Map<String, dynamic>>> bookings() async => [_trip];

  @override
  Future<List<Map<String, dynamic>>> notifications() async => [
        {'title': 'Booking received', 'message': 'We got your booking.', 'read_at': null, 'created_at': '2026-11-13T10:00:00'},
      ];

  @override
  Future<List<Map<String, dynamic>>> reviews() async => [
        {'rating': 4, 'comment': 'Nice place'},
      ];

  @override
  Future<Map<String, dynamic>> me() async => user!;

  @override
  Future<String?> checkSignupField(String field, String value, {bool signup = true}) async =>
      value == 'ghdyfgdfyuwg' ? '"ghdyfgdfyuwg" does not look like a real first name.' : null;
}

Widget _app(ResortRepository repo, Widget home) => MaterialApp(
      theme: ResortTheme.light(),
      builder: (context, child) => ResortScope(repository: repo, version: 0, onAuthChanged: () {}, child: child!),
      home: home,
    );

void main() {
  GoogleFonts.config.allowRuntimeFetching = false;

  final pages = <String, Widget Function(ResortRepository)>{
    'landing': (_) => const GuestLanding(),
    'account-tab': (_) => const AccountTab(),
    'rooms': (r) => StaysPage(repository: r, kind: 'room'),
    'booking': (r) => StaysPage(repository: r, checkIn: DateTime(2026, 12, 1), checkOut: DateTime(2026, 12, 3), guests: 2),
    'detail': (r) => StayDetailPage(repository: r, unit: _unit),
    'book': (r) => BookPage(repository: r, unit: _unit, initialCheckIn: DateTime(2026, 12, 1), initialCheckOut: DateTime(2026, 12, 3), initialGuests: 2),
    'exclusive': (r) => SpecialResortPage(repository: r),
    'trips': (r) => TripsPage(repository: r),
    'trip': (r) => TripPage(repository: r, trip: _trip),
    'account': (r) => AccountPage(repository: r),
    'reviews': (r) => ReviewsPage(repository: r),
    'notifications': (r) => NotificationsPage(repository: r),
    'chat': (r) => ChatPage(repository: r),
    'about': (_) => const AboutPage(),
    'activities': (_) => const ActivitiesPage(),
    'contact': (_) => const ContactPage(),
    'public-reviews': (_) => const PublicReviewsPage(),
    'terms': (_) => const TermsPoliciesPage(),
    'login': (_) => const LoginScreen(),
    'register': (_) => const RegisterScreen(),
  };

  testWidgets('create account asks for the password before the confirmation and flags made-up names', (tester) async {
    tester.view.physicalSize = const Size(1080, 2340);
    tester.view.devicePixelRatio = 2.75;
    addTearDown(tester.view.reset);
    final repo = FakeRepository();
    await tester.pumpWidget(_app(repo, const RegisterScreen()));
    await tester.pump(const Duration(milliseconds: 300));

    expect(find.text('Middle name (optional)'), findsOneWidget);

    final confirm = find.widgetWithText(TextField, 'Type your password above first');
    await tester.scrollUntilVisible(confirm, 300, scrollable: find.byType(Scrollable).first);
    await tester.drag(find.byType(Scrollable).first, const Offset(0, -200));
    await tester.pump();
    await tester.tap(confirm);
    await tester.pump();
    expect(find.text('Fill in your password first, then confirm it here.'), findsOneWidget);

    await tester.enterText(find.widgetWithText(TextField, 'New password (8+ letters and numbers)'), 'Sunset2026!');
    await tester.pump();
    expect(find.widgetWithText(TextField, 'Re-type password'), findsOneWidget);

    final first = find.widgetWithText(TextField, 'First name');
    await tester.enterText(first, 'ghdyfgdfyuwg');
    await tester.pump(const Duration(milliseconds: 700));
    expect(find.textContaining('does not look like a real first name'), findsOneWidget);

    await tester.pumpWidget(const SizedBox());
    await tester.pump(const Duration(seconds: 6));
  });

  testWidgets('profile page checks details and the new password as you type', (tester) async {
    tester.view.physicalSize = const Size(1080, 2340);
    tester.view.devicePixelRatio = 2.75;
    addTearDown(tester.view.reset);
    final repo = FakeRepository();
    await tester.pumpWidget(_app(repo, AccountPage(repository: repo)));
    await tester.pump(const Duration(milliseconds: 300));

    final name = find.widgetWithText(TextField, 'Full name');
    await tester.scrollUntilVisible(name, 300, scrollable: find.byType(Scrollable).first);
    await tester.enterText(name, 'ghdyfgdfyuwg');
    await tester.pump(const Duration(milliseconds: 700));
    expect(find.textContaining('does not look like a real first name'), findsOneWidget);

    final change = find.text('Change password');
    await tester.scrollUntilVisible(change, 300, scrollable: find.byType(Scrollable).first);
    await tester.tap(change);
    await tester.pump();

    final password = find.widgetWithText(TextField, 'New password');
    await tester.scrollUntilVisible(password, 300, scrollable: find.byType(Scrollable).first);
    expect(find.widgetWithText(TextField, 'Fill in your new password first'), findsOneWidget);
    await tester.enterText(password, 'abcdefgh');
    await tester.pump();
    expect(find.text('Use both letters and numbers in your password.'), findsOneWidget);

    await tester.enterText(password, 'beach2026');
    await tester.pump();
    final confirm = find.widgetWithText(TextField, 'Confirm new password');
    await tester.enterText(confirm, 'beach2027');
    await tester.pump();
    expect(find.text('The passwords do not match.'), findsOneWidget);

    await tester.pumpWidget(const SizedBox());
    await tester.pump(const Duration(seconds: 2));
  });

  testWidgets('bottom tabs switch between Home, Book, Bookings, Chat, and Account', (tester) async {
    tester.view.physicalSize = const Size(1080, 2340);
    tester.view.devicePixelRatio = 2.75;
    addTearDown(tester.view.reset);
    shellTab.value = 0;
    final repo = FakeRepository();
    await tester.pumpWidget(_app(repo, const GuestLanding()));
    await tester.pump(const Duration(milliseconds: 300));
    expect(find.byType(NavigationBar), findsOneWidget);
    expect(find.text('Search stays'), findsOneWidget);

    for (final (label, expected) in const [('Book', 'Book a stay'), ('Bookings', 'My bookings'), ('Chat', 'Resort assistant'), ('Account', 'Account')]) {
      await tester.tap(find.descendant(of: find.byType(NavigationBar), matching: find.text(label)));
      for (var i = 0; i < 4; i++) {
        await tester.pump(const Duration(milliseconds: 250));
      }
      expect(find.descendant(of: find.byType(AppBar), matching: find.text(expected)), findsWidgets, reason: label);
    }

    shellTab.value = 0;
    await tester.pumpWidget(const SizedBox());
    await tester.pump(const Duration(seconds: 6));
  });

  for (final entry in pages.entries) {
    testWidgets('renders ${entry.key} on a phone', (tester) async {
      tester.view.physicalSize = const Size(1080, 2340);
      tester.view.devicePixelRatio = 2.75;
      addTearDown(tester.view.reset);
      final errors = <String>[];
      final previous = FlutterError.onError;
      FlutterError.onError = (details) {
        final text = details.exceptionAsString();
        if (!text.contains('google_fonts') && !text.contains('GoogleFonts') && !text.contains('HTTP request failed') && !text.contains('NetworkImage')) {
          final where = RegExp(r'lib/[a-z_]+\.dart:\d+:\d+').allMatches(details.toString()).map((m) => m.group(0)).take(2).join(' ');
          errors.add('$text @ $where');
        }
      };
      final repo = FakeRepository();
      await tester.pumpWidget(_app(repo, entry.value(repo)));
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 300));
      }
      final scrollables = find.byType(Scrollable);
      if (scrollables.evaluate().isNotEmpty) {
        for (var i = 0; i < 8; i++) {
          await tester.drag(scrollables.first, const Offset(0, -600), warnIfMissed: false);
          await tester.pump(const Duration(milliseconds: 200));
        }
      }
      FlutterError.onError = previous;
      expect(errors, isEmpty, reason: errors.join('\n---\n'));
      await tester.pumpWidget(const SizedBox());
      await tester.pump(const Duration(seconds: 6));
    });
  }
}
