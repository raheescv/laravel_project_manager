import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import 'package:invo/shared/utils/components/theme/index.dart';

import '../../domain/models/appointment_models.dart';

/// A staff member's (or client's) round face with initials.
class StaffAvatar extends StatelessWidget {
  const StaffAvatar({super.key, required this.name, this.color, this.size = 34, this.ring = false});

  final String name;

  /// Null draws the quiet client avatar.
  final Color? color;
  final double size;

  /// A white ring between face and border, as on the grid's column heads.
  final bool ring;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final c = color;
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      padding: ring ? const EdgeInsets.all(2) : null,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        border: ring && c != null ? Border.all(color: c, width: 1.6) : null,
      ),
      child: Container(
        alignment: Alignment.center,
        decoration: BoxDecoration(shape: BoxShape.circle, color: c ?? p.tint),
        child: Text(initialsOf(name),
            style: ui(size: size * 0.32, weight: FontWeight.w800, color: c == null ? p.textSecondary : Colors.white)),
      ),
    );
  }
}

/// "● CONFIRMED" in the status colour.
class AppointmentStatusPill extends StatelessWidget {
  const AppointmentStatusPill({super.key, required this.status, this.dense = false});

  final String status;
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final c = AppointmentStatus.color(status);
    return Container(
      padding: EdgeInsets.symmetric(horizontal: dense ? 7 : 9, vertical: dense ? 3 : 4),
      decoration: BoxDecoration(color: c.withValues(alpha: 0.13), borderRadius: BorderRadius.circular(20)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Container(width: 6, height: 6, decoration: BoxDecoration(color: c, shape: BoxShape.circle)),
        const SizedBox(width: 5),
        Text(AppointmentStatus.label(status).toUpperCase(),
            style: ui(size: dense ? 8.5 : 9.5, weight: FontWeight.w800, color: c, letterSpacing: 0.5)),
      ]),
    );
  }
}

/// Seven days around [selected] (Sunday first), the selected one filled, a dot
/// under each day with bookings. [onDark] for the phone's coloured header.
class WeekStrip extends StatelessWidget {
  const WeekStrip({
    super.key,
    required this.selected,
    required this.today,
    required this.busyDays,
    required this.onSelect,
    this.onDark = false,
  });

  final DateTime selected;
  final DateTime today;
  final Set<String> busyDays;
  final ValueChanged<DateTime> onSelect;
  final bool onDark;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final start = selected.subtract(Duration(days: selected.weekday % 7));
    final ink = onDark ? Colors.white : p.ink;
    final muted = onDark ? Colors.white.withValues(alpha: 0.62) : p.textMuted;
    return Row(
      children: [
        _arrow(Icons.chevron_left_rounded, muted, () => onSelect(selected.subtract(const Duration(days: 7)))),
        for (var i = 0; i < 7; i++)
          Expanded(child: _day(context, DateUtils.addDaysToDate(start, i), ink, muted)),
        _arrow(Icons.chevron_right_rounded, muted, () => onSelect(selected.add(const Duration(days: 7)))),
      ],
    );
  }

  Widget _arrow(IconData icon, Color color, VoidCallback onTap) => GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Padding(padding: const EdgeInsets.symmetric(horizontal: 2, vertical: 10), child: Icon(icon, size: 20, color: color)),
      );

  Widget _day(BuildContext context, DateTime d, Color ink, Color muted) {
    final p = context.astra;
    final on = DateUtils.isSameDay(d, selected);
    final isToday = DateUtils.isSameDay(d, today);
    final fill = onDark ? Colors.white : p.primary;
    final onFill = onDark ? p.primaryDark : Colors.white;
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () => onSelect(d),
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 160),
        margin: const EdgeInsets.symmetric(horizontal: 2),
        padding: const EdgeInsets.symmetric(vertical: 6),
        decoration: BoxDecoration(
          color: on ? fill : Colors.transparent,
          borderRadius: BorderRadius.circular(13),
          border: isToday && !on ? Border.all(color: muted.withValues(alpha: 0.6)) : null,
        ),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Text(DateFormat('E').format(d).substring(0, 1),
              style: ui(size: 9.5, weight: FontWeight.w800, color: on ? onFill.withValues(alpha: 0.8) : muted)),
          const SizedBox(height: 2),
          Text('${d.day}', style: ui(size: 15, weight: FontWeight.w800, color: on ? onFill : ink)),
          const SizedBox(height: 3),
          Container(
            width: 4,
            height: 4,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: busyDays.contains(ymd(d)) ? (on ? onFill : (onDark ? p.accent : p.primary)) : Colors.transparent,
            ),
          ),
        ]),
      ),
    );
  }
}

