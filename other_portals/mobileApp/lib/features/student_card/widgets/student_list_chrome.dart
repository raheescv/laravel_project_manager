import 'package:flutter/material.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';

/// The chrome the student lists share — Students, Registrations and Link
/// Student Card: a flat command bar (title, search, switcher, action) closed by
/// a hairline, and chips that open their choices.

/// A recessed fill for controls sunk into a command bar — neutral, so it reads
/// the same on every preset, light or dark.
Color commandBarFill(AstraPalette p) => p.isDark ? Colors.white.withValues(alpha: 0.07) : Colors.black.withValues(alpha: 0.045);

/// How a student list renders: rows, or photo tiles. One device setting
/// (`LocalStorageService.studentCardView`) for every student list.
enum CardView { list, grid }

/// Title and search on a flat bar. [wide] puts everything on one line (a
/// tablet list at full width); otherwise the title row sits over the search.
class StudentCommandBar extends StatelessWidget {
  const StudentCommandBar({
    super.key,
    required this.title,
    required this.subtitle,
    required this.controller,
    required this.onChanged,
    required this.hint,
    required this.tablet,
    this.wide = false,
    this.onBack,
    this.toggle,
    this.action,
    this.icon,
    this.onScan,
  });

  final String title;
  final String subtitle;
  final TextEditingController controller;
  final ValueChanged<String> onChanged;
  final String hint;
  final bool tablet;
  final bool wide;

  /// Shows a back chevron before the title.
  final VoidCallback? onBack;

  /// The rows / tiles switcher, if the list offers one.
  final Widget? toggle;

  /// The bar's button (Add).
  final Widget? action;

  /// A badge shown at the end when there is neither [toggle] nor [action].
  final IconData? icon;

  /// Puts a scan-a-card button at the end of the search field.
  final VoidCallback? onScan;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final heading = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: serif(size: tablet ? 20 : 21, color: p.ink)),
        const SizedBox(height: 2),
        Text(subtitle, maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 11.5, weight: FontWeight.w600, color: p.textMuted)),
      ],
    );
    final back = onBack == null
        ? null
        : IconButton(tooltip: 'Back', icon: Icon(Icons.chevron_left, color: p.ink, size: 28), onPressed: onBack);
    final badge = icon == null || toggle != null || action != null
        ? null
        : IconChip(icon: icon!, size: 34, radius: 11, bg: p.tint, fg: p.primary);

    final Widget inner;
    if (wide) {
      inner = Row(
        children: [
          if (back != null) back,
          Flexible(child: heading),
          const SizedBox(width: 20),
          Expanded(
            child: Align(
              alignment: Alignment.centerRight,
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 420),
                child: StudentSearchField(controller: controller, onChanged: onChanged, hint: hint, height: 42, onScan: onScan),
              ),
            ),
          ),
          if (toggle != null) ...[const SizedBox(width: 10), toggle!],
          if (action != null) ...[const SizedBox(width: 12), action!],
          if (badge != null) ...[const SizedBox(width: 12), badge],
        ],
      );
    } else {
      inner = Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              if (back != null) back else if (!tablet) const SizedBox(width: 8),
              Expanded(child: heading),
              if (toggle != null) ...[toggle!, if (action != null) const SizedBox(width: 8)],
              if (action != null) action!,
              if (badge != null) badge,
            ],
          ),
          const SizedBox(height: 12),
          Padding(
            padding: EdgeInsets.only(left: tablet ? 0 : 8),
            child: StudentSearchField(controller: controller, onChanged: onChanged, hint: hint, height: tablet ? 42 : 46, onScan: onScan),
          ),
        ],
      );
    }
    return Container(
      decoration: BoxDecoration(color: p.cardSolid, border: Border(bottom: BorderSide(color: p.hairline))),
      child: SafeArea(
        bottom: false,
        child: Padding(
          padding: wide ? const EdgeInsets.fromLTRB(24, 12, 24, 12) : EdgeInsets.fromLTRB(tablet ? 18 : 8, 10, tablet ? 18 : 16, 14),
          child: inner,
        ),
      ),
    );
  }
}

