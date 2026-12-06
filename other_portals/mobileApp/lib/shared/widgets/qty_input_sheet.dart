import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';

/// Type an exact quantity (decimals allowed, matching the web POS 0.001 step).
/// Returns the entered value clamped to [min]..[max], or null if dismissed.
///
/// A floating card rather than a bottom sheet: it rides just above the
/// keyboard, and the user can drag it by its head to see what is behind it. A
/// sheet pinned to the keyboard edge had its buttons covered by the keyboard's
/// Done bar; the card carries its own Set and close, so it needs no Done bar.
Future<double?> showQtyInputSheet(
  BuildContext context, {
  required double current,
  double min = 0.001,
  double max = 999999,
  String title = 'Quantity',
  String? subtitle,
}) {
  return showGeneralDialog<double>(
    context: context,
    barrierDismissible: true,
    barrierLabel: 'Close',
    barrierColor: Colors.black.withValues(alpha: 0.16),
    transitionDuration: const Duration(milliseconds: 180),
    pageBuilder: (_, __, ___) => _QtyToast(
      current: current,
      min: min,
      max: max,
      title: title,
      subtitle: subtitle,
    ),
    transitionBuilder: (_, animation, __, child) {
      final curved = CurvedAnimation(parent: animation, curve: Curves.easeOutCubic);
      return FadeTransition(
        opacity: curved,
        child: SlideTransition(
          position: Tween(begin: const Offset(0, 0.06), end: Offset.zero).animate(curved),
          child: child,
        ),
      );
    },
  );
}

class _QtyToast extends StatefulWidget {
  const _QtyToast({
    required this.current,
    required this.min,
    required this.max,
    required this.title,
    this.subtitle,
  });
  final double current;
  final double min;
  final double max;
  final String title;
  final String? subtitle;

  @override
  State<_QtyToast> createState() => _QtyToastState();
}

class _QtyToastState extends State<_QtyToast> {
  late final TextEditingController _ctl = TextEditingController(text: qtyLabel(widget.current));
  final FocusNode _focus = FocusNode();

  /// How far the user has dragged the card from its resting place
  /// (x right, y up).
  Offset _drag = Offset.zero;

  /// The card's height, used to keep it on screen.
  static const double _cardHeight = 196;
  static const double _margin = 12;

