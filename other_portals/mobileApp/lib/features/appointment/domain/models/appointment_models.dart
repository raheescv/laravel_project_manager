import 'package:equatable/equatable.dart';
import 'package:flutter/material.dart';

import 'package:invo/shared/domain/helpers/formatters.dart';

/// Appointment statuses — mirrors `appointmentStatuses()` server-side. The salon
/// reads them as Booked (blue), Confirmed (green) and Finished (orange); the
/// colours are fixed so the floor learns them, whatever the app's preset.
class AppointmentStatus {
  const AppointmentStatus._();

  static const String pending = 'pending';
  static const String confirmed = 'confirmed';
  static const String completed = 'completed';
  static const String cancelled = 'cancelled';
  static const String noResponse = 'no response';

  /// Chips on the calendar, in the order a booking moves through them.
  static const List<String> all = [pending, confirmed, completed, cancelled, noResponse];

  /// No longer hold the staff member's time; hidden on the grid by default.
  static const Set<String> released = {cancelled, noResponse};

  static String label(String status) => switch (status) {
        pending => 'Booked',
        confirmed => 'Confirmed',
        completed => 'Finished',
        cancelled => 'Cancelled',
        noResponse => 'No response',
        _ => status,
      };

  static Color color(String status) => switch (status) {
        pending => const Color(0xFF2563EB),
        confirmed => const Color(0xFF16A34A),
        completed => const Color(0xFFEA580C),
        _ => const Color(0xFF94A3B8),
      };

  /// The one step forward from [status] (Booked → Confirmed → Finished), or null.
  static String? next(String status) => switch (status) {
        pending => confirmed,
        confirmed => completed,
        _ => null,
      };

  static String nextAction(String status) => switch (status) {
        pending => 'Confirm',
        confirmed => 'Mark as finished',
        _ => '',
      };
}

/// One calendar column: an employee of the branch.
class CalendarStaff extends Equatable {
  const CalendarStaff({required this.id, required this.name, this.role = ''});

  factory CalendarStaff.fromJson(Map<String, dynamic> j) =>
      CalendarStaff(id: asNum(j['id']).toInt(), name: asStr(j['name']), role: asStr(j['role']));

  final int id;
  final String name;
  final String role;

  String get firstName => name.trim().split(RegExp(r'\s+')).first;

  @override
  List<Object?> get props => [id, name, role];
}

/// One service of an appointment, who does it and when. [price] is null for a
/// staff-scoped viewer; [start] and [end] when the server is too old to send them.
class AppointmentLine extends Equatable {
  const AppointmentLine({
    required this.id,
    required this.serviceId,
    required this.employeeId,
    required this.employee,
    required this.name,
    required this.minutes,
    this.price,
    this.start,
    this.end,
  });

  factory AppointmentLine.fromJson(Map<String, dynamic> j) => AppointmentLine(
        id: asNum(j['id']).toInt(),
        serviceId: asNum(j['service_id']).toInt(),
        employeeId: asNum(j['employee_id']).toInt(),
        employee: asStr(j['employee']),
        name: asStr(j['name']),
        minutes: asNum(j['minutes']).toInt(),
        price: j['price'] == null ? null : asNum(j['price']).toDouble(),
        start: DateTime.tryParse(asStr(j['start'])),
        end: DateTime.tryParse(asStr(j['end'])),
      );

  final int id;
  final int serviceId;
  final int employeeId;
  final String employee;
  final String name;
  final int minutes;
  final double? price;
  final DateTime? start;
  final DateTime? end;

  /// "10:00 – 10:45", or "45 min" when its time is not known.
  String get timeLabel => start == null || end == null ? '$minutes min' : '${hm(start!)} – ${hm(end!)}';

  @override
  List<Object?> get props => [id, serviceId, employeeId, employee, name, minutes, price, start, end];
}

/// A stretch of one employee's time on an appointment, and what they do in it.
typedef StaffStretch = ({DateTime start, DateTime end, List<AppointmentLine> lines});

class SalonAppointment extends Equatable {
  const SalonAppointment({
    required this.id,
    required this.status,
    required this.start,
    required this.end,
    this.notes = '',
    required this.customerName,
    this.customerMobile,
    this.items = const [],
  });

  factory SalonAppointment.fromJson(Map<String, dynamic> j) {
    final customer = Map<String, dynamic>.from((j['customer'] as Map?) ?? const {});
    final mobile = asStr(customer['mobile']);
    return SalonAppointment(
      id: asNum(j['id']).toInt(),
      status: asStr(j['status']),
      start: DateTime.tryParse(asStr(j['start'])) ?? DateTime.now(),
      end: DateTime.tryParse(asStr(j['end'])) ?? DateTime.now(),
      notes: asStr(j['notes']),
      customerName: asStr(customer['name']),
      customerMobile: mobile.isEmpty ? null : mobile,
      items: [
        for (final e in (j['items'] as List<dynamic>? ?? const []))
          AppointmentLine.fromJson(Map<String, dynamic>.from(e as Map)),
      ],
    );
  }

  final int id;
  final String status;
  final DateTime start;
  final DateTime end;
  final String notes;
  final String customerName;

