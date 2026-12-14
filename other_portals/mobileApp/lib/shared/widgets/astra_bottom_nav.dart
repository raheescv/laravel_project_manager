import 'dart:ui' show ImageFilter;

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import 'package:invo/features/auth/logic/auth_cubit/auth_cubit.dart';
import 'package:invo/shared/domain/constants/mobile_permissions.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/widgets/nav_hide.dart';

/// The four primary destinations, shared by the bottom nav and the tablet rail.
/// [permission] is what the tab needs; null = every signed-in user.
const astraNavTabs = <({IconData icon, String label, String? permission})>[
  (icon: Icons.grid_view, label: 'Home', permission: null),
  (icon: Icons.receipt_long, label: 'Sales', permission: PermissionSlug.saleView),
  (icon: Icons.bar_chart, label: 'Reports', permission: PermissionSlug.report),
  (icon: Icons.settings, label: 'Settings', permission: null),
];

/// Whether [auth] may open primary tab [tab]. Indices past the four tabs are
/// gated by their own screens, so they pass here.
bool astraTabAllowed(AuthCubit auth, int tab) {
  if (tab < 0 || tab >= astraNavTabs.length) return true;
  final slug = astraNavTabs[tab].permission;
  return slug == null || auth.hasPermission(slug);
}

/// Premium frosted-glass bottom nav ("Aurora underline"), shared by the home
/// shell and any standalone page that wants the app's primary navigation. A
/// glowing gradient underline glides beneath the active tab while its icon
/// lifts. [activeIndex] highlights a tab (pass -1 for none); [onTap] reports
/// the tapped index. Leaves a centre gap for [AstraNavFab].
///
/// Inside a [NavHide] (and with `extendBody: true`) the bar slides off the
/// bottom while the reader scrolls down the page, so the rows it would
/// otherwise cover are readable, and returns on the first upward drag. The bar
/// is also a handle: drag it downwards and it follows the finger off the
/// screen.
class AstraNavBar extends StatelessWidget {
  const AstraNavBar({super.key, required this.activeIndex, required this.onTap});

  final int activeIndex;
  final ValueChanged<int> onTap;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    const navHeight = 68.0;
    const hPad = 12.0;
    const indWidth = 30.0;
    final light = !p.isDark;
    final accent = light ? p.primary : p.accent; // underline + active colour
    final sheen = Colors.white.withValues(alpha: light ? 0.65 : 0.30);
    final navColors = light
        ? [Colors.white.withValues(alpha: 0.82), Colors.white.withValues(alpha: 0.70)]
        : [
            Color.lerp(p.darkSurface, p.primary, 0.28)!.withValues(alpha: 0.80),
            p.darkSurface.withValues(alpha: 0.92),
          ];
    final navBorder = light ? Colors.white.withValues(alpha: 0.75) : Colors.white.withValues(alpha: 0.14);
    final navShadow = light
        ? [
            BoxShadow(color: const Color(0xFF26306B).withValues(alpha: 0.16), blurRadius: 30, spreadRadius: -10, offset: const Offset(0, 14)),
            BoxShadow(color: accent.withValues(alpha: 0.12), blurRadius: 22, spreadRadius: -12, offset: const Offset(0, 6)),
          ]
        : [
            BoxShadow(color: Colors.black.withValues(alpha: 0.42), blurRadius: 36, spreadRadius: -8, offset: const Offset(0, 16)),
            BoxShadow(color: accent.withValues(alpha: 0.10), blurRadius: 24, spreadRadius: -12, offset: const Offset(0, 6)),
          ];

