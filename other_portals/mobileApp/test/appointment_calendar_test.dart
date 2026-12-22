import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:google_fonts/google_fonts.dart';

import 'package:invo/features/appointment/domain/models/appointment_models.dart';
import 'package:invo/features/appointment/domain/repository/appointment_repository.dart';
import 'package:invo/features/appointment/logic/booking_plan.dart';
import 'package:invo/features/appointment/screens/v3/appointments_screen.dart';
import 'package:invo/features/appointment/screens/v3/booking_screen.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/utils/local_storage/local_storage_service.dart';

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
    // The legend scrolls sideways on a phone; Cancelled is its last chip.
    await tester.ensureVisible(find.text('Cancelled'));
    await tester.pumpAndSettle();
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
    expect(find.text('Check in'), findsOneWidget);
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
    expect(inForm('Layla Karim'), findsNothing);
    await tester.tap(inForm('Gel Manicure'));
    await tester.pumpAndSettle();
    await tester.tap(find.descendant(of: find.byKey(const ValueKey('staff-picker')), matching: find.text('Layla Karim')));
    await tester.pumpAndSettle();
    // Picked: the line folds to Layla alone, and Change opens the list again.
    expect(inForm('Hana'), findsNothing);
    await tester.tap(find.byKey(const ValueKey('staff-13')));
    await tester.pump();
    expect(inForm('Hana'), findsOneWidget);
    await tester.tap(inForm('Layla').first);
    await tester.pump();
    expect(inForm('Layla Karim'), findsOneWidget);
    // Her first free half hour, until another one is picked.
    expect(inForm('16:30 – 17:00'), findsOneWidget);
    await tester.tap(find.byKey(const ValueKey('time-13')));
    await tester.pump();
    await tester.tap(inForm('18:00'));
    await tester.pump();
    await tester.tap(inForm('Save booking'));
    await tester.pumpAndSettle();

    expect(repo.booked, hasLength(1));
    expect(repo.booked.single.items.single.service.name, 'Gel Manicure');
    expect(repo.booked.single.toJson(), containsPair('start_time', '18:00'));
    expect(repo.booked.single.toJson()['items'], [
      {'service_id': 13, 'employee_id': 3, 'start_time': '2026-12-11 18:00', 'minutes': 30},
    ]);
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
    expect(inForm('Sara Mansour'), findsOneWidget);
    await tester.tap(find.byKey(const ValueKey('staff-15')));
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
    await tester.tap(inForm('Keratin Treatment'));
    await tester.pumpAndSettle();
    await tester.tap(find.descendant(of: find.byKey(const ValueKey('staff-picker')), matching: find.text('Noor Saleh')));
    await tester.pumpAndSettle();
    // Noor is taken until 16:45; from there on, every two hours.
    await tester.tap(find.byKey(const ValueKey('time-14')));
    await tester.pump();
    for (final slot in ['16:45', '18:45', '20:45']) {
      expect(inForm(slot), findsWidgets);
    }
    expect(inForm('17:00'), findsNothing);
    expect(inForm('17:30'), findsNothing);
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

  testWidgets('a family with a single size adds it on one tap, without the picker', (tester) async {
    await pumpAt(tester, tablet);

    await tester.tap(find.text('New booking'));
    await tester.pumpAndSettle();
    Finder inForm(String text) => find.descendant(of: find.byType(BookingScreen), matching: find.text(text));
    expect(inForm('Bleaching · Long'), findsOneWidget);

    await tester.tap(inForm('Bleaching · Long'));
    await tester.pumpAndSettle();
    expect(find.text('Tap to add'), findsNothing);
    expect(find.text('Who does it?'), findsOneWidget);
  });

  test('a booking steps through check-in to finished and reads its visit times', () {
    expect([for (String? s = AppointmentStatus.pending; s != null; s = AppointmentStatus.next(s)) s],
        ['pending', 'confirmed', 'arrived', 'in progress', 'completed']);
    expect(AppointmentStatus.nextAction(AppointmentStatus.confirmed), 'Check in');
    expect(AppointmentStatus.nextShort(AppointmentStatus.arrived), 'Start');
    expect(AppointmentStatus.label(AppointmentStatus.inProgress), 'In progress');
    expect(AppointmentStatus.active.containsAll(AppointmentStatus.checkedIn), isTrue);

    final a = SalonAppointment.fromJson({'id': 1, 'status': 'in progress', 'start': '2026-12-11 10:00', 'end': '2026-12-11 10:45',
        'checked_in_at': '2026-12-11 09:55', 'started_at': '2026-12-11 10:02', 'items': const []});
    expect(a.checkedInAt, DateTime(2026, 12, 11, 9, 55));
    expect(a.startedAt, DateTime(2026, 12, 11, 10, 2));
    expect(a.copyWithStatus(AppointmentStatus.completed).checkedInAt, a.checkedInAt);
    expect(SalonAppointment.fromJson({'id': 2, 'status': 'pending', 'start': '2026-12-11 10:00', 'end': '2026-12-11 10:45'}).checkedInAt, isNull);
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
    // Hana is free at 16:30; Amira follows her.
    expect(inForm('16:30 – 17:00'), findsOneWidget);
    expect(inForm('17:00 – 17:45'), findsOneWidget);

    // Moving one leaves the other where it was picked to be.
    await tester.tap(find.byKey(const ValueKey('time-11')));
    await tester.pump();
    await tester.tap(inForm('18:45'));
    await tester.pump();
    expect(inForm('16:30 – 17:00'), findsOneWidget);
    expect(inForm('18:45 – 19:30'), findsOneWidget);
  });

  group('the times of a booking', () {
    final repo = FakeAppointmentRepository();
    SalonService service(int id) => FakeAppointmentRepository.catalog.firstWhere((s) => s.id == id);
    Future<BookingPlan> planFor({SalonAppointment? editing, SalonAppointment? adding}) async {
      final day = await repo.calendar(from: FakeAppointmentRepository.today, to: FakeAppointmentRepository.today);
      return BookingPlan(calendar: day, date: FakeAppointmentRepository.today, editing: editing, adding: adding)..appointments = day.appointments;
    }

    List<String> times(BookingPlan p) => [for (final l in p.lines) '${clockOf(l.from!)}-${clockOf(l.to!)}'];

    test('a service follows those above it, until it is given its own time', () async {
      final p = await planFor();
      final cut = BookingLine(service: service(11), employeeId: 1), nails = BookingLine(service: service(13), employeeId: 2);
      p.lines.addAll([cut, nails]);
      p.settle();
      expect(times(p), ['16:30-17:15', '17:15-17:45']);

      // The one below moves along, past what its employee already has.
      p.setStart(cut, 17 * 60 + 30);
      expect(times(p), ['17:30-18:15', '19:30-20:00']);

      // Both at once: two employees work on one client side by side.
      p.setStart(nails, 17 * 60 + 30);
      expect(times(p), ['17:30-18:15', '17:30-18:00']);
      expect(p.problemOf(nails), isNull);
      p.setStart(cut, 20 * 60);
      expect(times(p).last, '17:30-18:00');
      expect(p.window, (from: 17 * 60 + 30, to: 20 * 60 + 45));

      // Longer, over what the employee has: refused.
      p.setEnd(nails, 18 * 60 + 30);
      expect(nails.minutes, 60);
      expect(p.problemOf(nails), 'Hana is busy 18:00 – 19:30 with Nadia Aziz.');
      // The same employee cannot do both at one time.
      nails.employeeId = 1;
      p.setStart(nails, 20 * 60 + 15);
      expect(p.problemOf(nails), 'Amira is busy 20:00 – 20:45 with Haircut & Blow-dry.');
    });

    test('a group books the same service more than once, by the same stylist', () async {
      final p = await planFor();
      final cuts = [for (var i = 0; i < 3; i++) BookingLine(service: service(11), employeeId: 1)];
      p.lines.addAll(cuts);
      p.settle();
      // One after another: the stylist does them in turn.
      expect(times(p), ['16:30-17:15', '17:15-18:00', '18:00-18:45']);
      expect([for (final l in cuts) p.problemOf(l)], [null, null, null]);
      // Both pinned to one time, though, is still a clash.
      p.setStart(cuts[0], 16 * 60 + 30);
      p.setStart(cuts[1], 16 * 60 + 30);
      expect(p.problemOf(cuts[1]), startsWith('Amira is busy 16:30 – 17:15'));
    });

    test('an edited booking opens as it was saved and is not in its own way', () async {
      final a = repo.byId(5);
      final p = await planFor(editing: a)..openBooked(a);
      expect(times(p), ['15:00-15:45']);
      expect(p.problemOf(p.lines.single), isNull);
      // Removing the first one hands its start to the next.
      p.lines.add(BookingLine(service: service(13), employeeId: 1));
      p.settle();
      expect(times(p), ['15:00-15:45', '15:45-16:15']);
      p.remove(p.lines.first);
      expect(times(p), ['15:00-15:30']);
    });

    test('added services start when the appointment ends', () async {
      final a = repo.byId(5);
      final p = await planFor(adding: a)..lines.add(BookingLine(service: service(13), employeeId: 2));
      p.settle();
      expect(times(p), ['15:45-16:15']);
      expect(p.window, (from: 15 * 60, to: 16 * 60 + 15));
    });

    test('where a card can go', () async {
      final day = await repo.calendar(from: FakeAppointmentRepository.today, to: FakeAppointmentRepository.today);
      final nadia = repo.byId(8);
      final card = DayBlock(day: FakeAppointmentRepository.today, appointment: nadia, staffId: 2, stretch: nadia.stretchesOf(2).single);
      String? to(int staff, int from) => card.whyNotTo(day, FakeAppointmentRepository.catalog, staffId: staff, from: from);
      expect(to(4, 18 * 60), isNull);
      // Earlier than now is fine: the floor puts the day right afterwards.
      expect(to(4, 14 * 60), isNull);
      expect(to(5, 17 * 60), 'Busy 16:30 – 17:30');
      final maha = repo.byId(7);
      final makeup = DayBlock(day: FakeAppointmentRepository.today, appointment: maha, staffId: 5, stretch: maha.stretchesOf(5).single);
      expect(makeup.whyNotTo(day, FakeAppointmentRepository.catalog, staffId: 1, from: 19 * 60), 'Does not do Bridal Makeup');
    });

    test('times are written in 24 hours or AM/PM', () {
      addTearDown(() => AppointmentClock.twelveHour = false);
      expect([clockOf(0), clockRange(1065, 1130), hourText(17)], ['00:00', '17:45 – 18:50', '17:00']);
      AppointmentClock.twelveHour = true;
      expect([clockOf(0), clockOf(720), clockOf(1065)], ['12:00 AM', '12:00 PM', '5:45 PM']);
      expect([clockRange(1065, 1130), clockRange(690, 735), hourText(17)], ['5:45 – 6:50 PM', '11:30 AM – 12:15 PM', '5 PM']);
      // What the server reads never changes.
      expect(BookingLine(service: service(13), employeeId: 1, from: 1065).toJson(DateTime(2026, 12, 11))['start_time'], '2026-12-11 17:45');
    });
  });

  for (final (name, size) in [('phone', phone), ('tablet', tablet)]) {
    testWidgets('a booking is edited on the booking form, on a $name', (tester) async {
      final repo = await pumpAt(tester, size);

      await tester.tap(find.text('Dana Haddad').first);
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const ValueKey('edit-appointment')));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      Finder inForm(String text) => find.descendant(of: find.byType(BookingScreen), matching: find.text(text));
      expect(inForm('Edit appointment'), findsOneWidget);
      // The client as booked.
      expect(inForm('Dana Haddad'), findsOneWidget);

      final time = find.byKey(const ValueKey('time-11'));
      if (size == phone) await tester.scrollUntilVisible(time, 250, scrollable: find.byType(Scrollable).first);
      await tester.ensureVisible(time);
      await tester.pumpAndSettle();
      expect(inForm('15:00 – 15:45'), findsOneWidget);
      await tester.tap(time);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      await tester.ensureVisible(inForm('18:00'));
      await tester.tap(inForm('18:00'));
      await tester.pumpAndSettle();
      await tester.tap(inForm('Save changes'));
      await tester.pumpAndSettle();

      final (id, sent) = repo.updates.single;
      expect(id, 5);
      expect(sent, {
        'account_id': 505,
        'date': '2026-12-11',
        'start_time': '18:00',
        'status': 'pending',
        'notes': null,
        'items': [
          {'id': 61, 'service_id': 11, 'employee_id': 1, 'start_time': '2026-12-11 18:00', 'minutes': 45},
        ],
      });
    });
  }

  testWidgets('a service gets any start by the clock, in the chosen format', (tester) async {
    addTearDown(() => AppointmentClock.twelveHour = false);
    await pumpAt(tester, tablet);
    AppointmentClock.twelveHour = true;
    await tester.tap(find.text('Dana Haddad').first);
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('edit-appointment')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('time-11')));
    await tester.pump();
    await tester.tap(find.text('Starts'));
    await tester.pumpAndSettle();
    expect(find.text('PM'), findsOneWidget);
    await tester.tap(find.byIcon(Icons.keyboard_outlined));
    await tester.pumpAndSettle();
    await tester.enterText(find.descendant(of: find.byType(Dialog), matching: find.byType(TextField)).first, '6');
    await tester.enterText(find.descendant(of: find.byType(Dialog), matching: find.byType(TextField)).last, '20');
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();
    expect(find.text('6:20 – 7:05 PM'), findsOneWidget);
  });

  testWidgets('a booked service stays without the permission to remove it', (tester) async {
    final repo = await pumpAt(tester, tablet);
    repo.canDelete = false;
    await tester.tap(find.byIcon(Icons.insights_rounded));
    await tester.pump();
    // The calendar is read again with the new rights.
    await tester.tap(find.text('12').first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('11').first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Dana Haddad').first);
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('edit-appointment')));
    await tester.pumpAndSettle();
    await tester.tap(find.descendant(of: find.byType(BookingScreen), matching: find.byIcon(Icons.close_rounded)).last);
    await tester.pumpAndSettle();
    expect(find.textContaining('do not have permission to remove'), findsOneWidget);
    expect(find.byKey(const ValueKey('time-11')), findsOneWidget);
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
  });

  group('holding a card', () {
    Finder card(int id, int staff, String at) => find.byKey(ValueKey('block-$id-$staff-$at'));

    Future<TestGesture> lift(WidgetTester tester, Finder finder) async {
      await tester.ensureVisible(finder);
      await tester.pumpAndSettle();
      final gesture = await tester.startGesture(tester.getRect(finder).topCenter + const Offset(0, 12));
      await tester.pump(const Duration(milliseconds: 600));
      return gesture;
    }

    testWidgets('moves only its services to another employee and time', (tester) async {
      final repo = await pumpAt(tester, tablet);
      final from = card(6, 4, '16:00');
      final gesture = await lift(tester, from);
      expect(find.byKey(const ValueKey('drag-label')), findsOneWidget);
      // Two columns to the left (Noor → Hana), an hour down at 60 px.
      final column = tester.getSize(from).width + 8;
      await gesture.moveBy(Offset(-2 * column, 62));
      await tester.pump();
      expect(find.text('Hana · 17:00 – 17:45'), findsOneWidget);
      await gesture.up();
      await tester.pumpAndSettle();

      final (id, sent) = repo.updates.single;
      expect(id, 6);
      expect(sent['account_id'], 506);
      expect(sent['start_time'], '16:00');
      // Layla's manicure on the same appointment stays.
      expect(sent['items'], [
        {'id': 73, 'service_id': 13, 'employee_id': 3, 'start_time': '2026-12-11 16:00', 'minutes': 30},
        {'id': 71, 'service_id': 11, 'employee_id': 2, 'start_time': '2026-12-11 17:00', 'minutes': 45},
      ]);
      expect(card(6, 2, '17:00'), findsOneWidget);
      expect(card(6, 4, '16:00'), findsNothing);
      expect(find.text('Salma Idris moved to Hana Yusuf, 17:00 – 17:45.'), findsOneWidget);
      await tester.pump(const Duration(seconds: 5));
      await tester.pumpAndSettle();
    });

    testWidgets('is refused where the employee is busy, and a tap still opens it', (tester) async {
      final repo = await pumpAt(tester, tablet);
      final gesture = await lift(tester, card(6, 4, '16:00'));
      final column = tester.getSize(card(6, 4, '16:00')).width + 8;
      await gesture.moveBy(Offset(column, 0));
      await tester.pump();
      expect(find.text('Busy 16:30 – 17:30'), findsOneWidget);
      await gesture.up();
      await tester.pumpAndSettle();
      expect(repo.updates, isEmpty);
      expect(find.byKey(const ValueKey('drag-label')), findsNothing);

      // A finished one does not lift.
      final finished = await lift(tester, card(1, 1, '09:00'));
      expect(find.byKey(const ValueKey('drag-label')), findsNothing);
      await finished.up();
      await tester.pumpAndSettle();
    });

    testWidgets('is not saved over a change a colleague made meanwhile', (tester) async {
      final repo = await pumpAt(tester, tablet);
      final day = FakeAppointmentRepository.today;
      final nadia = repo.byId(8);
      final block = DayBlock(day: day, appointment: nadia, staffId: 2, stretch: nadia.stretchesOf(2).single);
      final gesture = await lift(tester, card(8, 2, '18:00'));
      repo.changed[8] = block.movedTo(nadia, staff: FakeAppointmentRepository.staff[3], from: 19 * 60);
      await gesture.moveBy(const Offset(0, 62));
      await tester.pump();
      await gesture.up();
      await tester.pumpAndSettle();
      expect(repo.updates, isEmpty);
      expect(find.textContaining('changed by someone else'), findsOneWidget);
      expect(card(8, 4, '19:00'), findsOneWidget);
      await tester.pump(const Duration(seconds: 5));
      await tester.pumpAndSettle();
    });

    testWidgets('scrolls the phone grid sideways at its edge', (tester) async {
      await pumpAt(tester, phone);
      final gesture = await lift(tester, card(5, 1, '15:00'));
      await gesture.moveTo(Offset(phone.width - 20, tester.getRect(card(5, 1, '15:00')).center.dy));
      for (var i = 0; i < 60; i++) {
        await tester.pump(const Duration(milliseconds: 16));
      }
      expect(tester.takeException(), isNull);
      expect(tester.getRect(card(5, 1, '15:00')).left, lessThan(-100));
      await gesture.moveTo(const Offset(200, 20));
      await tester.pump();
      expect(find.text('Let go to leave it'), findsOneWidget);
      await gesture.up();
      await tester.pumpAndSettle();
    });
  });

  for (final (name, size, staff) in [('phone', phone, false), ('tablet', tablet, false), ('staff phone', phone, true)]) {
    testWidgets('AM/PM is picked in the calendar settings and kept, on a $name', (tester) async {
      addTearDown(() => AppointmentClock.twelveHour = false);
      await pumpAt(tester, size, staff: staff);
      await tester.tap(find.byKey(const ValueKey('calendar-settings')));
      await tester.pumpAndSettle();
      await tester.tap(find.text('AM/PM'));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expect(find.textContaining('3:00 – 3:45 PM'), findsWidgets);
      expect(find.textContaining('15:00'), findsNothing);

      // Read back when the calendar opens again.
      AppointmentClock.twelveHour = false;
      await tester.pumpWidget(const SizedBox());
      final kept = serviceLocator<LocalStorageService>().appointmentCalendarFor('14');
      expect(kept, {'twelve_hour': true});
    });
  }
}
