import 'package:flutter/material.dart';

import 'package:invo/shared/utils/components/theme/index.dart';

import '../../domain/models/appointment_models.dart';
import 'appointment_widgets.dart';

/// "My appointments" for a staff-scoped employee: their day as a timeline of
/// cards, each with the services they do and the one next step (Confirm /
/// Check in / Start / Finish). No phone numbers or prices ever reach this view.
class StaffAgenda extends StatelessWidget {
  const StaffAgenda({
    super.key,
    required this.day,
    required this.date,
    required this.busyId,
    required this.onOpen,
    required this.onAdvance,
    this.padding = const EdgeInsets.fromLTRB(16, 14, 16, 120),
  });

  final CalendarDay day;
  final DateTime date;

  /// The booking whose status is being changed, if any.
  final int? busyId;
  final ValueChanged<SalonAppointment> onOpen;
  final ValueChanged<SalonAppointment> onAdvance;
  final EdgeInsets padding;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final rows = day.appointments.where((a) => !a.released).toList();
    final count = <String, int>{};
    for (final a in rows) {
      count[a.status] = (count[a.status] ?? 0) + 1;
    }
    final minutes = rows.fold<int>(0, (s, a) => s + a.minutes);
    final hour = day.now.hour;
    final greeting = hour < 12 ? 'Good morning' : (hour < 17 ? 'Good afternoon' : 'Good evening');
    final isToday = DateUtils.isSameDay(date, day.today);

