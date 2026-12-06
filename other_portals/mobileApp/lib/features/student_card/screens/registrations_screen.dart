import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';
import 'package:invo/features/auth/logic/auth_cubit/auth_cubit.dart';
import 'package:invo/features/student_card/domain/models/student_registration.dart';
import 'package:invo/features/student_card/logic/registrations_cubit/registrations_cubit.dart';
import 'package:invo/features/student_card/widgets/student_list_chrome.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/domain/constants/mobile_permissions.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/domain/helpers/responsive.dart';
import 'package:invo/shared/logic/paginated_list_cubit/paginated_list_cubit.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/widgets/astra_snack.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';

/// Families waiting from the public registration form — the web
/// `Student Registrations` inbox. Approving makes the children students (and
/// invites a parent who is new to the school); rejecting removes the request.
/// Gated on `student registration.view`; the buttons on
/// `student registration.approve`.
class RegistrationsScreen extends StatefulWidget {
  const RegistrationsScreen({super.key});

  @override
  State<RegistrationsScreen> createState() => _RegistrationsScreenState();
}

class _RegistrationsScreenState extends State<RegistrationsScreen> {
  late final RegistrationsCubit _filters = serviceLocator<RegistrationsCubit>();
  late final PaginatedListCubit _list = PaginatedListCubit(fetch: _filters.fetchPage, errorMessage: 'Could not load the registrations.');
  late final TextEditingController _search = TextEditingController();
  final ScrollController _scroll = ScrollController();
  Timer? _debounce;

  @override
  void initState() {
    super.initState();
    _list.load();
    _scroll.addListener(_onScroll);
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _scroll.dispose();
    _search.dispose();
    _list.close();
    _filters.close();
    super.dispose();
  }

  void _onScroll() {
    if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 400) _list.loadMore();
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

  Future<void> _approve(RegistrationFamily family) async {
    final children = family.children.length;
    final ok = await _confirm(
      title: 'Approve ${family.name}?',
      message: [
        '${children == 1 ? 'Their child becomes a student' : 'Their $children children become students'} and can be given a card.',
        if (family.isNewParent) '${family.name} is new to the school, so they will be sent their parent portal invite.',
      ].join(' '),
      action: 'Approve',
      color: AstraPalette.success,
    );
    if (!ok || !mounted) return;
    final outcome = await _filters.approve(family);
    if (!mounted) return;
    _settle(family, outcome);
  }

  Future<void> _reject(RegistrationFamily family) async {
    final ok = await _confirm(
      title: 'Reject ${family.name}?',
      message: [
        'None of the children are added, and the request is removed.',
        if (family.isNewParent) '${family.name} is removed too, as they came only from this form.',
        'The parent is not told — contact them if they need to know.',
      ].join(' '),
      action: 'Reject',
      color: AstraPalette.danger,
    );
    if (!ok || !mounted) return;
    final outcome = await _filters.reject(family);
    if (!mounted) return;
    _settle(family, outcome);
  }

  /// Drop the decided family and re-read the inbox so the counts are right.
  void _settle(RegistrationFamily family, RegistrationOutcome outcome) {
    if (!outcome.ok) {
      AstraSnack.error(context, outcome.message);
      return;
    }
    unawaited(HapticFeedback.mediumImpact());
    _list.removeWhere((row) => asNum(row['id']).toInt() == family.id);
    unawaited(_list.load());
    if (outcome.delivered == false) {
      AstraSnack.show(context, '${outcome.message} The invite could not be sent — resend it from the parent on the web.', kind: AstraSnackKind.info);
    } else {
      AstraSnack.success(context, outcome.message);
    }
  }

