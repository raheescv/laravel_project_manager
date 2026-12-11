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
  Future<SalonAppointment> book({
    int? accountId,
    String? customerName,
    String? customerMobile,
    required DateTime date,
    required String startTime,
    required String status,
    String? notes,
    required List<BookingLine> items,
  }) async =>
      _appointment(await _http.post(EndPoints.appointments, body: {
        if (accountId != null) 'account_id': accountId,
        if (accountId == null) 'customer_name': customerName,
        if (accountId == null && customerMobile != null && customerMobile.isNotEmpty) 'customer_mobile': customerMobile,
        'date': ymd(date),
        'start_time': startTime,
        'status': status,
        if (notes != null && notes.isNotEmpty) 'notes': notes,
        'items': [for (final l in items) l.toJson()],
      }));

  @override
  Future<SalonAppointment> addServices(int id, List<BookingLine> items) async =>
      _appointment(await _http.post(EndPoints.appointmentServicesOf(id), body: {
        'items': [for (final l in items) l.toJson()],
      }));

  @override
  Future<SalonAppointment> updateStatus(int id, String status) async =>
      _appointment(await _http.put(EndPoints.appointmentStatus(id), body: {'status': status}));
}
