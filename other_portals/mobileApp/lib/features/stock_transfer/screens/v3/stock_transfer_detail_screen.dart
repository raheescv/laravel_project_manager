import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/domain/helpers/responsive.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/widgets/astra_snack.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';
import 'package:invo/shared/widgets/qty_input_sheet.dart';
import 'package:invo/shared/widgets/tablet_widgets.dart';

import '../../domain/models/stock_transfer_models.dart';
import '../../logic/stock_transfer_cubit/stock_transfer_cubit.dart';
import '../../widgets/v3/transfer_widgets.dart';

/// One transfer or stock request: its lines, who it is waiting on, its history,
/// and — when it is this branch's turn — the approve / confirm receipt / reject /
/// cancel actions.
///
/// Pushed as a page on a phone; embedded beside the list on a tablet, where
/// [onChanged] keeps the list row in step and [onClose] dismisses the pane.
class StockTransferDetailScreen extends StatefulWidget {
  const StockTransferDetailScreen({
    super.key,
    required this.id,
    this.embedded = false,
    this.onChanged,
    this.onClose,
  });

  final int id;
  final bool embedded;
  final ValueChanged<StockTransfer>? onChanged;
  final VoidCallback? onClose;

  @override
  State<StockTransferDetailScreen> createState() => _StockTransferDetailScreenState();
}

class _StockTransferDetailScreenState extends State<StockTransferDetailScreen> {
  final _cubit = StockTransferCubit();

  StockTransfer? _transfer;
  bool _loading = true;
  bool _busy = false;
  String? _error;

  /// Edited quantity per line id while approving or confirming receipt.
  Map<int, double> _qty = {};

  @override
  void initState() {
    super.initState();
    unawaited(_load());
  }

  @override
  void didUpdateWidget(covariant StockTransferDetailScreen old) {
    super.didUpdateWidget(old);
    if (old.id != widget.id) unawaited(_load());
  }

  @override
  void dispose() {
    unawaited(_cubit.close());
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    final id = widget.id;
    final t = await _cubit.show(id);
    if (!mounted || id != widget.id) return;
    setState(() {
      _loading = false;
      if (t == null) {
        _error = _cubit.state.errorMessage ?? 'Could not load the transfer.';
      } else {
        _apply(t);
      }
    });
  }

  void _apply(StockTransfer t) {
    _transfer = t;
    _qty = {
      if (t.editsQuantities)
        for (final l in t.items) l.id: math.min(_start(t, l), _max(t, l)),
    };
  }

  /// What the box starts at: the full request when approving, the approved
  /// quantity when confirming receipt.
  double _start(StockTransfer t, StockTransferLine l) =>
      t.actions.canConfirmReceipt ? (l.approvedQuantity ?? l.quantity) : (l.requestedQuantity ?? l.quantity);

  /// The server's caps: an approval can't exceed the request or the supplier's
  /// stock; a receipt can't exceed what was approved.
  double _max(StockTransfer t, StockTransferLine l) {
    if (t.actions.canConfirmReceipt) return l.approvedQuantity ?? l.quantity;
    return math.max(0, math.min(l.requestedQuantity ?? l.quantity, l.fromStock));
  }

  void _setQty(StockTransferLine l, double v) {
    final t = _transfer!;
    setState(() => _qty[l.id] = v.clamp(0, _max(t, l)).toDouble());
  }

  Future<void> _typeQty(StockTransferLine l) async {
    final t = _transfer!;
    final max = _max(t, l);
    final v = await showQtyInputSheet(
      context,
      current: _qty[l.id] ?? 0,
      min: 0,
      max: max,
      title: l.name,
      subtitle: t.actions.canConfirmReceipt ? 'Received · approved ${qtyLabel(max)}' : 'Approve · up to ${qtyLabel(max)}',
    );
    if (v != null && mounted) _setQty(l, v);
  }