  @override
  void initState() {
    super.initState();
    // Select the whole value so the first keystroke replaces it.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      _focus.requestFocus();
      _ctl.selection = TextSelection(baseOffset: 0, extentOffset: _ctl.text.length);
    });
  }

  @override
  void dispose() {
    _ctl.dispose();
    _focus.dispose();
    super.dispose();
  }

  double get _value => double.tryParse(_ctl.text.trim()) ?? 0;

  /// Never below [min] — `clamp` throws when its bounds are crossed (a line
  /// with no stock left can pass max 0).
  double get _upper => math.max(widget.min, widget.max);

  void _step(double by) {
    final next = (_value + by).clamp(widget.min, _upper).toDouble();
    _ctl.text = qtyLabel(next);
    _ctl.selection = TextSelection.collapsed(offset: _ctl.text.length);
    setState(() {});
  }

  void _submit() {
    final parsed = double.tryParse(_ctl.text.trim());
    if (parsed == null) {
      Navigator.pop(context);
      return;
    }
    Navigator.pop(context, parsed.clamp(widget.min, _upper).toDouble());
  }

  @override
  Widget build(BuildContext context) {
    final mq = MediaQuery.of(context);
    final keyboard = mq.viewInsets.bottom;
    return LayoutBuilder(
      builder: (ctx, c) {
        final width = math.min(c.maxWidth - _margin * 2, 420.0);
        // Rest bottom-centre, just clear of the keyboard (or the home bar).
        final restLeft = (c.maxWidth - width) / 2;
        final restBottom = (keyboard > 0 ? keyboard : mq.padding.bottom) + _margin;
        final left = (restLeft + _drag.dx).clamp(_margin, math.max(_margin, c.maxWidth - width - _margin)).toDouble();
        final topLimit = c.maxHeight - mq.padding.top - _cardHeight - _margin;
        final bottom = (restBottom + _drag.dy).clamp(restBottom, math.max(restBottom, topLimit)).toDouble();
        return Stack(
          children: [
            Positioned(
              left: left,
              bottom: bottom,
              width: width,
              child: Material(type: MaterialType.transparency, child: _card()),
            ),
          ],
        );
      },
    );
  }

  Widget _card() {
    final p = context.astra;
    return Container(
      decoration: BoxDecoration(
        color: p.cardSolid,
        borderRadius: BorderRadius.circular(22),
        border: Border.all(color: p.cardBorder),
        boxShadow: [
          BoxShadow(color: Colors.black.withValues(alpha: p.isDark ? 0.45 : 0.16), blurRadius: 28, offset: const Offset(0, 10)),
        ],
      ),
      padding: const EdgeInsets.fromLTRB(14, 8, 6, 14),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // The head is the drag handle.
          GestureDetector(
            behavior: HitTestBehavior.opaque,
            onPanUpdate: (d) => setState(() => _drag += Offset(d.delta.dx, -d.delta.dy)),
            child: Row(
              children: [
                Icon(Icons.drag_indicator_rounded, size: 18, color: p.textMuted),
                const SizedBox(width: 6),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(widget.title,
                          maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 14, weight: FontWeight.w800, color: p.ink)),
                      if (widget.subtitle != null)
                        Text(widget.subtitle!,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: ui(size: 11, weight: FontWeight.w600, color: p.textMuted)),
                    ],
                  ),
                ),
                IconButton(
                  tooltip: 'Close',
                  visualDensity: VisualDensity.compact,
                  onPressed: () => Navigator.pop(context),
                  icon: Icon(Icons.close_rounded, size: 19, color: p.textSecondary),
                ),
              ],
            ),
          ),
          const SizedBox(height: 8),
          Padding(
            padding: const EdgeInsets.only(right: 8),
            child: Row(
              children: [
                _StepButton(icon: Icons.remove, onTap: () => _step(-1)),
                const SizedBox(width: 8),
                Expanded(
                  child: Container(
                    height: 50,
                    alignment: Alignment.center,
                    padding: const EdgeInsets.symmetric(horizontal: 10),
                    decoration: BoxDecoration(
                      color: p.tint,
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(color: p.primary.withValues(alpha: 0.25)),
                    ),
                    child: TextField(
                      controller: _ctl,
                      focusNode: _focus,
                      keyboardType: const TextInputType.numberWithOptions(decimal: true),
                      inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9.]'))],
                      textAlign: TextAlign.center,
                      textInputAction: TextInputAction.done,
                      style: serif(size: 24, color: p.ink),
                      cursorColor: p.primary,
                      decoration: const InputDecoration(isDense: true, border: InputBorder.none, hintText: '0'),
                      onSubmitted: (_) => _submit(),
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                _StepButton(icon: Icons.add, primary: true, onTap: () => _step(1)),
              ],
            ),
          ),
          const SizedBox(height: 12),
          Padding(
            padding: const EdgeInsets.only(right: 8),
            child: AstraButton(label: 'Set quantity', icon: Icons.check_rounded, onTap: _submit),
          ),
        ],
      ),
    );
  }
}

class _StepButton extends StatelessWidget {
  const _StepButton({required this.icon, required this.onTap, this.primary = false});
  final IconData icon;
  final VoidCallback onTap;
  final bool primary;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return GestureDetector(
      onTap: onTap,
      child: Container(
        width: 46,
        height: 50,
        alignment: Alignment.center,
        decoration: BoxDecoration(
          gradient: primary ? p.primaryGradient : null,
          color: primary ? null : p.tint,
          borderRadius: BorderRadius.circular(14),
        ),
        child: Icon(icon, size: 20, color: primary ? Colors.white : p.ink),
      ),
    );
  }
}