  Future<bool> _confirm({required String title, required String message, required String action, required Color color}) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(title),
        content: Text(message),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: Text(action, style: ui(size: 14, weight: FontWeight.w800, color: color)),
          ),
        ],
      ),
    );
    return ok == true;
  }

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final tablet = context.isTablet;
    final canDecide = context.watch<AuthCubit>().hasPermission(PermissionSlug.studentRegistrationApprove);
    final body = Column(
      children: [
        StudentCommandBar(
          title: 'Registrations',
          subtitle: 'Families waiting from the registration form',
          controller: _search,
          onChanged: _onSearch,
          hint: 'Parent, mobile, QID or child',
          tablet: tablet,
          onBack: context.canPop() ? context.pop : null,
          icon: Icons.how_to_reg_outlined,
        ),
        BlocBuilder<RegistrationsCubit, RegistrationsState>(
          bloc: _filters,
          buildWhen: (a, b) => a.school != b.school || a.parentType != b.parentType || a.schools != b.schools
              || a.families != b.families || a.students != b.students || a.existingParents != b.existingParents,
          builder: (_, state) => _FilterBar(
            state: state,
            onParentType: (v) => _apply(() => _filters.setParentType(v)),
            onSchool: (v) => _apply(() => _filters.setSchool(v)),
            onClear: () => _apply(_filters.clearFilters),
          ),
        ),
        Expanded(
          child: BlocBuilder<RegistrationsCubit, RegistrationsState>(
            bloc: _filters,
            buildWhen: (a, b) => a.deciding != b.deciding,
            builder: (_, filters) => BlocBuilder<PaginatedListCubit, PaginatedListState>(
              bloc: _list,
              builder: (_, state) => _results(state, tablet: tablet, deciding: filters.deciding, canDecide: canDecide),
            ),
          ),
        ),
      ],
    );
    final screen = Scaffold(body: AstraBackground(child: body));
    if (tablet) return screen;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: p.isDark ? SystemUiOverlayStyle.light : SystemUiOverlayStyle.dark,
      child: screen,
    );
  }

  Widget _results(PaginatedListState state, {required bool tablet, required int? deciding, required bool canDecide}) {
    if (state.isLoading && state.items.isEmpty) {
      return const Center(child: CircularProgressIndicator());
    }
    if (state.isEmptyResult) {
      final filtered = _filters.state.isFiltered || _filters.state.search.trim().isNotEmpty;
      return RefreshIndicator(
        onRefresh: _list.load,
        child: LayoutBuilder(
          builder: (_, c) => ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            children: [
              SizedBox(
                height: c.maxHeight,
                child: EmptyState(
                  icon: state.hasFailed ? Icons.cloud_off_outlined : Icons.how_to_reg_outlined,
                  title: state.hasFailed ? 'Could not load' : (filtered ? 'No matching registrations' : 'No registrations waiting'),
                  message: state.hasFailed
                      ? state.errorMessage
                      : (filtered ? 'Try another search or clear the filters.' : 'Families who fill in the registration form show here for approval.'),
                ),
              ),
            ],
          ),
        ),
      );
    }
    final hPad = tablet ? 18.0 : 16.0;
    final content = RefreshIndicator(
      onRefresh: _list.load,
      child: CustomScrollView(
        controller: _scroll,
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          SliverPadding(
            padding: EdgeInsets.fromLTRB(hPad, 4, hPad, 0),
            sliver: SliverList.separated(
              itemCount: state.items.length,
              separatorBuilder: (_, __) => const SizedBox(height: 10),
              itemBuilder: (_, i) {
                final family = RegistrationFamily.fromJson(state.items[i]);
                return _FamilyCard(
                  family: family,
                  busy: deciding == family.id,
                  locked: deciding != null && deciding != family.id,
                  onApprove: canDecide ? () => _approve(family) : null,
                  onReject: canDecide ? () => _reject(family) : null,
                );
              },
            ),
          ),
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 18),
              child: state.loadingMore ? const Center(child: CircularProgressIndicator(strokeWidth: 2.5)) : const SizedBox(height: 24),
            ),
          ),
        ],
      ),
    );
    return MaxWidthBox(maxWidth: tablet ? 760 : 640, child: content);
  }
}

/// The waiting counts, then the parent and school choices.
class _FilterBar extends StatelessWidget {
  const _FilterBar({required this.state, required this.onParentType, required this.onSchool, required this.onClear});

  final RegistrationsState state;
  final ValueChanged<String> onParentType;
  final ValueChanged<int?> onSchool;
  final VoidCallback onClear;

  static const _parents = [('', 'All parents'), ('new', 'New parents'), ('existing', 'Existing parents')];

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    String plural(int n, String one, String many) => '$n ${n == 1 ? one : many}';
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(18, 12, 16, 0),
          child: Text(
            [
              plural(state.families, 'family', 'families'),
              plural(state.students, 'child', 'children'),
              if (state.existingParents > 0) '${state.existingParents} already ${state.existingParents == 1 ? 'a parent' : 'parents'} here',
            ].join(' · '),
            style: ui(size: 11.5, weight: FontWeight.w700, color: p.textMuted),
          ),
        ),
        SizedBox(
          height: 52,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.fromLTRB(16, 10, 16, 8),
            children: [
              FilterMenuChip<String>(value: state.parentType, options: _parents, onSelected: onParentType, active: state.parentType.isNotEmpty),
              if (state.schools.length > 1 || state.school != null) ...[
                const SizedBox(width: 8),
                FilterMenuChip<int?>(
                  value: state.school,
                  options: [
                    (null, 'All schools'),
                    for (final s in state.schools) (s.id, '${s.name} (${s.count})'),
                  ],
                  onSelected: onSchool,
                  active: state.school != null,
                ),
              ],
              if (state.isFiltered) ...[
                const SizedBox(width: 4),
                TextButton(onPressed: onClear, child: Text('Clear', style: ui(size: 12, weight: FontWeight.w700, color: p.primary))),
              ],
            ],
          ),
        ),
      ],
    );
  }
}

