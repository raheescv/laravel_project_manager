import 'package:invo/shared/api/end_points.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/utils/router/http_utils/http_service.dart';

import '../models/appointment_models.dart';
import '../repository/appointment_repository.dart';

class AppointmentService implements AppointmentRepository {
  HttpService get _http => serviceLocator<HttpService>();

  SalonAppointment _appointment(dynamic data) => SalonAppointment.fromJson(Map<String, dynamic>.from(data as Map));

  @override
  Future<CalendarDay> calendar({required DateTime from, required DateTime to, DateTime? month}) async {
    final m = month ?? from;
    final data = await _http.get(EndPoints.appointmentCalendar, query: {
      'from': ymd(from),
      'to': ymd(to),
      'month': '${m.year}-${m.month.toString().padLeft(2, '0')}',
    });
    return CalendarDay.fromJson(Map<String, dynamic>.from(data as Map));
  }

  @override
  Future<List<SalonService>> services() async {
    final data = await _http.get(EndPoints.appointmentServices);
    return [
      for (final e in (data as List<dynamic>? ?? const [])) SalonService.fromJson(Map<String, dynamic>.from(e as Map)),
    ];
  }

  @override
  Future<SalonAppointment> book(BookingDraft draft) async =>
      _appointment(await _http.post(EndPoints.appointments, body: draft.toJson()));

  @override
  Future<SalonAppointment> update(int id, BookingDraft draft) async =>
      _appointment(await _http.put(EndPoints.appointment(id), body: draft.toJson()));

  @override
  Future<SalonAppointment> addServices(int id, DateTime day, List<BookingLine> items) async =>
      _appointment(await _http.post(EndPoints.appointmentServicesOf(id), body: {
        'items': [for (final l in items) l.toJson(day)],
      }));

  @override
  Future<SalonAppointment> updateStatus(int id, String status) async =>
      _appointment(await _http.put(EndPoints.appointmentStatus(id), body: {'status': status}));
}
