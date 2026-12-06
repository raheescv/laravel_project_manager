import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';
import 'package:invo/features/auth/logic/auth_cubit/auth_cubit.dart';
import 'package:invo/features/student_card/domain/models/student_card.dart';
import 'package:invo/features/student_card/domain/models/student_profile.dart';
import 'package:invo/features/student_card/domain/models/student_statement.dart';
import 'package:invo/features/student_card/domain/repository/student_repository.dart';
import 'package:invo/features/student_card/logic/student_detail_cubit/student_detail_cubit.dart';
import 'package:invo/features/student_card/widgets/student_chrome.dart';
import 'package:invo/features/student_card/widgets/tap_card_sheet.dart';
import 'package:invo/features/student_card/widgets/topup_sheet.dart';
import 'package:invo/features/student_card/screens/student_form_screen.dart';
import 'package:invo/shared/domain/constants/data_fetching_status.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/domain/constants/mobile_permissions.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/domain/helpers/responsive.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/utils/router/routes.dart';
import 'package:invo/shared/widgets/astra_snack.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';

/// Opens a student: on a tablet a drawer over the page it was opened from
/// (the Students list), on a phone their own page.
Future<void> openStudent(BuildContext context, int accountId) {
  if (!context.isTablet) return context.push(Routes.student(accountId));
  return showStudentDrawer<void>(context, StudentDetailScreen(accountId: accountId));
}

/// A student as its own page — a drawer over the Students list on a tablet,
/// a routed page on a phone or from a deep link.
class StudentDetailScreen extends StatelessWidget {
  const StudentDetailScreen({super.key, required this.accountId});

  final int accountId;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final screen = Scaffold(body: AstraBackground(child: StudentDetailView(accountId: accountId)));
    if (context.isTablet) return screen;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: p.isDark ? SystemUiOverlayStyle.light : SystemUiOverlayStyle.dark,
      child: screen,
    );
  }
}

/// One student: who they are, what the card holds and can spend, top-up /
/// deduct, guardians, and the card statement.
class StudentDetailView extends StatefulWidget {
  const StudentDetailView({super.key, required this.accountId});

  final int accountId;

  @override
  State<StudentDetailView> createState() => _StudentDetailViewState();
}

class _StudentDetailViewState extends State<StudentDetailView> {
  late final StudentDetailCubit _cubit = serviceLocator<StudentDetailCubit>(param1: widget.accountId);

  @override
  void initState() {
    super.initState();
    _cubit.load();
  }

  @override
  void dispose() {
    _cubit.close();
    super.dispose();
  }

  Future<void> _record(StudentProfile profile, TopupDirection direction) async {
    final auth = context.read<AuthCubit>();
    final saved = await showTopupSheet(
      context,
      cubit: _cubit,
      profile: profile,
      direction: direction,
      canAdd: auth.hasPermission(PermissionSlug.studentTopupCreate),
      canDeduct: auth.hasPermission(PermissionSlug.studentTopupRefund),
    );
    if (saved != null && mounted) {
      AstraSnack.success(context, saved == TopupDirection.add ? 'Top-up recorded' : 'Amount deducted from the card');
    }
  }

  Future<void> _edit() async {
    final saved = await openStudentForm(context, accountId: widget.accountId);
    if (saved == null || !mounted) return;
    _cubit.setProfile(saved);
    AstraSnack.success(context, 'Student updated');
  }

  /// Read the card on the device, then link it — replacing (and unblocking)
  /// any card the student had.
  Future<void> _linkCard(StudentProfile profile) async {
    final name = profile.card.name;
    final uid = await showReadCardUidSheet(context, studentName: name);
    if (uid == null || !mounted) return;
    final error = await _cubit.linkCard(uid);
    if (!mounted) return;
    if (error != null) {
      AstraSnack.error(context, error);
    } else {
      AstraSnack.success(context, 'Card $uid linked to $name');
    }
  }

