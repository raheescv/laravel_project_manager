import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import 'package:invo/shared/utils/components/theme/index.dart';

import '../../domain/models/appointment_models.dart';
import 'appointment_widgets.dart';

/// How much of the calendar "My appointments" shows at once.
enum StaffSpan {
  day('Day'),
  week('Week'),
  month('Month');

  const StaffSpan(this.label);
  final String label;
}

/// The Sunday that starts [d]'s week — the same week [WeekStrip] shows.
DateTime weekStartOf(DateTime d) => DateUtils.dateOnly(d).subtract(Duration(days: d.weekday % 7));

/// Live bookings (cancelled / no response left out) on [d].
List<SalonAppointment> liveOn(List<SalonAppointment> all, DateTime d) =>
    [for (final a in all) if (!a.released && DateUtils.isSameDay(a.start, d)) a];

int bookedMinutes(Iterable<SalonAppointment> list) => list.fold<int>(0, (s, a) => s + a.minutes);

/// Day · Week · Month, as a segmented switch. [onDark] for the phone's header band.
class StaffSpanSwitch extends StatelessWidget {
  const StaffSpanSwitch({super.key, required this.value, required this.onChanged, this.onDark = false});

  final StaffSpan value;
  final ValueChanged<StaffSpan> onChanged;
  final bool onDark;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final track = onDark ? Colors.white.withValues(alpha: 0.14) : p.tint;
    return Container(
      padding: const EdgeInsets.all(3),
      decoration: BoxDecoration(color: track, borderRadius: BorderRadius.circular(12)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        for (final s in StaffSpan.values)
          GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTap: () => onChanged(s),
            child: AnimatedContainer(
              duration: const Duration(milliseconds: 160),
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 7),
              decoration: BoxDecoration(
                color: s == value ? (onDark ? Colors.white : p.cardSolid) : Colors.transparent,
                borderRadius: BorderRadius.circular(9),
              ),
              child: Text(s.label,
                  style: ui(
                      size: 12.5,
                      weight: FontWeight.w800,
                      color: s == value ? (onDark ? p.primaryDark : p.primary) : (onDark ? Colors.white.withValues(alpha: 0.75) : p.textSecondary))),
            ),
          ),
      ]),
    );
  }
}

/// ‹ 13 – 19 Dec › / ‹ December 2026 › — steps a week or a month at a time.
class PeriodNav extends StatelessWidget {
  const PeriodNav({super.key, required this.label, required this.onPrev, required this.onNext, this.onDark = false, this.expand = false});

  final String label;
  final VoidCallback onPrev;
  final VoidCallback onNext;
  final bool onDark;

  /// Fill the width given, arrows at its ends — where the week strip's sit.
  final bool expand;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final ink = onDark ? Colors.white : p.ink;
    Widget arrow(IconData icon, VoidCallback onTap) => GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: onTap,
          child: Container(
            width: 32,
            height: 32,
            decoration: BoxDecoration(
              color: onDark ? Colors.white.withValues(alpha: 0.14) : p.cardSolid,
              borderRadius: BorderRadius.circular(10),
              border: onDark ? null : Border.all(color: p.hairline),
            ),
            child: Icon(icon, size: 20, color: onDark ? Colors.white : p.textSecondary),
          ),
        );
    final text = Text(label, textAlign: TextAlign.center, maxLines: 1, overflow: TextOverflow.ellipsis,
        style: ui(size: 14, weight: FontWeight.w800, color: ink));
    return Row(mainAxisSize: expand ? MainAxisSize.max : MainAxisSize.min, children: [
      arrow(Icons.chevron_left_rounded, onPrev),
      if (expand) Expanded(child: text) else SizedBox(width: 136, child: text),
      arrow(Icons.chevron_right_rounded, onNext),
    ]);
  }
}

/// Total · Booked · Confirmed · Finished (· Hours) for the bookings shown.
class StaffPeriodKpis extends StatelessWidget {
  const StaffPeriodKpis({super.key, required this.appointments, this.showHours = true});

