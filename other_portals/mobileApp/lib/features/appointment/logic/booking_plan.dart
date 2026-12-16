import 'package:flutter/material.dart' show DateUtils;

import '../domain/models/appointment_models.dart';

/// A stretch, in minutes of the day, when an employee is taken, and with whom.
typedef BusyStretch = ({int from, int to, String who});

/// When [employeeId] is taken on [day]: during their own services only, not for
/// the whole of each client's appointment.
List<BusyStretch> busyOn(Iterable<SalonAppointment> appointments, int employeeId, DateTime day, {int? ignoreId}) {
  final midnight = DateUtils.dateOnly(day);
  return [
    for (final a in appointments)
      if (!a.released && a.id != ignoreId)
        for (final t in a.stretchesOf(employeeId))
          (from: t.start.difference(midnight).inMinutes, to: t.end.difference(midnight).inMinutes, who: a.customerName),
  ];
}

/// The first stretch that overlaps the minutes, or null.
BusyStretch? overlapping(Iterable<BusyStretch> busy, int from, int to) =>
    busy.where((b) => b.from < to && b.to > from).firstOrNull;

/// The services of a booking being written and when each takes place. Every line
/// has its own time, whatever the others do; one given none follows the lines
/// above it, once its employee is free. Same rules as the web booking sheet.
class BookingPlan {
  BookingPlan({required this.calendar, required this.date, this.adding, this.editing, this.tapped});

  static const int opens = 9 * 60;
  static const int lastStart = 21 * 60 + 30;

  /// Who is looking, the staff and the branch's clock.
  final CalendarDay calendar;

  /// The appointment services are added to.
  final SalonAppointment? adding;

  /// The appointment being edited: its booked times do not stand in its own way.
  final SalonAppointment? editing;

  /// Minute of the day tapped on the grid: where the first service goes.
  int? tapped;

  DateTime date;

  /// Every booking of [date].
  List<SalonAppointment> appointments = const [];
  final List<BookingLine> lines = [];

  /// A cancelled booking holds nobody's time.
  bool released = false;

  bool get isToday => DateUtils.isSameDay(date, calendar.today);
  int get now => minuteOf(calendar.now);

  int? employeeOf(BookingLine l) => calendar.staffScoped ? calendar.viewerId : l.employeeId;

  /// While a line's time is being chosen, the lines that follow it do not count:
  /// they move along.
  List<BusyStretch> busyFor(int? employeeId, {BookingLine? line, bool choosing = false}) {
    if (employeeId == null || released) return const [];
    final position = line == null ? -1 : lines.indexOf(line);
    return [
      ...busyOn(appointments, employeeId, date, ignoreId: editing?.id),
      for (final (i, l) in lines.indexed)
        if (l != line && employeeOf(l) == employeeId && l.from != null && !(choosing && l.auto && i > position))
          (from: l.from!, to: l.to!, who: l.service.displayName),
    ];
  }

  /// What else the line's employee has on during it, or null.
  BusyStretch? clashOf(BookingLine l) =>
      l.from == null ? null : overlapping(busyFor(employeeOf(l), line: l), l.from!, l.to!);

  /// Start times for one service, as far apart as it is long, around what its
  /// employee has that day. The time it has now stays on offer between the steps.
  List<({int from, bool busy})> slotsFor(BookingLine l) {
    final next = isToday ? (now / 30).ceil() * 30 : 0;
    final busy = busyFor(employeeOf(l), line: l, choosing: true);
    final starts = {
      ...bookingStartTimes(
          first: next > opens ? next : opens, last: lastStart, length: l.minutes, busy: [for (final b in busy) (from: b.from, to: b.to)]),
      if (l.from != null && l.from! < 24 * 60) l.from!,
    }.toList()
      ..sort();
    return [for (final t in starts) (from: t, busy: overlapping(busy, t, t + l.minutes) != null)];
  }

  /// The first start that works for the line's employee (from 10:00 on a later
  /// day), or null when the day is full.
  int? _firstStart(BookingLine l) {
    final free = [for (final s in slotsFor(l)) if (!s.busy) s.from];
    final preferred = isToday ? null : free.where((t) => t >= 10 * 60).firstOrNull;
    return preferred ?? free.firstOrNull;
  }

  /// Where a line goes that was given no time, below the lines [above].
  int? nextStart(BookingLine l, List<BookingLine> above) {
    final ends = [for (final x in above) if (x.to != null) x.to!];
    if (ends.isEmpty && adding == null) return tapped ?? _firstStart(l);
    final busy = busyFor(employeeOf(l), line: l);
    var from = ends.isEmpty
        ? adding!.end.difference(DateUtils.dateOnly(date)).inMinutes
        : ends.reduce((a, b) => a > b ? a : b);
    for (var clash = overlapping(busy, from, from + l.minutes); clash != null; clash = overlapping(busy, from, from + l.minutes)) {
      from = (clash.to / 5).ceil() * 5;
    }
    return from;
  }

  /// Places the lines that were given no time of their own. Run after any change.
  void settle() {
    for (final l in lines) {
      if (l.auto) l.from = null;
    }
    for (final (i, l) in lines.indexed) {
      if (l.auto) l.from = nextStart(l, lines.sublist(0, i));
    }
  }

  /// Opens the booked services of [editing] as they were saved. One that started
  /// right when those before it were over keeps following them.
  void openBooked(SalonAppointment a) {
    final day = DateUtils.dateOnly(a.start);
    DateTime? latest;
    for (final i in a.items) {
      lines.add(i.toBookingLine(day, auto: latest != null && i.start == latest));
      if (latest == null || (i.end?.isAfter(latest) ?? false)) latest = i.end;
    }
  }

