import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:intl/intl.dart';

import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/widgets/astra_snack.dart';

import '../../domain/models/appointment_models.dart';
import '../../logic/appointment_cubit/appointment_cubit.dart';
import 'appointment_widgets.dart';

/// Opens [appointment] as a bottom sheet (held to a readable width on a tablet).
///
/// Status changes happen here and come back through [onChanged]; "Services"
/// and the pencil close the sheet and call [onAddServices] / [onEdit] so the
/// booking form can open.
Future<void> showAppointmentSheet(
  BuildContext context, {
  required SalonAppointment appointment,
  required CalendarDay day,
  required AppointmentCubit cubit,
  required ValueChanged<SalonAppointment> onChanged,
  required ValueChanged<SalonAppointment> onAddServices,
  required ValueChanged<SalonAppointment> onEdit,
}) =>
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      constraints: const BoxConstraints(maxWidth: 560),
      builder: (_) => _AppointmentSheet(
        appointment: appointment,
        day: day,
        cubit: cubit,
        onChanged: onChanged,
        onAddServices: onAddServices,
        onEdit: onEdit,
      ),
    );

class _AppointmentSheet extends StatefulWidget {
  const _AppointmentSheet({
    required this.appointment,
    required this.day,
    required this.cubit,
    required this.onChanged,
    required this.onAddServices,
    required this.onEdit,
  });

  final SalonAppointment appointment;
  final CalendarDay day;
  final AppointmentCubit cubit;
  final ValueChanged<SalonAppointment> onChanged;
  final ValueChanged<SalonAppointment> onAddServices;
  final ValueChanged<SalonAppointment> onEdit;

  @override
  State<_AppointmentSheet> createState() => _AppointmentSheetState();
}

class _AppointmentSheetState extends State<_AppointmentSheet> {
  late SalonAppointment _a = widget.appointment;
  bool _busy = false;

  Future<void> _setStatus(String status) async {
    if (_busy || status == _a.status) return;
    final snack = AstraSnack.capture(context);
    setState(() => _busy = true);
    final updated = await widget.cubit.updateStatus(_a.id, status);
    if (!mounted) return;
    setState(() => _busy = false);
    if (updated == null) {
      snack.error(widget.cubit.state.errorMessage ?? 'Could not change the status.');
      return;
    }
    setState(() => _a = updated);
    widget.onChanged(updated);
    snack.success('Marked as ${AppointmentStatus.label(status).toLowerCase()}.');
  }

