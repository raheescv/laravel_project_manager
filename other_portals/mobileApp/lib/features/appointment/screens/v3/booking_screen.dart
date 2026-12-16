import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/domain/helpers/responsive.dart';
import 'package:invo/shared/domain/models/index.dart';
import 'package:invo/shared/domain/repository/lookup_repository.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/widgets/astra_snack.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';

import 'package:invo/features/sale/widgets/v3/variant_picker_sheet.dart';

import '../../domain/models/appointment_models.dart';
import '../../logic/appointment_cubit/appointment_cubit.dart';
import '../../widgets/v3/appointment_widgets.dart';
import '../../widgets/v3/staff_picker_sheet.dart';

/// New booking, or more services on [appointment] ("Add services").
///
/// A page on a phone. On a tablet a full-screen till, laid out like New Sale:
/// the service catalog fills the left, the day and start time get a column of
/// their own when the window is wide enough, and the booking itself — client,
/// services with who does each, total and Save — is the ticket rail on the
/// right. Returns the saved appointment.
class BookingScreen extends StatefulWidget {
  const BookingScreen({
    super.key,
    required this.day,
    required this.date,
    this.staffId,
    this.start,
    this.appointment,
    this.pos = false,
  });

  /// The calendar as loaded: staff, viewer, and the day's bookings (for busy times).
  final CalendarDay day;
  final DateTime date;

  /// Pre-picked from a tap on an empty stretch of a staff column.
  final int? staffId;
  final DateTime? start;

  /// Set for "Add services".
  final SalonAppointment? appointment;

  /// The tablet's till layout.
  final bool pos;

  static Future<SalonAppointment?> open(
    BuildContext context, {
    required CalendarDay day,
    required DateTime date,
    int? staffId,
    DateTime? start,
    SalonAppointment? appointment,
  }) {
    final pos = context.isTablet;
    return Navigator.of(context).push<SalonAppointment>(MaterialPageRoute(
      fullscreenDialog: pos,
      builder: (_) => BookingScreen(day: day, date: date, staffId: staffId, start: start, appointment: appointment, pos: pos),
    ));
  }

  @override
  State<BookingScreen> createState() => _BookingScreenState();
}

class _BookingScreenState extends State<BookingScreen> {
  final _cubit = AppointmentCubit();

  List<SalonService>? _services;
  String? _servicesError;
  String _serviceSearch = '';
  String? _category;
  final List<BookingLine> _lines = [];

  /// Lines whose staff list is open again after "Change". A line with nobody
  /// chosen always shows the list; once someone is, it folds to just them.
  final Set<BookingLine> _pickingStaff = {};

  Customer? _client;
  bool _walkIn = false;
  final _clientSearch = TextEditingController();
  final _walkInName = TextEditingController();
  final _walkInPhone = TextEditingController();
  final _notes = TextEditingController();
  List<Customer> _clientResults = [];
  bool _searchingClients = false;
  Timer? _debounce;
  int _clientReq = 0;

  late DateTime _date = DateUtils.dateOnly(widget.date.isBefore(widget.day.today) ? widget.day.today : widget.date);
  String? _time;
  String _status = AppointmentStatus.pending;
  bool _saving = false;

  bool get _adding => widget.appointment != null;
  bool get _scoped => widget.day.staffScoped;

  @override
  void initState() {
    super.initState();
    final start = widget.start;
    if (start != null && !start.isBefore(widget.day.now)) _time = hm(start);
    _loadServices();
  }

  @override
  void dispose() {
    unawaited(_cubit.close());
    _debounce?.cancel();
    _clientSearch.dispose();
    _walkInName.dispose();
    _walkInPhone.dispose();
    _notes.dispose();
    super.dispose();
  }

  Future<void> _loadServices() async {
    setState(() => _servicesError = null);
    final list = await _cubit.services();
    if (!mounted) return;
    setState(() {
      _services = list;
      if (list == null) _servicesError = _cubit.state.errorMessage ?? 'Could not load the services.';
    });
  }

  void _onClientSearch(String v) {
    _debounce?.cancel();
    final q = v.trim();
    if (q.length < 2) {
      setState(() => _clientResults = []);
      return;
    }
    _debounce = Timer(const Duration(milliseconds: 300), () async {
      final req = ++_clientReq;
      setState(() => _searchingClients = true);
      List<Customer> found = [];
      try {
        found = await serviceLocator<LookupRepository>().customers(search: q);
      } catch (_) {}
      if (!mounted || req != _clientReq) return;
      setState(() {
        _searchingClients = false;
        _clientResults = found;
      });
    });
  }

  /// The branch staff who may do [s] (web Employee → Service Staff).
  List<CalendarStaff> _staffFor(SalonService s) => [for (final m in widget.day.staff) if (s.doneBy(m.id)) m];

  /// Who does [s] without asking: the viewer, the tapped column's stylist, or
  /// the only one who may. Null when there is a choice to make.
  int? _defaultEmployee(SalonService s) {
    if (_scoped) return widget.day.viewerId;
    final staff = _staffFor(s);
    if (staff.any((m) => m.id == widget.staffId)) return widget.staffId;
    return staff.length == 1 ? staff.first.id : null;
  }

  /// Takes [s] off the booking, or adds it — asking who does it first when
  /// several may. Dismissing the question adds nothing.
  Future<void> _toggle(SalonService s) async {
    final i = _lines.indexWhere((l) => l.service.id == s.id);
    if (i >= 0) {
      setState(() => _pickingStaff.remove(_lines.removeAt(i)));
      return;
    }
    var employeeId = _defaultEmployee(s);
    final staff = _staffFor(s);
    if (employeeId == null && staff.length > 1) {
      employeeId = await pickServiceStaff(context, service: s, staff: staff, note: (m) => _staffNote(m.id, s));
      if (employeeId == null || !mounted || _lines.any((l) => l.service.id == s.id)) return;
    }
    setState(() => _lines.add(BookingLine(service: s, employeeId: employeeId)));
  }

