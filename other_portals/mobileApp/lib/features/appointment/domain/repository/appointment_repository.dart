import '../models/appointment_models.dart';

/// The salon calendar (`/appointments`). An employee without
/// `appointment.view all` gets only their own column and services, without
/// client phone numbers or prices; the server decides, not the app.
abstract class AppointmentRepository {
  /// Staff, appointments from [from] to [to] (at most six weeks) and the busy days
  /// of [month] (defaults to the month of [from]).
  Future<CalendarDay> calendar({required DateTime from, required DateTime to, DateTime? month});

  Future<List<SalonService>> services();

  /// Throws ApiException with the reason (e.g. a clash), as the calls below do.
  Future<SalonAppointment> book(BookingDraft draft);

  /// Rewrites a booked appointment. A line with an id is changed, one without is
  /// added, and a booked service that is left out is removed.
  Future<SalonAppointment> update(int id, BookingDraft draft);

  /// [day] is the appointment's: the lines count their time from it.
  Future<SalonAppointment> addServices(int id, DateTime day, List<BookingLine> items);

  Future<SalonAppointment> updateStatus(int id, String status);
}