/// Status chips with counts; tapping one hides or shows those bookings.
class StatusLegend extends StatelessWidget {
  const StatusLegend({super.key, required this.counts, required this.hidden, required this.onToggle, this.trailing});

  final Map<String, int> counts;
  final Set<String> hidden;
  final ValueChanged<String> onToggle;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    const shown = [AppointmentStatus.pending, AppointmentStatus.confirmed, AppointmentStatus.arrived, AppointmentStatus.inProgress, AppointmentStatus.completed, AppointmentStatus.cancelled];
    return Row(
      children: [
        Expanded(
          child: SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(children: [
              for (final s in shown) ...[
                _chip(p, s, s == AppointmentStatus.cancelled
                    ? (counts[AppointmentStatus.cancelled] ?? 0) + (counts[AppointmentStatus.noResponse] ?? 0)
                    : counts[s] ?? 0),
                const SizedBox(width: 6),
              ],
            ]),
          ),
        ),
        if (trailing != null) trailing!,
      ],
    );
  }

  Widget _chip(AstraPalette p, String status, int count) {
    final off = hidden.contains(status);
    final c = AppointmentStatus.color(status);
    return GestureDetector(
      onTap: () => onToggle(status),
      child: AnimatedOpacity(
        duration: const Duration(milliseconds: 160),
        opacity: off ? 0.5 : 1,
        child: Container(
          padding: const EdgeInsets.fromLTRB(9, 5, 5, 5),
          decoration: BoxDecoration(
            color: p.cardSolid,
            borderRadius: BorderRadius.circular(20),
            border: Border.all(color: p.hairline),
          ),
          child: Row(mainAxisSize: MainAxisSize.min, children: [
            Container(
              width: 8,
              height: 8,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: off ? Colors.transparent : c,
                border: Border.all(color: c, width: 1.6),
              ),
            ),
            const SizedBox(width: 6),
            Text(AppointmentStatus.label(status),
                style: ui(size: 11, weight: FontWeight.w700, color: p.ink).copyWith(
                    decoration: off ? TextDecoration.lineThrough : null)),
            const SizedBox(width: 6),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 1),
              decoration: BoxDecoration(color: c.withValues(alpha: 0.13), borderRadius: BorderRadius.circular(10)),
              child: Text('$count', style: ui(size: 10, weight: FontWeight.w800, color: c)),
            ),
          ]),
        ),
      ),
    );
  }
}

/// A titled card for the summary panel.
class SummaryCard extends StatelessWidget {
  const SummaryCard({super.key, required this.title, this.trailing, required this.child});

  final String title;
  final String? trailing;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: p.canvas.withValues(alpha: p.isDark ? 0.5 : 0.7),
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: p.hairline),
      ),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(children: [
          Expanded(
            child: Text(title.toUpperCase(),
                style: ui(size: 9.5, weight: FontWeight.w800, color: p.textMuted, letterSpacing: 1)),
          ),
          if (trailing != null) Text(trailing!, style: ui(size: 10.5, weight: FontWeight.w800, color: p.ink)),
        ]),
        const SizedBox(height: 8),
        child,
      ]),
    );
  }
}

/// A month of days with dots under the busy ones; tap a day to open it.
class MiniMonth extends StatelessWidget {
  const MiniMonth({
    super.key,
    required this.month,
    required this.selected,
    required this.today,
    required this.busyDays,
    required this.onSelect,
    required this.onMonth,
  });

