import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:google_fonts/google_fonts.dart';

import 'package:invo/features/settings/screens/v3/permissions_screen.dart';
import 'package:invo/features/settings/screens/v3/settings_screen.dart';
import 'package:invo/features/shell/screens/v3/home_shell.dart';
import 'package:invo/shared/domain/constants/mobile_permissions.dart';
import 'package:invo/shared/widgets/astra_bottom_nav.dart';
import 'package:invo/shared/widgets/astra_new_sale_fab.dart';
import 'package:invo/shared/widgets/astra_side_rail.dart';

import 'support/test_harness.dart';

/// Navigation follows the account's permissions: New Sale, Sales and Reports
/// show only to an account that holds their permission, so an appointments-only
/// account sees Home, Appointments and Settings and nothing it would be refused.
void main() {
  setUpAll(() => GoogleFonts.config.allowRuntimeFetching = false);

  const phone = Size(390, 844);
  const tablet = Size(1194, 834);
  const appointmentsOnly = [PermissionSlug.appointmentView];

  Future<TestHarness> pumpShell(WidgetTester tester, Size size, {List<String>? permissions}) async {
    final d = TestHarness();
    await d.init(admin: permissions == null, permissions: permissions);
    addTearDown(d.dispose);
    tester.view.physicalSize = size;
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(d.wrap(const HomeShell()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    expect(tester.takeException(), isNull);
    return d;
  }

  Finder inNav(Finder f) => find.descendant(of: find.byType(AstraNavBar), matching: f);
  Finder inRail(Finder f) => find.descendant(of: find.byType(AstraSideRail), matching: f);

  int shellIndex(WidgetTester tester) =>
      tester.widget<IndexedStack>(find.byType(IndexedStack).first).index!;

  testWidgets('phone: a full account gets every tab, the New Sale button and tiles', (tester) async {
    await pumpShell(tester, phone);

    for (final label in ['Home', 'Sales', 'Reports', 'Settings']) {
      expect(inNav(find.text(label)), findsOneWidget, reason: label);
    }
    expect(find.byType(AstraNavFab), findsOneWidget);
    expect(find.text('New Sale'), findsOneWidget);
    expect(find.text('Appointments'), findsOneWidget);
  });

  testWidgets('phone: an appointments-only account sees no sale pages', (tester) async {
    await pumpShell(tester, phone, permissions: appointmentsOnly);

    expect(inNav(find.text('Home')), findsOneWidget);
    expect(inNav(find.text('Settings')), findsOneWidget);
    expect(inNav(find.text('Sales')), findsNothing);
    expect(inNav(find.text('Reports')), findsNothing);
    expect(find.byType(AstraNavFab), findsNothing);
    // Quick actions: only the module it holds; no takings in the hero.
    expect(find.text('New Sale'), findsNothing);
    expect(find.text('Appointments'), findsOneWidget);
    expect(find.text("TODAY'S REVENUE"), findsNothing);
  });

  testWidgets('tablet: the rail and the floating New Sale follow the permissions', (tester) async {
    await pumpShell(tester, tablet, permissions: appointmentsOnly);

    expect(inRail(find.text('Appts')), findsOneWidget);
    expect(inRail(find.text('Sales')), findsNothing);
    expect(inRail(find.text('Reports')), findsNothing);
    expect(find.byType(AstraNewSaleFab), findsOneWidget);
    expect(find.descendant(of: find.byType(AstraNewSaleFab), matching: find.byType(GestureDetector)), findsNothing);
  });

  testWidgets('a tab the account may not open lands on Home', (tester) async {
    final d = TestHarness();
    await d.init(admin: false, permissions: appointmentsOnly);
    addTearDown(d.dispose);
    tester.view.physicalSize = phone;
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(d.wrap(const HomeShell(initialTab: 1)));
    await tester.pump();

    expect(shellIndex(tester), 0);
  });

  Future<void> pumpSettings(WidgetTester tester, Size size, {List<String>? permissions}) async {
    final d = TestHarness();
    await d.init(admin: permissions == null, permissions: permissions);
    addTearDown(d.dispose);
    tester.view.physicalSize = size;
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(d.wrap(const SettingsScreen()));
    await tester.pump(const Duration(milliseconds: 400));
    expect(tester.takeException(), isNull);
  }

  for (final size in [phone, tablet]) {
    final kind = size == phone ? 'phone' : 'tablet';

    testWidgets('$kind settings: selling categories need sale.create', (tester) async {
      await pumpSettings(tester, size);
      expect(find.text('Sale Configuration'), findsWidgets);
      expect(find.text('Printer & receipt'), findsWidgets);
    });

    testWidgets('$kind settings: an appointments-only account gets no selling categories', (tester) async {
      await pumpSettings(tester, size, permissions: appointmentsOnly);
      expect(find.text('Sale Configuration'), findsNothing);
      expect(find.text('Printer & receipt'), findsNothing);
      expect(find.text('Start screen'), findsWidgets);
    });
  }

  testWidgets('My permissions lists only what the account holds', (tester) async {
    final d = TestHarness();
    await d.init(admin: false, permissions: appointmentsOnly);
    addTearDown(d.dispose);
    tester.view.physicalSize = phone;
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(d.wrap(const PermissionsScreen()));
    await tester.pump();

    expect(find.text(PermissionSlug.appointmentView), findsOneWidget);
    expect(find.text(PermissionSlug.saleCreate), findsNothing);
    expect(find.text('Restricted'), findsNothing);
    expect(find.byIcon(Icons.lock_outline), findsNothing);
  });
}
