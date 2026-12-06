import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';
import 'package:invo/features/auth/logic/auth_cubit/auth_cubit.dart';
import 'package:invo/features/student_card/domain/models/student_card.dart';
import 'package:invo/features/student_card/domain/services/nfc_card_reader.dart';
import 'package:invo/features/student_card/logic/student_updates_cubit/student_updates_cubit.dart';
import 'package:invo/features/student_card/logic/students_cubit/students_cubit.dart';
import 'package:invo/features/student_card/widgets/card_status.dart';
import 'package:invo/features/student_card/widgets/student_card_tile.dart';
import 'package:invo/features/student_card/widgets/student_list_chrome.dart';
import 'package:invo/features/student_card/widgets/student_card_grid_tile.dart';
import 'package:invo/features/student_card/widgets/tap_card_sheet.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/domain/constants/mobile_permissions.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/domain/helpers/responsive.dart';
import 'package:invo/shared/logic/paginated_list_cubit/paginated_list_cubit.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/utils/local_storage/local_storage_service.dart';
import 'package:invo/features/student_card/screens/student_detail_screen.dart';
import 'package:invo/features/student_card/screens/student_form_screen.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';

/// Every student with their card balance — search, filter, open one.
///
/// Laid out like Link Student Card: rows or a photo grid (the same device
/// setting), and on a tablet the results always fill the width. A student,
/// Add and Edit each open as their own page — over the shell, rail kept, on a
/// tablet — and the list follows what they changed through
/// [StudentUpdatesCubit].
/// A card tapped on the device — or scanned / typed through the search
/// field's scan button — searches for whoever holds it and, when that names
/// one student, opens them. Only this list does that: Link / Replace card
/// read the UID for linking and open nobody.
/// Gated on `student.view` (router + API) on a School Module tenant.
class StudentsScreen extends StatefulWidget {
  const StudentsScreen({super.key});

  @override
  State<StudentsScreen> createState() => _StudentsScreenState();
}

class _StudentsScreenState extends State<StudentsScreen> {
  late final StudentsCubit _filters = serviceLocator<StudentsCubit>();
  late final PaginatedListCubit _list = PaginatedListCubit(fetch: _filters.fetchPage, errorMessage: 'Could not load the students.');
  late final TextEditingController _search = TextEditingController();
  final ScrollController _scroll = ScrollController();
  final _reader = NfcCardReader();
  StreamSubscription<StudentChange?>? _updates;
  Timer? _debounce;

  /// Rows or photo tiles — shared with Link Student Card's switcher.
  CardView _view = serviceLocator<LocalStorageService>().studentCardView == 'grid' ? CardView.grid : CardView.list;

  @override
  void initState() {
    super.initState();
    _list.load();
    _scroll.addListener(_onScroll);
    // A top-up, edit or delete on the student page rewrites (or drops) that
    // row in place, so it is right on the way back without re-reading the list.
    _updates = serviceLocator<StudentUpdatesCubit>().stream.listen(_onStudentChanged);
    unawaited(_reader.start(
      onUid: _onCardTapped,
      underneath: true,
      accepts: () => mounted && ModalRoute.of(context)?.isCurrent == true,
    ));
  }

  @override
  void dispose() {
    _debounce?.cancel();
    unawaited(_updates?.cancel());
    unawaited(_reader.stop());
    _scroll.dispose();
    _search.dispose();
    _list.close();
    _filters.close();
    super.dispose();
  }

  void _onStudentChanged(StudentChange? change) {
    if (change == null) return;
    final card = change.card;
    bool same(Map<String, dynamic> row) => asNum(row['account_id']).toInt() == card.accountId;
    if (change.deleted) {
      _list.removeWhere(same);
      return;
    }
    _list.updateWhere(same, (row) => {
          ...row,
          'name': card.name,
          'image_url': card.imageUrl,
          'admission_no': card.admissionNo,
          'grade': card.grade,
          'section': card.section,
          'status': card.status,
          'balance': card.balance,
          'card_uid': card.cardUid,
          'card_status': card.cardStatus,
        });
  }

  /// Add a student on their own page, then open them.
  Future<void> _add() async {
    final created = await openStudentForm(context);
    if (created == null || !mounted) return;
    unawaited(_list.load());
    unawaited(openStudent(context, created.card.accountId));
  }

  void _setView(CardView view) {
    if (_view == view) return;
    setState(() => _view = view);
    serviceLocator<LocalStorageService>().setStudentCardView(view == CardView.grid ? 'grid' : 'list');
  }