  final DateTime month;
  final DateTime selected;
  final DateTime today;
  final Set<String> busyDays;
  final ValueChanged<DateTime> onSelect;
  final ValueChanged<DateTime> onMonth;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final first = DateTime(month.year, month.month);
    final lead = first.weekday % 7;
    final days = DateUtils.getDaysInMonth(month.year, month.month);
    Widget nav(IconData icon, int delta) => GestureDetector(
          onTap: () => onMonth(DateTime(month.year, month.month + delta)),
          child: Padding(padding: const EdgeInsets.all(2), child: Icon(icon, size: 18, color: p.textSecondary)),
        );
    return SummaryCard(
      title: DateFormat('MMMM yyyy').format(month),
      child: Column(children: [
        Row(children: [
          const Spacer(),
          nav(Icons.chevron_left_rounded, -1),
          const SizedBox(width: 6),
          nav(Icons.chevron_right_rounded, 1),
        ]),
        const SizedBox(height: 4),
        Row(children: [
          for (final d in const ['S', 'M', 'T', 'W', 'T', 'F', 'S'])
            Expanded(child: Center(child: Text(d, style: ui(size: 9.5, weight: FontWeight.w800, color: p.textMuted)))),
        ]),
        const SizedBox(height: 4),
        for (var row = 0; row * 7 < lead + days; row++)
          Row(children: [
            for (var col = 0; col < 7; col++)
              Expanded(child: _cell(p, row * 7 + col - lead + 1, days)),
          ]),
      ]),
    );
  }

  Widget _cell(AstraPalette p, int day, int days) {
    if (day < 1 || day > days) return const SizedBox(height: 32);
    final d = DateTime(month.year, month.month, day);
    final on = DateUtils.isSameDay(d, selected);
    final isToday = DateUtils.isSameDay(d, today);
    final busy = busyDays.contains(ymd(d));
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () => onSelect(d),
      child: Container(
        height: 32,
        margin: const EdgeInsets.all(1),
        decoration: BoxDecoration(
          color: on ? p.primary : Colors.transparent,
          borderRadius: BorderRadius.circular(9),
          border: isToday && !on ? Border.all(color: p.primary.withValues(alpha: 0.5)) : null,
        ),
        child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
          Text('$day', style: ui(size: 11.5, weight: FontWeight.w700, color: on ? Colors.white : p.ink)),
          const SizedBox(height: 2),
          Container(
            width: 4,
            height: 4,
            decoration: BoxDecoration(shape: BoxShape.circle, color: busy ? (on ? Colors.white : p.primary) : Colors.transparent),
          ),
        ]),
      ),
    );
  }
}

/// The next few bookings of the day (from now, when it is today).
class UpNextCard extends StatelessWidget {
  const UpNextCard({super.key, required this.day, required this.date, required this.onOpen});

  final CalendarDay day;
  final DateTime date;
  final ValueChanged<SalonAppointment> onOpen;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final isToday = DateUtils.isSameDay(date, day.today);
    final rows = day.appointments
        .where((a) => !a.released && a.status != AppointmentStatus.completed && (!isToday || a.end.isAfter(day.now)))
        .take(4)
        .toList();
    return SummaryCard(
      title: isToday ? 'Up next' : 'First up',
      trailing: isToday ? timeText(day.now) : null,
      child: rows.isEmpty
          ? Padding(
              padding: const EdgeInsets.symmetric(vertical: 8),
              child: Text('Nothing left to come.', style: ui(size: 11.5, weight: FontWeight.w600, color: p.textMuted)),
            )
          : Column(children: [
              for (var i = 0; i < rows.length; i++)
                GestureDetector(
                  behavior: HitTestBehavior.opaque,
                  onTap: () => onOpen(rows[i]),
                  child: Container(
                    padding: const EdgeInsets.symmetric(vertical: 7),
                    decoration: BoxDecoration(border: i == 0 ? null : Border(top: BorderSide(color: p.hairline))),
                    child: IntrinsicHeight(
                      child: Row(children: [
                        SizedBox(width: AppointmentClock.twelveHour ? 60 : 40, child: Text(timeText(rows[i].start), style: ui(size: 12, weight: FontWeight.w800, color: p.ink))),
                        Container(
                          width: 3,
                          margin: const EdgeInsets.only(right: 9),
                          decoration: BoxDecoration(color: AppointmentStatus.color(rows[i].status), borderRadius: BorderRadius.circular(3)),
                        ),
                        Expanded(
                          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            Text(rows[i].customerName, maxLines: 1, overflow: TextOverflow.ellipsis,
                                style: ui(size: 12, weight: FontWeight.w800, color: p.ink)),
                            Text(
                                '${rows[i].items.map((x) => x.employee.split(' ').first).toSet().join(', ')} · ${rows[i].servicesLabel}',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: ui(size: 10.5, weight: FontWeight.w600, color: p.textMuted)),
                          ]),
                        ),
                        if (isToday && !rows[i].start.isAfter(day.now))
                          Text('NOW', style: ui(size: 9.5, weight: FontWeight.w800, color: AstraPalette.danger, letterSpacing: 0.6)),
                      ]),
                    ),
                  ),
                ),
            ]),
    );
  }
}