  /// Runs one response, refreshes the view and tells the list.
  Future<void> _respond(Future<StockTransfer?> Function() call, String Function(StockTransfer) success) async {
    setState(() => _busy = true);
    final t = await call();
    if (!mounted) return;
    setState(() {
      _busy = false;
      if (t != null) _apply(t);
    });
    if (t == null) {
      AstraSnack.error(context, _cubit.state.errorMessage ?? 'Could not update the transfer.');
      return;
    }
    AstraSnack.success(context, success(t));
    widget.onChanged?.call(t);
  }

  Future<void> _approve() async {
    final t = _transfer!;
    final total = _qty.values.fold<double>(0, (a, b) => a + b);
    if (total <= 0) {
      AstraSnack.error(context, 'Approve at least one item, or reject the request.');
      return;
    }
    final note = await showTransferNoteSheet(
      context,
      title: t.isRequest ? 'Approve & dispatch' : 'Approve transfer',
      message: t.isRequest
          ? '${t.toBranch.name} confirms what arrives before stock moves.'
          : 'Stock moves into ${t.toBranch.name} now.',
      hint: 'Note for ${t.isRequest ? t.toBranch.name : t.fromBranch.name} (optional)',
      confirmLabel: 'Approve qty ${qtyLabel(total)}',
    );
    if (note == null || !mounted) return;
    await _respond(
      () => _cubit.approve(t.id, quantities: Map.of(_qty), note: note),
      (r) => r.isAwaitingReceipt ? 'Approved — ${r.toBranch.name} will confirm receipt' : 'Transfer approved, stock moved',
    );
  }

  Future<void> _confirmReceipt() async {
    final t = _transfer!;
    final total = _qty.values.fold<double>(0, (a, b) => a + b);
    final note = await showTransferNoteSheet(
      context,
      title: 'Confirm receipt',
      message: 'Stock moves from ${t.fromBranch.name} into ${t.toBranch.name} by what you received.',
      hint: 'Shortage or damage note (optional)',
      confirmLabel: 'Received qty ${qtyLabel(total)}',
    );
    if (note == null || !mounted) return;
    await _respond(
      () => _cubit.confirmReceipt(t.id, quantities: Map.of(_qty), note: note),
      (_) => 'Receipt confirmed, stock moved',
    );
  }

  Future<void> _reject() async {
    final t = _transfer!;
    final atReceipt = t.isAwaitingReceipt;
    final note = await showTransferNoteSheet(
      context,
      title: atReceipt ? 'Reject delivery' : 'Reject ${t.isRequest ? 'request' : 'transfer'}',
      message: 'No stock moves. ${atReceipt ? t.fromBranch.name : (t.isRequest ? t.toBranch.name : t.fromBranch.name)} is notified.',
      hint: 'Reason (optional)',
      confirmLabel: 'Reject',
      danger: true,
    );
    if (note == null || !mounted) return;
    await _respond(() => _cubit.reject(t.id, note: note), (_) => 'Rejected');
  }