  void _onScroll() {
    if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 400) _list.loadMore();
  }

  void _onCardTapped(String raw) {
    final uid = NfcCardReader.normalize(raw);
    if (uid.isEmpty || !mounted || ModalRoute.of(context)?.isCurrent != true) return;
    unawaited(HapticFeedback.mediumImpact());
    unawaited(_findAndOpen(uid));
  }

  /// The search field's scan button: tap a card, or type / wedge a card or
  /// admission number.
  Future<void> _scan() async {
    final value = (await showFindStudentSheet(context))?.trim() ?? '';
    if (value.isEmpty || !mounted) return;
    await _findAndOpen(value);
  }

  /// Search for [value] across every student and open the one it names: the
  /// only result, or the one whose card or admission number is exactly
  /// [value]. Several or none leave the results on the list.
  Future<void> _findAndOpen(String value) async {
    _debounce?.cancel();
    _search.text = value;
    _filters
      ..setSearch(value)
      // A scanned card belongs to someone whatever the filters say.
      ..clearFilters()
      ..setStatus('');
    await _list.load();
    // A newer scan or search has taken over, or something covers the list.
    if (!mounted || _search.text != value || ModalRoute.of(context)?.isCurrent != true) return;
    final rows = _list.state.items.map(StudentCard.fromJson).toList();
    final key = value.toUpperCase();
    final uid = NfcCardReader.normalize(value);
    final exact = rows.where((s) => s.admissionNo.toUpperCase() == key || (uid.isNotEmpty && s.cardUid.toUpperCase() == uid)).toList();
    final match = rows.length == 1 ? rows.first : exact.length == 1 ? exact.first : null;
    if (match != null) unawaited(openStudent(context, match.accountId));
  }

  void _onSearch(String value) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 350), () {
      _filters.setSearch(value);
      _list.load();
    });
  }

  void _apply(void Function() change) {
    change();
    _list.load();
  }

  void _open(StudentCard student) => openStudent(context, student.accountId);

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final tablet = context.isTablet;
    final wide = tablet;
    final list = Column(
      children: [
        StudentCommandBar(
          title: 'Students',
          subtitle: 'Card balances, statements & top-ups',
          controller: _search,
          onChanged: _onSearch,
          hint: 'Name, admission no, card or parent',
          tablet: tablet,
          wide: wide,
          onBack: !tablet && context.canPop() ? context.pop : null,
          toggle: CardViewToggle(value: _view, onChanged: _setView),
          action: context.watch<AuthCubit>().hasPermission(PermissionSlug.studentCreate)
              ? AstraButton(label: 'Add', icon: Icons.person_add_alt_1_outlined, expand: false, onTap: _add)
              : null,
          icon: Icons.nfc_rounded,
          onScan: _scan,
        ),
        BlocBuilder<StudentsCubit, StudentsState>(
          bloc: _filters,
          builder: (_, state) => _FilterBar(
            state: state,
            wide: wide,
            onStatus: (v) => _apply(() => _filters.setStatus(v)),
            onCard: (v) => _apply(() => _filters.setCardStatus(v)),
            onGrade: (v) => _apply(() => _filters.setGrade(v)),
            onSection: (v) => _apply(() => _filters.setSection(v)),
            onClear: () => _apply(_filters.clearFilters),
          ),
        ),
        Expanded(
          child: BlocBuilder<PaginatedListCubit, PaginatedListState>(
            bloc: _list,
            builder: (_, state) => _results(p, state, wide: wide),
          ),
        ),
      ],
    );

    final screen = Scaffold(body: AstraBackground(child: list));
    if (tablet) return screen;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: p.isDark ? SystemUiOverlayStyle.light : SystemUiOverlayStyle.dark,
      child: screen,
    );
  }

  Widget _results(AstraPalette p, PaginatedListState state, {required bool wide}) {
    if (state.isLoading && state.items.isEmpty) {
      return const Center(child: CircularProgressIndicator());
    }
    if (state.isEmptyResult) {
      return RefreshIndicator(
        onRefresh: _list.load,
        child: LayoutBuilder(
          builder: (_, c) => ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            children: [
              SizedBox(
                height: c.maxHeight,
                child: EmptyState(
                  icon: state.hasFailed ? Icons.cloud_off_outlined : Icons.search_off,
                  title: state.hasFailed ? 'Could not load' : 'No students found',
                  message: state.hasFailed ? state.errorMessage : 'Try another search or clear the filters.',
                ),
              ),
            ],
          ),
        ),
      );
    }
    final hPad = wide ? 24.0 : 16.0;
    final tiles = _view == CardView.grid;
    StudentCard at(int i) => StudentCard.fromJson(state.items[i]);
    final Widget items;
    if (tiles) {
      // Photo tiles, as on Link Student Card.
      items = SliverGrid.builder(
        gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(
          maxCrossAxisExtent: 190,
          mainAxisExtent: 210,
          crossAxisSpacing: 12,
          mainAxisSpacing: 12,
        ),
        itemCount: state.items.length,
        itemBuilder: (_, i) {
          final student = at(i);
          return StudentCardGridTile(card: student, onTap: () => _open(student));
        },
      );
    } else if (wide) {
      // Rows, wrapped into columns across the width.
      items = SliverGrid.builder(
        gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(
          maxCrossAxisExtent: 460,
          mainAxisExtent: 140,
          crossAxisSpacing: 14,
          mainAxisSpacing: 12,
        ),
        itemCount: state.items.length,
        itemBuilder: (_, i) {
          final student = at(i);
          return _StudentRow(student: student, onTap: () => _open(student));
        },
      );
    } else {
      items = SliverList.separated(
        itemCount: state.items.length,
        separatorBuilder: (_, __) => const SizedBox(height: 9),
        itemBuilder: (_, i) {
          final student = at(i);
          return _StudentRow(student: student, onTap: () => _open(student));
        },
      );
    }
    final content = RefreshIndicator(
      onRefresh: _list.load,
      child: CustomScrollView(
        controller: _scroll,
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          SliverPadding(
            padding: EdgeInsets.fromLTRB(hPad + 2, 4, hPad, 8),
            sliver: SliverToBoxAdapter(
              child: Text(
                '${state.total} ${state.total == 1 ? 'student' : 'students'}',
                style: ui(size: 11.5, weight: FontWeight.w700, color: p.textMuted),
              ),
            ),
          ),
          SliverPadding(padding: EdgeInsets.symmetric(horizontal: hPad), sliver: items),
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 18),
              child: state.loadingMore ? const Center(child: CircularProgressIndicator(strokeWidth: 2.5)) : const SizedBox(height: 24),
            ),
          ),
        ],
      ),
    );
    return wide ? content : MaxWidthBox(maxWidth: 640, child: content);
  }
}

