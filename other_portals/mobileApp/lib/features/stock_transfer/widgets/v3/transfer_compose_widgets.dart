import 'package:flutter/material.dart';

import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';

import '../../domain/models/stock_transfer_models.dart';

/// Stock at or under this many units reads as "low" on a row's meter.
const double kTransferLowStock = 5;

/// Which rows the stock list shows.
enum TransferStockFilter { all, inStock, out }

/// A quiet well behind nested blocks — works on every skin, light or dark.
Color transferWell(AstraPalette p) => p.ink.withValues(alpha: p.isDark ? 0.05 : 0.03);

/// From → To strip at the top of a new transfer: this branch on one end, the
/// branch being picked on the other, a truck between them.
class TransferRouteStrip extends StatelessWidget {
  const TransferRouteStrip({
    super.key,
    required this.homeLabel,
    required this.homeName,
    required this.otherLabel,
    required this.other,
    required this.loading,
    required this.onPickOther,
    this.compact = false,
    this.inbound = false,
  });

  final String homeLabel;
  final String homeName;
  final String otherLabel;
  final TransferBranch? other;
  final bool loading;
  final VoidCallback onPickOther;

  /// Phone width: smaller marks, no dashed link.
  final bool compact;

  /// Goods come from the other branch to this one (a stock request), so the
  /// truck drives right-to-left.
  final bool inbound;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return Container(
      padding: EdgeInsets.all(compact ? 8 : 12),
      decoration: BoxDecoration(
        color: p.cardSolid,
        borderRadius: BorderRadius.circular(compact ? 16 : 20),
        border: Border.all(color: p.hairline),
        boxShadow: context.astraTheme.softShadow,
      ),
      child: Row(
        children: [
          Expanded(
            child: _RouteNode(label: homeLabel, name: loading ? 'Loading…' : homeName, compact: compact),
          ),
          _RouteLink(compact: compact, inbound: inbound),
          Expanded(
            child: _RouteNode(
              label: otherLabel,
              name: loading ? 'Loading…' : (other?.name ?? 'Choose a branch'),
              highlight: true,
              empty: !loading && other == null,
              compact: compact,
              onTap: loading ? null : onPickOther,
            ),
          ),
        ],
      ),
    );
  }
}

class _RouteNode extends StatelessWidget {
  const _RouteNode({
    required this.label,
    required this.name,
    required this.compact,
    this.highlight = false,
    this.empty = false,
    this.onTap,
  });

  final String label;
  final String name;
  final bool compact;
  final bool highlight;
  final bool empty;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final box = compact ? 32.0 : 42.0;
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: Container(
        padding: EdgeInsets.symmetric(horizontal: compact ? 6 : 12, vertical: compact ? 6 : 8),
        decoration: highlight
            ? BoxDecoration(
                color: p.tint,
                borderRadius: BorderRadius.circular(compact ? 12 : 14),
                border: Border.all(color: p.primary.withValues(alpha: empty ? 0.6 : 0.28)),
              )
            : null,
        child: Row(
          children: [
            Container(
              width: box,
              height: box,
              alignment: Alignment.center,
              decoration: BoxDecoration(
                color: highlight ? p.primary : transferWell(p),
                borderRadius: BorderRadius.circular(box * 0.29),
              ),
              child: Icon(Icons.storefront_outlined, size: compact ? 16 : 19, color: highlight ? Colors.white : p.textSecondary),
            ),
            SizedBox(width: compact ? 8 : 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(label.toUpperCase(),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: ui(size: compact ? 8 : 9, weight: FontWeight.w800, color: p.textMuted, letterSpacing: 1.1)),
                  const SizedBox(height: 2),
                  Text(name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: ui(size: compact ? 12.5 : 15.5, weight: FontWeight.w800, color: empty ? p.primary : p.ink)),
                ],
              ),
            ),
            if (onTap != null) Icon(Icons.keyboard_arrow_down_rounded, size: 20, color: p.primary),
          ],
        ),
      ),
    );
  }
}