  final List<SalonAppointment> appointments;
  final bool showHours;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final live = appointments.where((a) => !a.released).toList();
    int count(String s) => live.where((a) => a.status == s).length;
    Widget tile(String label, String value, Color? c) => Expanded(
          child: Container(
            padding: const EdgeInsets.fromLTRB(10, 8, 8, 8),
            decoration: BoxDecoration(color: p.cardSolid, borderRadius: BorderRadius.circular(13), border: Border.all(color: p.hairline)),
            child: Row(children: [
              if (c != null) ...[
                Container(width: 3, height: 30, decoration: BoxDecoration(color: c, borderRadius: BorderRadius.circular(3))),
                const SizedBox(width: 7),
              ],
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(label.toUpperCase(), maxLines: 1, overflow: TextOverflow.ellipsis,
                      style: ui(size: 8.5, weight: FontWeight.w800, color: p.textMuted, letterSpacing: 0.6)),
                  FittedBox(
                    fit: BoxFit.scaleDown,
                    alignment: Alignment.centerLeft,
                    child: Text(value, style: serif(size: 21, color: c ?? p.ink)),
                  ),
                ]),
              ),
            ]),
          ),
        );
    const gap = SizedBox(width: 7);
    return Row(children: [
      tile('Total', '${live.length}', null),
      gap,
      tile('Booked', '${count(AppointmentStatus.pending)}', AppointmentStatus.color(AppointmentStatus.pending)),
      gap,
      tile('Confirmed', '${count(AppointmentStatus.confirmed)}', AppointmentStatus.color(AppointmentStatus.confirmed)),
      gap,
      tile('Finished', '${count(AppointmentStatus.completed)}', AppointmentStatus.color(AppointmentStatus.completed)),
      if (showHours) ...[gap, tile('Hours', live.isEmpty ? '—' : spanLabel(bookedMinutes(live)), null)],
    ]);
  }
}

/// Week, direction C "Load map": one lane per day across the working hours,
/// each booking laid on it at its real time and length, the hours booked at the
/// end. Tap a booking to open it, a day's label to open that day.
class StaffWeekLanes extends StatelessWidget {
  const StaffWeekLanes({
    super.key,
    required this.start,
    required this.appointments,
    required this.today,
    required this.now,
    required this.onOpen,
    required this.onDay,
    this.compact = false,
  });

  /// The week's Sunday.
  final DateTime start;
  final List<SalonAppointment> appointments;
  final DateTime today;
  final DateTime now;
  final ValueChanged<SalonAppointment> onOpen;
  final ValueChanged<DateTime> onDay;

  /// Phone: short day labels, no hours column.
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final days = [for (var i = 0; i < 7; i++) DateUtils.addDaysToDate(start, i)];
    final week = [for (final d in days) ...liveOn(appointments, d)];
    // 9:00–21:00, stretched to whatever the week's bookings need.
    var from = 9, to = 21;
    for (final a in week) {
      if (a.start.hour < from) from = a.start.hour;
      final endHour = a.end.hour + (a.end.minute > 0 ? 1 : 0);
      if (endHour > to && DateUtils.isSameDay(a.start, a.end)) to = endHour.clamp(0, 24);
    }
    final span = (to - from) * 60;
    final labelW = compact ? 50.0 : 96.0;
    final hoursW = compact ? 0.0 : 64.0;
    final step = compact ? 3 : 2;

