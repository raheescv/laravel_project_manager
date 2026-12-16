import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';

import 'package:invo/features/auth/logic/auth_cubit/auth_cubit.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/domain/helpers/responsive.dart';
import 'package:invo/shared/logic/branch_cubit/branch_cubit.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/utils/local_storage/local_storage_service.dart';
import 'package:invo/shared/widgets/astra_snack.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';
import 'package:invo/shared/widgets/tablet_widgets.dart';

import '../../domain/models/appointment_models.dart';
import '../../logic/appointment_cubit/appointment_cubit.dart';
import '../../logic/booking_plan.dart';
import '../../widgets/v3/appointment_sheet.dart';
import '../../widgets/v3/appointment_widgets.dart';
import '../../widgets/v3/calendar_settings_sheet.dart';
import '../../widgets/v3/day_grid.dart';
import '../../widgets/v3/staff_agenda.dart';
import '../../widgets/v3/staff_period_views.dart';
import 'booking_screen.dart';

/// The salon appointment calendar — direction A, "Atelier Grid".
///
/// An admin (or anyone with `appointment.view all`) gets one column per staff
/// member with every booking colour-coded: blue Booked, green Confirmed, orange
/// Finished. A plain employee gets "My appointments" instead: their own day,
/// no phone numbers, no prices — the server sends nothing more.
///
/// Phone: the week strip rides in the header, the grid scrolls sideways, and
/// the Summary (month, up next, service totals) opens as a sheet. Tablet: every
/// column fits, and the Summary stays docked on the right until folded away.
///
/// "My appointments" also switches Day · Week · Month (direction C, "Load
/// map"): a week as one lane per day, a month as a heat calendar of hours
/// booked beside the picked day's list.
class AppointmentsScreen extends StatefulWidget {
  const AppointmentsScreen({super.key});

  @override
  State<AppointmentsScreen> createState() => _AppointmentsScreenState();
}

class _AppointmentsScreenState extends State<AppointmentsScreen> {
  final _cubit = AppointmentCubit();

  CalendarDay? _day;
  DateTime? _date;
  DateTime? _month;
  bool _loading = true;
  String? _error;
  int _req = 0;
  int? _advancing;
  bool _summaryOpen = true;
  StaffSpan _span = StaffSpan.day;
  final Set<String> _hidden = {...AppointmentStatus.released};
  StreamSubscription<int>? _branchSub;

  /// Who may do each service, to show where a held card can go. Until they are
  /// in, or when they cannot be had, the server refuses a wrong move.
  List<SalonService>? _services;
  bool _moving = false;

  LocalStorageService get _storage => serviceLocator<LocalStorageService>();
  String? get _userId => context.read<AuthCubit>().user?.id;

  @override
  void initState() {
    super.initState();
    AppointmentClock.twelveHour = _storage.appointmentCalendarFor(_userId)['twelve_hour'] == true;
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
    _branchSub = context.read<BranchCubit>().onBranchChanged.listen((_) {
      if (mounted) _load();
    });
  }

  @override
  void dispose() {
    unawaited(_cubit.close());
    _branchSub?.cancel();
    super.dispose();
  }

  /// Loads [_date] (today, the server's, on the first call).
  Future<void> _load() async {
    final req = ++_req;
    setState(() {
      _loading = true;
      _error = null;
    });
    final date = _date ?? DateUtils.dateOnly(DateTime.now());
    final (from, to) = _range(date);
    final day = await _cubit.calendar(from: from, to: to, month: _span == StaffSpan.month ? date : (_month ?? date));
    if (!mounted || req != _req) return;
    // The first load opens on the branch's today, not the device's.
    if (day != null && _date == null && !DateUtils.isSameDay(day.today, date)) {
      _date = day.today;
      _month = day.today;
      return _load();
    }
    setState(() {
      _loading = false;
      if (day == null) {
        _error = _cubit.state.errorMessage ?? 'Could not load the appointments.';
        return;
      }
      _date = date;
      _day = day;
    });
    if (day != null && _services == null && _canMove(day)) _services = await _cubit.services();
  }