class _RouteLink extends StatelessWidget {
  const _RouteLink({required this.compact, required this.inbound});
  final bool compact;
  final bool inbound;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final dash = p.primary.withValues(alpha: 0.35);
    Widget dashes() => Row(
          children: [
            for (var i = 0; i < 4; i++)
              Container(width: 5, height: 2, margin: const EdgeInsets.symmetric(horizontal: 2), color: dash),
          ],
        );
    final truck = Container(
      width: compact ? 28 : 38,
      height: compact ? 28 : 38,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: p.cardSolid,
        shape: BoxShape.circle,
        border: Border.all(color: p.primary.withValues(alpha: 0.3)),
      ),
      child: Transform.flip(
        flipX: inbound,
        child: Icon(Icons.local_shipping_outlined, size: compact ? 14 : 18, color: p.primary),
      ),
    );
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: compact ? 4 : 10),
      child: compact ? truck : Row(children: [dashes(), const SizedBox(width: 6), truck, const SizedBox(width: 6), dashes()]),
    );
  }
}

/// Search box with the scan action tucked inside it.
class TransferSearchBox extends StatelessWidget {
  const TransferSearchBox({super.key, required this.controller, required this.onChanged, required this.onScan});

  final TextEditingController controller;
  final ValueChanged<String> onChanged;
  final VoidCallback onScan;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return Container(
      height: 50,
      padding: const EdgeInsets.only(left: 14, right: 7),
      decoration: BoxDecoration(
        color: p.cardSolid,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: p.hairline),
        boxShadow: context.astraTheme.softShadow,
      ),
      child: Row(
        children: [
          Icon(Icons.search_rounded, size: 19, color: p.textSecondary),
          const SizedBox(width: 10),
          Expanded(
            child: TextField(
              controller: controller,
              onChanged: onChanged,
              textInputAction: TextInputAction.search,
              style: ui(size: 14, weight: FontWeight.w700, color: p.ink),
              decoration: InputDecoration(
                isDense: true,
                border: InputBorder.none,
                hintText: 'Name, code, barcode or batch…',
                hintStyle: ui(size: 13, weight: FontWeight.w500, color: p.textMuted),
              ),
            ),
          ),
          GestureDetector(
            onTap: onScan,
            child: Container(
              height: 36,
              padding: const EdgeInsets.symmetric(horizontal: 12),
              decoration: BoxDecoration(color: p.tint, borderRadius: BorderRadius.circular(10)),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(Icons.qr_code_scanner_rounded, size: 16, color: p.primary),
                  const SizedBox(width: 6),
                  Text('Scan', style: ui(size: 12.5, weight: FontWeight.w800, color: p.primary)),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// All · In stock · Out chips, each with its count.
class TransferFilterChips extends StatelessWidget {
  const TransferFilterChips({
    super.key,
    required this.selected,
    required this.inStock,
    required this.out,
    required this.onChanged,
  });

  final TransferStockFilter selected;
  final int inStock;
  final int out;
  final ValueChanged<TransferStockFilter> onChanged;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    Widget chip(TransferStockFilter f, String label, int count) {
      final on = f == selected;
      return GestureDetector(
        onTap: () => onChanged(f),
        child: Container(
          height: 36,
          padding: const EdgeInsets.symmetric(horizontal: 13),
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: on ? p.ink : p.cardSolid,
            borderRadius: BorderRadius.circular(99),
            border: Border.all(color: on ? p.ink : p.hairline),
          ),
          child: Text.rich(
            TextSpan(children: [
              TextSpan(text: label),
              TextSpan(text: '  $count', style: TextStyle(color: (on ? p.cardSolid : p.textSecondary).withValues(alpha: 0.6))),
            ]),
            style: ui(size: 12.5, weight: FontWeight.w700, color: on ? p.cardSolid : p.textSecondary),
          ),
        ),
      );
    }

    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        chip(TransferStockFilter.all, 'All', inStock + out),
        const SizedBox(width: 6),
        chip(TransferStockFilter.inStock, 'In stock', inStock),
        const SizedBox(width: 6),
        chip(TransferStockFilter.out, 'Out', out),
      ],
    );
  }
}

/// "AVAILABLE ———— 4" divider between the stock groups.
class TransferGroupHeader extends StatelessWidget {
  const TransferGroupHeader({super.key, required this.label, required this.count, this.compact = false});

