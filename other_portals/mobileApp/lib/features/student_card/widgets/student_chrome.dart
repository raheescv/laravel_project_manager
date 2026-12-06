import 'package:flutter/material.dart';
import 'package:invo/features/auth/logic/auth_cubit/auth_cubit.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';
import 'package:provider/provider.dart';

/// The chrome every student page shares — the student page, Add and Edit —
/// so they read as one place: a bar on top, then the blue hero.

/// Shows a student page as a drawer sliding in from the right, over the page
/// it was opened from (which stays in sight, dimmed). Tapping beside it closes
/// it. Drawers stack: Edit opened from a student slides over that student.
Future<T?> showStudentDrawer<T>(BuildContext context, Widget child) {
  return showGeneralDialog<T>(
    context: context,
    barrierDismissible: true,
    barrierLabel: 'Close',
    barrierColor: Colors.black.withValues(alpha: 0.4),
    transitionDuration: const Duration(milliseconds: 260),
    pageBuilder: (_, __, ___) => _StudentDrawer(child: child),
    transitionBuilder: (_, animation, __, page) => SlideTransition(
      position: Tween(begin: const Offset(1, 0), end: Offset.zero)
          .animate(CurvedAnimation(parent: animation, curve: Curves.easeOutCubic, reverseCurve: Curves.easeInCubic)),
      child: page,
    ),
  );
}

class _StudentDrawer extends StatelessWidget {
  const _StudentDrawer({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final width = (MediaQuery.sizeOf(context).width * 0.6).clamp(560.0, 760.0);
    const radius = BorderRadius.horizontal(left: Radius.circular(24));
    return Align(
      alignment: Alignment.centerRight,
      child: Container(
        width: width,
        height: double.infinity,
        decoration: BoxDecoration(
          borderRadius: radius,
          boxShadow: [BoxShadow(color: p.primaryDark.withValues(alpha: 0.28), blurRadius: 32, offset: const Offset(-8, 0))],
        ),
        // Its own messenger: a snack raised in the drawer shows in the drawer,
        // not a second time on the dimmed page beneath.
        child: ClipRRect(borderRadius: radius, child: ScaffoldMessenger(child: child)),
      ),
    );
  }
}

/// A student page's own top bar: back or close, then the title. In a drawer
/// it always closes (✕). Leaving goes through the Navigator, so it works for
/// a routed page and a drawer alike.
class StudentPageBar extends StatelessWidget {
  const StudentPageBar({super.key, required this.title, this.subtitle, this.close = false, this.onClose});

  final String title;
  final String? subtitle;

  /// A form closes (✕); a page goes back (‹).
  final bool close;

  /// What leaving does; null pops the page or drawer.
  final VoidCallback? onClose;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final close = this.close || ModalRoute.of(context) is PopupRoute;
    return Container(
      decoration: BoxDecoration(color: p.cardSolid, border: Border(bottom: BorderSide(color: p.hairline))),
      child: SafeArea(
        bottom: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(8, 6, 16, 8),
          child: Row(
            children: [
              IconButton(
                tooltip: close ? 'Close' : 'Back',
                icon: Icon(close ? Icons.close_rounded : Icons.chevron_left, color: p.ink, size: close ? 24 : 28),
                onPressed: onClose ?? () => Navigator.of(context).maybePop(),
              ),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: serif(size: 19, color: p.ink)),
                    if (subtitle != null && subtitle!.isNotEmpty)
                      Text(subtitle!,
                          maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 11.5, weight: FontWeight.w600, color: p.textMuted)),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The blue hero card heading a student page: photo, name, a line under it,
/// pills, an optional menu, and an optional footer (the card figures).
class StudentHero extends StatelessWidget {
  const StudentHero({
    super.key,
    required this.title,
    this.letter,
    this.imageUrl,
    this.subtitle = '',
    this.pills = const [],
    this.menu,
    this.footer,
  });

  final String title;

  /// The avatar's letter; the title's first when null.
  final String? letter;
  final String? imageUrl;
  final String subtitle;
  final List<Widget> pills;
  final Widget? menu;
  final Widget? footer;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final headers = context.read<AuthCubit>().config.assetHeaders;
    return Container(
      padding: const EdgeInsets.fromLTRB(18, 18, 18, 16),
      decoration: BoxDecoration(gradient: p.heroGradient, borderRadius: BorderRadius.circular(24)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              ProfileAvatar(
                letter: letter ?? (title.isEmpty ? '?' : title.characters.first.toUpperCase()),
                imageUrl: imageUrl,
                headers: headers,
                size: 62,
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(title, maxLines: 2, overflow: TextOverflow.ellipsis, style: serif(size: 21, color: Colors.white)),
                    if (subtitle.isNotEmpty) ...[
                      const SizedBox(height: 3),
                      Text(subtitle,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: ui(size: 12, weight: FontWeight.w600, color: Colors.white.withValues(alpha: 0.75))),
                    ],
                    if (pills.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Wrap(spacing: 8, runSpacing: 8, crossAxisAlignment: WrapCrossAlignment.center, children: pills),
                    ],
                  ],
                ),
              ),
              if (menu != null) menu!,
            ],
          ),
          if (footer != null) ...[
            const SizedBox(height: 16),
            Container(height: 1, color: Colors.white.withValues(alpha: 0.16)),
            const SizedBox(height: 14),
            footer!,
          ],
        ],
      ),
    );
  }
}