    return Container(
      decoration: BoxDecoration(color: p.cardSolid, borderRadius: BorderRadius.circular(16), border: Border.all(color: p.hairline)),
      clipBehavior: Clip.antiAlias,
      child: Column(children: [
        Padding(
          padding: EdgeInsets.fromLTRB(12 + labelW, 8, 12 + hoursW, 2),
          child: LayoutBuilder(builder: (context, box) {
            return SizedBox(
              height: 16,
              child: Stack(clipBehavior: Clip.none, children: [
                for (var h = from; h <= to; h += step)
                  Positioned(
                    // Centred on its hour, but held inside the card at both ends.
                    left: ((h - from) * 60 / span * box.maxWidth - 16).clamp(-4.0, box.maxWidth - 30),
                    width: 34,
                    child: Text(AppointmentClock.twelveHour ? hourText(h) : '$h:00', textAlign: TextAlign.center, style: ui(size: 9.5, weight: FontWeight.w600, color: p.textMuted)),
                  ),
              ]),
            );
          }),
        ),
        for (final d in days) _lane(context, d, from, span, labelW, hoursW),
      ]),
    );
  }

  Widget _lane(BuildContext context, DateTime d, int from, int span, double labelW, double hoursW) {
    final p = context.astra;
    final list = liveOn(appointments, d);
    final isToday = DateUtils.isSameDay(d, today);
    final minutes = bookedMinutes(list);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
      decoration: BoxDecoration(
        color: isToday ? p.primary.withValues(alpha: 0.05) : null,
        border: Border(top: BorderSide(color: p.hairline)),
      ),
      child: Row(children: [
        GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: () => onDay(d),
          child: SizedBox(
            width: labelW,
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(compact ? DateFormat('EEE').format(d) : (isToday ? 'Today' : DateFormat('EEEE').format(d)),
                  maxLines: 1, overflow: TextOverflow.ellipsis,
                  style: ui(size: 12.5, weight: FontWeight.w800, color: isToday ? p.primary : p.ink)),
              Text(DateFormat('d MMM').format(d), style: ui(size: 10, weight: FontWeight.w600, color: p.textMuted)),
            ]),
          ),
        ),
        Expanded(
          child: LayoutBuilder(builder: (context, box) {
            final w = box.maxWidth;
            double x(DateTime t) => ((t.hour * 60 + t.minute) - from * 60) / span * w;
            final nowX = x(now);
            return Container(
              height: 46,
              decoration: BoxDecoration(color: p.tint.withValues(alpha: 0.55), borderRadius: BorderRadius.circular(10)),
              child: Stack(clipBehavior: Clip.none, children: [
                for (var h = 1; h < span ~/ 60; h++)
                  Positioned(left: h * 60 / span * w, top: 0, bottom: 0, child: Container(width: 1, color: p.hairline)),
                for (final a in list) _block(context, a, x(a.start).clamp(0, w), (a.minutes / span * w).clamp(6, w)),
                if (isToday && nowX >= 0 && nowX <= w)
                  Positioned(
                    left: nowX - 1,
                    top: -4,
                    bottom: -4,
                    child: Container(width: 2, color: AstraPalette.danger),
                  ),
              ]),
            );
          }),
        ),
        if (hoursW > 0)
          SizedBox(
            width: hoursW,
            child: Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
              Text(list.isEmpty ? '—' : spanLabel(minutes), style: ui(size: 12, weight: FontWeight.w800, color: p.ink)),
              Text('${list.length} appt${list.length == 1 ? '' : 's'}', style: ui(size: 9.5, weight: FontWeight.w600, color: p.textMuted)),
            ]),
          ),
      ]),
    );
  }

  Widget _block(BuildContext context, SalonAppointment a, double left, double width) {
    final p = context.astra;
    final c = AppointmentStatus.color(a.status);
    return Positioned(
      left: left,
      width: width,
      top: 4,
      bottom: 4,
      child: GestureDetector(
        key: ValueKey('lane-${a.id}'),
        onTap: () => onOpen(a),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 3),
          decoration: BoxDecoration(
            color: Color.alphaBlend(c.withValues(alpha: 0.16), p.cardSolid),
            borderRadius: BorderRadius.circular(8),
            border: Border.all(color: c, width: 1.4),
          ),
          child: width < 34
              ? null
              : Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisAlignment: MainAxisAlignment.center, children: [
                  Text(a.customerName, maxLines: 1, overflow: TextOverflow.clip, softWrap: false,
                      style: ui(size: 10, weight: FontWeight.w800, color: p.ink)),
                  Text(a.servicesLabel, maxLines: 1, overflow: TextOverflow.clip, softWrap: false,
                      style: ui(size: 9, weight: FontWeight.w600, color: p.textSecondary)),
                ]),
        ),
      ),
    );
  }
}