  Future<void> _more() async {
    final p = context.astra;
    final picked = await showModalBottomSheet<String>(
      context: context,
      backgroundColor: Colors.transparent,
      constraints: const BoxConstraints(maxWidth: 560),
      builder: (ctx) => Container(
        decoration: appointmentSheetDecoration(ctx),
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
        child: SafeArea(
          top: false,
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            const SheetGrab(),
            Padding(
              padding: const EdgeInsets.fromLTRB(4, 2, 4, 10),
              child: Text('Change status', style: serif(size: 19, color: p.ink)),
            ),
            for (final s in AppointmentStatus.all)
              GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: () => Navigator.pop(ctx, s),
                child: Container(
                  margin: const EdgeInsets.only(bottom: 7),
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(color: s == _a.status ? AppointmentStatus.color(s) : p.hairline, width: s == _a.status ? 1.6 : 1),
                  ),
                  child: Row(children: [
                    Container(width: 10, height: 10, decoration: BoxDecoration(color: AppointmentStatus.color(s), shape: BoxShape.circle)),
                    const SizedBox(width: 12),
                    Expanded(child: Text(AppointmentStatus.label(s), style: ui(size: 13.5, weight: FontWeight.w700, color: p.ink))),
                    if (s == _a.status) Icon(Icons.check_rounded, size: 18, color: AppointmentStatus.color(s)),
                  ]),
                ),
              ),
          ]),
        ),
      ),
    );
    if (picked != null) await _setStatus(picked);
  }

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final c = AppointmentStatus.color(_a.status);
    final next = AppointmentStatus.next(_a.status);
    final canEdit = widget.day.canEdit;
    final canAdd = canEdit && !_a.released && _a.status != AppointmentStatus.completed;
    // Rewriting it needs each service's time, which an older server does not send.
    final canRewrite = canEdit && !widget.day.staffScoped && _a.timed && _a.status != AppointmentStatus.completed;
    final total = _a.total;
    final staff = <int, (String, List<String>)>{};
    for (final i in _a.items) {
      final entry = staff[i.employeeId] ?? (i.employee, <String>[]);
      entry.$2.add(i.name);
      staff[i.employeeId] = entry;
    }

    return Container(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.88),
      decoration: appointmentSheetDecoration(context),
      clipBehavior: Clip.antiAlias,
      child: SafeArea(
        top: false,
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Container(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: [Color.alphaBlend(c.withValues(alpha: 0.13), p.cardSolid), p.cardSolid],
              ),
            ),
            padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const SheetGrab(),
              Row(children: [
                AppointmentStatusPill(status: _a.status),
                const Spacer(),
                if (canRewrite) ...[
                  _RoundButton(
                    key: const ValueKey('edit-appointment'),
                    icon: Icons.edit_outlined,
                    onTap: () {
                      if (_busy) return;
                      Navigator.pop(context);
                      widget.onEdit(_a);
                    },
                  ),
                  const SizedBox(width: 8),
                ],
                _RoundButton(icon: Icons.close_rounded, onTap: () => Navigator.pop(context)),
              ]),
              const SizedBox(height: 8),
              Text(timeRangeText(_a.start, _a.end), style: serif(size: 30, color: p.ink)),
              const SizedBox(height: 2),
              Text('${DateFormat('EEEE d MMMM').format(_a.start)} · ${spanLabel(_a.minutes)}',
                  style: ui(size: 12, weight: FontWeight.w600, color: p.textSecondary)),
              const SizedBox(height: 10),
              Wrap(spacing: 6, runSpacing: 6, children: [
                for (final e in staff.entries)
                  Container(
                    padding: const EdgeInsets.fromLTRB(6, 6, 10, 6),
                    decoration: BoxDecoration(
                      color: p.canvas,
                      borderRadius: BorderRadius.circular(13),
                      border: Border.all(color: p.hairline),
                    ),
                    child: Row(mainAxisSize: MainAxisSize.min, children: [
                      StaffAvatar(name: e.value.$1, color: staffColor(e.key), size: 26),
                      const SizedBox(width: 7),
                      Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text(e.value.$1.split(' ').first, style: ui(size: 11.5, weight: FontWeight.w800, color: p.ink)),
                        Text(e.value.$2.join(' · '), style: ui(size: 10, weight: FontWeight.w600, color: p.textMuted)),
                      ]),
                    ]),
                  ),
              ]),
            ]),
          ),
          Flexible(
            child: SingleChildScrollView(
              padding: const EdgeInsets.fromLTRB(18, 0, 18, 6),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                if (_a.checkedInAt != null) ...[
                  _section(p, 'Visit'),
                  ..._visit(p),
                ],
                _section(p, 'Client'),
                Row(children: [
                  StaffAvatar(name: _a.customerName, size: 38),
                  const SizedBox(width: 11),
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(_a.customerName, style: ui(size: 14, weight: FontWeight.w800, color: p.ink)),
                      const SizedBox(height: 2),
                      if (widget.day.staffScoped)
                        Row(children: [
                          Icon(Icons.lock_outline_rounded, size: 12, color: p.textMuted),
                          const SizedBox(width: 4),
                          Text('Contact hidden', style: ui(size: 11, weight: FontWeight.w600, color: p.textMuted)),
                        ])
                      else
                        Text(_a.customerMobile ?? 'No phone number',
                            style: ui(size: 12, weight: FontWeight.w700, color: p.textSecondary)),
                    ]),
                  ),
                  if (_a.customerMobile != null)
                    _RoundButton(
                      icon: Icons.copy_rounded,
                      onTap: () {
                        Clipboard.setData(ClipboardData(text: _a.customerMobile!));
                        AstraSnack.success(context, 'Phone number copied.');
                      },
                    ),
                ]),
                _section(p, 'Services'),
                for (final i in _a.items)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 5),
                    child: Row(children: [
                      Container(
                        width: 30,
                        height: 30,
                        alignment: Alignment.center,
                        decoration: BoxDecoration(color: p.tint, borderRadius: BorderRadius.circular(9)),
                        child: Icon(Icons.content_cut_rounded, size: 16, color: p.primary),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Text(i.name, style: ui(size: 12.5, weight: FontWeight.w700, color: p.ink)),
                          Text('${i.employee} · ${i.minutes} min', style: ui(size: 10.5, weight: FontWeight.w600, color: p.textMuted)),
                        ]),
                      ),
                      Text(i.timeLabel, style: ui(size: 11, weight: FontWeight.w600, color: p.textMuted)),
                      if (i.price != null) ...[
                        const SizedBox(width: 14),
                        SizedBox(
                          width: 72,
                          child: Text(Money.plain(i.price), textAlign: TextAlign.right,
                              style: ui(size: 12.5, weight: FontWeight.w800, color: p.ink)),
                        ),
                      ],
                    ]),
                  ),
                if (total != null)
                  Container(
                    margin: const EdgeInsets.only(top: 6),
                    padding: const EdgeInsets.only(top: 8),
                    decoration: BoxDecoration(border: Border(top: BorderSide(color: p.hairline))),
                    child: Row(children: [
                      Expanded(child: Text('Total', style: ui(size: 13, weight: FontWeight.w800, color: p.ink))),
                      Text(Money.of(total), style: ui(size: 13, weight: FontWeight.w800, color: p.ink)),
                    ]),
                  ),
                if (_a.notes.isNotEmpty) ...[
                  _section(p, 'Notes'),
                  Text(_a.notes, style: ui(size: 12, weight: FontWeight.w600, color: p.textSecondary, height: 1.4)),
                ],
                const SizedBox(height: 8),
              ]),
            ),
          ),
          if (canEdit)
            Padding(
              padding: const EdgeInsets.fromLTRB(18, 8, 18, 14),
              child: Row(children: [
                _GhostButton(icon: Icons.more_horiz_rounded, onTap: _busy ? null : _more),
                if (canAdd) ...[
                  const SizedBox(width: 8),
                  _GhostButton(
                    icon: Icons.add_rounded,
                    label: 'Services',
                    onTap: _busy
                        ? null
                        : () {
                            Navigator.pop(context);
                            widget.onAddServices(_a);
                          },
                  ),
                ],
                const SizedBox(width: 8),
                Expanded(
                  child: next == null
                      ? const SizedBox.shrink()
                      : _PrimaryButton(
                          label: AppointmentStatus.nextAction(_a.status),
                          icon: AppointmentStatus.nextIcon(_a.status),
                          color: AppointmentStatus.color(next),
                          busy: _busy,
                          onTap: () => _setStatus(next),
                        ),
                ),
              ]),
            ),
        ]),
      ),
    );
  }

  /// When the client checked in (against the booked time) and when the service started (after how long a wait).
  List<Widget> _visit(AstraPalette p) {
    Widget row(String status, IconData icon, String label, String note, DateTime at) {
      final c = AppointmentStatus.color(status);
      return Container(
        margin: const EdgeInsets.only(bottom: 6),
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
        decoration: BoxDecoration(
          color: c.withValues(alpha: 0.07),
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: c.withValues(alpha: 0.25)),
        ),
        child: Row(children: [
          Icon(icon, size: 17, color: c),
          const SizedBox(width: 10),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(label, style: ui(size: 12.5, weight: FontWeight.w800, color: p.ink)),
              Text(note, style: ui(size: 10.5, weight: FontWeight.w600, color: p.textMuted)),
            ]),
          ),
          Text(timeText(at), style: ui(size: 12.5, weight: FontWeight.w800, color: c)),
        ]),
      );
    }

    final arrived = _a.checkedInAt!, started = _a.startedAt;
    final late = arrived.difference(_a.start).inMinutes;
    return [
      row(AppointmentStatus.arrived, Icons.login_rounded, 'Checked in',
          late == 0 ? 'on time' : '${spanLabel(late.abs())} ${late > 0 ? 'late' : 'early'}', arrived),
      if (started != null)
        row(AppointmentStatus.inProgress, Icons.play_arrow_rounded, 'Service started',
            started.difference(arrived).inMinutes > 0 ? 'waited ${spanLabel(started.difference(arrived).inMinutes)}' : 'no wait', started),
    ];
  }

  Widget _section(AstraPalette p, String title) => Container(
        margin: const EdgeInsets.only(top: 12),
        padding: const EdgeInsets.only(top: 11, bottom: 8),
        decoration: BoxDecoration(border: Border(top: BorderSide(color: p.hairline))),
        child: Text(title.toUpperCase(), style: ui(size: 9.5, weight: FontWeight.w800, color: p.textMuted, letterSpacing: 1)),
      );
}

