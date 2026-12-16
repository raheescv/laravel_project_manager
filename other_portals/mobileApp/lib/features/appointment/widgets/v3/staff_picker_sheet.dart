import 'package:flutter/material.dart';

import 'package:invo/shared/utils/components/theme/index.dart';

import '../../domain/models/appointment_models.dart';
import 'appointment_widgets.dart';

/// Asks who does [service] when several of the branch's [staff] may; one tap
/// answers. [note] is what stands against a member ("Busy 10:00 – 10:45"), null
/// when nothing does. Returns null when dismissed.
Future<int?> pickServiceStaff(
  BuildContext context, {
  required SalonService service,
  required List<CalendarStaff> staff,
  required String? Function(CalendarStaff) note,
}) {
  return showModalBottomSheet<int>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    constraints: const BoxConstraints(maxWidth: 560),
    builder: (ctx) {
      final p = ctx.astra;
      return Container(
        key: const ValueKey('staff-picker'),
        constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(ctx).height * 0.8),
        decoration: appointmentSheetDecoration(ctx),
        padding: const EdgeInsets.symmetric(horizontal: 16),
        child: SafeArea(
          top: false,
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            const SheetGrab(),
            Text('Who does it?', style: ui(size: 18, weight: FontWeight.w800, color: p.ink)),
            const SizedBox(height: 2),
            Text(service.displayName, style: ui(size: 13, weight: FontWeight.w600, color: p.textMuted)),
            const SizedBox(height: 12),
            Flexible(
              child: ListView.separated(
                shrinkWrap: true,
                padding: const EdgeInsets.only(bottom: 20),
                itemCount: staff.length,
                separatorBuilder: (_, _) => const SizedBox(height: 8),
                itemBuilder: (_, i) => _StaffOption(staff: staff[i], note: note(staff[i])),
              ),
            ),
          ]),
        ),
      );
    },
  );
}

class _StaffOption extends StatelessWidget {
  const _StaffOption({required this.staff, this.note});

  final CalendarStaff staff;
  final String? note;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () => Navigator.of(context).pop(staff.id),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
        decoration: BoxDecoration(color: p.cardSolid, borderRadius: BorderRadius.circular(15), border: Border.all(color: p.hairline)),
        child: Row(children: [
          StaffAvatar(name: staff.name, color: staffColor(staff.id), size: 38),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(staff.name, style: ui(size: 14, weight: FontWeight.w800, color: p.ink)),
              if (staff.role.isNotEmpty)
                Text(staff.role, maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 12, weight: FontWeight.w600, color: p.textMuted)),
            ]),
          ),
          if (note != null) ...[
            const SizedBox(width: 8),
            Text(note!, style: ui(size: 12, weight: FontWeight.w700, color: p.warnText)),
          ],
        ]),
      ),
    );
  }
}