/// Month, direction C: a heat calendar — the more hours booked, the deeper the
/// day's colour — with each day's count (and hours, given room). Tap a day to
/// pick it.
class StaffMonthHeat extends StatelessWidget {
  const StaffMonthHeat({
    super.key,
    required this.month,
    required this.appointments,
    required this.today,
    required this.selected,
    required this.onSelect,
    this.compact = false,
  });

  final DateTime month;
  final List<SalonAppointment> appointments;
  final DateTime today;
  final DateTime selected;
  final ValueChanged<DateTime> onSelect;

  /// Phone: shorter cells, the count only.
  final bool compact;

  /// Hours that make a day read as full.
  static const fullDayMinutes = 6 * 60;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final first = DateTime(month.year, month.month);
    final lead = first.weekday % 7;
    final days = DateUtils.getDaysInMonth(month.year, month.month);
    final cells = ((lead + days) / 7).ceil() * 7;
    const weekdays = ['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'];
    final gap = compact ? 4.0 : 6.0;

    return Container(
      padding: EdgeInsets.all(compact ? 10 : 14),
      decoration: BoxDecoration(color: p.cardSolid, borderRadius: BorderRadius.circular(16), border: Border.all(color: p.hairline)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          for (final w in weekdays)
            Expanded(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(4, 0, 4, 6),
                child: Text(compact ? w.substring(0, 1) : w,
                    style: ui(size: 9.5, weight: FontWeight.w800, color: p.textMuted, letterSpacing: 0.6)),
              ),
            ),
        ]),
        for (var r = 0; r < cells ~/ 7; r++)
          Padding(
            padding: EdgeInsets.only(bottom: gap),
            child: Row(children: [
              for (var c = 0; c < 7; c++) ...[
                if (c > 0) SizedBox(width: gap),
                Expanded(child: _cell(context, r * 7 + c - lead + 1, days)),
              ],
            ]),
          ),
        const SizedBox(height: 4),
        Row(children: [
          Text('Less', style: ui(size: 10, weight: FontWeight.w700, color: p.textMuted)),
          const SizedBox(width: 6),
          for (final lv in [0.08, 0.35, 0.6, 0.85])
            Container(
              width: 16,
              height: 10,
              margin: const EdgeInsets.only(right: 4),
              decoration: BoxDecoration(color: Color.alphaBlend(p.primary.withValues(alpha: lv), p.cardSolid), borderRadius: BorderRadius.circular(3)),
            ),
          const SizedBox(width: 2),
          Text('More hours booked', style: ui(size: 10, weight: FontWeight.w700, color: p.textMuted)),
        ]),
      ]),
    );
  }

  Widget _cell(BuildContext context, int day, int days) {
    final p = context.astra;
    final height = compact ? 50.0 : 74.0;
    if (day < 1 || day > days) return SizedBox(height: height);
    final d = DateTime(month.year, month.month, day);
    final list = liveOn(appointments, d);
    final minutes = bookedMinutes(list);
    final level = list.isEmpty ? 0.0 : (0.12 + 0.73 * (minutes / fullDayMinutes).clamp(0.0, 1.0));
    final hot = level > 0.45;
    final on = DateUtils.isSameDay(d, selected);
    final isToday = DateUtils.isSameDay(d, today);
    final ink = hot ? Colors.white : p.ink;
    return GestureDetector(
      onTap: () => onSelect(d),
      child: Container(
        height: height,
        padding: EdgeInsets.symmetric(horizontal: compact ? 5 : 8, vertical: compact ? 4 : 7),
        decoration: BoxDecoration(
          color: Color.alphaBlend(p.primary.withValues(alpha: level), p.cardSolid),
          borderRadius: BorderRadius.circular(compact ? 10 : 13),
          border: Border.all(
            color: on ? p.ink : (isToday ? p.accent : p.hairline),
            width: on ? 2.2 : (isToday ? 1.8 : 1),
          ),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
          Text('$day', style: ui(size: compact ? 12 : 13, weight: FontWeight.w800, color: ink)),
          if (list.isNotEmpty)
            Text(compact ? '${list.length}' : '${list.length} · ${spanLabel(minutes)}',
                maxLines: 1, overflow: TextOverflow.ellipsis,
                style: ui(size: compact ? 9.5 : 10.5, weight: FontWeight.w700, color: hot ? Colors.white.withValues(alpha: 0.9) : p.textSecondary)),
        ]),
      ),
    );
  }
}

