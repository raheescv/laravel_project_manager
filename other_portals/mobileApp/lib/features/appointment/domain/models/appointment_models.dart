import 'package:equatable/equatable.dart';
import 'package:flutter/material.dart';

import 'package:invo/shared/domain/helpers/formatters.dart';

import 'appointment_clock.dart';

export 'appointment_clock.dart';

/// Appointment statuses — mirrors `appointmentStatuses()` server-side. The salon
/// reads them as Booked (blue), Confirmed (green), Checked in (violet), In
/// progress (teal) and Finished (orange); the colours are fixed so the floor
/// learns them, whatever the app's preset.
class AppointmentStatus {
  const AppointmentStatus._();

  static const String pending = 'pending';
  static const String confirmed = 'confirmed';
  static const String arrived = 'arrived';
  static const String inProgress = 'in progress';
  static const String completed = 'completed';
  static const String cancelled = 'cancelled';
  static const String noResponse = 'no response';

  /// Chips on the calendar, in the order a booking moves through them.
  static const List<String> all = [pending, confirmed, arrived, inProgress, completed, cancelled, noResponse];

  /// No longer hold the staff member's time; hidden on the grid by default.
  static const Set<String> released = {cancelled, noResponse};

  /// The client is in the shop: checked in, then being served.
  static const Set<String> checkedIn = {arrived, inProgress};

  /// Still to be served: can be edited, dragged and given more services.
  static const Set<String> active = {pending, confirmed, arrived, inProgress};

  static String label(String status) => switch (status) {
        pending => 'Booked',
        confirmed => 'Confirmed',
        arrived => 'Checked in',
        inProgress => 'In progress',
        completed => 'Finished',
        cancelled => 'Cancelled',
        noResponse => 'No response',
        _ => status,
      };

  static Color color(String status) => switch (status) {
        pending => const Color(0xFF2563EB),
        confirmed => const Color(0xFF16A34A),
        arrived => const Color(0xFF8B5CF6),
        inProgress => const Color(0xFF0D9488),
        completed => const Color(0xFFEA580C),
        _ => const Color(0xFF94A3B8),
      };

  /// The one step forward from [status] (Booked → Confirmed → Checked in →
  /// In progress → Finished), or null. Other moves go through "Change status".
  static String? next(String status) => switch (status) {
        pending => confirmed,
        confirmed => arrived,
        arrived => inProgress,
        inProgress => completed,
        _ => null,
      };

  static String nextAction(String status) => switch (status) {
        pending => 'Confirm',
        confirmed => 'Check in',
        arrived => 'Start service',
        inProgress => 'Mark as finished',
        _ => '',
      };

  /// [nextAction] where room is tight (a card's button).
  static String nextShort(String status) => switch (status) {
        pending => 'Confirm',
        confirmed => 'Check in',
        arrived => 'Start',
        inProgress => 'Finish',
        _ => '',
      };

  static IconData nextIcon(String status) => switch (next(status)) {
        arrived => Icons.login_rounded,
        inProgress => Icons.play_arrow_rounded,
        completed => Icons.flag_rounded,
        _ => Icons.check_rounded,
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
  String get timeLabel => start == null || end == null ? '$minutes min' : timeRangeText(start!, end!);

  /// The line as the booking form edits it, its time in minutes of [day].
  BookingLine toBookingLine(DateTime day, {bool auto = false}) => BookingLine(
        service: SalonService(id: serviceId, name: name, minutes: minutes, price: price),
        id: id,
        employeeId: employeeId,
        employee: employee,
        from: start?.difference(day).inMinutes,
        minutes: start == null || end == null ? minutes : end!.difference(start!).inMinutes,
        auto: auto,
      );

  AppointmentLine movedTo({required int employeeId, required String employee, required DateTime start, required DateTime end}) => AppointmentLine(
      id: id, serviceId: serviceId, employeeId: employeeId, employee: employee, name: name, minutes: minutes, price: price, start: start, end: end);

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
    this.customerId,
    required this.customerName,
    this.customerMobile,
    this.items = const [],
    this.checkedInAt,
    this.startedAt,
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
      customerId: customer['id'] == null ? null : asNum(customer['id']).toInt(),
      customerName: asStr(customer['name']),
      customerMobile: mobile.isEmpty ? null : mobile,
      items: [
        for (final e in (j['items'] as List<dynamic>? ?? const []))
          AppointmentLine.fromJson(Map<String, dynamic>.from(e as Map)),
      ],
      checkedInAt: DateTime.tryParse(asStr(j['checked_in_at'])),
      startedAt: DateTime.tryParse(asStr(j['started_at'])),
    );
  }

  final int id;
  final String status;

  /// When the client was checked in and when the service started; null until then.
  final DateTime? checkedInAt;
  final DateTime? startedAt;
  final DateTime start;
  final DateTime end;
  final String notes;
  final int? customerId;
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

  /// The server sends each service's time, so one can be changed on its own.
  bool get timed => items.isNotEmpty && items.every((i) => i.start != null && i.end != null);

  SalonAppointment copyWithStatus(String value) => _copy(status: value);

  /// The same appointment with its services changed; it runs from the first to the last of them.
  SalonAppointment withItems(List<AppointmentLine> value) {
    final sorted = [...value]..sort((a, b) => a.start!.compareTo(b.start!));
    return _copy(
      items: sorted,
      start: sorted.first.start,
      end: sorted.map((i) => i.end!).reduce((a, b) => a.isAfter(b) ? a : b),
    );
  }

  SalonAppointment _copy({String? status, DateTime? start, DateTime? end, List<AppointmentLine>? items}) => SalonAppointment(
        id: id,
        status: status ?? this.status,
        start: start ?? this.start,
        end: end ?? this.end,
        notes: notes,
        customerId: customerId,
        customerName: customerName,
        customerMobile: customerMobile,
        items: items ?? this.items,
        checkedInAt: checkedInAt,
        startedAt: startedAt,
      );

  @override
  List<Object?> get props => [id, status, start, end, notes, customerId, customerName, customerMobile, items, checkedInAt, startedAt];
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
    this.canDelete = false,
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
      canDelete: can['delete'] == true,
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

  /// Taking a booked service off an appointment needs it.
  final bool canDelete;
  final List<CalendarStaff> staff;
  final List<SalonAppointment> appointments;

  /// `yyyy-MM-dd` of the month's days with a live booking.
  final Set<String> busyDays;

  CalendarDay withAppointment(SalonAppointment a) =>
      _withAppointments([for (final x in appointments) if (x.id != a.id) x, a]..sort((x, y) => x.start.compareTo(y.start)));

  /// The same calendar with only [date]'s bookings — the Day view of a week or
  /// month already loaded.
  CalendarDay onlyOn(DateTime date) =>
      _withAppointments([for (final a in appointments) if (DateUtils.isSameDay(a.start, date)) a]);

  CalendarDay _withAppointments(List<SalonAppointment> value) => CalendarDay(
        today: today,
        now: now,
        branchName: branchName,
        viewerId: viewerId,
        viewerName: viewerName,
        staffScoped: staffScoped,
        canCreate: canCreate,
        canEdit: canEdit,
        canDelete: canDelete,
        staff: staff,
        appointments: value,
        busyDays: busyDays,
      );

  @override
  List<Object?> get props => [today, now, branchName, viewerId, staffScoped, canCreate, canEdit, canDelete, staff, appointments, busyDays];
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