class StudentSearchField extends StatelessWidget {
  const StudentSearchField({super.key, required this.controller, required this.onChanged, required this.hint, required this.height, this.onScan});

  final TextEditingController controller;
  final ValueChanged<String> onChanged;
  final String hint;
  final double height;

  /// Shows a scan-a-card button at the end of the field.
  final VoidCallback? onScan;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return Container(
      height: height,
      padding: EdgeInsets.only(left: 14, right: onScan == null ? 12 : 4),
      decoration: BoxDecoration(color: commandBarFill(p), borderRadius: BorderRadius.circular(12)),
      child: Row(
        children: [
          Icon(Icons.search, color: p.textSecondary, size: 19),
          const SizedBox(width: 9),
          Expanded(
            child: TextField(
              controller: controller,
              onChanged: onChanged,
              style: ui(size: 13.5, weight: FontWeight.w600, color: p.ink),
              decoration: InputDecoration(
                isDense: true,
                hintText: hint,
                hintStyle: ui(size: 13, weight: FontWeight.w500, color: p.textMuted),
                border: InputBorder.none,
                contentPadding: EdgeInsets.zero,
              ),
            ),
          ),
          if (onScan != null)
            IconButton(
              tooltip: 'Scan a student card',
              visualDensity: VisualDensity.compact,
              icon: Icon(Icons.contactless_outlined, color: p.primary, size: 21),
              onPressed: onScan,
            ),
        ],
      ),
    );
  }
}

/// Rows / photo tiles, sunk into the command bar.
class CardViewToggle extends StatelessWidget {
  const CardViewToggle({super.key, required this.value, required this.onChanged});

  final CardView value;
  final ValueChanged<CardView> onChanged;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    Widget btn(IconData icon, CardView view, String tooltip) {
      final active = value == view;
      return Tooltip(
        message: tooltip,
        child: GestureDetector(
          onTap: () => onChanged(view),
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 160),
            width: 32,
            height: 28,
            alignment: Alignment.center,
            decoration: BoxDecoration(gradient: active ? p.primaryGradient : null, borderRadius: BorderRadius.circular(9)),
            child: Icon(icon, size: 16, color: active ? Colors.white : p.textMuted),
          ),
        ),
      );
    }

    return Container(
      padding: const EdgeInsets.all(3),
      decoration: BoxDecoration(color: commandBarFill(p), borderRadius: BorderRadius.circular(12)),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          btn(Icons.view_agenda_outlined, CardView.list, 'Rows'),
          const SizedBox(width: 2),
          btn(Icons.grid_view_rounded, CardView.grid, 'Tiles'),
        ],
      ),
    );
  }
}

/// A filter chip that opens its choices and applies the one tapped. Drawn
/// filled when [active] (narrowed from its default) so a hidden filter shows.
class FilterMenuChip<T> extends StatelessWidget {
  const FilterMenuChip({super.key, required this.value, required this.options, required this.onSelected, required this.active});

  final T value;
  final List<(T, String)> options;
  final ValueChanged<T> onSelected;
  final bool active;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final label = options.firstWhere((o) => o.$1 == value, orElse: () => options.first).$2;
    // A popup cannot report a null choice, so the options go by index.
    return PopupMenuButton<int>(
      tooltip: '',
      position: PopupMenuPosition.under,
      onSelected: (i) => onSelected(options[i].$1),
      itemBuilder: (_) => [
        for (var i = 0; i < options.length; i++)
          CheckedPopupMenuItem<int>(
            value: i,
            checked: options[i].$1 == value,
            child: Text(options[i].$2, style: ui(size: 13, weight: FontWeight.w600, color: p.ink)),
          ),
      ],
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 12),
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: active ? p.tint : p.cardSolid,
          borderRadius: BorderRadius.circular(10),
          border: Border.all(color: active ? p.primary.withValues(alpha: 0.35) : p.hairline),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(label, style: ui(size: 12, weight: FontWeight.w700, color: active ? p.primary : p.textSecondary)),
            const SizedBox(width: 4),
            Icon(Icons.keyboard_arrow_down_rounded, size: 17, color: active ? p.primary : p.textMuted),
          ],
        ),
      ),
    );
  }
}