/// The picked day under (phone) or beside (tablet) the month: its bookings in
/// time order; tap one to open it, or the header to open the day itself.
class StaffDayList extends StatelessWidget {
  const StaffDayList({super.key, required this.date, required this.appointments, required this.today, required this.onOpen, required this.onOpenDay});

  final DateTime date;
  final List<SalonAppointment> appointments;
  final DateTime today;
  final ValueChanged<SalonAppointment> onOpen;
  final VoidCallback onOpenDay;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final list = liveOn(appointments, date);
    final isToday = DateUtils.isSameDay(date, today);
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Padding(
        padding: const EdgeInsets.fromLTRB(2, 0, 2, 8),
        child: Row(children: [
          Container(
            width: 42,
            height: 42,
            decoration: BoxDecoration(
              color: isToday ? p.primary : p.cardSolid,
              borderRadius: BorderRadius.circular(13),
              border: Border.all(color: isToday ? p.primary : p.hairline),
            ),
            child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
              Text(DateFormat('EEE').format(date).toUpperCase(),
                  style: ui(size: 8.5, weight: FontWeight.w800, color: isToday ? Colors.white70 : p.textMuted, letterSpacing: 0.5)),
              Text('${date.day}', style: ui(size: 15, weight: FontWeight.w800, color: isToday ? Colors.white : p.ink)),
            ]),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(isToday ? 'Today' : DateFormat('EEEE, d MMMM').format(date), style: ui(size: 13.5, weight: FontWeight.w800, color: p.ink)),
              Text(list.isEmpty ? 'Free day' : '${list.length} appointment${list.length == 1 ? '' : 's'} · ${spanLabel(bookedMinutes(list))} booked',
                  style: ui(size: 11, weight: FontWeight.w600, color: p.textMuted)),
            ]),
          ),
          GestureDetector(
            onTap: onOpenDay,
            child: Text('Open day', style: ui(size: 12, weight: FontWeight.w800, color: p.primary)),
          ),
        ]),
      ),
      Container(
        decoration: BoxDecoration(color: p.cardSolid, borderRadius: BorderRadius.circular(16), border: Border.all(color: p.hairline)),
        clipBehavior: Clip.antiAlias,
        child: list.isEmpty
            ? Padding(
                padding: const EdgeInsets.all(14),
                child: Text('No bookings', style: ui(size: 12, weight: FontWeight.w600, color: p.textMuted)),
              )
            : Column(children: [
                for (var i = 0; i < list.length; i++) _row(context, list[i], first: i == 0),
              ]),
      ),
    ]);
  }

  Widget _row(BuildContext context, SalonAppointment a, {required bool first}) {
    final p = context.astra;
    return InkWell(
      onTap: () => onOpen(a),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
        decoration: BoxDecoration(border: first ? null : Border(top: BorderSide(color: p.hairline))),
        child: Row(children: [
          SizedBox(
            width: AppointmentClock.twelveHour ? 60 : 52,
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(timeText(a.start), style: ui(size: 12.5, weight: FontWeight.w800, color: p.ink)),
              Text(spanLabel(a.minutes), style: ui(size: 10, weight: FontWeight.w600, color: p.textMuted)),
            ]),
          ),
          Container(width: 3, height: 32, decoration: BoxDecoration(color: AppointmentStatus.color(a.status), borderRadius: BorderRadius.circular(3))),
          const SizedBox(width: 10),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(a.customerName, maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 12.5, weight: FontWeight.w800, color: p.ink)),
              Text('${a.servicesLabel} · ${timeRangeText(a.start, a.end)}', maxLines: 1, overflow: TextOverflow.ellipsis,
                  style: ui(size: 10.5, weight: FontWeight.w600, color: p.textSecondary)),
            ]),
          ),
          const SizedBox(width: 8),
          AppointmentStatusPill(status: a.status, dense: true),
        ]),
      ),
    );
  }
}
