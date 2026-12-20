import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart';

import 'package:invo/shared/utils/components/haptics.dart';
import 'package:invo/shared/utils/components/theme/index.dart';

import '../../domain/models/appointment_models.dart';
import '../../logic/booking_plan.dart';
import 'appointment_widgets.dart';

/// Direction A, "Atelier Grid": one column per staff member, time down the
/// left, each booking a tinted block with a status stripe, and the red now-line.
///
/// Columns keep a readable minimum width: on a phone about 2½ fit and the grid
/// scrolls sideways (the staff heads and the time gutter stay put); on a tablet
/// they share the width. Tapping an empty stretch of a column asks to book that
/// staff member at that time.
///
/// Holding a card lifts it: sideways moves it to another employee, up or down to
/// another time. A swipe still scrolls, and letting go off the grid leaves it be.
class DayGrid extends StatefulWidget {
  const DayGrid({
    super.key,
    required this.date,
    required this.staff,
    required this.appointments,
    required this.now,
    required this.onOpen,
    this.onSlot,
    this.onMove,
    this.whyNotTo,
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

  /// Null when bookings may not be moved. [from] is the new start, in minutes of the day.
  final void Function(DayBlock block, CalendarStaff staff, int from)? onMove;

  /// Why a card cannot go there, or null.
  final String? Function(DayBlock block, int staffId, int from)? whyNotTo;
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

  /// A dragged start snaps to these minutes, and keeps its own until pulled
  /// [_holdTime] minutes from it.
  static const int _snap = 15;
  static const int _holdTime = 10;

  final _frameKey = GlobalKey();
  final _canvasKey = GlobalKey();
  _Drag? _drag;
  Timer? _edgeTimer;
  double _columnWidth = 0;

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
    // The held card went away under the finger (a refresh): nothing left to drop.
    final held = _drag?.block;
    if (held != null && (widget.onMove == null || !_allBlocks.any((b) => b.key == held.key))) _stopDrag();
  }

  @override
  void dispose() {
    _edgeTimer?.cancel();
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

  List<DayBlock> _blocksOf(int staffId) => [
        for (final a in widget.appointments)
          for (final t in a.stretchesOf(staffId)) DayBlock(day: DateUtils.dateOnly(widget.date), appointment: a, staffId: staffId, stretch: t),
      ];

  Iterable<DayBlock> get _allBlocks => widget.staff.expand((s) => _blocksOf(s.id));

  // ── Dragging a card ─────────────────────────────────────────────────────

  Offset _onCanvas(Offset global) => (_canvasKey.currentContext!.findRenderObject()! as RenderBox).globalToLocal(global);

  Rect get _frame {
    final box = _frameKey.currentContext!.findRenderObject()! as RenderBox;
    return box.localToGlobal(Offset.zero) & box.size;
  }

  void _startDrag(DayBlock block, Offset global) {
    Haptics.tap();
    setState(() => _drag = _Drag(block: block, start: global, startOnCanvas: _onCanvas(global), pointer: global));
    _edgeTimer = Timer.periodic(const Duration(milliseconds: 16), (_) => _edgeScroll());
  }

  /// Reads where the held card is: the column under the finger, and the time
  /// its pull up or down asks for.
  void _follow(Offset global) {
    final drag = _drag;
    if (drag == null) return;
    final at = _onCanvas(global);
    final over = _frame.contains(global) && at.dx >= 0 ? widget.staff.elementAtOrNull(at.dx ~/ _columnWidth) : null;
    final from = _startAt(drag.block, at.dy - drag.startOnCanvas.dy);
    final changed = over != null && (over.id != drag.block.staffId || from != drag.block.from);
    if (over?.id != drag.over?.id || from != drag.from) Haptics.tap();
    setState(() => _drag = drag.at(
          pointer: global,
          over: over,
          from: from,
          changed: changed,
          reason: changed ? widget.whyNotTo?.call(drag.block, over.id, from) : null,
        ));
  }

  int _startAt(DayBlock b, double pulled) {
    final minutes = pulled / _perMinute;
    if (minutes.abs() < _holdTime) return b.from;
    final (fromHour, toHour) = _range;
    final latest = (toHour * 60 - b.minutes) ~/ _snap * _snap;
    return math.max(fromHour * 60, math.min(latest, ((b.from + minutes) / _snap).round() * _snap));
  }

  /// Keeps scrolling while the card is held near an edge it was pulled towards.
  void _edgeScroll() {
    final drag = _drag;
    if (drag == null) return;
    final frame = _frame, at = drag.pointer, pulled = drag.pointer - drag.start;
    var moved = false;
    void by(ScrollController c, double step) {
      final to = (c.offset + step).clamp(0.0, c.position.maxScrollExtent);
      if (to == c.offset) return;
      c.jumpTo(to);
      moved = true;
    }

    if (pulled.dx > 12 && at.dx > frame.right - 48) by(_hBody, 8);
    if (pulled.dx < -12 && at.dx < frame.left + _gutter + 40) by(_hBody, -8);
    if (pulled.dy > 30 && at.dy > frame.bottom - 48) by(_vBody, 6);
    if (pulled.dy < -30 && at.dy < frame.top + _head + 40) by(_vBody, -6);
    if (moved) _follow(at);
  }

  void _drop() {
    final drag = _drag;
    if (drag == null) return;
    setState(_stopDrag);
    if (drag.changed && drag.reason == null) widget.onMove?.call(drag.block, drag.over!, drag.from);
  }

  void _stopDrag() {
    _edgeTimer?.cancel();
    _edgeTimer = null;
    _drag = null;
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
      _columnWidth = column;

      return Container(
        key: _frameKey,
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
                          key: _canvasKey,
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
                            if (_drag != null) ..._dragged(p, column, bodyHeight, fromHour),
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
    final target = _drag != null && _drag!.changed && _drag!.over?.id == s.id;
    return Container(
      width: width,
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 8),
      decoration: BoxDecoration(
        color: target ? (_drag!.reason == null ? p.tint : AstraPalette.danger.withValues(alpha: 0.08)) : null,
        border: Border(left: BorderSide(color: p.hairline)),
      ),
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
            for (final st in [AppointmentStatus.completed, AppointmentStatus.inProgress, AppointmentStatus.arrived, AppointmentStatus.confirmed, AppointmentStatus.pending])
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
            child: Text(hourText(h), style: ui(size: 10.5, weight: FontWeight.w700, color: p.textMuted)),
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

  List<Widget> _blocks(CalendarStaff s, int index, double column, int fromHour) => [
        for (final b in _blocksOf(s.id))
          Positioned(
            key: ValueKey('block-${b.key}'),
            left: index * column + 4,
            width: column - 8,
            top: _topOf(b.from, fromHour),
            height: _heightOf(b),
            child: GestureDetector(
              onTap: () => widget.onOpen(b.appointment),
              onLongPressStart: widget.onMove == null || !b.movable ? null : (d) => _startDrag(b, d.globalPosition),
              onLongPressMoveUpdate: widget.onMove == null || !b.movable ? null : (d) => _follow(d.globalPosition),
              onLongPressEnd: widget.onMove == null || !b.movable ? null : (_) => _drop(),
              onLongPressCancel: widget.onMove == null || !b.movable ? null : () => _drag == null ? null : setState(_stopDrag),
              child: Opacity(opacity: _drag?.block.key == b.key ? 0.35 : 1, child: _Block(block: b, from: b.from)),
            ),
          ),
      ];

  double _topOf(int minute, int fromHour) => ((minute - fromHour * 60) * _perMinute).clamp(0.0, double.infinity) + 1;
  double _heightOf(DayBlock b) => (b.minutes * _perMinute - 3).clamp(22.0, double.infinity);

  /// The lifted card where it would land, what it would be there, and the
  /// columns that cannot take it at that time greyed out.
  List<Widget> _dragged(AstraPalette p, double column, double height, int fromHour) {
    final drag = _drag!;
    final b = drag.block;
    final refused = drag.reason != null;
    final index = widget.staff.indexWhere((s) => s.id == (drag.over?.id ?? b.staffId));
    final top = _topOf(drag.from, fromHour);
    final label = drag.over == null
        ? 'Let go to leave it'
        : drag.reason ?? '${drag.over!.firstName} · ${clockRange(drag.from, drag.from + b.minutes)}';
    return [
      for (final (i, s) in widget.staff.indexed)
        if (s.id != b.staffId && widget.whyNotTo?.call(b, s.id, drag.from) != null)
          Positioned(
            left: i * column,
            width: column,
            top: 0,
            height: height,
            child: IgnorePointer(child: ColoredBox(color: p.canvas.withValues(alpha: 0.62))),
          ),
      Positioned(
        left: index * column + 4,
        width: column - 8,
        top: top,
        height: _heightOf(b),
        child: IgnorePointer(
          child: Container(
            foregroundDecoration: BoxDecoration(
              borderRadius: BorderRadius.circular(10),
              border: Border.all(color: refused ? AstraPalette.danger : p.primary, width: 1.8),
            ),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(10),
              boxShadow: [BoxShadow(color: Colors.black.withValues(alpha: 0.2), blurRadius: 16, offset: const Offset(0, 7))],
            ),
            child: _Block(block: b, from: drag.from),
          ),
        ),
      ),
      // Above the card, clear of the finger; under it when there is no room.
      Positioned(
        key: const ValueKey('drag-label'),
        left: index * column + 4,
        width: column - 8,
        top: top < 30 ? top + _heightOf(b) + 5 : top - 29,
        child: IgnorePointer(
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 5),
            decoration: BoxDecoration(color: refused ? AstraPalette.danger : p.ink, borderRadius: BorderRadius.circular(8)),
            child: FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(label, maxLines: 1, style: ui(size: 10.5, weight: FontWeight.w800, color: refused ? Colors.white : p.cardSolid)),
            ),
          ),
        ),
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
          child: FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(timeText(widget.now), style: ui(size: 10, weight: FontWeight.w800, color: Colors.white)),
          ),
        ),
      ),
    );
  }
}