  Future<void> _delete(StudentProfile profile) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Delete ${profile.card.name}?'),
        content: const Text(
            'Only for a student added by mistake. A student who has used their card cannot be deleted — set them Inactive or Graduated instead.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: Text('Delete', style: ui(size: 14, weight: FontWeight.w800, color: AstraPalette.danger)),
          ),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    final error = await _cubit.delete();
    if (!mounted) return;
    if (error != null) {
      AstraSnack.error(context, error);
      return;
    }
    // Said on the page left behind — the list — as this one closes.
    final navigator = Navigator.of(context);
    AstraSnack.success(navigator.context, '${profile.card.name} deleted');
    unawaited(navigator.maybePop());
  }

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final tablet = context.isTablet;
    final hPad = tablet ? 22.0 : 16.0;
    final auth = context.watch<AuthCubit>();
    final canEdit = auth.hasPermission(PermissionSlug.studentEdit);
    final canDelete = auth.hasPermission(PermissionSlug.studentDelete);
    final canLink = auth.hasPermission(PermissionSlug.studentCardAssign);
    return BlocBuilder<StudentDetailCubit, StudentDetailState>(
      bloc: _cubit,
      builder: (context, state) {
        final profile = state.profile;
        final Widget body;
        if (profile == null) {
          body = state.status == DataFetchStatus.failed
              ? EmptyState(
                  icon: Icons.cloud_off_outlined,
                  title: 'Could not load the student',
                  message: state.errorMessage,
                  action: AstraButton(label: 'Try again', expand: false, onTap: _cubit.load),
                )
              : const Center(child: CircularProgressIndicator());
        } else {
          final lines = state.statement?.lines.reversed.toList() ?? const <StatementLine>[];
          body = RefreshIndicator(
            onRefresh: _cubit.load,
            child: CustomScrollView(
              physics: const AlwaysScrollableScrollPhysics(),
              slivers: [
                SliverPadding(
                  padding: EdgeInsets.fromLTRB(hPad, tablet ? 20 : 14, hPad, 0),
                  sliver: SliverList.list(
                    children: [
                      _Hero(
                        card: profile.card,
                        onEdit: canEdit ? _edit : null,
                        onDelete: canDelete && !state.saving ? () => _delete(profile) : null,
                        onLinkCard: canLink ? (state.saving ? () {} : () => _linkCard(profile)) : null,
                      ),
                      const SizedBox(height: 14),
                      _Actions(profile: profile, onRecord: (d) => _record(profile, d)),
                      const SizedBox(height: 22),
                      const SectionLabel('GUARDIANS'),
                      const SizedBox(height: 8),
                      _Guardians(guardians: profile.guardians),
                      const SizedBox(height: 22),
                      _StatementHeader(state: state, onPeriod: _cubit.loadStatement),
                      const SizedBox(height: 10),
                    ],
                  ),
                ),
                if (state.statementStatus == DataFetchStatus.waiting && state.statement == null)
                  const SliverToBoxAdapter(
                    child: Padding(padding: EdgeInsets.all(28), child: Center(child: CircularProgressIndicator(strokeWidth: 2.5))),
                  )
                else if (state.statementStatus == DataFetchStatus.failed)
                  SliverToBoxAdapter(
                    child: Padding(
                      padding: EdgeInsets.symmetric(horizontal: hPad, vertical: 16),
                      child: Text(state.statementError ?? 'Could not load the statement.',
                          textAlign: TextAlign.center, style: ui(size: 12.5, weight: FontWeight.w600, color: AstraPalette.danger)),
                    ),
                  )
                else if (lines.isEmpty)
                  SliverToBoxAdapter(
                    child: Padding(
                      padding: EdgeInsets.symmetric(horizontal: hPad, vertical: 22),
                      child: Text('No card activity in this period.',
                          textAlign: TextAlign.center, style: ui(size: 12.5, weight: FontWeight.w600, color: p.textMuted)),
                    ),
                  )
                else
                  SliverPadding(
                    padding: EdgeInsets.symmetric(horizontal: hPad),
                    sliver: SliverList.separated(
                      itemCount: lines.length,
                      separatorBuilder: (_, __) => const SizedBox(height: 8),
                      itemBuilder: (_, i) => _StatementRow(line: lines[i]),
                    ),
                  ),
                const SliverToBoxAdapter(child: SizedBox(height: 32)),
              ],
            ),
          );
        }

        return Column(
          children: [
            StudentPageBar(title: profile?.card.name ?? 'Student'),
            Expanded(child: MaxWidthBox(maxWidth: tablet ? 960 : 640, child: body)),
          ],
        );
      },
    );
  }
}

/// Photo, name, class, card — and what the card holds and can spend.
class _Hero extends StatelessWidget {
  const _Hero({required this.card, this.onEdit, this.onDelete, this.onLinkCard});

  final StudentCard card;

  /// Each null when the user may not do it.
  final VoidCallback? onEdit;
  final VoidCallback? onDelete;
  final VoidCallback? onLinkCard;