/// One service in a booking being written: who does it (null until chosen; the
/// server fills it in for a staff-scoped viewer) and when.
class BookingLine {
  BookingLine({required this.service, this.employeeId, this.id, this.employee = '', this.from, int? minutes, this.auto = true})
      : minutes = minutes ?? service.minutes;

  final SalonService service;
  int? employeeId;

  /// The booked line it stands for, when an appointment is edited.
  final int? id;

  /// Who does it as booked: named even when they have left the branch.
  final String employee;

  /// Its start, in minutes of the booking's day; null while there is no time for it.
  int? from;
  int minutes;

  /// Given no time of its own, so it follows the lines above it.
  bool auto;

  int? get to => from == null ? null : from! + minutes;

  /// [day] is the booking's; a [from] past 24:00 is the day after.
  Map<String, dynamic> toJson(DateTime day) => {
        if (id != null) 'id': id,
        'service_id': service.id,
        if (employeeId != null) 'employee_id': employeeId,
        if (from != null) 'start_time': _at(day, from!),
        'minutes': minutes,
      };

  static String _at(DateTime day, int minutes) {
    final t = DateTime(day.year, day.month, day.day, 0, minutes);
    return '${ymd(t)} ${hm(t)}';
  }
}

/// A booking as it is saved, new or edited: the client (an account, or a
/// walk-in by name that the server finds or creates), the day and the services.
class BookingDraft {
  const BookingDraft({
    this.accountId,
    this.customerName,
    this.customerMobile,
    required this.date,
    required this.status,
    this.notes = '',
    required this.items,
  });

  /// [a] as it stands, to save it again with its services changed.
  factory BookingDraft.of(SalonAppointment a) {
    final day = DateUtils.dateOnly(a.start);
    return BookingDraft(
      accountId: a.customerId,
      customerName: a.customerName,
      customerMobile: a.customerMobile,
      date: day,
      status: a.status,
      notes: a.notes,
      items: [for (final i in a.items) i.toBookingLine(day)],
    );
  }

  final int? accountId;
  final String? customerName;
  final String? customerMobile;
  final DateTime date;
  final String status;
  final String notes;
  final List<BookingLine> items;

  Map<String, dynamic> toJson() {
    final starts = [for (final l in items) if (l.from != null) l.from!];
    final first = starts.isEmpty ? 0 : starts.reduce((a, b) => a < b ? a : b);
    return {
      if (accountId != null) 'account_id': accountId,
      if (accountId == null) 'customer_name': customerName,
      if (accountId == null && (customerMobile ?? '').isNotEmpty) 'customer_mobile': customerMobile,
      'date': ymd(date),
      'start_time': hm(DateTime(2000, 1, 1, 0, first)),
      'status': status,
      'notes': notes.isEmpty ? null : notes,
      'items': [for (final l in items) l.toJson(date)],
    };
  }
}

/// "1h 15m", "45m".
String spanLabel(int minutes) {
  final h = minutes ~/ 60, m = minutes % 60;
  if (h == 0) return '${m}m';
  return m == 0 ? '${h}h' : '${h}h ${m}m';
}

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
