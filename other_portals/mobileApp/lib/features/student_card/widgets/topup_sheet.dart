import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:invo/features/student_card/domain/models/student_profile.dart';
import 'package:invo/features/student_card/domain/repository/student_repository.dart';
import 'package:invo/features/student_card/logic/student_detail_cubit/student_detail_cubit.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';
import 'package:invo/shared/widgets/offline_banner.dart';

/// Record money paid onto (or taken back off) a student's card at the counter.
/// Returns the direction posted, or null when dismissed. The cubit already
/// holds the new balance by the time this returns.
///
/// [canAdd] / [canDeduct] decide whether the direction can be switched here.
Future<TopupDirection?> showTopupSheet(
  BuildContext context, {
  required StudentDetailCubit cubit,
  required StudentProfile profile,
  required TopupDirection direction,
  required bool canAdd,
  required bool canDeduct,
}) =>
    showModalBottomSheet<TopupDirection>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => _TopupSheet(cubit: cubit, profile: profile, initial: direction, canAdd: canAdd, canDeduct: canDeduct),
    );

class _TopupSheet extends StatefulWidget {
  const _TopupSheet({
    required this.cubit,
    required this.profile,
    required this.initial,
    required this.canAdd,
    required this.canDeduct,
  });

  final StudentDetailCubit cubit;
  final StudentProfile profile;
  final TopupDirection initial;
  final bool canAdd;
  final bool canDeduct;

  @override
  State<_TopupSheet> createState() => _TopupSheetState();
}

class _TopupSheetState extends State<_TopupSheet> {
  late TopupDirection _direction = widget.initial;
  late final TextEditingController _amount = TextEditingController();
  late final TextEditingController _reason = TextEditingController();
  late int? _methodId = widget.profile.topupMethods.isEmpty ? null : widget.profile.topupMethods.first.id;
  String? _error;

  @override
  void initState() {
    super.initState();
    _amount.addListener(_rebuild);
  }

  @override
  void dispose() {
    _amount.removeListener(_rebuild);
    _amount.dispose();
    _reason.dispose();
    super.dispose();
  }

  void _rebuild() => setState(() {});

  bool get _adding => _direction == TopupDirection.add;
  double get _value => double.tryParse(_amount.text.trim()) ?? 0;

