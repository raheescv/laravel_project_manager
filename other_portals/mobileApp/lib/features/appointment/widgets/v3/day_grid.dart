import 'package:flutter/material.dart';

import 'package:invo/shared/utils/components/theme/index.dart';

import '../../domain/models/appointment_models.dart';
import 'appointment_widgets.dart';

/// Direction A, "Atelier Grid": one column per staff member, time down the
/// left, each booking a tinted block with a status stripe, and the red now-line.
///
/// Columns keep a readable minimum width: on a phone about 2½ fit and the grid
/// scrolls sideways (the staff heads and the time gutter stay put); on a tablet
/// they share the width. Tapping an empty stretch of a column asks to book that
/// staff member at that time.
class DayGrid extends StatefulWidget {
  const DayGrid({
    super.key,
    required this.date,
    required this.staff,
    required this.appointments,
    required this.now,
    required this.onOpen,
    this.onSlot,
    this.minColumn = 132,
    this.hourHeight = 64,
  });

  final DateTime date;
  final List<CalendarStaff> staff;

  /// Already filtered by the status chips.
  final List<SalonAppointment> appointments;

  /// The server's clock; the now-line shows only on its day.
  final DateTime now;
  final ValueChanged<SalonAppointment> onOpen;

  /// Null when the viewer may not book.
  final void Function(CalendarStaff staff, DateTime start)? onSlot;
  final double minColumn;
  final double hourHeight;

  @override
  State<DayGrid> createState() => _DayGridState();
}

class _DayGridState extends State<DayGrid> {
  static const double _gutter = 54;
  static const double _head = 92;

  final _hBody = ScrollController();
  final _hHead = ScrollController();
  final _vBody = ScrollController();
  bool _scrolledInitially = false;

  @override
  void initState() {
    super.initState();
    _hBody.addListener(() {
      if (_hHead.hasClients && _hHead.offset != _hBody.offset) _hHead.jumpTo(_hBody.offset);
    });
  }

  @override
  void didUpdateWidget(covariant DayGrid old) {
    super.didUpdateWidget(old);
    if (!DateUtils.isSameDay(old.date, widget.date)) _scrolledInitially = false;
  }

  @override
  void dispose() {
    _hBody.dispose();
    _hHead.dispose();
    _vBody.dispose();
    super.dispose();
  }

  bool get _isToday => DateUtils.isSameDay(widget.now, widget.date);

  /// The hours shown: 9 to 22, stretched to fit any booking outside them.
  (int, int) get _range {
    var from = 9, to = 22;
    for (final a in widget.appointments) {
      if (DateUtils.isSameDay(a.start, widget.date)) from = a.start.hour < from ? a.start.hour : from;
      final endHour = DateUtils.isSameDay(a.end, widget.date) ? (a.end.minute > 0 ? a.end.hour + 1 : a.end.hour) : 24;
      if (endHour > to) to = endHour;
    }
    return (from, to.clamp(from + 1, 24));
  }

  DateTime _at(int hour) => DateTime(widget.date.year, widget.date.month, widget.date.day, hour);

  double get _perMinute => widget.hourHeight / 60;

  /// The first look lands on the now-line (today) or the first booking.
  void _scrollToStart(int fromHour) {
    if (_scrolledInitially || !_vBody.hasClients) return;
    _scrolledInitially = true;
    DateTime? target;
    if (_isToday) {
      target = widget.now.subtract(const Duration(minutes: 60));
    } else if (widget.appointments.isNotEmpty) {
      target = widget.appointments.first.start.subtract(const Duration(minutes: 30));
    }
    if (target == null) return;
    final y = (target.difference(_at(fromHour)).inMinutes * _perMinute).clamp(0.0, _vBody.position.maxScrollExtent);
    _vBody.jumpTo(y);
  }

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final (fromHour, toHour) = _range;
    final bodyHeight = (toHour - fromHour) * widget.hourHeight;
    WidgetsBinding.instance.addPostFrameCallback((_) => _scrollToStart(fromHour));