  bool _canMove(CalendarDay day) => day.canEdit && !day.staffScoped;

  Future<void> _settings() async {
    final picked = await showCalendarSettings(context);
    if (picked == null || !mounted) return;
    setState(() => AppointmentClock.twelveHour = picked);
    unawaited(_storage.setAppointmentCalendarFor(_userId, {'twelve_hour': picked}));
  }

  /// The days the current span loads around [date].
  (DateTime, DateTime) _range(DateTime date) {
    switch (_span) {
      case StaffSpan.day:
        return (date, date);
      case StaffSpan.week:
        final start = weekStartOf(date);
        return (start, DateUtils.addDaysToDate(start, 6));
      case StaffSpan.month:
        return (DateTime(date.year, date.month), DateTime(date.year, date.month, DateUtils.getDaysInMonth(date.year, date.month)));
    }
  }

  void _setSpan(StaffSpan s) {
    if (s == _span) return;
    setState(() => _span = s);
    _load();
  }

  /// A week or a month back ([dir] -1) or on (+1). A month opens on its first
  /// day, or on today when it is this month.
  void _step(int dir) {
    final date = _date;
    if (date == null) return;
    final today = _day?.today ?? DateUtils.dateOnly(DateTime.now());
    final next = _span == StaffSpan.week
        ? DateUtils.addDaysToDate(date, 7 * dir)
        : DateTime(date.year, date.month + dir);
    setState(() {
      _date = _span == StaffSpan.month && next.year == today.year && next.month == today.month ? today : next;
      _month = _date;
    });
    _load();
  }

  /// From a week lane or the month's picked day straight into its Day view.
  void _openDay(DateTime d) {
    setState(() {
      _span = StaffSpan.day;
      _date = DateUtils.dateOnly(d);
      _month = _date;
    });
    _load();
  }

  String get _periodLabel {
    final date = _date;
    if (date == null) return '';
    if (_span == StaffSpan.month) return DateFormat('MMMM y').format(date);
    final start = weekStartOf(date), end = DateUtils.addDaysToDate(start, 6);
    return start.month == end.month
        ? '${start.day} – ${DateFormat('d MMM').format(end)}'
        : '${DateFormat('d MMM').format(start)} – ${DateFormat('d MMM').format(end)}';
  }

  bool get _staffPeriod => (_day?.staffScoped ?? false) && _span != StaffSpan.day;

  /// The bookings of the span on show.
  List<SalonAppointment> get _periodAppointments {
    final date = _date, day = _day;
    if (date == null || day == null) return const [];
    final (from, to) = _range(date);
    final end = DateUtils.addDaysToDate(to, 1);
    return [for (final a in day.appointments) if (!a.start.isBefore(from) && a.start.isBefore(end)) a];
  }

  void _select(DateTime d) {
    setState(() {
      _date = DateUtils.dateOnly(d);
      _month = _date;
    });
    _load();
  }

  void _showMonth(DateTime m) {
    setState(() => _month = DateTime(m.year, m.month));
    _load();
  }

  void _toggleStatus(String s) => setState(() {
        final keys = s == AppointmentStatus.cancelled ? AppointmentStatus.released : {s};
        if (_hidden.contains(s)) {
          _hidden.removeAll(keys);
        } else {
          _hidden.addAll(keys);
        }
      });

  void _replace(SalonAppointment a) {
    final day = _day;
    if (day == null) return;
    setState(() => _day = day.withAppointment(a));
  }

  Future<void> _open(SalonAppointment a) async {
    final day = _day;
    if (day == null) return;
    await showAppointmentSheet(
      context,
      appointment: a,
      day: day,
      cubit: _cubit,
      onChanged: _replace,
      onAddServices: (a) => _change(a, BookingMode.add),
      onEdit: (a) => _change(a, BookingMode.edit),
    );
  }

  Future<void> _change(SalonAppointment a, BookingMode mode) async {
    final day = _day;
    if (day == null) return;
    final saved = await BookingScreen.open(context, day: day, date: _date!, appointment: a, mode: mode);
    if (!mounted || saved == null) return;
    _show(saved);
  }

