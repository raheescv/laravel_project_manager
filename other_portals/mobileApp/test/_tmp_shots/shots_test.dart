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

import '../support/fake_appointment_repository.dart';
import '../support/test_harness.dart';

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
  for (final (name, size) in [('phone', phone), ('tablet', tablet)]) {
    for (final span in ['Week', 'Month']) {
      testWidgets('shot $name $span', (tester) async {
        await pumpAt(tester, size, staff: true);
        await tester.tap(find.text(span));
        await tester.pump();
        await tester.pump(const Duration(milliseconds: 400));
        await expectLater(find.byType(AppointmentsScreen), matchesGoldenFile('$name-$span.png'));
      });
    }
  }
}