  void setStart(BookingLine l, int from) {
    l
      ..from = from
      ..auto = false;
    settle();
  }

  /// Stretches or shortens a service; an end before its start means the next day.
  void setEnd(BookingLine l, int to) {
    if (l.from == null) return;
    final minutes = (to - l.from!) % (24 * 60);
    l.minutes = minutes == 0 ? 24 * 60 : minutes;
    settle();
  }

  /// The booking keeps its start when its first service goes.
  void remove(BookingLine l) {
    final first = lines.firstOrNull == l;
    lines.remove(l);
    if (first && !l.auto && (lines.firstOrNull?.auto ?? false)) {
      lines.first
        ..from = l.from
        ..auto = false;
    }
    settle();
  }

  /// A new day keeps the times that were picked, unless they have already passed.
  void moveTo(DateTime day) {
    date = DateUtils.dateOnly(day);
    if (!isToday) return;
    if (tapped != null && tapped! < now) tapped = null;
    for (final l in lines) {
      if (l.from != null && l.from! < now) l.auto = true;
    }
  }

  /// From the first service to the last, counting those already booked when
  /// adding; null while there is none.
  ({int from, int to})? get window {
    final midnight = DateUtils.dateOnly(date);
    final spans = [
      if (adding != null) (from: adding!.start.difference(midnight).inMinutes, to: adding!.end.difference(midnight).inMinutes),
      for (final l in lines) if (l.from != null) (from: l.from!, to: l.to!),
    ];
    if (spans.isEmpty) return null;
    return spans.reduce((a, b) => (from: a.from < b.from ? a.from : b.from, to: a.to > b.to ? a.to : b.to));
  }

  /// What keeps [l] from being saved, or null.
  String? problemOf(BookingLine l) {
    final employee = employeeOf(l);
    if (employee == null) return 'Choose who does ${l.service.displayName}.';
    final twice = lines.any((x) => x != l && x.service.id == l.service.id && employeeOf(x) == employee) ||
        (adding?.items.any((i) => i.serviceId == l.service.id && i.employeeId == employee) ?? false);
    if (twice) return '${nameOf(l)} already has this service in the appointment.';
    if (l.from == null) return 'No times left that day. Pick another one.';
    final clash = clashOf(l);
    return clash == null ? null : '${nameOf(l).split(' ').first} is busy ${clockRange(clash.from, clash.to)} with ${clash.who}.';
  }

  String nameOf(BookingLine l) {
    final id = employeeOf(l);
    return calendar.staff.where((s) => s.id == id).firstOrNull?.name ?? (l.employee.isEmpty ? calendar.viewerName : l.employee);
  }
}

/// One card of the day grid: an employee's stretch of an appointment.
class DayBlock {
  const DayBlock({required this.day, required this.appointment, required this.staffId, required this.stretch});

  /// The grid's, at midnight: [from] counts from it.
  final DateTime day;

  final SalonAppointment appointment;
  final int staffId;
  final StaffStretch stretch;

  String get key => '${appointment.id}-$staffId-${hm(stretch.start)}';
  int get from => stretch.start.difference(day).inMinutes;
  int get minutes => stretch.end.difference(stretch.start).inMinutes;

  /// A finished or cancelled booking stays where it is, and so does one whose
  /// service times an older server does not send.
  bool get movable =>
      appointment.timed && (appointment.status == AppointmentStatus.pending || appointment.status == AppointmentStatus.confirmed);

  bool _holds(AppointmentLine i) => stretch.lines.any((l) => l.id == i.id);

  /// The appointment with only this card's services moved; the rest of the
  /// client's appointment stays where it is.
  SalonAppointment movedTo(SalonAppointment a, {required CalendarStaff staff, required int from}) {
    final by = Duration(minutes: from - this.from);
    return a.withItems([
      for (final i in a.items)
        _holds(i)
            ? i.movedTo(employeeId: staff.id, employee: staff.name, start: i.start!.add(by), end: i.end!.add(by))
            : i,
    ]);
  }

  /// Whether [a], read again, still has this card's services as they were drawn.
  bool unchangedIn(SalonAppointment? a) =>
      a != null &&
      a.timed &&
      stretch.lines.every((l) => a.items.any((i) => i.id == l.id && i.employeeId == l.employeeId && i.start == l.start && i.end == l.end));

  /// Why it cannot go to [staffId] at [from], or null. The server has the last word.
  String? whyNotTo(CalendarDay calendar, List<SalonService> services, {required int staffId, required int from}) {
    final others = [for (final i in appointment.items) if (!_holds(i)) i];
    if (staffId != this.staffId) {
      for (final l in stretch.lines) {
        final service = services.where((s) => s.id == l.serviceId).firstOrNull;
        if (service != null && !service.doneBy(staffId)) return 'Does not do ${l.name}';
        if (others.any((o) => o.employeeId == staffId && o.serviceId == l.serviceId)) return 'Already does this service here';
      }
    }
    final clash = overlapping([
      ...busyOn(calendar.appointments, staffId, day, ignoreId: appointment.id),
      for (final o in others)
        if (o.employeeId == staffId)
          (from: o.start!.difference(day).inMinutes, to: o.end!.difference(day).inMinutes, who: appointment.customerName),
    ], from, from + minutes);
    return clash == null ? null : 'Busy ${clockRange(clash.from, clash.to)}';
  }
}