  Future<void> _cancel() async {
    final t = _transfer!;
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Cancel this request?'),
        content: Text('${t.isRequest ? t.toBranch.name : t.fromBranch.name} will no longer see it waiting.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Keep')),
          TextButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Cancel request')),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    await _respond(() => _cubit.cancel(t.id), (_) => 'Request cancelled');
  }

  // ── Layout ────────────────────────────────────────────────────────────────

  @override
  Widget build(BuildContext context) {
    final tablet = context.isTablet;
    final body = _body(tablet);
    if (widget.embedded) return body;
    return Scaffold(
      backgroundColor: Colors.transparent,
      body: AstraBackground(
        child: tablet
            ? SafeArea(bottom: false, child: body)
            : Column(
                children: [
                  EmeraldHeader(
                    title: _transfer?.title ?? 'Transfer',
                    subtitle: _transfer == null ? 'Loading…' : TransferStatus.label(_transfer!.status),
                    leading: HeaderIconButton(icon: Icons.arrow_back_ios_new, onTap: () => context.pop()),
                    trailing: HeaderIconButton(icon: Icons.refresh, onTap: _busy ? null : _load),
                  ),
                  Expanded(child: body),
                ],
              ),
      ),
    );
  }

  Widget _body(bool tablet) {
    final t = _transfer;
    if (_loading && t == null) return const Center(child: CircularProgressIndicator());
    if (t == null) {
      return Center(
        child: EmptyState(
          icon: Icons.wifi_off,
          title: 'Unavailable',
          message: _error,
          action: AstraButton(label: 'Retry', icon: Icons.refresh, expand: false, onTap: _load),
        ),
      );
    }
    final sections = <Widget>[
      if (!tablet) ...[_PhoneSummary(transfer: t), const SizedBox(height: 12)],
      if (t.isOpen) ...[_WaitingBanner(transfer: t), const SizedBox(height: 14)],
      _section(tablet, 'Items · ${t.items.length}', _lines(t, tablet)),
      const SizedBox(height: 14),
      _section(tablet, 'History', _History(transfer: t)),
      if (t.description.isNotEmpty) ...[
        const SizedBox(height: 14),
        _section(
          tablet,
          'Note',
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8),
            child: Text(t.description, style: ui(size: 12.5, weight: FontWeight.w600, color: context.astra.textSecondary, height: 1.45)),
          ),
        ),
      ],
    ];

    if (tablet) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: TabletMetrics.forWidth(MediaQuery.sizeOf(context).width).detailPadding.copyWith(bottom: 16),
            child: TabletDetailHead(
              leading: widget.embedded || !context.canPop()
                  ? null
                  : TabletIconButton(icon: Icons.chevron_left, tooltip: 'Back', onTap: () => context.pop()),
              label: t.isRequest ? 'Stock request' : 'Stock transfer',
              amount: '#${t.id}',
              subtitle: '${t.fromBranch.name}  →  ${t.toBranch.name} · ${Dates.human(t.date)}',
              badge: TransferStatusPill(status: t.status),
              trailing: widget.onClose == null
                  ? null
                  : TabletIconButton(icon: Icons.close, tooltip: 'Close', onTap: widget.onClose),
              actions: _actionButtons(t, tablet: true),
            ),
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                padding: TabletMetrics.forWidth(MediaQuery.sizeOf(context).width).detailPadding.copyWith(top: 0),
                children: sections,
              ),
            ),
          ),
        ],
      );
    }

    final actions = _actionButtons(t, tablet: false);
    return Column(
      children: [
        Expanded(
          child: RefreshIndicator(
            onRefresh: _load,
            child: MaxWidthBox(
              maxWidth: 720,
              child: ListView(padding: const EdgeInsets.fromLTRB(16, 14, 16, 24), children: sections),
            ),
          ),
        ),
        if (actions.isNotEmpty) _PhoneActionBar(children: actions),
      ],
    );
  }

  Widget _section(bool tablet, String title, Widget child) => tablet
      ? TabletPanel(title: title, child: child)
      : Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            SectionLabel(title),
            const SizedBox(height: 8),
            AstraCard(radius: 18, padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4), child: child),
          ],
        );

  Widget _lines(StockTransfer t, bool tablet) {
    if (t.items.isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 14),
        child: Text('No items.', style: ui(size: 12, weight: FontWeight.w600, color: context.astra.textMuted)),
      );
    }
    return Column(
      children: [
        for (var i = 0; i < t.items.length; i++)
          _LineTile(
            transfer: t,
            line: t.items[i],
            last: i == t.items.length - 1,
            editing: t.editsQuantities,
            value: _qty[t.items[i].id],
            max: t.editsQuantities ? _max(t, t.items[i]) : null,
            busy: _busy,
            onMinus: () => _setQty(t.items[i], (_qty[t.items[i].id] ?? 0) - 1),
            onPlus: () => _setQty(t.items[i], (_qty[t.items[i].id] ?? 0) + 1),
            onTapValue: () => _typeQty(t.items[i]),
          ),
      ],
    );
  }

  /// The buttons the server allows from this branch, primary first.
  List<Widget> _actionButtons(StockTransfer t, {required bool tablet}) {
    final a = t.actions;
    VoidCallback? guard(Future<void> Function() f) => _busy ? null : () => unawaited(f());
    if (tablet) {
      return [
        if (a.canCancel) TabletActionButton(label: 'Cancel request', icon: Icons.block, danger: true, onTap: guard(_cancel)),
        if (a.canReject) TabletActionButton(label: 'Reject', icon: Icons.close_rounded, danger: true, onTap: guard(_reject)),
        if (a.canApprove)
          TabletActionButton(label: t.isRequest ? 'Approve & dispatch' : 'Approve', icon: Icons.check_rounded, primary: true, onTap: guard(_approve)),
        if (a.canConfirmReceipt)
          TabletActionButton(label: 'Confirm receipt', icon: Icons.inventory_2_outlined, primary: true, onTap: guard(_confirmReceipt)),
      ];
    }
    final primary = a.canApprove
        ? AstraButton(label: t.isRequest ? 'Approve & dispatch' : 'Approve', icon: Icons.check_rounded, busy: _busy, onTap: guard(_approve))
        : a.canConfirmReceipt
            ? AstraButton(label: 'Confirm receipt', icon: Icons.inventory_2_outlined, busy: _busy, onTap: guard(_confirmReceipt))
            : null;
    final secondary = a.canReject
        ? _OutlineButton(label: 'Reject', danger: true, onTap: guard(_reject))
        : a.canCancel
            ? _OutlineButton(label: 'Cancel request', danger: true, onTap: guard(_cancel))
            : null;
    return [
      if (secondary != null) primary == null ? Expanded(child: secondary) : secondary,
      if (primary != null) Expanded(child: primary),
    ];
  }
}