class _RoundButton extends StatelessWidget {
  const _RoundButton({super.key, required this.icon, required this.onTap});

  final IconData icon;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return GestureDetector(
      onTap: onTap,
      child: Container(
        width: 36,
        height: 36,
        decoration: BoxDecoration(color: p.canvas, borderRadius: BorderRadius.circular(12), border: Border.all(color: p.hairline)),
        child: Icon(icon, size: 17, color: p.textSecondary),
      ),
    );
  }
}

class _GhostButton extends StatelessWidget {
  const _GhostButton({required this.icon, this.label, required this.onTap});

  final IconData icon;
  final String? label;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return GestureDetector(
      onTap: onTap,
      child: Container(
        height: 48,
        padding: EdgeInsets.symmetric(horizontal: label == null ? 14 : 14),
        decoration: BoxDecoration(color: p.canvas, borderRadius: BorderRadius.circular(15), border: Border.all(color: p.hairline)),
        child: Row(mainAxisSize: MainAxisSize.min, children: [
          Icon(icon, size: 18, color: p.textSecondary),
          if (label != null) ...[
            const SizedBox(width: 6),
            Text(label!, style: ui(size: 12.5, weight: FontWeight.w800, color: p.textSecondary)),
          ],
        ]),
      ),
    );
  }
}

class _PrimaryButton extends StatelessWidget {
  const _PrimaryButton({required this.label, required this.icon, required this.color, required this.busy, required this.onTap});

  final String label;
  final IconData icon;
  final Color color;
  final bool busy;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => GestureDetector(
        onTap: busy ? null : onTap,
        child: Container(
          height: 48,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: color,
            borderRadius: BorderRadius.circular(15),
            boxShadow: [BoxShadow(color: color.withValues(alpha: 0.35), blurRadius: 18, offset: const Offset(0, 8))],
          ),
          child: busy
              ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4, color: Colors.white))
              : Row(mainAxisSize: MainAxisSize.min, children: [
                  Icon(icon, size: 18, color: Colors.white),
                  const SizedBox(width: 7),
                  Flexible(
                    child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis,
                        style: ui(size: 13.5, weight: FontWeight.w800, color: Colors.white)),
                  ),
                ]),
        ),
      );
}
