import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:google_fonts/google_fonts.dart';

import 'package:invo/features/appointment/domain/models/appointment_models.dart';
import 'package:invo/features/appointment/domain/repository/appointment_repository.dart';
import 'package:invo/features/appointment/screens/v3/appointments_screen.dart';
import 'package:invo/features/appointment/screens/v3/booking_screen.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';

import 'support/fake_appointment_repository.dart';
import 'support/test_harness.dart';

/// The salon calendar, direction A: an admin gets a staff-column grid with the
/// summary (docked on a tablet); a staff-scoped employee gets "My appointments"
/// with no phone numbers; a booking can be written and saved.
void main() {
  setUpAll(() async {
    GoogleFonts.config.allowRuntimeFetching = false;
    for (final weight in ['regular', '500', '600', '700', '800', '900']) {
      final file = weight == 'regular' || weight == '500' ? 'Regular' : 'Bold';
      final bytes = File('assets/fonts/IBMPlexSansArabic-$file.ttf').readAsBytesSync();
      await (FontLoader('Inter_$weight')..addFont(Future.value(ByteData.view(bytes.buffer)))).load();
    }
  });

  Future<FakeAppointmentRepository> pumpAt(WidgetTester tester, Size size, {bool staff = false}) async {
    final d = TestHarness();
    await d.init(admin: true);
    addTearDown(d.dispose);
    final repo = FakeAppointmentRepository(staffScoped: staff);
    serviceLocator.registerLazySingleton<AppointmentRepository>(() => repo);
    tester.view.physicalSize = size;
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(d.wrap(const AppointmentsScreen()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    expect(tester.takeException(), isNull);
    return repo;
  }

  const phone = Size(402, 874);
  const tablet = Size(1194, 834);

  testWidgets('an admin phone shows every staff column and the status chips', (tester) async {
    await pumpAt(tester, phone);

    expect(find.text('Appointments'), findsOneWidget);
    expect(find.text('Amira Haddad'), findsOneWidget);
    expect(find.text('Booked'), findsOneWidget);
    expect(find.text('Confirmed'), findsOneWidget);
    expect(find.text('Finished'), findsOneWidget);
    expect(find.text('New booking'), findsOneWidget);
    // Cancelled bookings are hidden until their chip is turned on.
    expect(find.text('Aisha Rahman'), findsNothing);
    await tester.tap(find.text('Cancelled'));
    await tester.pump();
    expect(find.text('Aisha Rahman'), findsOneWidget);
  });

  testWidgets('a booking opens with its client, services and the next step', (tester) async {
    final repo = await pumpAt(tester, tablet);

    await tester.tap(find.text('Dana Haddad').first);
    await tester.pumpAndSettle();
    expect(find.text('5550 005'), findsOneWidget);
    expect(find.text('Confirm'), findsOneWidget);

    await tester.tap(find.text('Confirm'));
    await tester.pumpAndSettle();
    expect(repo.statusChanges, [(5, 'confirmed')]);
    expect(find.text('Mark as finished'), findsOneWidget);
  });

  testWidgets('the tablet keeps the summary docked and can fold it away', (tester) async {
    await pumpAt(tester, tablet);

    expect(find.text('UP NEXT'), findsOneWidget);
    expect(find.text('SERVICES TODAY'), findsOneWidget);
    await tester.tap(find.byIcon(Icons.insights_rounded));
    await tester.pump();
    expect(find.text('UP NEXT'), findsNothing);
  });

  testWidgets('a staff member sees only their day, without phone numbers', (tester) async {
    await pumpAt(tester, phone, staff: true);

    expect(find.text('My appointments'), findsOneWidget);
    expect(find.text('Client phone numbers are hidden in your view'), findsOneWidget);
    expect(find.text('Salma Idris'), findsNothing);
    expect(find.text('Dana Haddad'), findsOneWidget);
    expect(find.textContaining('5550'), findsNothing);
  });

  testWidgets('a staff phone switches to the week lanes and the month heat calendar', (tester) async {
    final repo = await pumpAt(tester, phone, staff: true);

    await tester.tap(find.text('Week'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    expect(tester.takeException(), isNull);
    // Sunday to Saturday around the 11th.
    expect(repo.ranges.last, (DateTime(2026, 12, 6), DateTime(2026, 12, 12)));
    expect(find.text('6 – 12 Dec'), findsOneWidget);
    // Only the bookings with the viewer on them — Salma's (id 6) is a colleague's.
    expect(find.byKey(const ValueKey('lane-5')), findsOneWidget);
    expect(find.byKey(const ValueKey('lane-6')), findsNothing);
    // Cancelled ones stay off the lanes.
    expect(find.byKey(const ValueKey('lane-4')), findsNothing);
    await tester.tap(find.byKey(const ValueKey('lane-5')));
    await tester.pumpAndSettle();
    expect(find.text('Dana Haddad'), findsWidgets);
    Navigator.of(tester.element(find.text('Dana Haddad').first)).pop();
    await tester.pumpAndSettle();

    await tester.tap(find.byIcon(Icons.chevron_right_rounded));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    expect(repo.ranges.last, (DateTime(2026, 12, 13), DateTime(2026, 12, 19)));

    await tester.tap(find.text('Month'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    expect(tester.takeException(), isNull);
    expect(repo.ranges.last, (DateTime(2026, 12, 1), DateTime(2026, 12, 31)));
    expect(find.text('December 2026'), findsOneWidget);
    expect(find.text('More hours booked'), findsOneWidget);

    // The 11th's bookings under the calendar; Open day leads back to Day.
    await tester.tap(find.text('11'));
    await tester.pump();
    await tester.scrollUntilVisible(find.text('Open day'), 200, scrollable: find.byType(Scrollable).last);
    expect(find.text('Dana Haddad'), findsOneWidget);
    await tester.tap(find.text('Open day'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    expect(repo.ranges.last, (DateTime(2026, 12, 11), DateTime(2026, 12, 11)));
    expect(find.text('Client phone numbers are hidden in your view'), findsOneWidget);
  });

  testWidgets('a staff tablet month puts the picked day and the services beside the calendar', (tester) async {
    await pumpAt(tester, tablet, staff: true);

    await tester.tap(find.text('Month'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    expect(tester.takeException(), isNull);
    expect(find.text('MY SERVICES THIS MONTH'), findsOneWidget);
    expect(find.text('Dana Haddad'), findsOneWidget);
    // The day summary pane belongs to the Day view.
    expect(find.text('UP NEXT'), findsNothing);
    expect(find.text('HOURS'), findsOneWidget);
  });

  testWidgets('an admin keeps the staff grid, without the Day / Week / Month switch', (tester) async {
    await pumpAt(tester, phone);
    expect(find.text('Week'), findsNothing);
    expect(find.text('Month'), findsNothing);
  });

  testWidgets('a new booking is saved with its services and staff', (tester) async {
    final repo = await pumpAt(tester, tablet);

    await tester.tap(find.text('New booking'));
    await tester.pumpAndSettle();
    Finder inForm(String text) => find.descendant(of: find.byType(BookingScreen), matching: find.text(text));
    await tester.tap(inForm('New client'));
    await tester.pump();
    // The tablet is a till now: the service search comes first, so find the
    // client's name field by its hint.
    expect(find.descendant(of: find.byType(BookingScreen), matching: find.byType(GridView)), findsOneWidget);
    await tester.enterText(find.widgetWithText(TextField, 'Name'), 'Walk-in Guest');
    // Several may do it, so it asks who; dismissing adds nothing.
    await tester.tap(inForm('Gel Manicure'));
    await tester.pumpAndSettle();
    expect(find.text('Who does it?'), findsOneWidget);
    await tester.tapAt(const Offset(10, 10));
    await tester.pumpAndSettle();
    expect(inForm('Change'), findsNothing);
    await tester.tap(inForm('Gel Manicure'));
    await tester.pumpAndSettle();
    await tester.tap(find.descendant(of: find.byKey(const ValueKey('staff-picker')), matching: find.text('Layla Karim')));
    await tester.pumpAndSettle();
    // Picked: the line folds to Layla alone, and Change opens the list again.
    expect(inForm('Hana'), findsNothing);
    await tester.tap(inForm('Change'));
    await tester.pump();
    expect(inForm('Hana'), findsOneWidget);
    await tester.tap(inForm('Layla').first);
    await tester.pump();
    expect(inForm('Change'), findsOneWidget);
    // Layla is busy until 16:45, so her half hours run from there.
    await tester.tap(inForm('18:15'));
    await tester.pump();
    await tester.tap(inForm('Save booking'));
    await tester.pumpAndSettle();

    expect(repo.booked, hasLength(1));
    expect(repo.booked.single.items.single.service.name, 'Gel Manicure');
    expect(repo.booked.single.items.single.employeeId, 3);
  });

  testWidgets('a service offers only the staff listed for its category', (tester) async {
    await pumpAt(tester, tablet);

    await tester.tap(find.text('New booking'));
    await tester.pumpAndSettle();
    Finder inForm(String text) => find.descendant(of: find.byType(BookingScreen), matching: find.text(text));
    await tester.tap(inForm('Bridal Makeup'));
    await tester.pumpAndSettle();
    // Only Sara is listed for Makeup, so nobody is asked.
    expect(find.text('Who does it?'), findsNothing);
    expect(inForm('Change'), findsOneWidget);
    await tester.tap(inForm('Change'));
    await tester.pump();
    expect(inForm('Sara'), findsOneWidget);
    expect(inForm('Amira'), findsNothing);
    expect(inForm('Layla'), findsNothing);
  });

  test('start times follow the length of the booking, around busy stretches', () {
    expect(bookingStartTimes(first: 720, last: 1290, length: 120), [720, 840, 960, 1080, 1200]);
    expect(bookingStartTimes(first: 720, last: 840, length: 0), [720, 750, 780, 810, 840]);
    // 14:00 runs into 15:00 – 15:45, so the next one starts at 15:45.
    expect(bookingStartTimes(first: 720, last: 1290, length: 120, busy: [(from: 900, to: 945)]), [720, 840, 945, 1065, 1185]);
  });

  testWidgets('a two hour service is offered every two hours', (tester) async {
    await pumpAt(tester, tablet);

    await tester.tap(find.text('New booking'));
    await tester.pumpAndSettle();
    Finder inForm(String text) => find.descendant(of: find.byType(BookingScreen), matching: find.text(text));
    expect(inForm('17:00'), findsOneWidget);
    await tester.tap(inForm('Keratin Treatment'));
    await tester.pumpAndSettle();
    await tester.tap(find.descendant(of: find.byKey(const ValueKey('staff-picker')), matching: find.text('Noor Saleh')));
    await tester.pumpAndSettle();
    expect(inForm('17:00'), findsNothing);
    expect(inForm('every 2h'), findsOneWidget);
  });

  test('a service reads who may do it, null meaning anyone', () {
    final listed = SalonService.fromJson({'id': 1, 'name': 'Manicure', 'minutes': 30, 'staff_ids': [3, '4']});
    final open = SalonService.fromJson({'id': 2, 'name': 'Haircut', 'minutes': 45, 'staff_ids': null});
    expect(listed.staffIds, [3, 4]);
    expect(listed.doneBy(3), isTrue);
    expect(listed.doneBy(1), isFalse);
    expect(open.staffIds, isNull);
    expect(open.doneBy(1), isTrue);
  });

  testWidgets('a service family is one tile that asks which size, as the till does', (tester) async {
    await pumpAt(tester, tablet);

    await tester.tap(find.text('New booking'));
    await tester.pumpAndSettle();
    Finder inForm(String text) => find.descendant(of: find.byType(BookingScreen), matching: find.text(text));
    expect(inForm('Hair Wash'), findsOneWidget);
    expect(inForm('2 sizes'), findsOneWidget);

    await tester.tap(inForm('Hair Wash'));
    await tester.pumpAndSettle();
    expect(find.text('Short'), findsOneWidget);
    expect(find.text('Out of stock'), findsNothing);
    expect(find.text('45 min · 70.00'), findsOneWidget);

    await tester.tap(find.text('Long'));
    await tester.pumpAndSettle();
    expect(find.text('Who does it?'), findsOneWidget);
    await tester.tap(find.descendant(of: find.byKey(const ValueKey('staff-picker')), matching: find.text('Amira Haddad')));
    await tester.pumpAndSettle();
    expect(find.descendant(of: find.byType(BookingScreen), matching: find.textContaining('Hair Wash · Long', findRichText: true)),
        findsOneWidget);
  });

  test('an employee is held only during their own services', () {
    Map<String, dynamic> line(int id, int staff, String from, String to) =>
        {'id': id, 'service_id': id, 'employee_id': staff, 'name': 'S$id', 'minutes': 30, 'start': '2026-12-11 $from', 'end': '2026-12-11 $to'};
    SalonAppointment read(List<Map<String, dynamic>> items) =>
        SalonAppointment.fromJson({'id': 1, 'status': 'pending', 'start': '2026-12-11 17:45', 'end': '2026-12-11 19:10', 'items': items});
    List<String> of(SalonAppointment a, int staff) => [for (final t in a.stretchesOf(staff)) '${hm(t.start)}-${hm(t.end)} ${t.lines.length}'];

    final a = read([line(1, 1, '17:45', '18:45'), line(2, 1, '18:45', '18:50'), line(3, 2, '18:50', '19:10')]);
    expect(of(a, 1), ['17:45-18:50 2']);
    expect(of(a, 2), ['18:50-19:10 1']);
    expect(of(a, 3), isEmpty);
    expect(a.items.last.timeLabel, '18:50 – 19:10');
    // An older server sends no service times: the whole appointment, as before.
    expect(of(read([line(1, 1, '17:45', '18:45')..remove('start')..remove('end')]), 1), ['17:45-19:10 1']);
  });

  testWidgets('each service of a booking shows its own time', (tester) async {
    await pumpAt(tester, tablet);

    await tester.tap(find.text('New booking'));
    await tester.pumpAndSettle();
    Finder inForm(String text) => find.descendant(of: find.byType(BookingScreen), matching: find.text(text));
    for (final (service, staff) in [('Gel Manicure', 'Hana Yusuf'), ('Haircut & Blow-dry', 'Amira Haddad')]) {
      await tester.tap(inForm(service));
      await tester.pumpAndSettle();
      await tester.tap(find.descendant(of: find.byKey(const ValueKey('staff-picker')), matching: find.text(staff)));
      await tester.pumpAndSettle();
    }
    await tester.tap(inForm('16:30'));
    await tester.pump();
    Finder line(String text) => find.descendant(of: find.byType(BookingScreen), matching: find.textContaining(text, findRichText: true));
    expect(line('16:30 – 17:00 · 30 min'), findsOneWidget);
    expect(line('17:00 – 17:45 · 45 min'), findsOneWidget);
  });
}