/// `21 Jun 2026 · 9:12 AM` in device time, for both the ISO `created_at` and
/// the plain `Y-m-d H:i:s` response stamps.
String _when(String raw) {
  final d = DateTime.tryParse(raw);
  if (d == null) return raw;
  final l = d.toLocal();
  return '${Dates.day(l)} · ${Dates.time(l)}';
}

class _PhoneSummary extends StatelessWidget {
  const _PhoneSummary({required this.transfer});
  final StockTransfer transfer;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final t = transfer;
    Widget end(String caption, String name, bool mine) => Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(caption, style: ui(size: 8.5, weight: FontWeight.w800, color: p.textMuted, letterSpacing: 1.1)),
              const SizedBox(height: 3),
              Text(name.isEmpty ? '—' : name,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: ui(size: 13, weight: mine ? FontWeight.w800 : FontWeight.w600, color: mine ? p.ink : p.textSecondary)),
            ],
          ),
        );
    return AstraCard(
      radius: 18,
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              TransferMark(transfer: t, size: 38),
              const SizedBox(width: 10),
              Expanded(
                child: Text(t.isRequest ? 'Stock request' : 'Stock transfer',
                    style: ui(size: 12, weight: FontWeight.w700, color: p.textSecondary)),
              ),
              TransferStatusPill(status: t.status),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              end('FROM', t.fromBranch.name, t.direction == 'out'),
              Padding(
                padding: const EdgeInsets.fromLTRB(8, 12, 8, 0),
                child: Icon(Icons.arrow_forward_rounded, size: 18, color: p.primary),
              ),
              end('TO', t.toBranch.name, t.direction == 'in'),
            ],
          ),
          const SizedBox(height: 10),
          Text(
            [Dates.human(t.date), '${t.linesCount} item${t.linesCount == 1 ? '' : 's'}', 'qty ${qtyLabel(t.totalQuantity)}']
                .where((s) => s.isNotEmpty)
                .join(' · '),
            style: ui(size: 11, weight: FontWeight.w600, color: p.textMuted),
          ),
        ],
      ),
    );
  }
}