  final String label;
  final int count;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final style = ui(size: 9.5, weight: FontWeight.w800, color: p.textMuted, letterSpacing: 1.2);
    return Padding(
      padding: EdgeInsets.fromLTRB(compact ? 2 : 18, 14, compact ? 2 : 18, 6),
      child: Row(
        children: [
          Text(label.toUpperCase(), style: style),
          const SizedBox(width: 10),
          Expanded(child: Container(height: 1, color: p.hairline)),
          const SizedBox(width: 10),
          Text('$count', style: style),
        ],
      ),
    );
  }
}

/// One stock row: thumb, name, a meter of what's on hand, and Add / a stepper
/// once it is on the transfer.
class TransferStockTile extends StatelessWidget {
  const TransferStockTile({
    super.key,
    required this.row,
    required this.inDraft,
    required this.disabled,
    required this.maxStock,
    required this.stockWord,
    required this.onAdd,
    required this.onMinus,
    required this.onPlus,
    required this.onTypeQty,
    this.last = false,
    this.compact = false,
  });

  final TransferStockRow row;
  final double inDraft;

  /// Nothing to send — the row is shown but can't be added.
  final bool disabled;

  /// Largest stock in the list; the meter is drawn against it.
  final double maxStock;

  /// "in stock" for a send, "they have" for a request.
  final String stockWord;
  final VoidCallback onAdd;
  final VoidCallback onMinus;
  final VoidCallback? onPlus;
  final VoidCallback onTypeQty;
  final bool last;

  /// Phone: no meter column, a square add button.
  final bool compact;

