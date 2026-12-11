import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:google_fonts/google_fonts.dart';

import 'package:invo/features/admin/screens/v3/report_preview_screen.dart';
import 'package:invo/features/admin/screens/v3/reports_screen.dart';
import 'package:invo/shared/domain/constants/mobile_permissions.dart';
import 'package:invo/shared/domain/models/index.dart';

import 'support/test_harness.dart';

/// Reports ▸ Breakdown ▸ Recharges: student card top-ups and refunds for the
/// range, newest first. The recharge report permission reads everyone's, with
/// who recorded each; the top-up permissions alone read your own entries; and
/// without either — or on a business without the School Module — the segment
/// is not offered.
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

  void seedCashier(TestHarness d, List<String> permissions) => d.authCubit.seedSession(ApiUser(
        id: '14',
        name: 'Maya Chen',
        code: 'EMP-014',
        email: 'maya@astra.co',
        mobile: '',
        isAdmin: false,
        type: 'employee',
        designation: 'Cashier',
        role: 'staff',
        branchId: '3',
        daySessionStatus: 'open',
        daySessionDate: '2026-06-14',
        permissions: permissions,
      ));

  testWidgets('the recharge report permission lists every recharge, newest first', (tester) async {
    final d = TestHarness();
    await d.init(admin: true);
    addTearDown(d.dispose);
    await openBreakdown(tester, d);

    await tester.tap(find.text('Recharges'));
    await settle(tester);

    for (final label in ['DATE', 'STUDENT', 'METHOD', 'RECORDED BY']) {
      expect(find.text(label), findsOneWidget, reason: '$label should head its column');
    }
    expect(find.text('Sara Ahmed'), findsOneWidget);
    expect(find.text('Omar Ali'), findsOneWidget);
    expect(find.text('REFUND'), findsOneWidget);
    expect(find.text('-20.00'), findsOneWidget);
    expect(find.text('Liam Ortiz'), findsOneWidget);
    expect(find.text('2 entries · 2 students'), findsOneWidget);
    expect(find.text('Only your recharges'), findsNothing);
    expect(d.admin.lastSort, 'date', reason: 'a history opens in date order, not ranked by amount');

    // Leaving the history puts the next breakdown back on its own default.
    // A school with both card reports drops the "By" to fit six segments.
    await tester.tap(find.text('Item'));
    await settle(tester);
    expect(d.admin.lastSort, 'amount');
    expect(tester.takeException(), isNull);
  });

  testWidgets('a cashier with only the top-up permission reads their own recharges', (tester) async {
    final d = TestHarness();
    await d.init(admin: false);
    addTearDown(d.dispose);
    seedCashier(d, [PermissionSlug.report, PermissionSlug.studentTopupCreate]);
    await openBreakdown(tester, d);

    await tester.tap(find.text('Recharges'));
    await settle(tester);

    expect(find.text('Only your recharges'), findsOneWidget);
    expect(find.text('RECORDED BY'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('without a recharge or top-up permission there is no Recharges segment', (tester) async {
    final d = TestHarness();
    await d.init(admin: false);
    addTearDown(d.dispose);
    seedCashier(d, [PermissionSlug.report]);
    await openBreakdown(tester, d);

    expect(find.text('Commission'), findsOneWidget);
    expect(find.text('Recharges'), findsNothing);
  });

  testWidgets('a business without the School Module has no Recharges segment', (tester) async {
    final d = TestHarness();
    await d.init(admin: true);
    addTearDown(d.dispose);
    await openBreakdown(tester, d, school: false);

    expect(find.text('Commission'), findsOneWidget);
    expect(find.text('Recharges'), findsNothing);
  });

  testWidgets('a phone fits five segments and keeps when, how and who in the caption', (tester) async {
    final d = TestHarness();
    await d.init(admin: true);
    addTearDown(d.dispose);
    await openBreakdown(tester, d, size: const Size(392, 812));

    await tester.tap(find.text('Recharges'));
    await settle(tester);

    expect(find.text('DATE'), findsNothing);
    expect(find.text('14 Jun · 10:42 · Office · Cash · Maya Chen'), findsOneWidget);
    expect(find.text('Net recharged'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Card Recharges is printable only where the Recharges tab is offered', (tester) async {
    final d = TestHarness();
    await d.init(admin: true);
    addTearDown(d.dispose);
    await openBreakdown(tester, d);
    final context = tester.element(find.byType(ReportsScreen));
    expect(printableReports(context), contains(ExportReport.recharges));

    await d.storage.setSchoolEnabled(false);
    expect(printableReports(context), isNot(contains(ExportReport.recharges)));
  });
}
