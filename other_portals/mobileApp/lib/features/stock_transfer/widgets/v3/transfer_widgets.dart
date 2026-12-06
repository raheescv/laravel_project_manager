import 'package:flutter/material.dart';

import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/utils/components/theme/index.dart';

import '../../domain/models/stock_transfer_models.dart';

/// Pill colours + icon per transfer status, so the list, the detail and the
/// tablet rows all read the same.
({Color bg, Color fg, IconData icon}) transferStatusStyle(BuildContext context, String status) {
  final p = context.astra;
  return switch (status) {
    TransferStatus.requested => (bg: p.warnTint, fg: p.warnText, icon: Icons.hourglass_top_rounded),
    TransferStatus.dispatched => (bg: p.tint, fg: p.primary, icon: Icons.local_shipping_outlined),
    TransferStatus.completed => (bg: p.successTint, fg: AstraPalette.success, icon: Icons.check_circle),
    TransferStatus.rejected => (bg: p.dangerTint, fg: AstraPalette.danger, icon: Icons.cancel_outlined),
    TransferStatus.cancelled => (bg: p.tint, fg: p.textMuted, icon: Icons.block),
    _ => (bg: p.tint, fg: p.textSecondary, icon: Icons.edit_note_rounded),
  };
}

class TransferStatusPill extends StatelessWidget {
  const TransferStatusPill({super.key, required this.status, this.compact = false});

  final String status;

  /// Short label ("Approval", "Receipt") for a narrow row.
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final s = transferStatusStyle(context, status);
    final label = compact ? TransferStatus.short(status) : TransferStatus.label(status);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
      decoration: BoxDecoration(color: s.bg, borderRadius: BorderRadius.circular(20)),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(s.icon, size: 11, color: s.fg),
          const SizedBox(width: 4),
          Text(label.toUpperCase(), style: ui(size: 9.5, weight: FontWeight.w800, color: s.fg, letterSpacing: 0.3)),
        ],
      ),
    );
  }
}

/// "From → To" on one line, the working branch's side in bold.
class TransferRouteLine extends StatelessWidget {
  const TransferRouteLine({super.key, required this.transfer, this.size = 11});

  final StockTransfer transfer;
  final double size;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final outgoing = transfer.direction == 'out';
    final incoming = transfer.direction == 'in';
    Text name(String n, bool mine) => Text(n.isEmpty ? '—' : n,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: ui(size: size, weight: mine ? FontWeight.w800 : FontWeight.w600, color: mine ? p.ink : p.textSecondary));
    return Row(
      children: [
        Flexible(child: name(transfer.fromBranch.name, outgoing)),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 5),
          child: Icon(Icons.arrow_forward_rounded, size: size + 2, color: p.primary),
        ),
        Flexible(child: name(transfer.toBranch.name, incoming)),
      ],
    );
  }
}

/// Square leading mark: the kind of transfer and which way it moves for this branch.
class TransferMark extends StatelessWidget {
  const TransferMark({super.key, required this.transfer, this.size = 40});

  final StockTransfer transfer;
  final double size;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final icon = transfer.isRequest
        ? Icons.move_to_inbox_outlined
        : (transfer.isIncoming ? Icons.south_west_rounded : Icons.north_east_rounded);
    final attention = transfer.waitingOnMe;
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: attention ? p.warnTint : p.tint,
        borderRadius: BorderRadius.circular(size * 0.3),
      ),
      child: Icon(icon, size: size * 0.45, color: attention ? p.warnText : p.primary),
    );
  }
}

/// The transfer's body for a list: title + status, route, and a meta line.
/// Used inside the phone card and the tablet list row alike.
class TransferSummary extends StatelessWidget {
  const TransferSummary({super.key, required this.transfer, this.dense = false});