/// Whose turn it is, and — so nobody waits on a branch with no approver — who
/// there can act on it.
class _WaitingBanner extends StatelessWidget {
  const _WaitingBanner({required this.transfer});
  final StockTransfer transfer;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final t = transfer;
    final branch = t.waitingOnBranchName ?? 'the other branch';
    final step = t.isAwaitingReceipt ? 'confirm receipt' : 'approve';
    final String title;
    final String body;
    if (t.actions.canApprove) {
      title = 'Your approval is needed';
      body = t.isRequest
          ? 'Set the quantity you can send to ${t.toBranch.name}. They confirm what arrives before stock moves.'
          : 'Check the quantities received from ${t.fromBranch.name}. Stock moves when you approve.';
    } else if (t.actions.canConfirmReceipt) {
      title = 'Confirm what arrived';
      body = 'Enter the quantity actually received from ${t.fromBranch.name}. Stock moves when you confirm.';
    } else if (t.waitingOnMe) {
      title = 'Waiting on your branch';
      body = 'You need the "inventory transfer.approve" permission to $step this.';
    } else {
      title = 'Waiting on $branch to $step';
      body = t.waitingOnUsers.isEmpty
          ? 'No one at $branch can $step transfers yet — ask an admin to grant the approve permission.'
          : 'Can act: ${t.waitingOnUsers.join(', ')}';
    }
    final mine = t.actions.canApprove || t.actions.canConfirmReceipt;
    return Container(
      padding: const EdgeInsets.all(13),
      decoration: BoxDecoration(
        color: mine ? p.warnTint : p.tint,
        borderRadius: BorderRadius.circular(15),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(mine ? Icons.pending_actions_rounded : Icons.hourglass_top_rounded, size: 18, color: mine ? p.warnText : p.primary),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: ui(size: 12.5, weight: FontWeight.w800, color: p.ink)),
                const SizedBox(height: 3),
                Text(body, style: ui(size: 11, weight: FontWeight.w600, color: p.textSecondary, height: 1.45)),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _LineTile extends StatelessWidget {
  const _LineTile({
    required this.transfer,
    required this.line,
    required this.last,
    required this.editing,
    required this.value,
    required this.max,
    required this.busy,
    required this.onMinus,
    required this.onPlus,
    required this.onTapValue,
  });

  final StockTransfer transfer;
  final StockTransferLine line;
  final bool last;
  final bool editing;
  final double? value;
  final double? max;
  final bool busy;
  final VoidCallback onMinus;
  final VoidCallback onPlus;
  final VoidCallback onTapValue;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final t = transfer;
    final l = line;
    final ref = [l.code, l.batch.isEmpty ? '' : 'batch ${l.batch}'].where((s) => s.isNotEmpty).join(' · ');

    // The figures behind the quantity: what was asked, what was approved, and —
    // while approving — what the supplier has on hand.
    final facts = <String>[
      if (l.requestedQuantity != null && l.requestedQuantity != l.quantity) 'asked ${qtyLabel(l.requestedQuantity!)}',
      if (l.approvedQuantity != null && (t.isAwaitingReceipt || l.approvedQuantity != l.quantity))
        'approved ${qtyLabel(l.approvedQuantity!)}',
      if (t.actions.canApprove) 'in stock ${qtyLabel(l.fromStock)}',
    ];
    final short = editing && max != null && max! < (l.requestedQuantity ?? l.quantity) && t.actions.canApprove;

    return Container(
      padding: const EdgeInsets.symmetric(vertical: 11),
      decoration: BoxDecoration(border: last ? null : Border(bottom: BorderSide(color: p.hairline))),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(l.name, maxLines: 2, overflow: TextOverflow.ellipsis, style: ui(size: 13, weight: FontWeight.w700, color: p.ink)),
                if (ref.isNotEmpty) ...[
                  const SizedBox(height: 2),
                  Text(ref, maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 10.5, weight: FontWeight.w600, color: p.textMuted)),
                ],
                if (facts.isNotEmpty) ...[
                  const SizedBox(height: 3),
                  Text(facts.join(' · '),
                      style: ui(size: 10.5, weight: FontWeight.w700, color: short ? p.warnText : p.textSecondary)),
                ],
              ],
            ),
          ),
          const SizedBox(width: 10),
          if (editing)
            QtyStepper(
              dense: true,
              qty: qtyLabel(value ?? 0),
              onMinus: busy || (value ?? 0) <= 0 ? null : onMinus,
              onPlus: busy || (value ?? 0) >= (max ?? 0) ? null : onPlus,
              onTapValue: busy ? null : onTapValue,
            )
          else
            Column(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Text(qtyLabel(l.quantity), style: serif(size: 17, color: p.ink)),
                Text(t.status == TransferStatus.completed ? 'moved' : 'qty',
                    style: ui(size: 9.5, weight: FontWeight.w700, color: p.textMuted)),
              ],
            ),
        ],
      ),
    );
  }
}