    return LayoutBuilder(builder: (context, c) {
      final available = c.maxWidth - _gutter;
      final count = widget.staff.isEmpty ? 1 : widget.staff.length;
      final column = (available / count) < widget.minColumn ? widget.minColumn : available / count;
      final width = column * count;

      return Container(
        decoration: BoxDecoration(
          color: p.cardSolid,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: p.hairline),
        ),
        clipBehavior: Clip.antiAlias,
        child: Column(children: [
          // Staff heads — scroll sideways with the body, never on their own.
          Container(
            height: _head,
            decoration: BoxDecoration(border: Border(bottom: BorderSide(color: p.hairline))),
            child: Row(children: [
              SizedBox(width: _gutter, child: Icon(Icons.schedule_rounded, size: 18, color: p.textMuted)),
              Expanded(
                child: SingleChildScrollView(
                  controller: _hHead,
                  scrollDirection: Axis.horizontal,
                  physics: const NeverScrollableScrollPhysics(),
                  child: Row(children: [for (final s in widget.staff) _staffHead(p, s, column)]),
                ),
              ),
            ]),
          ),
          Expanded(
            child: SingleChildScrollView(
              controller: _vBody,
              child: SizedBox(
                height: bodyHeight + 12,
                child: Stack(clipBehavior: Clip.none, children: [
                  Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    SizedBox(width: _gutter, height: bodyHeight, child: _gutterLabels(p, fromHour, toHour)),
                    Expanded(
                      child: SingleChildScrollView(
                        controller: _hBody,
                        scrollDirection: Axis.horizontal,
                        child: SizedBox(
                          width: width,
                          height: bodyHeight,
                          child: Stack(children: [
                            _lines(p, fromHour, toHour, width),
                            for (var i = 0; i < widget.staff.length; i++) ...[
                              Positioned(
                                left: i * column,
                                top: 0,
                                width: column,
                                height: bodyHeight,
                                child: _column(p, widget.staff[i], i, fromHour),
                              ),
                              ..._blocks(widget.staff[i], i, column, fromHour),
                            ],
                            if (_isToday) _nowLine(fromHour, toHour, width),
                          ]),
                        ),
                      ),
                    ),
                  ]),
                  if (_isToday) _nowTag(fromHour, toHour),
                ]),
              ),
            ),
          ),
        ]),
      );
    });
  }

  Widget _staffHead(AstraPalette p, CalendarStaff s, double width) {
    final mine = widget.appointments.where((a) => a.employeeIds.contains(s.id) && !a.released).toList();
    final byStatus = <String, int>{};
    for (final a in mine) {
      byStatus[a.status] = (byStatus[a.status] ?? 0) + 1;
    }
    return Container(
      width: width,
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 8),
      decoration: BoxDecoration(border: Border(left: BorderSide(color: p.hairline))),
      child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
        StaffAvatar(name: s.name, color: staffColor(s.id), size: 34, ring: true),
        const SizedBox(height: 4),
        Text(s.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 11.5, weight: FontWeight.w800, color: p.ink)),
        Text(
          '${mine.length} appt${mine.length == 1 ? '' : 's'}${s.role.isEmpty ? '' : ' · ${s.role}'}',
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: ui(size: 9.5, weight: FontWeight.w600, color: p.textMuted),
        ),
        const SizedBox(height: 4),
        SizedBox(
          height: 3,
          width: width * 0.6,
          child: Row(children: [
            for (final st in [AppointmentStatus.completed, AppointmentStatus.confirmed, AppointmentStatus.pending])
              if ((byStatus[st] ?? 0) > 0)
                Expanded(
                  flex: byStatus[st]!,
                  child: Container(
                    margin: const EdgeInsets.symmetric(horizontal: 1),
                    decoration: BoxDecoration(color: AppointmentStatus.color(st), borderRadius: BorderRadius.circular(3)),
                  ),
                ),
          ]),
        ),
      ]),
    );
  }

  Widget _gutterLabels(AstraPalette p, int from, int to) => Stack(children: [
        for (var h = from + 1; h < to; h++)
          Positioned(
            top: (h - from) * widget.hourHeight - 7,
            right: 8,
            child: Text('${h.toString().padLeft(2, '0')}:00', style: ui(size: 10.5, weight: FontWeight.w700, color: p.textMuted)),
          ),
      ]);

  Widget _lines(AstraPalette p, int from, int to, double width) => Column(children: [
        for (var h = from; h < to; h++)
          Container(
            height: widget.hourHeight,
            width: width,
            decoration: BoxDecoration(
              border: Border(top: BorderSide(color: h == from ? Colors.transparent : p.hairline)),
            ),
            alignment: Alignment.center,
            child: Container(height: 1, color: p.hairline.withValues(alpha: 0.35)),
          ),
      ]);

  /// The column's empty space: a vertical divider, and a tap that books.
  Widget _column(AstraPalette p, CalendarStaff s, int index, int fromHour) => GestureDetector(
        behavior: HitTestBehavior.translucent,
        onTapUp: widget.onSlot == null
            ? null
            : (d) {
                final minutes = (d.localPosition.dy / _perMinute).floor();
                final snapped = (minutes ~/ 15) * 15;
                widget.onSlot!(s, _at(fromHour).add(Duration(minutes: snapped)));
              },
        child: DecoratedBox(decoration: BoxDecoration(border: Border(left: BorderSide(color: p.hairline)))),
      );

  List<Widget> _blocks(CalendarStaff s, int index, double column, int fromHour) {
    final dayStart = _at(fromHour);
    return [
      for (final a in widget.appointments)
        for (final t in a.stretchesOf(s.id))
          Positioned(
            left: index * column + 4,
            width: column - 8,
            top: (t.start.difference(dayStart).inMinutes * _perMinute).clamp(0.0, double.infinity) + 1,
            height: (t.end.difference(t.start).inMinutes * _perMinute - 3).clamp(22.0, double.infinity),
            child: _Block(appointment: a, stretch: t, onTap: () => widget.onOpen(a)),
          ),
    ];
  }

  double _nowY(int from) => widget.now.difference(_at(from)).inMinutes * _perMinute;

  Widget _nowLine(int from, int to, double width) {
    final y = _nowY(from);
    if (y < 0 || y > (to - from) * widget.hourHeight) return const SizedBox.shrink();
    return Positioned(
      top: y,
      left: 0,
      width: width,
      child: IgnorePointer(
        child: Row(children: [
          Container(width: 8, height: 8, decoration: const BoxDecoration(color: AstraPalette.danger, shape: BoxShape.circle)),
          Expanded(child: Container(height: 1.6, color: AstraPalette.danger)),
        ]),
      ),
    );
  }

  Widget _nowTag(int from, int to) {
    final y = _nowY(from);
    if (y < 0 || y > (to - from) * widget.hourHeight) return const SizedBox.shrink();
    return Positioned(
      top: y - 9,
      left: 4,
      width: _gutter - 8,
      child: IgnorePointer(
        child: Container(
          height: 18,
          alignment: Alignment.center,
          decoration: BoxDecoration(color: AstraPalette.danger, borderRadius: BorderRadius.circular(6)),
          child: Text(hm(widget.now), style: ui(size: 10, weight: FontWeight.w800, color: Colors.white)),
        ),
      ),
    );
  }
}