  final StockTransfer transfer;
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final t = transfer;
    final meta = [
      Dates.human(t.date),
      '${t.linesCount} item${t.linesCount == 1 ? '' : 's'}',
      'qty ${qtyLabel(t.totalQuantity)}',
    ].where((s) => s.isNotEmpty).join(' · ');
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        TransferMark(transfer: t, size: dense ? 36 : 40),
        SizedBox(width: dense ? 10 : 11),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(t.title,
                        maxLines: 1, overflow: TextOverflow.ellipsis, style: serif(size: dense ? 14.5 : 15.5, color: p.ink)),
                  ),
                  const SizedBox(width: 8),
                  TransferStatusPill(status: t.status, compact: dense),
                ],
              ),
              const SizedBox(height: 4),
              TransferRouteLine(transfer: t, size: dense ? 10.5 : 11),
              const SizedBox(height: 4),
              Row(
                children: [
                  Expanded(
                    child: Text(meta,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: ui(size: 10.5, weight: FontWeight.w600, color: p.textMuted)),
                  ),
                  if (t.waitingOnMe)
                    Text('YOUR TURN', style: ui(size: 9, weight: FontWeight.w800, color: p.warnText, letterSpacing: 0.6)),
                ],
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// Drag handle + title used at the top of every transfer sheet.
class _SheetHead extends StatelessWidget {
  const _SheetHead({required this.title, this.message});
  final String title;
  final String? message;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Center(
          child: Container(
              width: 40,
              height: 4,
              margin: const EdgeInsets.only(bottom: 14),
              decoration: BoxDecoration(color: p.hairline, borderRadius: BorderRadius.circular(4))),
        ),
        Text(title, style: serif(size: 18, color: p.ink)),
        if (message != null) ...[
          const SizedBox(height: 5),
          Text(message!, style: ui(size: 11.5, weight: FontWeight.w600, color: p.textSecondary, height: 1.45)),
        ],
        const SizedBox(height: 12),
      ],
    );
  }
}

BoxDecoration _sheetDecoration(BuildContext context) => BoxDecoration(
      color: context.astra.cardSolid,
      borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
    );

/// Click-and-go branch picker: tapping a branch picks it.
Future<TransferBranch?> pickTransferBranch(
  BuildContext context, {
  required List<TransferBranch> branches,
  TransferBranch? selected,
  required String title,
}) {
  final p = context.astra;
  return showModalBottomSheet<TransferBranch>(
    context: context,
    backgroundColor: Colors.transparent,
    isScrollControlled: true,
    builder: (ctx) => ConstrainedBox(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(ctx).height * 0.7),
      child: Container(
        decoration: _sheetDecoration(ctx),
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 26),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            _SheetHead(title: title),
            if (branches.isEmpty)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 18),
                child: Text('No other branches to transfer with.',
                    style: ui(size: 12.5, weight: FontWeight.w600, color: p.textMuted)),
              ),
            Flexible(
              child: ListView.builder(
                shrinkWrap: true,
                itemCount: branches.length,
                itemBuilder: (_, i) {
                  final b = branches[i];
                  final on = selected?.id == b.id;
                  return GestureDetector(
                    behavior: HitTestBehavior.opaque,
                    onTap: () => Navigator.pop(ctx, b),
                    child: Container(
                      margin: const EdgeInsets.only(bottom: 6),
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                      decoration: BoxDecoration(color: on ? p.tint : Colors.transparent, borderRadius: BorderRadius.circular(13)),
                      child: Row(
                        children: [
                          Icon(Icons.storefront_outlined, size: 18, color: on ? p.primary : p.textSecondary),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Text(b.name,
                                style: ui(size: 13, weight: on ? FontWeight.w800 : FontWeight.w600, color: on ? p.ink : p.textSecondary)),
                          ),
                          if (on) Icon(Icons.check_circle_rounded, size: 18, color: p.primary),
                        ],
                      ),
                    ),
                  );
                },
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

/// "Send stock" or "Request stock" — the two ways to start a transfer.
/// Returns a [TransferType] value, or null when dismissed.
Future<String?> pickTransferKind(BuildContext context) {
  final p = context.astra;
  Widget option(BuildContext ctx, String type, IconData icon, String title, String body) => GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: () => Navigator.pop(ctx, type),
        child: Container(
          margin: const EdgeInsets.only(bottom: 9),
          padding: const EdgeInsets.all(13),
          decoration: BoxDecoration(borderRadius: BorderRadius.circular(15), border: Border.all(color: p.cardBorder)),
          child: Row(
            children: [
              Container(
                width: 38,
                height: 38,
                alignment: Alignment.center,
                decoration: BoxDecoration(color: p.tint, borderRadius: BorderRadius.circular(11)),
                child: Icon(icon, size: 19, color: p.primary),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(title, style: ui(size: 13.5, weight: FontWeight.w800, color: p.ink)),
                    const SizedBox(height: 2),
                    Text(body, style: ui(size: 11, weight: FontWeight.w600, color: p.textSecondary, height: 1.4)),
                  ],
                ),
              ),
              Icon(Icons.chevron_right_rounded, size: 20, color: p.textMuted),
            ],
          ),
        ),
      );
  return showModalBottomSheet<String>(
    context: context,
    backgroundColor: Colors.transparent,
    builder: (ctx) => Container(
      decoration: _sheetDecoration(ctx),
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 26),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const _SheetHead(title: 'New transfer'),
          option(ctx, TransferType.send, Icons.north_east_rounded, 'Send stock',
              'Move stock from this branch to another branch.'),
          option(ctx, TransferType.request, Icons.move_to_inbox_outlined, 'Request stock',
              'Ask another branch for stock. They approve what they can send.'),
        ],
      ),
    ),
  );
}