  @override
  Widget build(BuildContext context) {
    final cardLabel = card.isBlocked
        ? 'Card ${card.cardUid} · blocked'
        : card.hasCard
            ? 'Card ${card.cardUid}'
            : 'No card linked';
    final subtitle = [card.classLabel, if (card.admissionNo.isNotEmpty && card.classLabel != card.admissionNo) 'Adm ${card.admissionNo}']
        .where((e) => e.isNotEmpty)
        .join(' · ');

    return StudentHero(
      title: card.name,
      imageUrl: card.imageUrl,
      subtitle: subtitle,
      pills: [
        HeroPill(icon: card.isBlocked ? Icons.block_rounded : Icons.nfc_rounded, label: cardLabel, alert: card.isBlocked),
        if (onLinkCard != null)
          HeroAction(
            icon: Icons.contactless_outlined,
            label: card.hasCard ? 'Replace card' : 'Link card',
            pulse: !card.hasCard,
            onTap: onLinkCard!,
          ),
        if (card.status != 'active')
          HeroPill(icon: Icons.pause_circle_outline, label: card.status.isEmpty ? 'Inactive' : '${card.status[0].toUpperCase()}${card.status.substring(1)}'),
      ],
      menu: onEdit == null && onDelete == null
          ? null
          : PopupMenuButton<String>(
              tooltip: 'Student options',
              icon: const Icon(Icons.more_vert_rounded, color: Colors.white),
              position: PopupMenuPosition.under,
              onSelected: (v) => v == 'edit' ? onEdit?.call() : onDelete?.call(),
              itemBuilder: (_) => [
                if (onEdit != null)
                  const PopupMenuItem(value: 'edit', child: ListTile(dense: true, leading: Icon(Icons.edit_outlined), title: Text('Edit student'))),
                if (onDelete != null)
                  PopupMenuItem(
                    value: 'delete',
                    child: ListTile(
                      dense: true,
                      leading: const Icon(Icons.delete_outline_rounded, color: AstraPalette.danger),
                      title: Text('Delete student', style: ui(size: 14, weight: FontWeight.w600, color: AstraPalette.danger)),
                    ),
                  ),
              ],
            ),
      footer: Row(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Expanded(child: HeroFigure(label: 'CARD BALANCE', value: Money.of(card.balance), big: true)),
          HeroFigure(label: 'CAN SPEND', value: Money.of(card.available)),
          if (card.overdraftLimit > 0) ...[
            const SizedBox(width: 18),
            HeroFigure(label: 'OVERDRAFT', value: Money.of(card.overdraftLimit)),
          ],
        ],
      ),
    );
  }
}

/// Top up / Deduct, each shown only to whoever may do it.
class _Actions extends StatelessWidget {
  const _Actions({required this.profile, required this.onRecord});

  final StudentProfile profile;
  final ValueChanged<TopupDirection> onRecord;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final auth = context.watch<AuthCubit>();
    final canAdd = auth.hasPermission(PermissionSlug.studentTopupCreate);
    final canDeduct = auth.hasPermission(PermissionSlug.studentTopupRefund);
    if (!canAdd && !canDeduct) return const SizedBox.shrink();
    if (profile.topupMethods.isEmpty) {
      return AstraCard(
        child: Row(
          children: [
            Icon(Icons.info_outline, size: 18, color: p.textSecondary),
            const SizedBox(width: 10),
            Expanded(
              child: Text('No payment methods are set up, so top-ups cannot be recorded. Add them under Settings → Payment Methods on the web.',
                  style: ui(size: 12, weight: FontWeight.w600, color: p.textSecondary)),
            ),
          ],
        ),
      );
    }
    return Row(
      children: [
        if (canAdd)
          Expanded(child: AstraButton(label: 'Top up', icon: Icons.add_rounded, onTap: () => onRecord(TopupDirection.add))),
        if (canAdd && canDeduct) const SizedBox(width: 10),
        if (canDeduct)
          Expanded(
            child: OutlinedButton.icon(
              onPressed: () => onRecord(TopupDirection.deduct),
              icon: const Icon(Icons.remove_rounded, size: 18),
              label: Text('Deduct', style: ui(size: 14, weight: FontWeight.w800, color: p.primary)),
              style: OutlinedButton.styleFrom(
                foregroundColor: p.primary,
                side: BorderSide(color: p.primary.withValues(alpha: 0.45), width: 1.4),
                padding: const EdgeInsets.symmetric(vertical: 15),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(context.astraTheme.rCard)),
              ),
            ),
          ),
      ],
    );
  }
}

class _Guardians extends StatelessWidget {
  const _Guardians({required this.guardians});