/// A translucent status pill on the hero.
class HeroPill extends StatelessWidget {
  const HeroPill({super.key, required this.icon, required this.label, this.alert = false});

  final IconData icon;
  final String label;
  final bool alert;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(
        color: alert ? AstraPalette.danger.withValues(alpha: 0.85) : Colors.white.withValues(alpha: 0.16),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 12, color: Colors.white),
          const SizedBox(width: 4),
          Text(label, style: ui(size: 11, weight: FontWeight.w700, color: Colors.white)),
        ],
      ),
    );
  }
}

/// The hero's call to action (Link / Replace card). Accent-filled with a glow
/// so it stands apart from the translucent pills; with [pulse] it breathes a
/// soft ring, for when it is the next step.
class HeroAction extends StatefulWidget {
  const HeroAction({super.key, required this.icon, required this.label, required this.onTap, this.pulse = false});

  final IconData icon;
  final String label;
  final VoidCallback onTap;
  final bool pulse;

  @override
  State<HeroAction> createState() => _HeroActionState();
}

class _HeroActionState extends State<HeroAction> with SingleTickerProviderStateMixin {
  late final AnimationController _ring = AnimationController(vsync: this, duration: const Duration(milliseconds: 1600));

  @override
  void initState() {
    super.initState();
    _sync();
  }

  @override
  void didUpdateWidget(HeroAction old) {
    super.didUpdateWidget(old);
    if (old.pulse != widget.pulse) _sync();
  }

  void _sync() {
    // Reduced-motion users get a still button.
    final still = WidgetsBinding.instance.platformDispatcher.accessibilityFeatures.disableAnimations;
    if (widget.pulse && !still) {
      _ring.repeat();
    } else {
      _ring
        ..stop()
        ..value = 0;
    }
  }

  @override
  void dispose() {
    _ring.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final button = DecoratedBox(
      decoration: BoxDecoration(
        gradient: p.accentGradient,
        borderRadius: BorderRadius.circular(22),
        border: Border.all(color: Colors.white.withValues(alpha: 0.55), width: 1.2),
        boxShadow: [BoxShadow(color: p.accent.withValues(alpha: 0.55), blurRadius: 18, offset: const Offset(0, 6))],
      ),
      child: Material(
        type: MaterialType.transparency,
        child: InkWell(
          onTap: widget.onTap,
          borderRadius: BorderRadius.circular(22),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 8, 15, 8),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(widget.icon, size: 18, color: p.primaryDark),
                const SizedBox(width: 7),
                Text(widget.label, style: ui(size: 13, weight: FontWeight.w800, color: p.primaryDark)),
              ],
            ),
          ),
        ),
      ),
    );
    if (!widget.pulse) return button;
    return AnimatedBuilder(
      animation: _ring,
      child: button,
      builder: (_, child) {
        final t = Curves.easeOut.transform(_ring.value);
        return DecoratedBox(
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(22 + 6 * t),
            boxShadow: [BoxShadow(color: p.accent.withValues(alpha: 0.45 * (1 - t)), spreadRadius: 9 * t)],
          ),
          child: child,
        );
      },
    );
  }
}

/// A labelled amount in the hero's footer; [big] for the headline one.
class HeroFigure extends StatelessWidget {
  const HeroFigure({super.key, required this.label, required this.value, this.big = false});

  final String label;
  final String value;
  final bool big;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: big ? CrossAxisAlignment.start : CrossAxisAlignment.end,
      children: [
        Text(label, style: ui(size: 9.5, weight: FontWeight.w800, color: Colors.white.withValues(alpha: 0.7), letterSpacing: 0.8)),
        const SizedBox(height: 2),
        FittedBox(
          fit: BoxFit.scaleDown,
          alignment: big ? Alignment.centerLeft : Alignment.centerRight,
          child: Text(value, style: serif(size: big ? 28 : 16, color: Colors.white)),
        ),
      ],
    );
  }
}