  bool get _low => row.stock > 0 && row.stock <= kTransferLowStock;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final added = inDraft > 0;
    final ref = [row.code, row.batch.isEmpty ? '' : 'batch ${row.batch}'].where((s) => s.isNotEmpty).join(' · ');
    final thumb = Container(
      padding: const EdgeInsets.all(2),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(15),
        border: Border.all(color: added ? p.primary : Colors.transparent, width: 2),
      ),
      child: ProductThumb(url: row.thumbnail, fallbackIcon: Icons.inventory_2_outlined, size: compact ? 36 : 40, radius: 11),
    );

    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: disabled || added ? null : onAdd,
      child: Opacity(
        opacity: disabled ? 0.55 : 1,
        child: Container(
          padding: EdgeInsets.symmetric(horizontal: compact ? 4 : 18, vertical: compact ? 8 : 10),
          decoration: BoxDecoration(
            gradient: added
                ? LinearGradient(colors: [p.tint, p.tint.withValues(alpha: 0)], stops: const [0, 0.7])
                : null,
            border: last ? null : Border(bottom: BorderSide(color: p.hairline)),
          ),
          child: Row(
            children: [
              thumb,
              SizedBox(width: compact ? 10 : 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(row.name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: ui(size: compact ? 13 : 14.5, weight: FontWeight.w700, color: p.ink)),
                    if (ref.isNotEmpty)
                      Text(ref,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: ui(size: compact ? 10.5 : 11.5, weight: FontWeight.w600, color: p.textMuted)),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              if (compact) _stockFigure(p) else if (!disabled) SizedBox(width: 170, child: _meter(p)),
              SizedBox(width: compact ? 10 : 20),
              SizedBox(width: compact ? null : 150, child: Align(alignment: Alignment.centerRight, child: _action(p))),
            ],
          ),
        ),
      ),
    );
  }

  Widget _meter(AstraPalette p) {
    final share = maxStock <= 0 ? 0.0 : (row.stock / maxStock).clamp(0.04, 1.0);
    final colour = row.stock <= 0 ? AstraPalette.danger : (_low ? p.warnText : AstraPalette.success);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(_low ? 'Low · $stockWord' : stockWord,
                  maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 10.5, weight: FontWeight.w600, color: p.textMuted)),
            ),
            Text(qtyLabel(row.stock), style: ui(size: 14, weight: FontWeight.w800, color: row.stock <= 0 ? AstraPalette.danger : p.ink)),
          ],
        ),
        const SizedBox(height: 6),
        ClipRRect(
          borderRadius: BorderRadius.circular(9),
          child: Container(
            height: 6,
            color: transferWell(p),
            alignment: Alignment.centerLeft,
            child: FractionallySizedBox(widthFactor: row.stock <= 0 ? 0 : share.toDouble(), child: Container(color: colour)),
          ),
        ),
      ],
    );
  }

  Widget _stockFigure(AstraPalette p) => Column(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Text(qtyLabel(row.stock),
              style: ui(
                  size: 13,
                  weight: FontWeight.w800,
                  color: row.stock <= 0 ? AstraPalette.danger : (_low ? p.warnText : p.ink))),
          Text(stockWord, style: ui(size: 9, weight: FontWeight.w700, color: p.textMuted)),
        ],
      );

  Widget _action(AstraPalette p) {
    if (disabled) {
      return Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
        decoration: BoxDecoration(color: p.dangerTint, borderRadius: BorderRadius.circular(8)),
        child: Text('Out of stock', style: ui(size: compact ? 10 : 11, weight: FontWeight.w800, color: AstraPalette.danger)),
      );
    }
    if (inDraft > 0) {
      return Container(
        padding: const EdgeInsets.all(3),
        decoration: BoxDecoration(
          color: p.cardSolid,
          borderRadius: BorderRadius.circular(11),
          border: Border.all(color: p.hairline),
        ),
        child: QtyStepper(
          dense: true,
          qty: qtyLabel(inDraft),
          onMinus: onMinus,
          onPlus: onPlus,
          onTapValue: onTypeQty,
        ),
      );
    }
    if (compact) {
      return Container(
        width: 34,
        height: 34,
        alignment: Alignment.center,
        decoration: BoxDecoration(color: p.tint, borderRadius: BorderRadius.circular(10)),
        child: Icon(Icons.add_rounded, size: 18, color: p.primary),
      );
    }
    return Container(
      height: 38,
      padding: const EdgeInsets.symmetric(horizontal: 16),
      decoration: BoxDecoration(
        color: p.tint,
        borderRadius: BorderRadius.circular(11),
        border: Border.all(color: p.primary.withValues(alpha: 0.28)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.add_rounded, size: 17, color: p.primary),
          const SizedBox(width: 6),
          Text('Add', style: ui(size: 13, weight: FontWeight.w800, color: p.primary)),
        ],
      ),
    );
  }
}

/// Head of the manifest pane: a kicker naming the other branch, the title and
/// how many lines are on it.
class TransferManifestHead extends StatelessWidget {
  const TransferManifestHead({super.key, required this.kicker, required this.title, required this.lines});