  /// Null when the server hid it (a staff-scoped viewer) or the client has none.
  final String? customerMobile;
  final List<AppointmentLine> items;

  int get minutes => end.difference(start).inMinutes;
  bool get released => AppointmentStatus.released.contains(status);
  Set<int> get employeeIds => {for (final i in items) i.employeeId};

  /// When [employeeId] works on it: only during their own services, those back
  /// to back as one stretch. Without service times, the whole appointment.
  List<StaffStretch> stretchesOf(int employeeId) {
    final out = <StaffStretch>[];
    for (final i in items.where((i) => i.employeeId == employeeId)) {
      final from = i.start ?? start, to = i.end ?? end;
      final last = out.lastOrNull;
      if (last != null && !from.isAfter(last.end)) {
        out.last = (start: last.start, end: to.isAfter(last.end) ? to : last.end, lines: [...last.lines, i]);
      } else {
        out.add((start: from, end: to, lines: [i]));
      }
    }
    return out;
  }

  String get servicesLabel => items.map((i) => i.name).join(' · ');

  /// Null when any price is hidden.
  double? get total => items.any((i) => i.price == null) ? null : items.fold<double>(0, (s, i) => s + (i.price ?? 0));

  SalonAppointment copyWithStatus(String value) => SalonAppointment(
      id: id, status: value, start: start, end: end, notes: notes, customerName: customerName, customerMobile: customerMobile, items: items);

  @override
  List<Object?> get props => [id, status, start, end, notes, customerName, customerMobile, items];
}

/// `GET /appointments/calendar`: who is looking, what they may do, the staff
/// columns, the appointments of the asked days and the busy days of the month.
class CalendarDay extends Equatable {
  const CalendarDay({
    required this.today,
    required this.now,
    required this.branchName,
    required this.viewerId,
    required this.viewerName,
    required this.staffScoped,
    required this.canCreate,
    required this.canEdit,
    this.staff = const [],
    this.appointments = const [],
    this.busyDays = const {},
  });

  factory CalendarDay.fromJson(Map<String, dynamic> j) {
    final viewer = Map<String, dynamic>.from((j['viewer'] as Map?) ?? const {});
    final can = Map<String, dynamic>.from((j['can'] as Map?) ?? const {});
    final branch = Map<String, dynamic>.from((j['branch'] as Map?) ?? const {});
    final today = DateTime.tryParse(asStr(j['today'])) ?? DateTime.now();
    return CalendarDay(
      today: DateUtils.dateOnly(today),
      now: DateTime.tryParse(asStr(j['now'])) ?? DateTime.now(),
      branchName: asStr(branch['name']),
      viewerId: asNum(viewer['id']).toInt(),
      viewerName: asStr(viewer['name']),
      staffScoped: viewer['staff'] == true,
      canCreate: can['create'] == true,
      canEdit: can['edit'] == true,
      staff: [
        for (final e in (j['staff'] as List<dynamic>? ?? const []))
          CalendarStaff.fromJson(Map<String, dynamic>.from(e as Map)),
      ],
      appointments: [
        for (final e in (j['appointments'] as List<dynamic>? ?? const []))
          SalonAppointment.fromJson(Map<String, dynamic>.from(e as Map)),
      ],
      busyDays: {for (final d in (j['busy_days'] as List<dynamic>? ?? const [])) asStr(d)},
    );
  }

  /// The server's date and clock — the branch's, not the device's.
  final DateTime today;
  final DateTime now;
  final String branchName;
  final int viewerId;
  final String viewerName;

  /// An employee without `appointment.view all`: their own column only, no
  /// phone numbers or prices, every booking theirs.
  final bool staffScoped;
  final bool canCreate;
  final bool canEdit;
  final List<CalendarStaff> staff;
  final List<SalonAppointment> appointments;

  /// `yyyy-MM-dd` of the month's days with a live booking.
  final Set<String> busyDays;

  CalendarDay withAppointment(SalonAppointment a) => CalendarDay(
        today: today,
        now: now,
        branchName: branchName,
        viewerId: viewerId,
        viewerName: viewerName,
        staffScoped: staffScoped,
        canCreate: canCreate,
        canEdit: canEdit,
        staff: staff,
        appointments: appointments.any((x) => x.id == a.id)
            ? [for (final x in appointments) x.id == a.id ? a : x]
            : ([...appointments, a]..sort((x, y) => x.start.compareTo(y.start))),
        busyDays: busyDays,
      );

  /// The same calendar with only [date]'s bookings — the Day view of a week or
  /// month already loaded.
  CalendarDay onlyOn(DateTime date) => CalendarDay(
        today: today,
        now: now,
        branchName: branchName,
        viewerId: viewerId,
        viewerName: viewerName,
        staffScoped: staffScoped,
        canCreate: canCreate,
        canEdit: canEdit,
        staff: staff,
        appointments: [for (final a in appointments) if (DateUtils.isSameDay(a.start, date)) a],
        busyDays: busyDays,
      );

  @override
  List<Object?> get props => [today, now, branchName, viewerId, staffScoped, canCreate, canEdit, staff, appointments, busyDays];
}