/// One parent and the children they registered, with the decision buttons.
class _FamilyCard extends StatelessWidget {
  const _FamilyCard({required this.family, required this.busy, required this.locked, this.onApprove, this.onReject});

  final RegistrationFamily family;

  /// This family is being approved or rejected right now.
  final bool busy;

  /// Another family is — wait for it before deciding this one.
  final bool locked;

  /// Null when the user may only look.
  final VoidCallback? onApprove;
  final VoidCallback? onReject;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final contact = [family.mobile, family.email].where((e) => e.isNotEmpty).join(' · ');
    final submitted = Dates.human(family.submittedAt);
    final enabled = !busy && !locked;
    return AstraCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              IconChip(icon: Icons.family_restroom_rounded, size: 40, radius: 12, bg: p.tint, fg: p.primary),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(family.name, style: ui(size: 15, weight: FontWeight.w800, color: p.ink)),
                    if (contact.isNotEmpty) ...[
                      const SizedBox(height: 2),
                      Text(contact, style: ui(size: 12, weight: FontWeight.w600, color: p.textSecondary)),
                    ],
                    if (family.idNo.isNotEmpty) ...[
                      const SizedBox(height: 1),
                      Text('QID ${family.idNo}', style: ui(size: 11.5, weight: FontWeight.w600, color: p.textMuted)),
                    ],
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Wrap(
            spacing: 6,
            runSpacing: 6,
            children: [
              family.isNewParent
                  ? StatusPill(label: 'New parent', bg: p.goldTint, fg: p.goldText, icon: Icons.fiber_new_outlined)
                  : StatusPill(label: 'Existing parent', bg: p.tint, fg: p.primary, icon: Icons.verified_user_outlined),
              if (submitted.isNotEmpty) StatusPill(label: 'Sent $submitted', bg: p.tint, fg: p.textSecondary),
            ],
          ),
          const SizedBox(height: 12),
          for (final child in family.children) _ChildRow(child: child),
          if (onApprove != null) ...[
            if (family.isNewParent)
              Padding(
                padding: const EdgeInsets.only(top: 2, bottom: 10),
                child: Text('Approving sends ${family.name} their parent portal invite.',
                    style: ui(size: 11.5, weight: FontWeight.w600, color: p.textMuted)),
              )
            else
              const SizedBox(height: 4),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: enabled ? onReject : null,
                    icon: const Icon(Icons.close_rounded, size: 18),
                    label: Text('Reject', style: ui(size: 14, weight: FontWeight.w800, color: enabled ? AstraPalette.danger : p.textMuted)),
                    style: OutlinedButton.styleFrom(
                      foregroundColor: AstraPalette.danger,
                      side: BorderSide(color: AstraPalette.danger.withValues(alpha: enabled ? 0.45 : 0.2), width: 1.4),
                      padding: const EdgeInsets.symmetric(vertical: 15),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(context.astraTheme.rCard)),
                    ),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: AstraButton(label: 'Approve', icon: Icons.check_rounded, busy: busy, onTap: enabled ? onApprove : null),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

class _ChildRow extends StatelessWidget {
  const _ChildRow({required this.child});

  final RegisteredChild child;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final details = [
      if (child.classLabel.isNotEmpty) child.classLabel,
      if (child.school.isNotEmpty) child.school,
      if (child.admissionNo.isNotEmpty) 'Reg ${child.admissionNo}',
      if (child.idNo.isNotEmpty) 'QID ${child.idNo}',
    ].join(' · ');
    return Container(
      width: double.infinity,
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: p.isDark ? Colors.white.withValues(alpha: 0.04) : Colors.black.withValues(alpha: 0.025),
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: p.hairline),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(Icons.school_outlined, size: 18, color: p.textSecondary),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(child.name, style: ui(size: 13.5, weight: FontWeight.w700, color: p.ink)),
                if (details.isNotEmpty) ...[
                  const SizedBox(height: 2),
                  Text(details, style: ui(size: 11.5, weight: FontWeight.w600, color: p.textSecondary)),
                ],
                if (child.notes.isNotEmpty) ...[
                  const SizedBox(height: 4),
                  Text('“${child.notes}”', style: ui(size: 11.5, weight: FontWeight.w500, color: p.textMuted)),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}