/// One booking in a staff column: time, client, and, when tall enough, the
/// services this person does and the status.
class _Block extends StatelessWidget {
  const _Block({required this.appointment, required this.stretch, required this.onTap});

  final SalonAppointment appointment;
  final StaffStretch stretch;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final a = appointment;
    final c = AppointmentStatus.color(a.status);
    final released = a.released;
    final services = stretch.lines.map((i) => i.name).join(' · ');
    return GestureDetector(
      onTap: onTap,
      child: LayoutBuilder(builder: (context, box) {
        final h = box.maxHeight;
        return Container(
          clipBehavior: Clip.antiAlias,
          decoration: BoxDecoration(
            color: Color.alphaBlend(c.withValues(alpha: released ? 0.06 : 0.12), p.cardSolid),
            borderRadius: BorderRadius.circular(10),
            border: Border.all(color: c.withValues(alpha: 0.32)),
          ),
          child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Container(width: 3.5, color: c),
            Expanded(
              child: Padding(
                padding: EdgeInsets.fromLTRB(7, h < 40 ? 2 : 6, 6, 4),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  if (h >= 40)
                    Text('${hm(stretch.start)} – ${hm(stretch.end)}',
                        maxLines: 1, style: ui(size: 9.5, weight: FontWeight.w800, color: c)),
                  Text(
                    a.customerName,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: ui(size: 11.5, weight: FontWeight.w800, color: released ? p.textMuted : p.ink).copyWith(
                      decoration: released ? TextDecoration.lineThrough : null,
                    ),
                  ),
                  if (h >= 72 && services.isNotEmpty) ...[
                    const SizedBox(height: 4),
                    Text(services, maxLines: 2, overflow: TextOverflow.ellipsis,
                        style: ui(size: 10, weight: FontWeight.w600, color: p.textSecondary)),
                  ],
                  if (h >= 104) ...[
                    const Spacer(),
                    AppointmentStatusPill(status: a.status, dense: true),
                  ],
                ]),
              ),
            ),
          ]),
        );
      }),
    );
  }
}