/// Status, card, grade and section — each a chip that opens its choices and
/// applies the one tapped.
class _FilterBar extends StatelessWidget {
  const _FilterBar({
    required this.state,
    required this.onStatus,
    required this.onCard,
    required this.onGrade,
    required this.onSection,
    required this.onClear,
    this.wide = false,
  });

  final StudentsState state;
  final bool wide;
  final ValueChanged<String> onStatus;
  final ValueChanged<String> onCard;
  final ValueChanged<String> onGrade;
  final ValueChanged<String> onSection;
  final VoidCallback onClear;

  static const _statuses = [('active', 'Active'), ('inactive', 'Inactive'), ('graduated', 'Graduated'), ('', 'All statuses')];
  static const _cards = [('', 'Any card'), ('active', 'Card linked'), ('none', 'No card'), ('blocked', 'Card blocked')];

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 52,
      child: ListView(
        scrollDirection: Axis.horizontal,
        padding: EdgeInsets.fromLTRB(wide ? 24 : 16, wide ? 14 : 10, wide ? 24 : 16, 8),
        children: [
          FilterMenuChip<String>(value: state.status, options: _statuses, onSelected: onStatus, active: state.status != 'active'),
          const SizedBox(width: 8),
          FilterMenuChip<String>(value: state.cardStatus, options: _cards, onSelected: onCard, active: state.cardStatus.isNotEmpty),
          if (state.grades.isNotEmpty) ...[
            const SizedBox(width: 8),
            FilterMenuChip<String>(
              value: state.grade,
              options: [('', 'All grades'), for (final g in state.grades) (g, g)],
              onSelected: onGrade,
              active: state.grade.isNotEmpty,
            ),
          ],
          if (state.sections.isNotEmpty) ...[
            const SizedBox(width: 8),
            FilterMenuChip<String>(
              value: state.section,
              options: [('', 'All sections'), for (final s in state.sections) (s, 'Section $s')],
              onSelected: onSection,
              active: state.section.isNotEmpty,
            ),
          ],
          if (state.isFiltered) ...[
            const SizedBox(width: 4),
            TextButton(onPressed: onClear, child: Text('Clear', style: ui(size: 12, weight: FontWeight.w700, color: context.astra.primary))),
          ],
        ],
      ),
    );
  }
}

class _StudentRow extends StatelessWidget {
  const _StudentRow({required this.student, required this.onTap});

  final StudentCard student;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final card = cardStatusOf(student, p);
    final inactive = student.status != 'active';
    return AstraCard(
      onTap: onTap,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          StudentCardTile(card: student),
          const SizedBox(height: 10),
          Wrap(
            spacing: 6,
            runSpacing: 6,
            children: [
              StatusPill(
                label: student.hasCard && !student.isBlocked ? 'Card ${student.cardUid}' : card.shortLabel,
                bg: card.bg,
                fg: card.fg,
                icon: card.icon,
              ),
              if (inactive)
                StatusPill(
                  label: student.status.isEmpty ? 'Inactive' : '${student.status[0].toUpperCase()}${student.status.substring(1)}',
                  bg: p.tint,
                  fg: p.textSecondary,
                ),
            ],
          ),
        ],
      ),
    );
  }
}