/// Optional note before a response (approve / receive / reject). Returns the
/// trimmed note — possibly empty — or null when dismissed.
Future<String?> showTransferNoteSheet(
  BuildContext context, {
  required String title,
  String? message,
  required String hint,
  required String confirmLabel,
  bool danger = false,
}) {
  return showModalBottomSheet<String>(
    context: context,
    backgroundColor: Colors.transparent,
    isScrollControlled: true,
    builder: (_) => _NoteSheet(
      title: title,
      message: message,
      hint: hint,
      confirmLabel: confirmLabel,
      danger: danger,
    ),
  );
}

/// Owns its controller so nothing leaks per open.
class _NoteSheet extends StatefulWidget {
  const _NoteSheet({
    required this.title,
    required this.message,
    required this.hint,
    required this.confirmLabel,
    required this.danger,
  });

  final String title;
  final String? message;
  final String hint;
  final String confirmLabel;
  final bool danger;

  @override
  State<_NoteSheet> createState() => _NoteSheetState();
}

class _NoteSheetState extends State<_NoteSheet> {
  final _ctl = TextEditingController();

  @override
  void dispose() {
    _ctl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final accent = widget.danger ? AstraPalette.danger : p.primary;
    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      child: Container(
        decoration: _sheetDecoration(context),
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 22),
        child: SafeArea(
          top: false,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _SheetHead(title: widget.title, message: widget.message),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
                decoration: BoxDecoration(color: p.tint, borderRadius: BorderRadius.circular(13)),
                child: TextField(
                  controller: _ctl,
                  autofocus: true,
                  maxLines: 3,
                  minLines: 2,
                  maxLength: 255,
                  textCapitalization: TextCapitalization.sentences,
                  style: ui(size: 13, weight: FontWeight.w600, color: p.ink),
                  decoration: InputDecoration(
                    border: InputBorder.none,
                    counterText: '',
                    hintText: widget.hint,
                    hintStyle: ui(size: 12.5, weight: FontWeight.w500, color: p.textMuted),
                  ),
                ),
              ),
              const SizedBox(height: 14),
              GestureDetector(
                onTap: () => Navigator.pop(context, _ctl.text.trim()),
                child: Container(
                  height: 48,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: widget.danger ? accent : null,
                    gradient: widget.danger ? null : p.primaryGradient,
                    borderRadius: BorderRadius.circular(14),
                  ),
                  child: Text(widget.confirmLabel, style: ui(size: 14, weight: FontWeight.w800, color: Colors.white)),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