    return ListView(
      padding: padding,
      children: [
        Text('$greeting, ${day.viewerName.split(' ').first}', style: serif(size: 24, color: p.ink)),
        const SizedBox(height: 3),
        Text(
          '${rows.length} appointment${rows.length == 1 ? '' : 's'} ${isToday ? 'today' : 'this day'}${minutes > 0 ? ' · ${spanLabel(minutes)} booked' : ''}',
          style: ui(size: 12, weight: FontWeight.w600, color: p.textMuted),
        ),
        const SizedBox(height: 12),
        Row(children: [
          _tile(p, 'Total', rows.length, null),
          const SizedBox(width: 7),
          _tile(p, 'Booked', count[AppointmentStatus.pending] ?? 0, AppointmentStatus.pending),
          const SizedBox(width: 7),
          _tile(p, 'Confirmed', count[AppointmentStatus.confirmed] ?? 0, AppointmentStatus.confirmed),
          const SizedBox(width: 7),
          _tile(p, 'In shop', (count[AppointmentStatus.arrived] ?? 0) + (count[AppointmentStatus.inProgress] ?? 0), AppointmentStatus.arrived),
          const SizedBox(width: 7),
          _tile(p, 'Finished', count[AppointmentStatus.completed] ?? 0, AppointmentStatus.completed),
        ]),
        const SizedBox(height: 10),
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
          decoration: BoxDecoration(color: p.tint, borderRadius: BorderRadius.circular(12)),
          child: Row(children: [
            Icon(Icons.visibility_off_outlined, size: 16, color: p.primary),
            const SizedBox(width: 8),
            Expanded(
              child: Text('Client phone numbers are hidden in your view',
                  style: ui(size: 11.5, weight: FontWeight.w700, color: p.textSecondary)),
            ),
          ]),
        ),
        const SizedBox(height: 16),
        if (rows.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 40),
            child: Column(children: [
              Icon(Icons.event_available_outlined, size: 36, color: p.textMuted),
              const SizedBox(height: 10),
              Text('Nothing booked for you', style: ui(size: 14, weight: FontWeight.w800, color: p.ink)),
              const SizedBox(height: 4),
              Text('Your bookings for this day show here.', style: ui(size: 12, weight: FontWeight.w600, color: p.textMuted)),
            ]),
          ),
        for (var i = 0; i < rows.length; i++)
          _row(context, rows[i], last: i == rows.length - 1, live: isToday && !rows[i].start.isAfter(day.now) && rows[i].end.isAfter(day.now)),
      ],
    );
  }

  Widget _tile(AstraPalette p, String label, int value, String? status) {
    final c = status == null ? p.ink : AppointmentStatus.color(status);
    return Expanded(
      child: Container(
        padding: const EdgeInsets.fromLTRB(10, 8, 8, 8),
        decoration: BoxDecoration(
          color: p.cardSolid,
          borderRadius: BorderRadius.circular(13),
          border: Border.all(color: p.hairline),
        ),
        child: Row(children: [
          if (status != null) ...[
            Container(width: 3, height: 30, decoration: BoxDecoration(color: c, borderRadius: BorderRadius.circular(3))),
            const SizedBox(width: 7),
          ],
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(label.toUpperCase(), maxLines: 1, overflow: TextOverflow.ellipsis,
                  style: ui(size: 8.5, weight: FontWeight.w800, color: p.textMuted, letterSpacing: 0.6)),
              Text('$value', style: serif(size: 21, color: c)),
            ]),
          ),
        ]),
      ),
    );
  }

  Widget _row(BuildContext context, SalonAppointment a, {required bool last, required bool live}) {
    final p = context.astra;
    final c = AppointmentStatus.color(a.status);
    final next = AppointmentStatus.next(a.status);
    final mine = a.items.where((i) => i.employeeId == day.viewerId).toList();
    return IntrinsicHeight(
      child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        SizedBox(
          width: AppointmentClock.twelveHour ? 60 : 50,
          child: Padding(
            padding: const EdgeInsets.only(top: 12),
            child: Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
              Text(timeText(a.start), style: ui(size: 12.5, weight: FontWeight.w800, color: p.ink)),
              Text(spanLabel(a.minutes), style: ui(size: 10, weight: FontWeight.w600, color: p.textMuted)),
            ]),
          ),
        ),
        SizedBox(
          width: 26,
          child: Stack(alignment: Alignment.topCenter, children: [
            Positioned.fill(
              top: 0,
              bottom: last ? null : 0,
              child: Center(child: Container(width: 2, color: p.hairline)),
            ),
            Padding(
              padding: const EdgeInsets.only(top: 14),
              child: Container(
                width: 11,
                height: 11,
                decoration: BoxDecoration(
                  color: p.cardSolid,
                  shape: BoxShape.circle,
                  border: Border.all(color: c, width: 2.4),
                ),
              ),
            ),
          ]),
        ),
        Expanded(
          child: GestureDetector(
            onTap: () => onOpen(a),
            child: Container(
              margin: const EdgeInsets.only(bottom: 10),
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: p.cardSolid,
                borderRadius: BorderRadius.circular(16),
                border: Border.all(color: live ? c : p.hairline, width: live ? 1.5 : 1),
                boxShadow: context.astraTheme.cardShadow,
              ),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                if (live)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 6),
                    child: Text('IN THE CHAIR NOW', style: ui(size: 9, weight: FontWeight.w800, color: AstraPalette.danger, letterSpacing: 0.8)),
                  ),
                Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(a.customerName, style: ui(size: 13.5, weight: FontWeight.w800, color: p.ink)),
                      const SizedBox(height: 2),
                      Row(children: [
                        Icon(Icons.lock_outline_rounded, size: 11, color: p.textMuted),
                        const SizedBox(width: 3),
                        Text('Contact hidden', style: ui(size: 10.5, weight: FontWeight.w600, color: p.textMuted)),
                      ]),
                    ]),
                  ),
                  AppointmentStatusPill(status: a.status, dense: true),
                ]),
                const SizedBox(height: 8),
                for (final i in mine)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 3),
                    child: Row(children: [
                      Container(
                        width: 24,
                        height: 24,
                        decoration: BoxDecoration(color: p.tint, borderRadius: BorderRadius.circular(7)),
                        child: Icon(Icons.content_cut_rounded, size: 13, color: p.primary),
                      ),
                      const SizedBox(width: 8),
                      Expanded(child: Text(i.name, style: ui(size: 12, weight: FontWeight.w700, color: p.ink))),
                      Text(i.timeLabel, style: ui(size: 10.5, weight: FontWeight.w600, color: p.textMuted)),
                    ]),
                  ),
                Container(
                  margin: const EdgeInsets.only(top: 8),
                  padding: const EdgeInsets.only(top: 8),
                  decoration: BoxDecoration(border: Border(top: BorderSide(color: p.hairline))),
                  child: Row(children: [
                    Expanded(
                      child: Text(timeRangeText(a.start, a.end), style: ui(size: 11, weight: FontWeight.w700, color: p.textMuted)),
                    ),
                    if (next != null && day.canEdit)
                      GestureDetector(
                        onTap: busyId == a.id ? null : () => onAdvance(a),
                        child: Container(
                          height: 32,
                          padding: const EdgeInsets.symmetric(horizontal: 12),
                          decoration: BoxDecoration(color: AppointmentStatus.color(next), borderRadius: BorderRadius.circular(10)),
                          child: busyId == a.id
                              ? const Center(
                                  child: SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)))
                              : Row(mainAxisSize: MainAxisSize.min, children: [
                                  Icon(AppointmentStatus.nextIcon(a.status),
                                      size: 15, color: Colors.white),
                                  const SizedBox(width: 5),
                                  Text(AppointmentStatus.nextShort(a.status),
                                      style: ui(size: 12, weight: FontWeight.w800, color: Colors.white)),
                                ]),
                        ),
                      ),
                  ]),
                ),
              ]),
            ),
          ),
        ),
      ]),
    );
  }
}