    return NavHideSlide(
      drag: true,
      child: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
          child: ClipRRect(
            borderRadius: BorderRadius.circular(28),
            child: BackdropFilter(
              filter: ImageFilter.blur(sigmaX: 22, sigmaY: 22),
              child: Container(
                height: navHeight,
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                    colors: navColors,
                  ),
                  borderRadius: BorderRadius.circular(28),
                  border: Border.all(color: navBorder),
                  boxShadow: navShadow,
                ),
                child: LayoutBuilder(
                  builder: (context, c) {
                    // Only the tabs this account may open; the centre gap for
                    // the docked "+" only when it may ring up a sale.
                    final auth = context.read<AuthCubit>();
                    final gap = auth.hasPermission(PermissionSlug.saleCreate) ? 66.0 : 0.0;
                    final shown = [for (var i = 0; i < astraNavTabs.length; i++) if (astraTabAllowed(auth, i)) i];
                    final inner = c.maxWidth - hPad * 2;
                    // Tabs 0 & 1 sit before the centre gap, 2 & 3 after it. With
                    // the gap each side shares its own half so the gap stays under
                    // the centred "+"; without it every tab gets an equal share.
                    final slots = <int, ({double left, double width})>{};
                    if (gap > 0) {
                      final half = (inner - gap) / 2;
                      final before = shown.where((i) => i < 2).toList();
                      final after = shown.where((i) => i >= 2).toList();
                      for (var k = 0; k < before.length; k++) {
                        final w = half / before.length;
                        slots[before[k]] = (left: hPad + k * w, width: w);
                      }
                      for (var k = 0; k < after.length; k++) {
                        final w = half / after.length;
                        slots[after[k]] = (left: hPad + half + gap + k * w, width: w);
                      }
                    } else {
                      final w = inner / shown.length;
                      for (var k = 0; k < shown.length; k++) {
                        slots[shown[k]] = (left: hPad + k * w, width: w);
                      }
                    }
                    final activeSlot = slots[activeIndex];
                    final hasActive = activeSlot != null;
                    final indLeft = hasActive ? activeSlot.left + (activeSlot.width - indWidth) / 2 : 0.0;
                    return Stack(
                      children: [
                        // Glass sheen along the top edge.
                        Positioned(
                          left: 28,
                          right: 28,
                          top: 0,
                          child: Container(
                            height: 1,
                            decoration: BoxDecoration(
                              gradient: LinearGradient(colors: [Colors.transparent, sheen, Colors.transparent]),
                            ),
                          ),
                        ),
                        for (final e in slots.entries)
                          Positioned(left: e.value.left, width: e.value.width, top: 0, bottom: 0, child: _navItem(p, e.key)),
                        // Aurora underline — glides under the active tab.
                        if (hasActive)
                          AnimatedPositioned(
                            duration: const Duration(milliseconds: 380),
                            curve: Curves.easeOutCubic,
                            left: indLeft,
                            bottom: 8,
                            width: indWidth,
                            height: 4,
                            child: DecoratedBox(
                              decoration: BoxDecoration(
                                borderRadius: BorderRadius.circular(4),
                                gradient: LinearGradient(
                                  colors: [
                                    accent.withValues(alpha: 0.0),
                                    accent,
                                    Color.lerp(accent, Colors.white, 0.4)!,
                                    accent,
                                    accent.withValues(alpha: 0.0),
                                  ],
                                  stops: const [0, 0.2, 0.5, 0.8, 1],
                                ),
                                boxShadow: [BoxShadow(color: accent.withValues(alpha: 0.6), blurRadius: 14, spreadRadius: 0.5)],
                              ),
                            ),
                          ),
                      ],
                    );
                  },
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  /// A single bottom-nav tab — the active one lifts slightly and its icon
  /// glows (the underline supplies the rest of the "aurora" accent).
  Widget _navItem(AstraPalette p, int i) {
    final active = i == activeIndex;
    final light = !p.isDark;
    final activeColor = light ? p.primary : p.accent;
    final color = active ? activeColor : (light ? p.textMuted : Colors.white.withValues(alpha: 0.55));
    return GestureDetector(
      onTap: () => onTap(i),
      behavior: HitTestBehavior.opaque,
      child: AnimatedSlide(
        offset: active ? const Offset(0, -0.12) : Offset.zero,
        duration: const Duration(milliseconds: 320),
        curve: Curves.easeOutCubic,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Icon(
              astraNavTabs[i].icon,
              size: 20,
              color: color,
              shadows: active ? [Shadow(color: activeColor.withValues(alpha: 0.55), blurRadius: 14)] : null,
            ),
            const SizedBox(height: 4),
            Text(
              astraNavTabs[i].label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              textAlign: TextAlign.center,
              style: ui(size: 9, weight: active ? FontWeight.w800 : FontWeight.w600, color: color),
            ),
          ],
        ),
      ),
    );
  }
}

/// The docked accent "+" button that nests in the centre gap of [AstraNavBar].
/// Pair it with `FloatingActionButtonLocation.centerDocked`. Leaves with the
/// bar when the screen is wrapped in a [NavHide].
class AstraNavFab extends StatelessWidget {
  const AstraNavFab({super.key, required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return NavHideSlide(
      offscreen: 2.4,
      fade: true,
      child: GestureDetector(
        onTap: onTap,
        child: Container(
          width: 58,
          height: 58,
          decoration: BoxDecoration(
            gradient: p.accentGradient,
            borderRadius: BorderRadius.circular(19),
            boxShadow: [
              BoxShadow(color: p.accent.withValues(alpha: 0.45), blurRadius: 20, spreadRadius: -2, offset: const Offset(0, 10)),
            ],
          ),
          child: const Icon(Icons.add, color: Colors.white, size: 28),
        ),
      ),
    );
  }
}
