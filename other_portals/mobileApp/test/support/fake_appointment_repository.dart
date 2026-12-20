import 'package:flutter/material.dart' show DateUtils;
import 'package:invo/features/appointment/domain/models/appointment_models.dart';
import 'package:invo/features/appointment/domain/repository/appointment_repository.dart';

/// A salon day in memory: five staff, a spread of bookings in every status,
/// and the clock at 16:05 on 11 Dec 2026. [staffScoped] plays an employee
/// without `appointment.view all` — own column, no phones, no prices.
class FakeAppointmentRepository implements AppointmentRepository {
  FakeAppointmentRepository({this.staffScoped = false});

  final bool staffScoped;
  bool canDelete = true;
  final List<BookingDraft> booked = [];
  final List<(int, Map<String, dynamic>)> updates = [];

  /// Appointments as changed since: what a colleague did, or [update].
  final Map<int, SalonAppointment> changed = {};
  final List<(int, String)> statusChanges = [];

  /// Every range the calendar was asked for, in order.
  final List<(DateTime, DateTime)> ranges = [];

  static final today = DateTime(2026, 12, 11);
  static final now = DateTime(2026, 12, 11, 16, 5);

  static const staff = [
    CalendarStaff(id: 1, name: 'Amira Haddad', role: 'Senior Stylist'),
    CalendarStaff(id: 2, name: 'Hana Yusuf', role: 'Colourist'),
    CalendarStaff(id: 3, name: 'Layla Karim', role: 'Nail Artist'),
    CalendarStaff(id: 4, name: 'Noor Saleh', role: 'Stylist'),
    CalendarStaff(id: 5, name: 'Sara Mansour', role: 'Makeup'),
  ];

  static const catalog = [
    SalonService(id: 11, name: 'Haircut & Blow-dry', minutes: 45, price: 120, category: 'Hair'),
    SalonService(id: 12, name: 'Root Colour', minutes: 90, price: 260, category: 'Hair'),
    SalonService(id: 13, name: 'Gel Manicure', minutes: 30, price: 90, category: 'Nails'),
    SalonService(id: 14, name: 'Keratin Treatment', minutes: 120, price: 650, category: 'Hair'),
    SalonService(id: 15, name: 'Bridal Makeup', minutes: 60, price: 900, category: 'Makeup', staffIds: [5]),
    // A family: the head is a size of its own, as the till offers it.
    SalonService(id: 16, name: 'Hair Wash', minutes: 30, price: 50, category: 'Hair', size: 'Short'),
    SalonService(id: 17, name: 'Hair Wash', minutes: 45, price: 70, category: 'Hair', familyId: 16, familyName: 'Hair Wash', size: 'Long'),
    // A family with a single size left (its head is not bookable): one tap adds it.
    SalonService(id: 19, name: 'Bleaching', minutes: 180, price: 700, category: 'Hair', familyId: 18, familyName: 'Bleaching', size: 'Long'),
  ];

  SalonAppointment _a(int id, String status, String start, String end, String client, List<(int, int)> lines) {
    DateTime at(String hm) => DateTime(2026, 12, 11, int.parse(hm.split(':')[0]), int.parse(hm.split(':')[1]));
    return SalonAppointment(
      id: id,
      status: status,
      start: at(start),
      end: at(end),
      customerId: 500 + id,
      customerName: client,
      customerMobile: staffScoped ? null : '5550 00$id',
      items: [
        for (final (serviceId, staffId) in lines)
          AppointmentLine(
            id: id * 10 + serviceId,
            serviceId: serviceId,
            employeeId: staffId,
            employee: staff.firstWhere((s) => s.id == staffId).name,
            name: catalog.firstWhere((s) => s.id == serviceId).name,
            minutes: catalog.firstWhere((s) => s.id == serviceId).minutes,
            price: staffScoped ? null : catalog.firstWhere((s) => s.id == serviceId).price,
            // Two services on one appointment here are done side by side.
            start: at(start),
            end: lines.length == 1 ? at(end) : at(start).add(Duration(minutes: catalog.firstWhere((s) => s.id == serviceId).minutes)),
          ),
      ],
    );
  }

