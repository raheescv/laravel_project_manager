import 'package:flutter/material.dart';

import 'package:invo/shared/utils/components/theme/index.dart';

import '../../domain/models/appointment_models.dart';
import 'appointment_widgets.dart';

/// Calendar settings: how times are written. One tap answers and closes it;
/// returns whether the 12-hour clock was picked, null when dismissed.
Future<bool?> showCalendarSettings(BuildContext context) => showModalBottomSheet<bool>(
      context: context,
      backgroundColor: Colors.transparent,
      constraints: const BoxConstraints(maxWidth: 560),
      builder: (ctx) {
        final p = ctx.astra;
        return Container(
          decoration: appointmentSheetDecoration(ctx),
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 20),
          child: SafeArea(
            top: false,
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              const SheetGrab(),
              Text('Calendar settings', style: serif(size: 20, color: p.ink)),
              const SizedBox(height: 14),
              Text('TIME FORMAT', style: ui(size: 9.5, weight: FontWeight.w800, color: p.textMuted, letterSpacing: 1)),
              const SizedBox(height: 8),
              const _FormatOption(label: '24-hour', example: '17:45', twelveHour: false),
              const SizedBox(height: 8),
              const _FormatOption(label: 'AM/PM', example: '5:45 PM', twelveHour: true),
            ]),
          ),
        );
      },
    );

class _FormatOption extends StatelessWidget {
  const _FormatOption({required this.label, required this.example, required this.twelveHour});

  final String label;
  final String example;
  final bool twelveHour;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final on = AppointmentClock.twelveHour == twelveHour;
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () => Navigator.pop(context, twelveHour),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
        decoration: BoxDecoration(
          color: on ? p.tint : p.cardSolid,
          borderRadius: BorderRadius.circular(15),
          border: Border.all(color: on ? p.primary : p.hairline, width: on ? 1.5 : 1),
        ),
        child: Row(children: [
          Icon(on ? Icons.radio_button_checked_rounded : Icons.radio_button_off_rounded, size: 19, color: on ? p.primary : p.textMuted),
          const SizedBox(width: 11),
          Expanded(child: Text(label, style: ui(size: 14, weight: FontWeight.w800, color: p.ink))),
          Text(example, style: ui(size: 13, weight: FontWeight.w700, color: p.textSecondary)),
        ]),
      ),
    );
  }
}
