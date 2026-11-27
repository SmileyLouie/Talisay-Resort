import 'package:flutter_test/flutter_test.dart';
import 'package:talisay_housekeeping/api.dart';
import 'package:talisay_housekeeping/main.dart';

void main() {
  testWidgets('shows staff login when signed out', (tester) async {
    await tester.pumpWidget(HousekeepingApp(api: HousekeepingApi(null)));
    await tester.pumpAndSettle();
    expect(find.text('Sign in'), findsOneWidget);
    expect(find.text('Log in'), findsOneWidget);
  });
}
