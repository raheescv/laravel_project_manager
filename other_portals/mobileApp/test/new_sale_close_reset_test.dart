import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:google_fonts/google_fonts.dart';

import 'package:invo/features/sale/screens/v3/new_sale_screen.dart';
import 'package:invo/shared/utils/components/app_strings.dart';

import 'support/test_harness.dart';

/// Leaving New Sale with a client picked but no lines asks nothing — there is
/// nothing to lose — yet the ticket still resets, so the next sale opens on
/// Walk-in instead of the last client. A ticket with lines still asks first.
void main() {
  setUpAll(() => GoogleFonts.config.allowRuntimeFetching = false);

  Future<TestHarness> open(WidgetTester tester, {bool withLine = false}) async {
    final d = TestHarness();
    await d.init();
    addTearDown(d.dispose);
    // The client prompt would open over the header on an empty ticket; the
    // client is set directly below instead.
    await d.posSettings.setAskClientOnNewSale(false);
    if (withLine) d.cart.add((await d.demoProducts()).first);
    tester.view.physicalSize = const Size(390, 760);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(d.wrap(const NewSaleScreen()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    d.cart.setClient('Rahees', '55512345');
    await tester.pump();
    return d;
  }

  testWidgets('an empty ticket left with a client goes back to Walk-in without asking', (tester) async {
    final d = await open(tester);
    await tester.tap(find.byIcon(Icons.chevron_left));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    expect(find.text('Discard this sale?'), findsNothing);
    expect(d.cart.customerName, AppStrings.walkInCustomer);
    expect(d.cart.customerMobile, isEmpty);
  });

  testWidgets('a ticket with lines still asks, and Keep leaves the client on it', (tester) async {
    final d = await open(tester, withLine: true);
    await tester.tap(find.byIcon(Icons.chevron_left));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    expect(find.text('Discard this sale?'), findsOneWidget);
    await tester.tap(find.text('Keep'));
    await tester.pump(const Duration(milliseconds: 400));
    expect(d.cart.customerName, 'Rahees');
    expect(d.cart.isEmpty, isFalse);
  });
}