  final String kicker;
  final String title;
  final int lines;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return Container(
      padding: const EdgeInsets.fromLTRB(20, 18, 20, 14),
      decoration: BoxDecoration(border: Border(bottom: BorderSide(color: p.hairline))),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(kicker.toUpperCase(),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: ui(size: 9.5, weight: FontWeight.w800, color: p.textMuted, letterSpacing: 1.3)),
          const SizedBox(height: 4),
          Row(
            children: [
              Text(title, style: serif(size: 22, color: p.ink)),
              const SizedBox(width: 10),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                decoration: BoxDecoration(color: p.tint, borderRadius: BorderRadius.circular(99)),
                child: Text('$lines item${lines == 1 ? '' : 's'}', style: ui(size: 11, weight: FontWeight.w800, color: p.primary)),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

/// One line on the manifest: name, what's on hand, remove, and a full-width
/// stepper whose value opens the number pad.
class TransferManifestLine extends StatelessWidget {
  const TransferManifestLine({
    super.key,
    required this.line,
    required this.isRequest,
    required this.onMinus,
    required this.onPlus,
    required this.onTypeQty,
    required this.onRemove,
  });

  final TransferDraftLine line;
  final bool isRequest;
  final VoidCallback onMinus;
  final VoidCallback? onPlus;
  final VoidCallback onTypeQty;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final stock = line.row.stock;
    final over = isRequest && line.quantity > stock;
    final sub = over
        ? 'They have ${qtyLabel(stock)} — they approve what they can'
        : [line.row.code, '${isRequest ? 'they have' : 'in stock'} ${qtyLabel(stock)}'].where((s) => s.isNotEmpty).join(' · ');
    Widget btn(IconData icon, bool primary, VoidCallback? onTap) => GestureDetector(
          onTap: onTap,
          child: Container(
            width: 34,
            height: 34,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: primary ? (onTap == null ? p.primary.withValues(alpha: 0.35) : p.primary) : transferWell(p),
              borderRadius: BorderRadius.circular(10),
            ),
            child: Icon(icon, size: 17, color: primary ? Colors.white : p.ink),
          ),
        );

    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.fromLTRB(12, 10, 6, 12),
      decoration: BoxDecoration(
        color: transferWell(p),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: p.hairline),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(line.row.name,
                        maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 14, weight: FontWeight.w800, color: p.ink)),
                    const SizedBox(height: 1),
                    Text(sub,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: ui(size: 11, weight: FontWeight.w600, color: over ? p.warnText : p.textMuted)),
                  ],
                ),
              ),
              IconButton(
                tooltip: 'Remove',
                visualDensity: VisualDensity.compact,
                onPressed: onRemove,
                icon: Icon(Icons.close_rounded, size: 18, color: p.textMuted),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Padding(
            padding: const EdgeInsets.only(right: 6),
            child: Container(
              padding: const EdgeInsets.all(4),
              decoration: BoxDecoration(
                color: p.cardSolid,
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: p.hairline),
              ),
              child: Row(
                children: [
                  btn(Icons.remove_rounded, false, onMinus),
                  Expanded(
                    child: GestureDetector(
                      behavior: HitTestBehavior.opaque,
                      onTap: onTypeQty,
                      child: Text(qtyLabel(line.quantity),
                          textAlign: TextAlign.center, style: ui(size: 16, weight: FontWeight.w800, color: p.ink)),
                    ),
                  ),
                  btn(Icons.add_rounded, true, onPlus),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Lines · Units tiles above the submit button.
class TransferTotals extends StatelessWidget {
  const TransferTotals({super.key, required this.lines, required this.units});

  final int lines;
  final double units;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    Widget tile(String label, String value) => Expanded(
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
            decoration: BoxDecoration(
              color: transferWell(p),
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: p.hairline),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(label.toUpperCase(), style: ui(size: 9.5, weight: FontWeight.w800, color: p.textMuted, letterSpacing: 1.1)),
                const SizedBox(height: 2),
                Text(value, style: ui(size: 22, weight: FontWeight.w800, color: p.ink)),
              ],
            ),
          ),
        );
    return Row(children: [tile('Lines', '$lines'), const SizedBox(width: 10), tile('Units', qtyLabel(units))]);
  }
}

/// Who signs off, and when the stock actually moves.
class TransferApprovalNote extends StatelessWidget {
  const TransferApprovalNote({super.key, required this.text, this.direct = false});

  final String text;

  /// Moves at once — no one to wait on.
  final bool direct;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return Row(
      children: [
        Icon(direct ? Icons.bolt_rounded : Icons.verified_user_outlined, size: 16, color: direct ? AstraPalette.success : p.warnText),
        const SizedBox(width: 8),
        Expanded(child: Text(text, style: ui(size: 11.5, weight: FontWeight.w600, color: p.textSecondary))),
      ],
    );
  }
}
