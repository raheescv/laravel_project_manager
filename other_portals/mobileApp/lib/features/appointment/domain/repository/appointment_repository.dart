import '../models/appointment_models.dart';

/// The salon calendar (`/appointments`). An employee without
/// `appointment.view all` gets only their own column and services, without
/// client phone numbers or prices; the server decides, not the app.
abstract class AppointmentRepository {
  /// Staff, appointments from [from] to [to] (at most six weeks) and the busy days
  /// of [month] (defaults to the month of [from]).
  Future<CalendarDay> calendar({required DateTime from, required DateTime to, DateTime? month});

  Future<List<SalonService>> services();

  /// A client by [accountId], or a walk-in by [customerName] / [customerMobile]
  /// that the server finds or creates. [startTime] is `HH:mm`; [status] is
  /// pending or confirmed. Throws ApiException with the reason (e.g. a clash).
  Future<SalonAppointment> book({
    int? accountId,
    String? customerName,
    String? customerMobile,
    required DateTime date,
    required String startTime,
    required String status,
    String? notes,
    required List<BookingLine> items,
  });

  Future<SalonAppointment> addServices(int id, List<BookingLine> items);

  Future<SalonAppointment> updateStatus(int id, String status);
}