/// How many of each service the day holds, and how long they take together.
class ServicesTodayCard extends StatelessWidget {
  const ServicesTodayCard({super.key, required this.appointments, this.title = 'Services today'});

  final List<SalonAppointment> appointments;
  final String title;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final counts = <String, ({int count, int minutes})>{};
    for (final a in appointments.where((a) => !a.released)) {
      for (final i in a.items) {
        final c = counts[i.name];
        counts[i.name] = (count: (c?.count ?? 0) + 1, minutes: (c?.minutes ?? 0) + i.minutes);
      }
    }
    final rows = counts.entries.toList()..sort((a, b) => b.value.count.compareTo(a.value.count));
    final total = rows.fold<int>(0, (s, e) => s + e.value.count);
    final top = rows.isEmpty ? 1 : rows.first.value.count;
    return SummaryCard(
      title: title,
      trailing: '$total booked',
      child: rows.isEmpty
          ? Padding(
              padding: const EdgeInsets.symmetric(vertical: 8),
              child: Text('No services booked.', style: ui(size: 11.5, weight: FontWeight.w600, color: p.textMuted)),
            )
          : Column(children: [
              for (final e in rows.take(6))
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 5),
                  child: Row(children: [
                    Expanded(
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text(e.key, maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 11.5, weight: FontWeight.w700, color: p.ink)),
                        const SizedBox(height: 5),
                        ClipRRect(
                          borderRadius: BorderRadius.circular(3),
                          child: LinearProgressIndicator(
                            value: e.value.count / top,
                            minHeight: 3,
                            backgroundColor: p.hairline,
                            valueColor: AlwaysStoppedAnimation(p.primary),
                          ),
                        ),
                      ]),
                    ),
                    const SizedBox(width: 10),
                    Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
                      Text('×${e.value.count}', style: ui(size: 11.5, weight: FontWeight.w800, color: p.ink)),
                      Text(spanLabel(e.value.minutes), style: ui(size: 9.5, weight: FontWeight.w600, color: p.textMuted)),
                    ]),
                  ]),
                ),
            ]),
    );
  }
}

/// The rounded top of every sheet in this feature.
BoxDecoration appointmentSheetDecoration(BuildContext context) {
  final p = context.astra;
  return BoxDecoration(
    color: p.cardSolid,
    borderRadius: const BorderRadius.vertical(top: Radius.circular(26)),
    boxShadow: const [BoxShadow(color: Color(0x33000000), blurRadius: 30, offset: Offset(0, -8))],
  );
}

/// The grab handle at the top of a sheet.
class SheetGrab extends StatelessWidget {
  const SheetGrab({super.key});

  @override
  Widget build(BuildContext context) => Center(
        child: Container(
          width: 40,
          height: 4.5,
          margin: const EdgeInsets.only(top: 8, bottom: 8),
          decoration: BoxDecoration(color: context.astra.hairline, borderRadius: BorderRadius.circular(4)),
        ),
      );
}