  /// Brings a saved booking on screen, going to its day when it lies elsewhere.
  void _show(SalonAppointment saved) {
    if (!_staffPeriod && !DateUtils.isSameDay(saved.start, _date)) {
      _select(saved.start);
      return;
    }
    if (!_staffPeriod) _replace(saved);
    unawaited(_load());
  }

  /// Saves a dragged card: only its services change employee and time. The
  /// appointment is read again first, so a calendar left open cannot undo a
  /// colleague's change.
  Future<void> _move(DayBlock block, CalendarStaff staff, int from) async {
    if (_moving) return;
    final snack = AstraSnack.capture(context);
    setState(() => _moving = true);
    _replace(block.movedTo(block.appointment, staff: staff, from: from));
    final fresh = (await _cubit.calendar(from: block.day, to: block.day))?.appointments.where((a) => a.id == block.appointment.id).firstOrNull;
    final failed = _cubit.state.failed;
    final unchanged = block.unchangedIn(fresh) && fresh!.status == block.appointment.status;
    final saved = unchanged ? await _cubit.update(fresh.id, BookingDraft.of(block.movedTo(fresh, staff: staff, from: from))) : null;
    if (!mounted) return;
    setState(() => _moving = false);
    if (saved == null) {
      snack.error(failed || unchanged
          ? _cubit.state.errorMessage ?? 'Could not move the booking.'
          : 'This appointment was changed by someone else. Please check it and try again.');
      unawaited(_load());
      return;
    }
    _replace(saved);
    final to = [
      if (staff.id != block.staffId) staff.name,
      if (from != block.from) clockRange(from, from + block.minutes),
    ].join(', ');
    snack.success('${block.appointment.customerName} moved to $to.');
  }

  Widget _grid(CalendarDay day, {double minColumn = 132, double hourHeight = 64}) => DayGrid(
        date: _date!,
        staff: day.staff,
        appointments: _shown,
        now: day.now,
        onOpen: _open,
        onSlot: day.canCreate ? (s, t) => _book(staff: s, start: t) : null,
        onMove: _canMove(day) && !_moving ? _move : null,
        whyNotTo: (block, staffId, from) => block.whyNotTo(day, _services ?? const [], staffId: staffId, from: from),
        minColumn: minColumn,
        hourHeight: hourHeight,
      );

  Future<void> _book({CalendarStaff? staff, DateTime? start}) async {
    final day = _day;
    if (day == null || !day.canCreate) return;
    final saved = await BookingScreen.open(context, day: day, date: _date!, staffId: staff?.id, start: start);
    if (!mounted || saved == null) return;
    _show(saved);
  }

  Future<void> _advance(SalonAppointment a) async {
    final next = AppointmentStatus.next(a.status);
    if (next == null || _advancing != null) return;
    final snack = AstraSnack.capture(context);
    setState(() => _advancing = a.id);
    final updated = await _cubit.updateStatus(a.id, next);
    if (!mounted) return;
    setState(() => _advancing = null);
    if (updated == null) {
      snack.error(_cubit.state.errorMessage ?? 'Could not change the status.');
      return;
    }
    _replace(updated);
    snack.success('Marked as ${AppointmentStatus.label(next).toLowerCase()}.');
  }

  List<SalonAppointment> get _shown =>
      (_day?.appointments ?? const <SalonAppointment>[]).where((a) => !_hidden.contains(a.status)).toList();

  Map<String, int> get _counts {
    final out = <String, int>{};
    for (final a in _day?.appointments ?? const <SalonAppointment>[]) {
      out[a.status] = (out[a.status] ?? 0) + 1;
    }
    return out;
  }