/// A bookable service. [price] is null for a staff-scoped viewer.
class SalonService extends Equatable {
  const SalonService({
    required this.id,
    required this.name,
    required this.minutes,
    this.price,
    this.category = '',
    int? familyId,
    String? familyName,
    this.size = '',
    this.design = '',
    this.optionName = 'Design',
    this.sizeName = 'Size',
    this.color = '',
    this.colorName = '',
    this.colorHex = '',
    this.staffIds,
  })  : familyId = familyId ?? id,
        familyName = familyName ?? name;

  factory SalonService.fromJson(Map<String, dynamic> j) {
    String text(String key, [String fallback = '']) => asStr(j[key]).trim().isEmpty ? fallback : asStr(j[key]).trim();
    final id = asNum(j['id']).toInt();
    return SalonService(
      id: id,
      name: asStr(j['name']),
      minutes: asNum(j['minutes']).toInt(),
      price: j['price'] == null ? null : asNum(j['price']).toDouble(),
      category: asStr(j['category']),
      familyId: j['family_id'] == null ? id : asNum(j['family_id']).toInt(),
      familyName: text('family_name', asStr(j['name'])),
      size: text('size'),
      design: text('design'),
      optionName: text('option_name', 'Design'),
      sizeName: text('size_name', 'Size'),
      color: text('color'),
      colorName: text('color_name'),
      colorHex: text('color_hex'),
      staffIds: j['staff_ids'] is List ? [for (final v in j['staff_ids'] as List) asNum(v).toInt()] : null,
    );
  }

  final int id;
  final String name;
  final int minutes;
  final double? price;
  final String category;

  /// A service family (sizes, designs… of one service, web Variants tab): the
  /// head's id and name. Both are the service's own when it has no family.
  final int familyId;
  final String familyName;
  final String size;
  final String design;
  final String optionName;
  final String sizeName;
  final String color;
  final String colorName;
  final String colorHex;

  /// Who may do it (web Employee → Service Staff, per main category); null = anyone.
  final List<int>? staffIds;

  bool doneBy(int employeeId) => staffIds == null || staffIds!.contains(employeeId);

  /// "Long", "Curly · Long"… — '' for a plain service.
  String get variantLabel => [design, size, colorName].where((e) => e.isNotEmpty).join(' · ');

  /// Part of a family, so the booking asks which one, as the till does.
  bool get inFamily => familyId != id || variantLabel.isNotEmpty;

  /// What a booking line reads: the family name and which one.
  String get displayName => variantLabel.isEmpty ? name : '$familyName · $variantLabel';

  @override
  List<Object?> get props => [id, name, minutes, price, category, familyId, familyName, size, design, optionName, sizeName, color, colorName, colorHex, staffIds];
}

/// One service in a booking being written, and who does it (null until chosen;
/// the server fills it in for a staff-scoped viewer).
class BookingLine {
  BookingLine({required this.service, this.employeeId});

  final SalonService service;
  int? employeeId;

  Map<String, dynamic> toJson() => {
        'service_id': service.id,
        if (employeeId != null) 'employee_id': employeeId,
      };
}

/// "1h 15m", "45m".
String spanLabel(int minutes) {
  final h = minutes ~/ 60, m = minutes % 60;
  if (h == 0) return '${m}m';
  return m == 0 ? '${h}h' : '${h}h ${m}m';
}

/// "09:30".
String hm(DateTime t) => '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';

/// "yyyy-MM-dd".
String ymd(DateTime d) => '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

/// Two-letter initials for an avatar.
String initialsOf(String name) {
  final parts = name.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).toList();
  if (parts.isEmpty) return '?';
  if (parts.length == 1) return parts.first.substring(0, parts.first.length >= 2 ? 2 : 1).toUpperCase();
  return (parts.first[0] + parts.last[0]).toUpperCase();
}

/// A steady colour per staff member, so their face reads the same everywhere.
Color staffColor(int id) {
  const colors = [
    Color(0xFF0E7490), Color(0xFF7C3AED), Color(0xFF334155), Color(0xFFB45309),
    Color(0xFF9F1239), Color(0xFF15803D), Color(0xFF1D4ED8), Color(0xFFA21CAF),
  ];
  return colors[id % colors.length];
}

/// Start times a booking of [length] minutes can be offered between [first] and
/// [last] (minutes since midnight), one after the other: 120 minutes gives
/// 12:00, 14:00, 16:00… After a time that runs into a [busy] stretch the next
/// one starts as soon as that stretch is over. Same rule as the web calendar.
List<int> bookingStartTimes({
  required int first,
  required int last,
  required int length,
  List<({int from, int to})> busy = const [],
}) {
  final step = length <= 0 ? 30 : (length < 15 ? 15 : length);
  final out = <int>[];
  var t = first;
  while (t <= last && t + length <= 24 * 60) {
    out.add(t);
    final ends = [for (final b in busy) if (b.from < t + length && b.to > t) b.to];
    t = ends.isEmpty ? t + step : (ends.reduce((a, b) => a > b ? a : b) / 5).ceil() * 5;
  }
  return out;
}