  SalonAppointment byId(int id) => _all.firstWhere((a) => a.id == id);

  List<SalonAppointment> get _all => [for (final a in _seed) changed[a.id] ?? a];

  List<SalonAppointment> get _seed => [
        _a(1, AppointmentStatus.completed, '09:00', '09:45', 'Fatima Al-Sayed', [(11, 1)]),
        _a(2, AppointmentStatus.completed, '10:00', '12:00', 'Mariam Nasser', [(12, 1)]),
        _a(3, AppointmentStatus.confirmed, '12:00', '14:00', 'Reem Khalil', [(14, 1), (13, 3)]),
        _a(4, AppointmentStatus.cancelled, '14:00', '14:45', 'Aisha Rahman', [(11, 2)]),
        _a(5, AppointmentStatus.pending, '15:00', '15:45', 'Dana Haddad', [(11, 1)]),
        _a(6, AppointmentStatus.confirmed, '16:00', '16:45', 'Salma Idris', [(13, 3), (11, 4)]),
        _a(7, AppointmentStatus.confirmed, '16:30', '17:30', 'Maha Jaber', [(15, 5)]),
        _a(8, AppointmentStatus.pending, '18:00', '19:30', 'Nadia Aziz', [(12, 2)]),
      ];

  @override
  Future<CalendarDay> calendar({required DateTime from, required DateTime to, DateTime? month}) async {
    ranges.add((from, to));
    final list = staffScoped ? _all.where((a) => a.employeeIds.contains(1)).toList() : _all;
    return CalendarDay(
      today: today,
      now: now,
      branchName: 'Main Branch',
      viewerId: 1,
      viewerName: 'Amira Haddad',
      staffScoped: staffScoped,
      canCreate: true,
      canEdit: true,
      canDelete: canDelete,
      staff: staffScoped ? [staff.first] : staff,
      // Every booking is on the 11th: any range that holds it gets them.
      appointments: !from.isAfter(today) && !to.isBefore(today) ? list : const [],
      busyDays: const {'2026-12-09', '2026-12-11', '2026-12-12', '2026-12-14'},
    );
  }

  @override
  Future<List<SalonService>> services() async =>
      staffScoped ? [for (final s in catalog) SalonService(id: s.id, name: s.name, minutes: s.minutes, category: s.category)] : catalog;

  SalonAppointment _saved(int id, BookingDraft draft) {
    final day = DateUtils.dateOnly(draft.date);
    return SalonAppointment(
      id: id,
      status: draft.status,
      start: day,
      end: day,
      notes: draft.notes,
      customerId: draft.accountId,
      customerName: draft.customerName ?? 'Client',
      items: const [],
    ).withItems([
      for (final l in draft.items)
        AppointmentLine(
          id: l.id ?? 990 + l.service.id,
          serviceId: l.service.id,
          employeeId: l.employeeId ?? 1,
          employee: staff.firstWhere((s) => s.id == (l.employeeId ?? 1)).name,
          name: l.service.name,
          minutes: l.minutes,
          price: l.service.price,
          start: day.add(Duration(minutes: l.from!)),
          end: day.add(Duration(minutes: l.to!)),
        ),
    ]);
  }

  @override
  Future<SalonAppointment> book(BookingDraft draft) async {
    booked.add(draft);
    return _saved(99, draft);
  }

  @override
  Future<SalonAppointment> update(int id, BookingDraft draft) async {
    updates.add((id, draft.toJson()));
    return changed[id] = _saved(id, draft);
  }

  @override
  Future<SalonAppointment> addServices(int id, DateTime day, List<BookingLine> items) async => byId(id);

  @override
  Future<SalonAppointment> updateStatus(int id, String status) async {
    statusChanges.add((id, status));
    return _all.firstWhere((a) => a.id == id).copyWithStatus(status);
  }
}