  String get _subtitle {
    final date = _date;
    final branch = _day?.branchName ?? '';
    if (date == null) return 'Loading…';
    final when = !_staffPeriod
        ? DateFormat('EEEE, d MMMM').format(date)
        : (_span == StaffSpan.week ? 'Week of ${DateFormat('d MMMM').format(weekStartOf(date))}' : DateFormat('MMMM y').format(date));
    return [when, if (branch.isNotEmpty) branch].join(' · ');
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: Colors.transparent,
        body: AstraBackground(child: context.isTablet ? _tablet() : _phone()),
        floatingActionButton: !context.isTablet && (_day?.canCreate ?? false)
            ? FloatingActionButton.extended(
                onPressed: () => _book(),
                backgroundColor: context.astra.primary,
                foregroundColor: Colors.white,
                icon: const Icon(Icons.add_rounded),
                label: Text('New booking', style: ui(size: 13.5, weight: FontWeight.w800, color: Colors.white)),
              )
            : null,
      );

  // ── Phone ────────────────────────────────────────────────────────────────

  Widget _phone() {
    final day = _day;
    final staff = day?.staffScoped ?? false;
    return Column(children: [
      EmeraldHeader(
        title: staff ? 'My appointments' : 'Appointments',
        subtitle: _subtitle,
        leading: context.canPop() ? HeaderIconButton(icon: Icons.arrow_back_ios_new, onTap: () => context.pop()) : null,
        trailing: day == null
            ? null
            : Row(mainAxisSize: MainAxisSize.min, children: [
                HeaderIconButton(key: const ValueKey('calendar-settings'), icon: Icons.settings_outlined, onTap: _settings),
                if (!_staffPeriod) ...[const SizedBox(width: 8), _summaryButton(onTap: _openSummarySheet)],
              ]),
        bottom: _date == null
            ? null
            : Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                if (staff) ...[
                  Center(child: StaffSpanSwitch(value: _span, onChanged: _setSpan, onDark: true)),
                  const SizedBox(height: 8),
                ],
                if (_staffPeriod)
                  Center(child: PeriodNav(label: _periodLabel, onPrev: () => _step(-1), onNext: () => _step(1), onDark: true))
                else
                  WeekStrip(
                    selected: _date!,
                    today: day?.today ?? DateUtils.dateOnly(DateTime.now()),
                    busyDays: day?.busyDays ?? const {},
                    onSelect: _select,
                    onDark: true,
                  ),
              ]),
      ),
      if (!staff && day != null)
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
          child: StatusLegend(counts: _counts, hidden: _hidden, onToggle: _toggleStatus),
        ),
      Expanded(
        child: _body(
          grid: (day) => Padding(
            padding: const EdgeInsets.fromLTRB(12, 10, 12, 0),
            child: _grid(day),
          ),
          agenda: (day) => RefreshIndicator(
            onRefresh: _load,
            child: _staffPeriod
                ? _periodView(day, padding: const EdgeInsets.fromLTRB(12, 12, 12, 120))
                : StaffAgenda(day: day.onlyOn(_date!), date: _date!, busyId: _advancing, onOpen: _open, onAdvance: _advance),
          ),
        ),
      ),
    ]);
  }

  /// Week lanes or the month heat calendar, with the span's counts on top.
  Widget _periodView(CalendarDay day, {required EdgeInsets padding}) {
    final tablet = context.isTablet;
    final list = _periodAppointments;
    final kpis = StaffPeriodKpis(appointments: list, showHours: tablet);
    if (_span == StaffSpan.week) {
      return ListView(padding: padding, children: [
        kpis,
        const SizedBox(height: 12),
        StaffWeekLanes(
          start: weekStartOf(_date!),
          appointments: list,
          today: day.today,
          now: day.now,
          onOpen: _open,
          onDay: _openDay,
          compact: !tablet,
        ),
      ]);
    }
    final heat = StaffMonthHeat(
      month: _date!,
      appointments: list,
      today: day.today,
      selected: _date!,
      onSelect: (d) => setState(() => _date = d),
      compact: !tablet,
    );
    final picked = StaffDayList(date: _date!, appointments: list, today: day.today, onOpen: _open, onOpenDay: () => _openDay(_date!));
    if (!tablet) {
      return ListView(padding: padding, children: [kpis, const SizedBox(height: 12), heat, const SizedBox(height: 14), picked]);
    }
    return ListView(padding: padding, children: [
      kpis,
      const SizedBox(height: 14),
      Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Expanded(flex: 3, child: heat),
        const SizedBox(width: 16),
        Expanded(
          flex: 2,
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            picked,
            const SizedBox(height: 14),
            ServicesTodayCard(appointments: [for (final a in list) if (!a.released) a], title: 'My services this month'),
          ]),
        ),
      ]),
    ]);
  }

  Widget _summaryButton({required VoidCallback onTap, bool tablet = false}) {
    final p = context.astra;
    final button = tablet
        ? TabletIconButton(icon: Icons.insights_rounded, tooltip: _summaryOpen ? 'Fold the summary away' : 'Show the summary', onTap: onTap)
        : HeaderIconButton(icon: Icons.insights_rounded, gold: true, onTap: onTap);
    return Stack(clipBehavior: Clip.none, children: [
      button,
      if (!tablet || !_summaryOpen)
        Positioned(
          right: -1,
          top: -1,
          child: Container(width: 9, height: 9, decoration: BoxDecoration(color: p.accent, shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 1.5))),
        ),
    ]);
  }

  Future<void> _openSummarySheet() async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Container(
        constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(ctx).height * 0.85),
        decoration: appointmentSheetDecoration(ctx),
        child: SafeArea(
          top: false,
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 20),
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              const SheetGrab(),
              Padding(
                padding: const EdgeInsets.fromLTRB(2, 0, 2, 10),
                child: Text('Summary', style: serif(size: 20, color: ctx.astra.ink)),
              ),
              ..._summaryCards(onPick: (d) {
                Navigator.pop(ctx);
                _select(d);
              }, onOpen: (a) {
                Navigator.pop(ctx);
                _open(a);
              }),
            ]),
          ),
        ),
      ),
    );
  }

  List<Widget> _summaryCards({required ValueChanged<DateTime> onPick, required ValueChanged<SalonAppointment> onOpen}) {
    final loaded = _day;
    if (loaded == null || _date == null) return const [];
    final day = loaded.onlyOn(_date!);
    return [
      MiniMonth(
        month: _month ?? _date!,
        selected: _date!,
        today: day.today,
        busyDays: day.busyDays,
        onSelect: onPick,
        onMonth: _showMonth,
      ),
      const SizedBox(height: 10),
      UpNextCard(day: day, date: _date!, onOpen: onOpen),
      const SizedBox(height: 10),
      ServicesTodayCard(appointments: day.appointments, title: day.staffScoped ? 'My services' : 'Services today'),
    ];
  }

  // ── Tablet ───────────────────────────────────────────────────────────────

  Widget _tablet() {
    final p = context.astra;
    final day = _day;
    final staff = day?.staffScoped ?? false;
    return SafeArea(
      bottom: false,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        // The head spans the page, over the summary pane too, so nothing in it
        // moves between Day, Week and Month: the switch is pinned at the right,
        // the date navigator keeps one width (the week strip's), and the
        // summary button keeps its place even where it has nothing to open.
        Padding(
          padding: const EdgeInsets.fromLTRB(22, 14, 18, 8),
          child: LayoutBuilder(builder: (context, box) {
            const navWidth = 380.0;
            final inline = box.maxWidth >= 1000;
            final Widget? nav = _date == null
                ? null
                : _staffPeriod
                    ? PeriodNav(label: _periodLabel, onPrev: () => _step(-1), onNext: () => _step(1), expand: true)
                    : WeekStrip(
                        selected: _date!,
                        today: day?.today ?? DateUtils.dateOnly(DateTime.now()),
                        busyDays: day?.busyDays ?? const {},
                        onSelect: _select,
                      );
            final head = Row(children: [
              if (context.canPop()) ...[
                TabletIconButton(icon: Icons.chevron_left, tooltip: 'Back', onTap: () => context.pop()),
                const SizedBox(width: 10),
              ],
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(staff ? 'My appointments' : 'Appointments',
                      maxLines: 1, overflow: TextOverflow.ellipsis, style: serif(size: 26, color: p.ink)),
                  Text(_subtitle, maxLines: 1, overflow: TextOverflow.ellipsis,
                      style: ui(size: 11.5, weight: FontWeight.w600, color: p.textMuted)),
                ]),
              ),
              if (inline && nav != null) ...[SizedBox(width: navWidth, child: nav), const SizedBox(width: 12)],
              if (day != null) ...[
                TabletIconButton(
                    key: const ValueKey('calendar-settings'), icon: Icons.settings_outlined, tooltip: 'Calendar settings', onTap: _settings),
                const SizedBox(width: 8),
                Visibility(
                  visible: !_staffPeriod,
                  maintainSize: true,
                  maintainAnimation: true,
                  maintainState: true,
                  child: _summaryButton(tablet: true, onTap: () => setState(() => _summaryOpen = !_summaryOpen)),
                ),
              ],
              if (day?.canCreate ?? false) ...[
                const SizedBox(width: 8),
                TabletActionButton(label: 'New booking', icon: Icons.add, primary: true, onTap: () => _book()),
              ],
              if (staff) ...[
                const SizedBox(width: 12),
                StaffSpanSwitch(value: _span, onChanged: _setSpan),
              ],
            ]);
            if (inline || nav == null) return head;
            // Narrow (portrait): the navigator takes its own line, right under the switch.
            return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              head,
              const SizedBox(height: 10),
              Align(alignment: Alignment.centerRight, child: SizedBox(width: navWidth, child: nav)),
            ]);
          }),
        ),
        Expanded(
          child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                if (!staff && day != null)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(22, 0, 18, 10),
                    child: StatusLegend(
                      counts: _counts,
                      hidden: _hidden,
                      onToggle: _toggleStatus,
                      trailing: Text(
                        [if (day.canCreate) 'Tap an empty slot to book it', if (_canMove(day)) 'Hold a booking to move it'].join(' · '),
                        style: ui(size: 11, weight: FontWeight.w600, color: p.textMuted),
                      ),
                    ),
                  ),
                Expanded(
                  child: _body(
                    grid: (day) => Padding(
                      padding: const EdgeInsets.fromLTRB(18, 0, 18, 18),
                      child: _grid(day, minColumn: 120, hourHeight: 60),
                    ),
                    agenda: (day) => RefreshIndicator(
                      onRefresh: _load,
                      child: _staffPeriod
                          ? _periodView(day, padding: const EdgeInsets.fromLTRB(22, 6, 22, 40))
                          : Align(
                        alignment: Alignment.topLeft,
                        child: ConstrainedBox(
                          constraints: const BoxConstraints(maxWidth: 760),
                          child: StaffAgenda(
                            day: day.onlyOn(_date!),
                            date: _date!,
                            busyId: _advancing,
                            onOpen: _open,
                            onAdvance: _advance,
                            padding: const EdgeInsets.fromLTRB(22, 6, 22, 40),
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
              ]),
            ),
            if (day != null && _summaryOpen && !_staffPeriod)
              TabletPane(
                width: 300,
                edge: PaneEdge.left,
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(14, 16, 14, 24),
                  children: _summaryCards(onPick: _select, onOpen: _open),
                ),
              ),
          ]),
        ),
      ]),
    );
  }

  // ── Shared ───────────────────────────────────────────────────────────────

  Widget _body({required Widget Function(CalendarDay) grid, required Widget Function(CalendarDay) agenda}) {
    final day = _day;
    if (day == null) {
      if (_loading) return const Center(child: CircularProgressIndicator());
      return Center(
        child: EmptyState(
          icon: Icons.wifi_off,
          title: 'Unavailable',
          message: _error,
          action: AstraButton(label: 'Retry', icon: Icons.refresh, expand: false, onTap: _load),
        ),
      );
    }
    if (!day.staffScoped && day.staff.isEmpty) {
      return const Center(
        child: EmptyState(
          icon: Icons.people_outline,
          title: 'No staff in this branch',
          message: 'Active employees assigned to the branch show here as columns.',
        ),
      );
    }
    return Stack(children: [
      Positioned.fill(child: day.staffScoped ? agenda(day) : grid(day)),
      if (_loading)
        const Positioned(top: 0, left: 0, right: 0, child: LinearProgressIndicator(minHeight: 2)),
    ]);
  }
}