/// A card being dragged: where it was taken, where the finger is, and the
/// employee and start it would get there.
class _Drag {
  _Drag({
    required this.block,
    required this.start,
    required this.startOnCanvas,
    required this.pointer,
    this.over,
    int? from,
    this.changed = false,
    this.reason,
  }) : from = from ?? block.from;

  final DayBlock block;
  final Offset start;
  final Offset startOnCanvas;
  final Offset pointer;

  /// Null off the grid: letting go there leaves the card where it was.
  final CalendarStaff? over;
  final int from;
  final bool changed;
  final String? reason;

  _Drag at({required Offset pointer, required CalendarStaff? over, required int from, required bool changed, String? reason}) => _Drag(
      block: block, start: start, startOnCanvas: startOnCanvas, pointer: pointer, over: over, from: from, changed: changed, reason: reason);
}

/// One booking in a staff column: time, client, and, when tall enough, the
/// services this person does and the status.
class _Block extends StatelessWidget {
  const _Block({required this.block, required this.from});

  final DayBlock block;

  /// The start it is drawn with; another than its own while it is dragged.
  final int from;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final a = block.appointment;
    final c = AppointmentStatus.color(a.status);
    final released = a.released;
    final services = block.stretch.lines.map((i) => i.name).join(' · ');
    return LayoutBuilder(builder: (context, box) {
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
                  Text(clockRange(from, from + block.minutes),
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
    });
  }
}
