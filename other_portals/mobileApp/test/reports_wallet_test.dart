import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:google_fonts/google_fonts.dart';

import 'package:invo/features/admin/screens/v3/report_preview_screen.dart';
import 'package:invo/features/admin/screens/v3/reports_screen.dart';
import 'package:invo/shared/domain/constants/mobile_permissions.dart';

import 'support/test_harness.dart';

/// Reports ▸ Breakdown ▸ Wallet: every active student's card for the range —
/// opening, added, spent, paid pre-orders served after it and the closing
/// balance — with an Excel export, and a landscape PDF in the print list.
/// Offered to a School Module business with the Student Wallet permission.
void main() {
  setUpAll(() => GoogleFonts.config.allowRuntimeFetching = false);

  Future<void> settle(WidgetTester tester) async {
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
  }

  Future<void> openBreakdown(WidgetTester tester, TestHarness d,
      {bool school = true, Size size = const Size(1180, 900)}) async {
    await d.storage.setSchoolEnabled(school);
    tester.view.physicalSize = size;
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(d.wrap(const ReportsScreen()));
    await settle(tester);
    await tester.tap(find.text('Breakdown'));
    await settle(tester);
  }

  testWidgets('a big screen lists every card under the sheet\'s columns, A to Z', (tester) async {
    final d = TestHarness();
    await d.init(admin: true);
    addTearDown(d.dispose);
    await openBreakdown(tester, d);

    await tester.ensureVisible(find.text('Wallet'));
    await settle(tester);
    await tester.tap(find.text('Wallet'));
    await settle(tester);

    debugPrint(find.byType(Text).evaluate().map((e) => (e.widget as Text).data).whereType<String>().join(' | '));
    for (final label in ['STUDENT', 'OPENING', 'ADDED', 'SPENT', 'ORDER TILL', 'ORDERED']) {
      expect(find.text(label), findsOneWidget, reason: '$label should head its column');
    }
    expect(find.text('Adheem'), findsOneWidget);
    expect(find.text('Nadjoua Amir'), findsOneWidget);
    expect(find.text('NO CARD'), findsOneWidget);
    expect(find.text('12 Dec'), findsOneWidget);
    expect(find.text('Export Excel'), findsOneWidget);
    expect(find.text('2 students'), findsOneWidget);
    expect(d.admin.lastSort, 'name');
    expect(d.admin.lastDirection, 'asc', reason: 'a register reads A to Z');
    expect(tester.takeException(), isNull);
  });

  testWidgets('a phone fits six segments and puts the movement under the student', (tester) async {
    final d = TestHarness();
    await d.init(admin: true);
    addTearDown(d.dispose);
    await openBreakdown(tester, d, size: const Size(392, 812));

    await tester.tap(find.text('Wallet'));
    await settle(tester);

    expect(find.text('OPENING'), findsNothing);
    expect(find.text('CLOSING'), findsOneWidget);
    expect(find.text('Export Excel'), findsOneWidget);
    expect(find.text('On cards'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('without the wallet permission, or the School Module, there is no Wallet', (tester) async {
    final d = TestHarness();
    await d.init(admin: true);
    addTearDown(d.dispose);
    await openBreakdown(tester, d, school: false);
    expect(find.text('Wallet'), findsNothing);

    final context = tester.element(find.byType(ReportsScreen));
    expect(printableReports(context), isNot(contains(ExportReport.wallet)));
    await d.storage.setSchoolEnabled(true);
    expect(printableReports(context), contains(ExportReport.wallet));
    expect(ExportReport.wallet.hasRoll, isFalse, reason: 'thirteen columns print on A4 landscape only');
    expect(PermissionSlug.studentWalletReport, 'report.student wallet');
  });
}