class _History extends StatelessWidget {
  const _History({required this.transfer});
  final StockTransfer transfer;

  @override
  Widget build(BuildContext context) {
    final t = transfer;
    final receiptRejected = t.rejectedAtReceipt;
    final steps = <_Step>[
      _Step(Icons.edit_note_rounded, t.isRequest ? 'Requested' : 'Created', t.createdBy, t.createdAt, ''),
      if (t.approvedBy.isNotEmpty)
        _Step(Icons.check_rounded, t.isRequest ? 'Approved & dispatched' : 'Approved', t.approvedBy, t.approvedAt, t.responseNote),
      if (t.receivedBy.isNotEmpty) _Step(Icons.inventory_2_outlined, 'Received', t.receivedBy, t.receivedAt, t.receivedNote),
      if (t.rejectedBy.isNotEmpty)
        _Step(Icons.close_rounded, receiptRejected ? 'Delivery rejected' : 'Rejected', t.rejectedBy, t.rejectedAt,
            receiptRejected ? t.receivedNote : t.responseNote, danger: true),
      if (t.status == TransferStatus.cancelled) const _Step(Icons.block, 'Cancelled', '', '', ''),
    ];
    return Column(
      children: [
        for (var i = 0; i < steps.length; i++) _StepRow(step: steps[i], last: i == steps.length - 1),
      ],
    );
  }
}

class _Step {
  const _Step(this.icon, this.label, this.by, this.at, this.note, {this.danger = false});
  final IconData icon;
  final String label;
  final String by;
  final String at;
  final String note;
  final bool danger;
}

class _StepRow extends StatelessWidget {
  const _StepRow({required this.step, required this.last});
  final _Step step;
  final bool last;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final s = step;
    final who = [s.by, s.at.isEmpty ? '' : _when(s.at)].where((x) => x.isNotEmpty).join(' · ');
    final color = s.danger ? AstraPalette.danger : p.primary;
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 10),
      decoration: BoxDecoration(border: last ? null : Border(bottom: BorderSide(color: p.hairline))),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: 26,
            height: 26,
            alignment: Alignment.center,
            decoration: BoxDecoration(color: s.danger ? p.dangerTint : p.tint, borderRadius: BorderRadius.circular(8)),
            child: Icon(s.icon, size: 14, color: color),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(s.label, style: ui(size: 12.5, weight: FontWeight.w800, color: p.ink)),
                if (who.isNotEmpty)
                  Text(who, style: ui(size: 10.5, weight: FontWeight.w600, color: p.textMuted)),
                if (s.note.isNotEmpty) ...[
                  const SizedBox(height: 4),
                  Text('“${s.note}”', style: ui(size: 11.5, weight: FontWeight.w600, color: p.textSecondary, height: 1.4)),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _OutlineButton extends StatelessWidget {
  const _OutlineButton({required this.label, this.onTap, this.danger = false});
  final String label;
  final VoidCallback? onTap;
  final bool danger;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final fg = danger ? AstraPalette.danger : p.ink;
    return GestureDetector(
      onTap: onTap,
      behavior: HitTestBehavior.opaque,
      child: Container(
        height: 52,
        padding: const EdgeInsets.symmetric(horizontal: 18),
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: p.cardSolid,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: danger ? AstraPalette.danger.withValues(alpha: 0.35) : p.hairline),
        ),
        child: Text(label, style: ui(size: 13.5, weight: FontWeight.w800, color: onTap == null ? p.textMuted : fg)),
      ),
    );
  }
}

class _PhoneActionBar extends StatelessWidget {
  const _PhoneActionBar({required this.children});
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return Container(
      padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
      decoration: BoxDecoration(
        color: p.cardSolid,
        border: Border(top: BorderSide(color: p.hairline)),
      ),
      child: SafeArea(
        top: false,
        child: Row(
          children: [
            for (var i = 0; i < children.length; i++) ...[
              if (i > 0) const SizedBox(width: 10),
              children[i],
            ],
          ],
        ),
      ),
    );
  }
}