  Future<void> _submit() async {
    final amount = _value;
    final reason = _reason.text.trim();
    final balance = widget.profile.card.balance;
    final String? problem = amount <= 0
        ? 'Enter an amount greater than zero.'
        : !_adding && amount > balance
            ? 'The card holds ${Money.of(balance)}, so ${Money.of(amount)} cannot be taken off it.'
            : _methodId == null
                ? 'Choose how the money was paid.'
                : reason.isEmpty
                    ? 'Enter a reason for this entry.'
                    : null;
    if (problem != null) {
      setState(() => _error = problem);
      return;
    }
    setState(() => _error = null);
    final error = await widget.cubit.topup(direction: _direction, amount: amount, paymentMethodId: _methodId!, reason: reason);
    if (!mounted) return;
    if (error == null) {
      Navigator.pop(context, _direction);
    } else {
      setState(() => _error = error);
    }
  }

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final card = widget.profile.card;
    final after = _adding ? card.balance + _value : card.balance - _value;
    final soft = p.isDark ? Colors.white.withValues(alpha: 0.07) : Colors.black.withValues(alpha: 0.045);

    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
      child: Container(
        decoration: BoxDecoration(color: p.sheet, borderRadius: const BorderRadius.vertical(top: Radius.circular(30))),
        padding: EdgeInsets.fromLTRB(20, 16, 20, 20 + OfflineBanner.floatingClearance(context)),
        child: SafeArea(
          top: false,
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                SectionLabel(_adding ? 'Top up card' : 'Deduct from card'),
                const SizedBox(height: 4),
                Text(card.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: serif(size: 22, color: p.ink)),
                if (widget.canAdd && widget.canDeduct) ...[
                  const SizedBox(height: 14),
                  Container(
                    padding: const EdgeInsets.all(4),
                    decoration: BoxDecoration(color: soft, borderRadius: BorderRadius.circular(13)),
                    child: Row(
                      children: [
                        for (final (d, label) in const [(TopupDirection.add, 'Add money'), (TopupDirection.deduct, 'Take off')])
                          Expanded(
                            child: GestureDetector(
                              onTap: () => setState(() {
                                _direction = d;
                                _error = null;
                              }),
                              child: AnimatedContainer(
                                duration: const Duration(milliseconds: 160),
                                padding: const EdgeInsets.symmetric(vertical: 9),
                                alignment: Alignment.center,
                                decoration: BoxDecoration(
                                  color: _direction == d ? p.cardSolid : Colors.transparent,
                                  borderRadius: BorderRadius.circular(9),
                                ),
                                child: Text(label,
                                    style: ui(size: 12.5, weight: FontWeight.w700, color: _direction == d ? p.primary : p.textSecondary)),
                              ),
                            ),
                          ),
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: 16),
                _label(p, 'AMOUNT'),
                const SizedBox(height: 6),
                TextField(
                  controller: _amount,
                  autofocus: true,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'^\d*\.?\d{0,3}'))],
                  style: serif(size: 26, color: p.ink),
                  decoration: InputDecoration(
                    prefixText: Money.symbol,
                    prefixStyle: ui(size: 15, weight: FontWeight.w700, color: p.textMuted),
                    hintText: '0.00',
                    filled: true,
                    fillColor: p.card,
                    contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(14), borderSide: BorderSide.none),
                  ),
                ),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Text('Balance ${Money.of(card.balance)}', style: ui(size: 12, weight: FontWeight.w700, color: p.textMuted)),
                    if (_value > 0) ...[
                      Icon(Icons.arrow_right_alt_rounded, size: 18, color: p.textMuted),
                      Text(Money.of(after),
                          style: ui(size: 12, weight: FontWeight.w800, color: after < 0 ? AstraPalette.danger : p.primary)),
                    ],
                  ],
                ),
                const SizedBox(height: 16),
                _label(p, _adding ? 'PAID IN' : 'PAID BACK FROM'),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    for (final m in widget.profile.topupMethods)
                      GestureDetector(
                        onTap: () => setState(() => _methodId = m.id),
                        child: AnimatedContainer(
                          duration: const Duration(milliseconds: 140),
                          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                          decoration: BoxDecoration(
                            color: _methodId == m.id ? p.tint : p.card,
                            borderRadius: BorderRadius.circular(12),
                            border: Border.all(color: _methodId == m.id ? p.primary : p.hairline, width: _methodId == m.id ? 1.5 : 1),
                          ),
                          child: Text(m.name,
                              style: ui(size: 13, weight: FontWeight.w700, color: _methodId == m.id ? p.primary : p.textSecondary)),
                        ),
                      ),
                  ],
                ),
                const SizedBox(height: 16),
                _label(p, 'REASON'),
                const SizedBox(height: 6),
                TextField(
                  controller: _reason,
                  textCapitalization: TextCapitalization.sentences,
                  maxLength: 255,
                  style: ui(size: 14, weight: FontWeight.w600, color: p.ink),
                  decoration: InputDecoration(
                    counterText: '',
                    hintText: _adding ? 'e.g. Cash handed in at the office' : 'e.g. Balance paid back on leaving',
                    hintStyle: ui(size: 13, weight: FontWeight.w500, color: p.textMuted),
                    filled: true,
                    fillColor: p.card,
                    contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(14), borderSide: BorderSide.none),
                  ),
                ),
                if (_error != null) ...[
                  const SizedBox(height: 12),
                  Text(_error!, style: ui(size: 12.5, weight: FontWeight.w700, color: AstraPalette.danger)),
                ],
                const SizedBox(height: 18),
                BlocBuilder<StudentDetailCubit, StudentDetailState>(
                  bloc: widget.cubit,
                  buildWhen: (a, b) => a.saving != b.saving,
                  builder: (_, state) => AstraButton(
                    label: _adding ? 'Record top-up' : 'Deduct from card',
                    subtitle: _value > 0 ? Money.of(_value) : null,
                    icon: _adding ? Icons.add_rounded : Icons.remove_rounded,
                    busy: state.saving,
                    onTap: state.saving ? null : _submit,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _label(AstraPalette p, String text) =>
      Text(text, style: ui(size: 10, weight: FontWeight.w800, color: p.textMuted, letterSpacing: 0.8));
}