  final List<StudentGuardian> guardians;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    if (guardians.isEmpty) {
      return AstraCard(child: Text('No guardians on file.', style: ui(size: 12.5, weight: FontWeight.w600, color: p.textMuted)));
    }
    return AstraCard(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
      child: Column(
        children: [
          for (final (i, g) in guardians.indexed) ...[
            if (i > 0) Divider(height: 1, color: p.hairline),
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 10),
              child: Row(
                children: [
                  IconChip(icon: Icons.person_outline, size: 36),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Flexible(
                              child: Text(g.name,
                                  maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 13.5, weight: FontWeight.w800, color: p.ink)),
                            ),
                            if (g.isPrimary) ...[
                              const SizedBox(width: 6),
                              StatusPill(label: 'Primary', bg: p.goldTint, fg: p.goldText),
                            ],
                          ],
                        ),
                        const SizedBox(height: 2),
                        Text(
                          [if (g.relation.isNotEmpty) '${g.relation[0].toUpperCase()}${g.relation.substring(1)}', if (g.mobile.isNotEmpty) g.mobile, if (g.email.isNotEmpty) g.email]
                              .join(' · '),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: ui(size: 11.5, weight: FontWeight.w600, color: p.textMuted),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}

/// "Statement", the period switch, and the period's totals.
class _StatementHeader extends StatelessWidget {
  const _StatementHeader({required this.state, required this.onPeriod});

  final StudentDetailState state;
  final ValueChanged<StatementPeriod> onPeriod;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final soft = p.isDark ? Colors.white.withValues(alpha: 0.07) : Colors.black.withValues(alpha: 0.045);
    final s = state.statement;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            const Expanded(child: SectionLabel('STATEMENT')),
            if (state.statementStatus == DataFetchStatus.waiting && s != null)
              const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2)),
          ],
        ),
        const SizedBox(height: 8),
        Container(
          padding: const EdgeInsets.all(4),
          decoration: BoxDecoration(color: soft, borderRadius: BorderRadius.circular(13)),
          child: Row(
            children: [
              for (final period in StatementPeriod.values)
                Expanded(
                  child: GestureDetector(
                    onTap: () {
                      if (state.period != period) onPeriod(period);
                    },
                    child: AnimatedContainer(
                      duration: const Duration(milliseconds: 160),
                      padding: const EdgeInsets.symmetric(vertical: 8),
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        color: state.period == period ? p.cardSolid : Colors.transparent,
                        borderRadius: BorderRadius.circular(9),
                      ),
                      child: Text(period.label,
                          style: ui(size: 12, weight: FontWeight.w700, color: state.period == period ? p.primary : p.textSecondary)),
                    ),
                  ),
                ),
            ],
          ),
        ),
        if (s != null) ...[
          const SizedBox(height: 10),
          Row(
            children: [
              Expanded(child: _Stat(label: 'Opening', value: Money.of(s.opening), color: p.ink)),
              Expanded(child: _Stat(label: 'In', value: '+${Money.of(s.credit)}', color: AstraPalette.success)),
              Expanded(child: _Stat(label: 'Out', value: '−${Money.of(s.debit)}', color: AstraPalette.danger)),
              Expanded(child: _Stat(label: 'Closing', value: Money.of(s.closing), color: p.ink)),
            ],
          ),
        ],
      ],
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({required this.label, required this.value, required this.color});

  final String label;
  final String value;
  final Color color;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label.toUpperCase(), style: ui(size: 9.5, weight: FontWeight.w800, color: p.textMuted, letterSpacing: 0.7)),
        const SizedBox(height: 2),
        FittedBox(
          fit: BoxFit.scaleDown,
          alignment: Alignment.centerLeft,
          child: Text(value, style: ui(size: 13, weight: FontWeight.w800, color: color)),
        ),
      ],
    );
  }
}

class _StatementRow extends StatelessWidget {
  const _StatementRow({required this.line});

  final StatementLine line;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final color = line.isIn ? AstraPalette.success : AstraPalette.danger;
    final detail = [Dates.human(line.date), if (line.reference.isNotEmpty) line.reference].join(' · ');
    return AstraCard(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      child: Row(
        children: [
          IconChip(
            icon: line.isIn ? Icons.south_west_rounded : Icons.north_east_rounded,
            size: 36,
            bg: line.isIn ? p.successTint : p.dangerTint,
            fg: color,
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(line.type, maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 13.5, weight: FontWeight.w800, color: p.ink)),
                if (line.description.isNotEmpty) ...[
                  const SizedBox(height: 1),
                  Text(line.description,
                      maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 11.5, weight: FontWeight.w600, color: p.textSecondary)),
                ],
                const SizedBox(height: 1),
                Text(detail, maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 11, weight: FontWeight.w600, color: p.textMuted)),
              ],
            ),
          ),
          const SizedBox(width: 10),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Text('${line.isIn ? '+' : '−'}${Money.of(line.amount)}', style: ui(size: 14, weight: FontWeight.w800, color: color)),
              const SizedBox(height: 2),
              Text('Bal ${Money.of(line.balance)}', style: ui(size: 10.5, weight: FontWeight.w700, color: p.textMuted)),
            ],
          ),
        ],
      ),
    );
  }
}