  /// "Busy 10:00 – 10:45" when [staffId] is taken at the time [s] would get,
  /// after the services already chosen. Only the loaded day and a picked time can tell.
  String? _staffNote(int staffId, SalonService s) {
    final begins = _begins;
    if (begins == null) return null;
    final from = begins + _minutes;
    final clash = _busyOf(staffId).where((b) => b.from < from + s.minutes && b.to > from).firstOrNull;
    return clash == null ? null : 'Busy ${_clock(clash.from)} – ${_clock(clash.to)}';
  }

  /// Minute of the day the first chosen service starts: the picked time, or
  /// where the appointment they are added to ends.
  int? get _begins {
    final booked = widget.appointment;
    if (booked != null) return booked.end.difference(DateUtils.dateOnly(booked.start)).inMinutes;
    return _time == null ? null : _minuteOf(_time!);
  }

  /// "10:45 – 11:45 · " of a chosen service: each has its own time, right after
  /// the one before it. '' until a start is picked.
  String _lineTime(BookingLine l) {
    final begins = _begins;
    if (begins == null) return '';
    final from = begins + _offsetOf(l);
    return '${_clock(from)} – ${_clock(from + l.service.minutes)} · ';
  }

  /// Minutes between the booking's start and [l]'s.
  int _offsetOf(BookingLine l) => _lines.takeWhile((x) => x != l).fold(0, (s, x) => s + x.service.minutes);

  String _clock(int minutes) => '${(minutes ~/ 60 % 24).toString().padLeft(2, '0')}:${(minutes % 60).toString().padLeft(2, '0')}';

  int get _minutes => _lines.fold(0, (s, l) => s + l.service.minutes);

  double? get _price {
    if (_scoped || _lines.any((l) => l.service.price == null)) return null;
    final existing = widget.appointment?.total ?? 0;
    return existing + _lines.fold<double>(0, (s, l) => s + (l.service.price ?? 0));
  }

  int _minuteOf(String time) {
    final parts = time.split(':');
    return int.parse(parts[0]) * 60 + int.parse(parts[1]);
  }

  /// When [staffId] already works that day, in minutes of it: during their own
  /// services only. Other days are not loaded; the server still refuses a clash there.
  List<({int from, int to})> _busyOf(int staffId) {
    final date = widget.appointment?.start ?? _date;
    if (!DateUtils.isSameDay(date, widget.date)) return const [];
    final midnight = DateUtils.dateOnly(date);
    return [
      for (final a in widget.day.appointments)
        if (!a.released)
          for (final t in a.stretchesOf(staffId))
            (from: t.start.difference(midnight).inMinutes, to: t.end.difference(midnight).inMinutes),
    ];
  }

  /// What keeps the booking from starting, whoever it is that is busy. Each
  /// stylist has to be free for their own service alone, so their stretches are
  /// moved by where that service sits in the booking.
  List<({int from, int to})> get _busyStretches => [
        for (final l in _lines)
          if (l.employeeId != null)
            for (final b in _busyOf(l.employeeId!))
              (from: b.from - _offsetOf(l) - l.service.minutes + _minutes, to: b.to - _offsetOf(l)),
      ];

  /// Start times from 9:00 to 21:30, as far apart as the booking is long, from
  /// the next half hour on today. A time already picked stays on offer when
  /// more services change the steps, unless it has passed.
  List<String> get _slots {
    final now = DateUtils.isSameDay(_date, widget.day.today) ? widget.day.now.hour * 60 + widget.day.now.minute : 0;
    final next = (now / 30).ceil() * 30;
    final times = {
      ...bookingStartTimes(first: next > 9 * 60 ? next : 9 * 60, last: 21 * 60 + 30, length: _minutes, busy: _busyStretches),
      if (_time != null && _minuteOf(_time!) >= now) _minuteOf(_time!),
    }.toList()
      ..sort();
    return [for (final m in times) _clock(m)];
  }

  /// Whether a chosen staff member is taken during their service when it all starts at [time].
  bool _busy(String time) {
    final from = _minuteOf(time);
    return _busyStretches.any((b) => b.from < from + _minutes && b.to > from);
  }

  String? get _problem {
    if (!_adding && _client == null && !(_walkIn && _walkInName.text.trim().isNotEmpty)) return 'Choose the client.';
    if (_lines.isEmpty) return 'Add at least one service.';
    if (!_scoped && _lines.any((l) => l.employeeId == null)) return 'Choose who does each service.';
    if (!_adding && _time == null) return 'Pick a start time.';
    return null;
  }

  Future<void> _save() async {
    final problem = _problem;
    if (problem != null) {
      AstraSnack.error(context, problem);
      return;
    }
    final snack = AstraSnack.capture(context);
    final nav = Navigator.of(context);
    setState(() => _saving = true);
    final saved = _adding
        ? await _cubit.addServices(widget.appointment!.id, _lines)
        : await _cubit.book(
            accountId: _walkIn ? null : _client?.id,
            customerName: _walkIn ? _walkInName.text.trim() : null,
            customerMobile: _walkIn ? _walkInPhone.text.trim() : null,
            date: _date,
            startTime: _time!,
            status: _status,
            notes: _notes.text.trim(),
            items: _lines,
          );
    if (!mounted) return;
    setState(() => _saving = false);
    if (saved == null) {
      snack.error(_cubit.state.errorMessage ?? 'Could not save the booking.');
      return;
    }
    snack.success(_adding ? 'Services added.' : 'Appointment booked.');
    nav.pop(saved);
  }

  // ── Layout ──────────────────────────────────────────────────────────────

  @override
  Widget build(BuildContext context) => widget.pos ? _pos() : _page();

  String get _title => _adding ? 'Add services' : 'New booking';

  String get _subtitle => _adding
      ? '${widget.appointment!.customerName} · ${hm(widget.appointment!.start)} – ${hm(widget.appointment!.end)}'
      : DateFormat('EEE, d MMM').format(_date);

  Widget _page() {
    final p = context.astra;
    return Scaffold(
      backgroundColor: p.canvas,
      body: Column(children: [
        EmeraldHeader(
          title: _title,
          subtitle: _subtitle,
          leading: HeaderIconButton(icon: Icons.arrow_back_ios_new, onTap: () => Navigator.pop(context)),
        ),
        Expanded(
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
            children: [
              if (_adding) _alreadyBooked() else _clientSection(),
              _servicesSection(),
              if (!_scoped && _lines.isNotEmpty) _ticketLines(label: 'Who does it'),
              if (!_adding) ...[_daySection(), _statusSection(), _notesSection()],
            ],
          ),
        ),
        _footer(),
      ]),
    );
  }

  /// The tablet till. The ticket rail is sized like New Sale's; the day and
  /// time take a third column once the catalog can keep ~3 tiles across beside
  /// it (a landscape tablet), and ride in the ticket below the services when it
  /// can't (portrait). Adding services to a booking has no day or time to pick.
  Widget _pos() {
    final p = context.astra;
    final surface = p.isDark ? p.canvas : Color.lerp(p.canvas, Colors.white, 0.5)!;
    final screen = MediaQuery.sizeOf(context);
    final ticketW = screen.width > screen.height
        ? (screen.width * 0.32).clamp(340.0, 420.0)
        : (screen.width * 0.42).clamp(320.0, 400.0);
    final whenColumn = !_adding && screen.width - ticketW >= 760;
    final top = MediaQuery.viewPaddingOf(context).top;
    return Scaffold(
      backgroundColor: surface,
      body: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Expanded(child: _catalogPane(top)),
        if (whenColumn)
          Container(
            width: 300,
            decoration: BoxDecoration(border: Border(left: BorderSide(color: p.hairline))),
            child: ListView(
              padding: EdgeInsets.fromLTRB(14, top + 2, 14, 20 + MediaQuery.viewPaddingOf(context).bottom),
              children: [_daySection(), _statusSection(), _notesSection(), if (!_scoped) _staffDay()],
            ),
          ),
        _ticketPane(ticketW, top, whenInline: !_adding && !whenColumn),
      ]),
    );
  }

  Widget _squareButton(IconData icon, VoidCallback onTap) {
    final p = context.astra;
    return GestureDetector(
      onTap: onTap,
      child: Container(
        width: 46,
        height: 46,
        decoration: BoxDecoration(color: p.cardSolid, borderRadius: BorderRadius.circular(14), border: Border.all(color: p.hairline)),
        child: Icon(icon, size: 19, color: p.textSecondary),
      ),
    );
  }

  /// Search and categories on top, then every service as a dense tile grid —
  /// a tap adds it to the ticket, a second tap takes it off.
  Widget _catalogPane(double top) {
    final services = _services;
    final shown = _shownServices;
    final cards = _cardsOf(shown);
    final booked = _bookedServiceIds;
    final state = _servicesState(shown);
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Padding(
        padding: EdgeInsets.fromLTRB(14, top + 10, 14, 0),
        child: Row(children: [
          _squareButton(Icons.arrow_back_rounded, () => Navigator.pop(context)),
          const SizedBox(width: 10),
          Expanded(child: _serviceSearchField(height: 46)),
        ]),
      ),
      if (services != null && _categories.length > 1)
        Padding(padding: const EdgeInsets.fromLTRB(14, 10, 0, 0), child: _categoryChips()),
      Expanded(
        child: state != null
            ? SingleChildScrollView(child: state)
            : GridView.builder(
                padding: EdgeInsets.fromLTRB(14, 12, 14, 20 + MediaQuery.viewPaddingOf(context).bottom),
                gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(
                  maxCrossAxisExtent: 180,
                  mainAxisExtent: 82,
                  crossAxisSpacing: 8,
                  mainAxisSpacing: 8,
                ),
                itemCount: cards.length,
                itemBuilder: (context, i) => _posTile(cards[i], booked),
              ),
      ),
    ]);
  }

  String get _ticketSubtitle {
    if (_adding) return _subtitle;
    final when = _time == null ? 'Pick a time' : '$_time${_lines.isEmpty ? '' : ' – ${_endsAt()}'}';
    return '${DateFormat('EEE d MMM').format(_date)} · $when';
  }

  /// The booking as it stands: who it is for, the services with who does each,
  /// and the total with Save pinned to the foot.
  Widget _ticketPane(double width, double top, {required bool whenInline}) {
    final p = context.astra;
    return Container(
      width: width,
      decoration: BoxDecoration(
        color: p.sheet,
        borderRadius: const BorderRadius.horizontal(left: Radius.circular(26)),
        border: Border(left: BorderSide(color: p.hairline)),
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Padding(
          padding: EdgeInsets.fromLTRB(16, top + 10, 12, 0),
          child: Row(children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(_title, maxLines: 1, overflow: TextOverflow.ellipsis, style: serif(size: 21, color: p.ink)),
                const SizedBox(height: 2),
                Text(_ticketSubtitle, maxLines: 1, overflow: TextOverflow.ellipsis,
                    style: ui(size: 11.5, weight: FontWeight.w700, color: p.textMuted)),
              ]),
            ),
            _squareButton(Icons.close_rounded, () => Navigator.pop(context)),
          ]),
        ),
        Expanded(
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
            children: [
              if (_adding) _alreadyBooked() else _clientSection(),
              _ticketLines(
                label: _adding ? 'New services' : 'Services',
                trailing: _lines.isEmpty ? null : '${_lines.length} · ${spanLabel(_minutes)}',
                empty: 'Tap a service on the left to add it.',
              ),
              if (whenInline) ...[_daySection(), _statusSection(), _notesSection()],
            ],
          ),
        ),
        _footer(),
      ]),
    );
  }

  Widget _label(String text, {String? trailing}) {
    final p = context.astra;
    return Padding(
      padding: const EdgeInsets.only(top: 16, bottom: 8),
      child: Row(children: [
        Expanded(child: Text(text.toUpperCase(), style: ui(size: 9.5, weight: FontWeight.w800, color: p.textMuted, letterSpacing: 1))),
        if (trailing != null) Text(trailing, style: ui(size: 10.5, weight: FontWeight.w800, color: p.textSecondary)),
      ]),
    );
  }

  Widget _field(TextEditingController c, String hint, {IconData? icon, ValueChanged<String>? onChanged, TextInputType? keyboard}) {
    final p = context.astra;
    return Container(
      height: 44,
      padding: const EdgeInsets.symmetric(horizontal: 12),
      decoration: BoxDecoration(color: p.cardSolid, borderRadius: BorderRadius.circular(13), border: Border.all(color: p.hairline)),
      child: Row(children: [
        if (icon != null) ...[Icon(icon, size: 17, color: p.textMuted), const SizedBox(width: 8)],
        Expanded(
          child: TextField(
            controller: c,
            onChanged: onChanged,
            keyboardType: keyboard,
            style: ui(size: 13, weight: FontWeight.w700, color: p.ink),
            decoration: InputDecoration(
              isDense: true,
              border: InputBorder.none,
              hintText: hint,
              hintStyle: ui(size: 13, weight: FontWeight.w500, color: p.textMuted),
            ),
          ),
        ),
      ]),
    );
  }

  // ── Client ──────────────────────────────────────────────────────────────

  Widget _clientSection() {
    final p = context.astra;
    final chosen = _client;
    Widget picked(String name, String phone) => Container(
          padding: const EdgeInsets.all(10),
          decoration: BoxDecoration(
            color: p.tint,
            borderRadius: BorderRadius.circular(15),
            border: Border.all(color: p.primary.withValues(alpha: 0.35)),
          ),
          child: Row(children: [
            StaffAvatar(name: name, color: p.primary, size: 38, ring: true),
            const SizedBox(width: 10),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(name, style: ui(size: 13.5, weight: FontWeight.w800, color: p.ink)),
                if (phone.isNotEmpty) Text(phone, style: ui(size: 11.5, weight: FontWeight.w700, color: p.textSecondary)),
              ]),
            ),
            GestureDetector(
              onTap: () => setState(() {
                _client = null;
                _walkIn = false;
              }),
              child: Text('Change', style: ui(size: 12, weight: FontWeight.w800, color: p.primary)),
            ),
          ]),
        );

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      _label('Client'),
      if (chosen != null)
        picked(chosen.name, chosen.mobile)
      else if (_walkIn) ...[
        Row(children: [
          Expanded(child: Text('New client', style: ui(size: 12.5, weight: FontWeight.w800, color: p.ink))),
          GestureDetector(
            onTap: () => setState(() => _walkIn = false),
            child: Text('Search instead', style: ui(size: 11.5, weight: FontWeight.w800, color: p.primary)),
          ),
        ]),
        const SizedBox(height: 8),
        _field(_walkInName, 'Name', icon: Icons.person_outline_rounded, onChanged: (_) => setState(() {})),
        const SizedBox(height: 8),
        _field(_walkInPhone, 'Phone (optional)', icon: Icons.phone_outlined, keyboard: TextInputType.phone),
      ] else ...[
        _field(_clientSearch, 'Search by name or phone', icon: Icons.search_rounded, onChanged: _onClientSearch),
        if (_searchingClients)
          const Padding(padding: EdgeInsets.all(12), child: Center(child: SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.2)))),
        for (final c in _clientResults.take(6))
          GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTap: () => setState(() {
              _client = c;
              _clientResults = [];
            }),
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 9),
              decoration: BoxDecoration(border: Border(bottom: BorderSide(color: p.hairline))),
              child: Row(children: [
                StaffAvatar(name: c.name, size: 30),
                const SizedBox(width: 10),
                Expanded(child: Text(c.name, style: ui(size: 12.5, weight: FontWeight.w700, color: p.ink))),
                Text(c.mobile, style: ui(size: 11.5, weight: FontWeight.w600, color: p.textMuted)),
              ]),
            ),
          ),
        const SizedBox(height: 8),
        GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: () => setState(() {
            _walkIn = true;
            final q = _clientSearch.text.trim();
            if (q.isNotEmpty && _walkInName.text.isEmpty) {
              if (RegExp(r'^[\d +]+$').hasMatch(q)) {
                _walkInPhone.text = q;
              } else {
                _walkInName.text = q;
              }
            }
          }),
          child: Row(children: [
            Icon(Icons.person_add_alt_1_outlined, size: 17, color: p.primary),
            const SizedBox(width: 7),
            Text('New client', style: ui(size: 12, weight: FontWeight.w800, color: p.primary)),
          ]),
        ),
      ],
    ]);
  }

  // ── Services ────────────────────────────────────────────────────────────

  Widget _alreadyBooked() {
    final p = context.astra;
    final a = widget.appointment!;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      _label('Already booked', trailing: '${a.items.length} · ${spanLabel(a.minutes)}'),
      Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
        decoration: BoxDecoration(color: p.cardSolid, borderRadius: BorderRadius.circular(14), border: Border.all(color: p.hairline)),
        child: Column(children: [
          for (final i in a.items)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 7),
              child: Row(children: [
                Icon(Icons.check_circle_rounded, size: 16, color: AppointmentStatus.color(AppointmentStatus.confirmed)),
                const SizedBox(width: 8),
                Expanded(child: Text(i.name, style: ui(size: 12, weight: FontWeight.w700, color: p.ink))),
                Text(i.employee.split(' ').first, style: ui(size: 11, weight: FontWeight.w600, color: p.textMuted)),
                const SizedBox(width: 8),
                Text(i.timeLabel, style: ui(size: 11, weight: FontWeight.w600, color: p.textMuted)),
              ]),
            ),
        ]),
      ),
    ]);
  }

  Set<int> get _bookedServiceIds => {for (final i in widget.appointment?.items ?? const <AppointmentLine>[]) i.serviceId};

  List<String> get _categories =>
      <String>{for (final s in _services ?? const <SalonService>[]) if (s.category.isNotEmpty) s.category}.toList()..sort();

  List<SalonService> get _shownServices {
    final q = _serviceSearch.toLowerCase();
    return (_services ?? const <SalonService>[])
        .where((s) => (_category == null || s.category == _category) &&
            (q.isEmpty || s.name.toLowerCase().contains(q) || s.displayName.toLowerCase().contains(q)))
        .toList();
  }

  /// Loading, failed or nothing to show — null once there are services to list.
  Widget? _servicesState(List<SalonService> shown) {
    final p = context.astra;
    final services = _services;
    if (services == null && _servicesError == null) {
      return const Padding(padding: EdgeInsets.all(28), child: Center(child: CircularProgressIndicator()));
    }
    if (services == null) {
      return EmptyState(
        icon: Icons.wifi_off,
        title: 'Unavailable',
        message: _servicesError,
        action: AstraButton(label: 'Retry', icon: Icons.refresh, expand: false, onTap: _loadServices),
      );
    }
    if (shown.isEmpty) {
      return Padding(
        padding: const EdgeInsets.all(20),
        child: Text(services.isEmpty ? 'No services are set up yet.' : 'No service matches.',
            textAlign: TextAlign.center, style: ui(size: 12, weight: FontWeight.w600, color: p.textMuted)),
      );
    }
    return null;
  }

  Widget _serviceSearchField({double height = 42}) {
    final p = context.astra;
    return Container(
      height: height,
      padding: const EdgeInsets.symmetric(horizontal: 12),
      decoration: BoxDecoration(color: p.cardSolid, borderRadius: BorderRadius.circular(13), border: Border.all(color: p.hairline)),
      child: Row(children: [
        Icon(Icons.search_rounded, size: 17, color: p.textMuted),
        const SizedBox(width: 8),
        Expanded(
          child: TextField(
            onChanged: (v) => setState(() => _serviceSearch = v.trim()),
            style: ui(size: 13, weight: FontWeight.w700, color: p.ink),
            decoration: InputDecoration(
              isDense: true,
              border: InputBorder.none,
              hintText: 'Search services',
              hintStyle: ui(size: 13, weight: FontWeight.w500, color: p.textMuted),
            ),
          ),
        ),
      ]),
    );
  }

  Widget _categoryChips() {
    final services = _services ?? const <SalonService>[];
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(children: [
        _catChip('All ${{for (final s in services) s.familyId}.length}', null),
        for (final c in _categories) _catChip('$c ${{for (final s in services) if (s.category == c) s.familyId}.length}', c),
      ]),
    );
  }

  /// The phone's services: search, categories and a list of rows.
  Widget _servicesSection() {
    final shown = _shownServices;
    final booked = _bookedServiceIds;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      _label(_adding ? 'New services' : 'Services', trailing: _lines.isEmpty ? null : '${_lines.length} added · ${spanLabel(_minutes)}'),
      _serviceSearchField(),
      if (_services != null && _categories.length > 1) ...[const SizedBox(height: 9), _categoryChips()],
      const SizedBox(height: 10),
      _servicesState(shown) ?? Column(children: [for (final card in _cardsOf(shown)) _serviceRow(card, booked)]),
    ]);
  }

  Widget _catChip(String label, String? value) {
    final p = context.astra;
    final on = _category == value;
    return GestureDetector(
      onTap: () => setState(() => _category = value),
      child: Container(
        margin: const EdgeInsets.only(right: 6),
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
        decoration: BoxDecoration(
          color: on ? p.ink : p.cardSolid,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: on ? p.ink : p.hairline),
        ),
        child: Text(label, style: ui(size: 11.5, weight: FontWeight.w800, color: on ? p.cardSolid : p.textSecondary)),
      ),
    );
  }

  Widget _tick(bool on) {
    final p = context.astra;
    return Container(
      width: 26,
      height: 26,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        color: on ? p.primary : Colors.transparent,
        border: Border.all(color: on ? p.primary : p.hairline, width: 1.4),
      ),
      child: Icon(on ? Icons.check_rounded : Icons.add_rounded, size: 15, color: on ? Colors.white : p.textMuted),
    );
  }

  Widget _bookedBadge() {
    final p = context.astra;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
      decoration: BoxDecoration(color: p.goldTint, borderRadius: BorderRadius.circular(8)),
      child: Text('BOOKED', style: ui(size: 8.5, weight: FontWeight.w800, color: p.goldText, letterSpacing: 0.5)),
    );
  }

  /// One card per service family, as at the till: its sizes / designs are
  /// asked for in the picker rather than listed tile by tile.
  List<_ServiceCard> _cardsOf(List<SalonService> shown) {
    final byFamily = <int, List<SalonService>>{};
    for (final s in shown) {
      byFamily.putIfAbsent(s.familyId, () => []).add(s);
    }
    return [for (final members in byFamily.values) _ServiceCard(members)];
  }

  /// A plain service toggles on the ticket; a family's opens the New Sale
  /// picker (minutes and price on each key) and adds the one tapped.
  Future<void> _tapCard(_ServiceCard card) async {
    if (!card.family) {
      await _toggle(card.first);
      return;
    }
    final picked = await pickVariant(context, Product.family([for (final m in card.members) _asProduct(m)]));
    if (picked == null || !mounted) return;
    final service = card.members.where((m) => m.id == picked.id).firstOrNull;
    if (service == null || _lines.any((l) => l.service.id == service.id)) return;
    await _toggle(service);
  }

  /// The picker speaks [Product]; a service has no stock, code or photo.
  Product _asProduct(SalonService s) => Product(
        id: s.id,
        code: '',
        name: s.familyName,
        barcode: '',
        mrp: s.price ?? 0,
        tax: 0,
        type: 'service',
        categoryName: s.category,
        duration: '${s.minutes}',
        totalStock: 0,
        thumbnail: '',
        parentId: s.familyId == s.id ? null : s.familyId,
        size: s.size,
        design: s.design,
        optionName: s.optionName,
        sizeName: s.sizeName,
        color: s.color,
        colorName: s.colorName,
        colorHex: s.colorHex,
      );

  bool _cardOn(_ServiceCard card) => card.members.any((m) => _lines.any((l) => l.service.id == m.id));

  /// "4 sizes" for a family, else the minutes.
  String _cardMeta(_ServiceCard card) => card.members.length > 1
      ? '${card.members.length} ${card.layer}'
      : '${card.first.minutes} min';

  /// The lowest price, "from" when the family's prices differ; null when hidden.
  String? _cardPrice(_ServiceCard card) {
    final prices = [for (final m in card.members) if (m.price != null) m.price!];
    if (prices.isEmpty) return null;
    final low = prices.reduce((a, b) => a < b ? a : b);
    return '${prices.any((x) => x > low) ? 'from ' : ''}${Money.plain(low)}';
  }

  Widget _serviceRow(_ServiceCard card, Set<int> booked) {
    final p = context.astra;
    final on = _cardOn(card);
    final price = _cardPrice(card);
    final alreadyBooked = card.members.any((m) => booked.contains(m.id));
    return GestureDetector(
      onTap: () => _tapCard(card),
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 140),
        margin: const EdgeInsets.only(bottom: 8),
        padding: const EdgeInsets.all(11),
        decoration: BoxDecoration(
          color: on ? p.tint : p.cardSolid,
          borderRadius: BorderRadius.circular(15),
          border: Border.all(color: on ? p.primary.withValues(alpha: 0.5) : p.hairline, width: on ? 1.4 : 1),
        ),
        child: Row(children: [
          Container(
            width: 34,
            height: 34,
            decoration: BoxDecoration(color: p.tint, borderRadius: BorderRadius.circular(10)),
            child: Icon(Icons.content_cut_rounded, size: 17, color: p.primary),
          ),
          const SizedBox(width: 11),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Flexible(child: Text(card.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 13, weight: FontWeight.w800, color: p.ink))),
                if (alreadyBooked) ...[const SizedBox(width: 6), _bookedBadge()],
              ]),
              Text(_cardMeta(card), style: ui(size: 11, weight: FontWeight.w600, color: p.textMuted)),
            ]),
          ),
          if (price != null) ...[
            Text(price, style: ui(size: 13, weight: FontWeight.w800, color: p.ink)),
            const SizedBox(width: 10),
          ],
          card.family && !on ? _familyMark() : _tick(on),
        ]),
      ),
    );
  }

  /// A family's corner mark: a grid, for "pick one of these".
  Widget _familyMark() {
    final p = context.astra;
    return Container(
      width: 26,
      height: 26,
      decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: p.hairline, width: 1.4)),
      child: Icon(Icons.grid_view_rounded, size: 13, color: p.textMuted),
    );
  }

  /// A till tile: the name gets two lines, duration (or the family's count) and
  /// price share the foot, and a picked service is tinted with a tick.
  Widget _posTile(_ServiceCard card, Set<int> booked) {
    final p = context.astra;
    final on = _cardOn(card);
    final price = _cardPrice(card);
    final alreadyBooked = card.members.any((m) => booked.contains(m.id));
    return GestureDetector(
      onTap: () => _tapCard(card),
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 140),
        padding: const EdgeInsets.fromLTRB(11, 9, 9, 9),
        decoration: BoxDecoration(
          color: on ? p.tint : p.cardSolid,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: on ? p.primary : p.hairline, width: on ? 1.6 : 1),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(
              child: Text(card.name, maxLines: 2, overflow: TextOverflow.ellipsis,
                  style: ui(size: 12.5, weight: FontWeight.w800, color: p.ink, height: 1.22)),
            ),
            if (on) ...[
              const SizedBox(width: 6),
              Container(
                width: 18,
                height: 18,
                decoration: BoxDecoration(color: p.primary, shape: BoxShape.circle),
                child: const Icon(Icons.check_rounded, size: 12, color: Colors.white),
              ),
            ] else if (card.family) ...[
              const SizedBox(width: 6),
              Icon(Icons.grid_view_rounded, size: 14, color: p.textMuted),
            ],
          ]),
          const Spacer(),
          Row(children: [
            Flexible(
              child: Text(_cardMeta(card), maxLines: 1, overflow: TextOverflow.ellipsis,
                  style: ui(size: 10.5, weight: FontWeight.w700, color: p.textMuted)),
            ),
            if (alreadyBooked) ...[const SizedBox(width: 6), _bookedBadge()],
            const Spacer(),
            if (price != null) Text(price, style: ui(size: 12, weight: FontWeight.w800, color: p.ink)),
          ]),
        ]),
      ),
    );
  }

  // ── Who does it ─────────────────────────────────────────────────────────

  /// The picked services, each with a remove and — unless the viewer only books
  /// for themselves — a row of staff to say who does it.
  Widget _ticketLines({required String label, String? trailing, String empty = 'Pick a service first.'}) {
    final p = context.astra;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      _label(label, trailing: trailing),
      if (_lines.isEmpty)
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 18),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(15),
            border: Border.all(color: p.hairline),
          ),
          child: Row(children: [
            Icon(Icons.touch_app_outlined, size: 18, color: p.textMuted),
            const SizedBox(width: 10),
            Expanded(child: Text(empty, style: ui(size: 12, weight: FontWeight.w600, color: p.textMuted))),
          ]),
        ),
      for (final l in _lines)
        Container(
          margin: const EdgeInsets.only(bottom: 8),
          padding: const EdgeInsets.fromLTRB(11, 10, 11, 10),
          decoration: BoxDecoration(color: p.cardSolid, borderRadius: BorderRadius.circular(15), border: Border.all(color: p.hairline)),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Row(children: [
              Expanded(
                child: Text.rich(TextSpan(children: [
                  TextSpan(text: l.service.displayName, style: ui(size: 12.5, weight: FontWeight.w800, color: p.ink)),
                  TextSpan(
                      text: '  ${_lineTime(l)}${l.service.minutes} min${l.service.price == null ? '' : ' · ${Money.plain(l.service.price)}'}',
                      style: ui(size: 10.5, weight: FontWeight.w600, color: p.textMuted)),
                ])),
              ),
              GestureDetector(
                onTap: () => _toggle(l.service),
                child: Icon(Icons.close_rounded, size: 17, color: p.textMuted),
              ),
            ]),
            if (!_scoped && l.employeeId != null && !_pickingStaff.contains(l)) ...[
            const SizedBox(height: 8),
            _chosenStaff(l),
            ] else if (!_scoped && _staffFor(l.service).isEmpty) ...[
            const SizedBox(height: 8),
            Text('Nobody in this branch does ${l.service.category.isEmpty ? 'this' : l.service.category} services.',
                style: ui(size: 11, weight: FontWeight.w700, color: p.warnText)),
            ] else if (!_scoped) ...[
            const SizedBox(height: 8),
            // The till's ticket wraps the staff so nobody sits past the edge;
            // the phone scrolls them in one row.
            _staffRow([
                for (final s in _staffFor(l.service))
                  GestureDetector(
                    onTap: () => setState(() {
                      l.employeeId = s.id;
                      _pickingStaff.remove(l);
                    }),
                    child: AnimatedContainer(
                      duration: const Duration(milliseconds: 140),
                      margin: EdgeInsets.only(right: widget.pos ? 0 : 6),
                      padding: const EdgeInsets.fromLTRB(4, 4, 11, 4),
                      decoration: BoxDecoration(
                        color: l.employeeId == s.id ? staffColor(s.id).withValues(alpha: 0.12) : p.canvas,
                        borderRadius: BorderRadius.circular(20),
                        border: Border.all(
                            color: l.employeeId == s.id ? staffColor(s.id) : p.hairline, width: l.employeeId == s.id ? 1.5 : 1),
                      ),
                      child: Row(mainAxisSize: MainAxisSize.min, children: [
                        StaffAvatar(name: s.name, color: staffColor(s.id), size: 24),
                        const SizedBox(width: 6),
                        Text(s.firstName, style: ui(size: 11.5, weight: FontWeight.w800, color: p.ink)),
                      ]),
                    ),
                  ),
            ]),
            ],
          ]),
        ),
    ]);
  }

  /// A line's stylist once chosen: just them, and Change to open the list again.
  Widget _chosenStaff(BookingLine l) {
    final p = context.astra;
    final staff = widget.day.staff.where((s) => s.id == l.employeeId).firstOrNull;
    final color = staffColor(l.employeeId!);
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () => setState(() => _pickingStaff.add(l)),
      child: Container(
        padding: const EdgeInsets.fromLTRB(5, 5, 6, 5),
        decoration: BoxDecoration(
          color: color.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(22),
          border: Border.all(color: color.withValues(alpha: 0.45)),
        ),
        child: Row(children: [
          StaffAvatar(name: staff?.name ?? '?', color: color, size: 28),
          const SizedBox(width: 9),
          Expanded(
            child: Text(staff?.name ?? 'Staff #${l.employeeId}', maxLines: 1, overflow: TextOverflow.ellipsis,
                style: ui(size: 12.5, weight: FontWeight.w800, color: p.ink)),
          ),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 6),
            decoration: BoxDecoration(color: p.cardSolid, borderRadius: BorderRadius.circular(16), border: Border.all(color: p.hairline)),
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              Icon(Icons.edit_outlined, size: 13, color: p.primary),
              const SizedBox(width: 5),
              Text('Change', style: ui(size: 11.5, weight: FontWeight.w800, color: p.primary)),
            ]),
          ),
        ]),
      ),
    );
  }

  Widget _staffRow(List<Widget> chips) => widget.pos
      ? Wrap(spacing: 6, runSpacing: 6, children: chips)
      : SingleChildScrollView(scrollDirection: Axis.horizontal, child: Row(children: chips));

  /// What the picked staff already have on the loaded day, so the free stretch
  /// is plain before a time is tapped. Other days aren't loaded — the server
  /// still refuses a clash there.
  Widget _staffDay() {
    final p = context.astra;
    final staffIds = {for (final l in _lines) if (l.employeeId != null) l.employeeId!};
    final names = [for (final s in widget.day.staff) if (staffIds.contains(s.id)) s.firstName];
    final loaded = DateUtils.isSameDay(_date, widget.date);
    final booked = loaded
        ? ([
            for (final a in widget.day.appointments)
              if (!a.released)
                for (final s in widget.day.staff)
                  if (staffIds.contains(s.id))
                    for (final t in a.stretchesOf(s.id)) (appointment: a, staff: s, start: t.start, end: t.end),
          ]..sort((a, b) => a.start.compareTo(b.start)))
        : const <({SalonAppointment appointment, CalendarStaff staff, DateTime start, DateTime end})>[];
    String? message;
    if (staffIds.isEmpty) {
      message = 'Pick who does a service to see their day.';
    } else if (!loaded) {
      message = 'Their bookings on ${DateFormat('EEE d MMM').format(_date)} are checked when you save.';
    } else if (booked.isEmpty) {
      message = 'Free all day.';
    }
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      _label(names.isEmpty ? 'Their day' : '${names.join(', ')} · day'),
      if (message != null)
        Text(message, style: ui(size: 12, weight: FontWeight.w600, color: p.textMuted))
      else
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
          decoration: BoxDecoration(color: p.cardSolid, borderRadius: BorderRadius.circular(14), border: Border.all(color: p.hairline)),
          child: Column(children: [
            for (final b in booked)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 7),
                child: Row(children: [
                  Container(
                    width: 4,
                    height: 30,
                    decoration: BoxDecoration(color: AppointmentStatus.color(b.appointment.status), borderRadius: BorderRadius.circular(2)),
                  ),
                  const SizedBox(width: 9),
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text('${hm(b.start)} – ${hm(b.end)}', style: ui(size: 12, weight: FontWeight.w800, color: p.ink)),
                      Text(b.appointment.customerName, maxLines: 1, overflow: TextOverflow.ellipsis,
                          style: ui(size: 11, weight: FontWeight.w600, color: p.textMuted)),
                    ]),
                  ),
                  if (staffIds.length > 1)
                    Padding(
                      padding: const EdgeInsets.only(left: 4),
                      child: StaffAvatar(name: b.staff.name, color: staffColor(b.staff.id), size: 20),
                    ),
                ]),
              ),
          ]),
        ),
    ]);
  }

  // ── Day, time, status, notes ────────────────────────────────────────────

  Widget _daySection() {
    final p = context.astra;
    final first = widget.day.today;
    final days = [for (var i = 0; i < 14; i++) DateUtils.addDaysToDate(first, i)];
    final slots = _slots;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      _label('Day & start', trailing: _lines.isEmpty ? null : _time == null ? 'every ${spanLabel(_minutes)}' : 'ends ${_endsAt()}'),
      SingleChildScrollView(
        scrollDirection: Axis.horizontal,
        child: Row(children: [
          for (final d in days)
            GestureDetector(
              onTap: () => setState(() {
                _date = d;
                if (_time != null && !_slots.contains(_time)) _time = null;
              }),
              child: Container(
                width: 50,
                margin: const EdgeInsets.only(right: 6),
                padding: const EdgeInsets.symmetric(vertical: 7),
                decoration: BoxDecoration(
                  color: DateUtils.isSameDay(d, _date) ? p.primary : p.cardSolid,
                  borderRadius: BorderRadius.circular(13),
                  border: Border.all(color: DateUtils.isSameDay(d, _date) ? p.primary : p.hairline),
                ),
                child: Column(children: [
                  Text(DateUtils.isSameDay(d, first) ? 'TODAY' : DateFormat('EEE').format(d).toUpperCase(),
                      style: ui(size: 8.5, weight: FontWeight.w800, color: DateUtils.isSameDay(d, _date) ? Colors.white70 : p.textMuted)),
                  const SizedBox(height: 2),
                  Text('${d.day}',
                      style: ui(size: 16, weight: FontWeight.w800, color: DateUtils.isSameDay(d, _date) ? Colors.white : p.ink)),
                ]),
              ),
            ),
        ]),
      ),
      const SizedBox(height: 10),
      if (slots.isEmpty)
        Text('No times left today — pick another day.', style: ui(size: 12, weight: FontWeight.w600, color: p.textMuted))
      else
        Wrap(spacing: 6, runSpacing: 6, children: [
          for (final t in slots) _slot(t),
        ]),
    ]);
  }

  String _endsAt() {
    final parts = _time!.split(':');
    final start = DateTime(2000, 1, 1, int.parse(parts[0]), int.parse(parts[1]));
    return hm(start.add(Duration(minutes: _minutes)));
  }

  Widget _slot(String t) {
    final p = context.astra;
    final on = _time == t;
    final busy = !on && _busy(t);
    return GestureDetector(
      onTap: busy ? null : () => setState(() => _time = t),
      child: Container(
        width: 62,
        height: 34,
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: on ? p.primary : p.cardSolid,
          borderRadius: BorderRadius.circular(11),
          border: Border.all(color: on ? p.primary : p.hairline),
        ),
        child: Text(t,
            style: ui(size: 12, weight: FontWeight.w800, color: on ? Colors.white : (busy ? p.textMuted.withValues(alpha: 0.6) : p.ink))
                .copyWith(decoration: busy ? TextDecoration.lineThrough : null)),
      ),
    );
  }

  Widget _statusSection() {
    final p = context.astra;
    Widget seg(String s) {
      final on = _status == s;
      final c = AppointmentStatus.color(s);
      return Expanded(
        child: GestureDetector(
          onTap: () => setState(() => _status = s),
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 140),
            height: 42,
            decoration: BoxDecoration(
              color: on ? c.withValues(alpha: 0.1) : p.cardSolid,
              borderRadius: BorderRadius.circular(13),
              border: Border.all(color: on ? c : p.hairline, width: on ? 1.5 : 1),
            ),
            child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
              Container(width: 8, height: 8, decoration: BoxDecoration(color: c, borderRadius: BorderRadius.circular(2))),
              const SizedBox(width: 7),
              Text(AppointmentStatus.label(s), style: ui(size: 12.5, weight: FontWeight.w800, color: on ? c : p.textSecondary)),
            ]),
          ),
        ),
      );
    }

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      _label('Status'),
      Row(children: [seg(AppointmentStatus.pending), const SizedBox(width: 8), seg(AppointmentStatus.confirmed)]),
    ]);
  }

  Widget _notesSection() => Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        _label('Notes'),
        _field(_notes, 'Anything the stylist should know (optional)', icon: Icons.notes_rounded),
      ]);

  Widget _footer() {
    final p = context.astra;
    final price = _price;
    final count = _lines.length + (widget.appointment?.items.length ?? 0);
    final detail = _adding
        ? '${widget.appointment!.items.length} booked + ${_lines.length} new${_lines.isEmpty ? '' : ' · ends ${hm(widget.appointment!.end.add(Duration(minutes: _minutes)))}'}'
        : '${_lines.length} service${_lines.length == 1 ? '' : 's'} · ${spanLabel(_minutes)}${_time == null || widget.pos ? '' : ' · ${DateFormat('d MMM').format(_date)} $_time'}';
    return Container(
      padding: EdgeInsets.fromLTRB(18, 12, 18, 12 + MediaQuery.paddingOf(context).bottom),
      decoration: BoxDecoration(color: p.cardSolid, border: Border(top: BorderSide(color: p.hairline))),
      child: Row(children: [
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
            Text(price != null ? Money.of(price) : '$count service${count == 1 ? '' : 's'}', style: serif(size: 19, color: p.ink)),
            const SizedBox(height: 2),
            Text(detail, maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 11, weight: FontWeight.w600, color: p.textMuted)),
          ]),
        ),
        const SizedBox(width: 12),
        AstraButton(
          label: _adding ? 'Add services' : 'Save booking',
          icon: Icons.check_rounded,
          expand: false,
          busy: _saving,
          onTap: _saving ? null : _save,
        ),
      ]),
    );
  }
}

/// The services of one family (or one plain service) as a single catalog card.
class _ServiceCard {
  _ServiceCard(this.members);
  final List<SalonService> members;

  SalonService get first => members.first;

  /// Asks which one: several members, or a lone size of a family.
  bool get family => members.length > 1 || first.inFamily;

  String get name => members.length > 1 ? first.familyName : first.displayName;

  /// What the members differ by, in the plural: "sizes", "designs"…
  String get layer {
    final word = (first.size.isNotEmpty ? first.sizeName : first.design.isNotEmpty ? first.optionName : 'option').toLowerCase();
    return word.endsWith('s') ? word : '${word}s';
  }
}
