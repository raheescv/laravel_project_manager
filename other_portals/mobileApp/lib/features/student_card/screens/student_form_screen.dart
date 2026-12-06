import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';
import 'package:invo/features/student_card/domain/models/student_profile.dart';
import 'package:invo/features/student_card/logic/student_form_cubit/student_form_cubit.dart';
import 'package:invo/shared/domain/constants/data_fetching_status.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/domain/helpers/responsive.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/utils/router/routes.dart';
import 'package:invo/features/student_card/widgets/student_chrome.dart';
import 'package:invo/shared/widgets/astra_new_sale_fab.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';

/// Add a student ([accountId] null) or edit one. Pops with the saved
/// [StudentProfile], or nothing when left without saving.
///
/// Office staff fill this in, so the small fixed choices (gender, relation)
/// are visible tap choices, and every field says whether it is required and
/// what it is for. A new student is Active; status and the student's own
/// contact details are not asked here (an edit keeps whatever the web set).
/// The card is not set here — it is linked from Link Student Card, with the
/// card in hand.
/// Opens Add (no [accountId]) or Edit, completing with the saved student or
/// null. A tablet slides the form in from the right, a drawer over the page
/// it was opened from; a phone opens it as its own page.
Future<StudentProfile?> openStudentForm(BuildContext context, {int? accountId}) {
  if (!context.isTablet) {
    return context.push<StudentProfile>(accountId == null ? Routes.studentNew : Routes.studentEdit(accountId));
  }
  return showStudentDrawer<StudentProfile>(context, StudentFormScreen(accountId: accountId));
}

class StudentFormScreen extends StatefulWidget {
  const StudentFormScreen({super.key, this.accountId});

  final int? accountId;

  @override
  State<StudentFormScreen> createState() => _StudentFormScreenState();
}

/// One parent row's controllers, owned (and disposed) by the form.
class _GuardianEntry {
  _GuardianEntry({String name = '', String mobile = '', String email = '', this.relation = 'father', this.primary = false})
      : name = TextEditingController(text: name),
        mobile = TextEditingController(text: mobile),
        email = TextEditingController(text: email);

  final Key key = UniqueKey();
  final TextEditingController name;
  final TextEditingController mobile;
  final TextEditingController email;
  String relation;
  bool primary;

  GuardianDraft get draft => GuardianDraft(
        name: name.text.trim(),
        mobile: mobile.text.trim(),
        email: email.text.trim(),
        relation: relation,
        isPrimary: primary,
      );

  void dispose() {
    name.dispose();
    mobile.dispose();
    email.dispose();
  }
}

class _StudentFormScreenState extends State<StudentFormScreen> {
  late final StudentFormCubit _cubit = serviceLocator<StudentFormCubit>(param1: widget.accountId);
  final _name = TextEditingController();
  final _admissionNo = TextEditingController();
  final _grade = TextEditingController();
  final _section = TextEditingController();
  String _gender = '';
  String _dob = '';
  final List<_GuardianEntry> _guardians = [];

  /// A problem found before sending — shown where the server's message would be.
  String? _localError;
  bool _filled = false;

  /// The form's size: 1 is compact; a tall screen grows it until it fills.
  double _scale = 1;
  double _room = 0;
  final _contentKey = GlobalKey();

  bool get _isNew => widget.accountId == null;

  @override
  void initState() {
    super.initState();
    if (_isNew) {
      _guardians.add(_GuardianEntry(primary: true));
      _filled = true;
    } else {
      _cubit.load();
    }
  }

  @override
  void dispose() {
    for (final c in [_name, _admissionNo, _grade, _section]) {
      c.dispose();
    }
    for (final g in _guardians) {
      g.dispose();
    }
    _cubit.close();
    super.dispose();
  }

  /// Fill the fields once from the student being edited.
  void _fill(StudentProfile profile) {
    if (_filled) return;
    _filled = true;
    final card = profile.card;
    _name.text = card.name;
    _admissionNo.text = card.admissionNo;
    _grade.text = card.grade;
    _section.text = card.section;
    _gender = profile.gender;
    _dob = profile.dob.length >= 10 ? profile.dob.substring(0, 10) : profile.dob;
    _guardians.addAll([
      for (final g in profile.guardians)
        _GuardianEntry(name: g.name, mobile: g.mobile, email: g.email, relation: g.relation.isEmpty ? 'guardian' : g.relation, primary: g.isPrimary),
    ]);
  }

  void _addGuardian() => setState(() => _guardians.add(_GuardianEntry(primary: _guardians.isEmpty, relation: _guardians.isEmpty ? 'father' : 'mother')));

  void _removeGuardian(_GuardianEntry entry) {
    setState(() {
      _guardians.remove(entry);
      if (entry.primary && _guardians.isNotEmpty) _guardians.first.primary = true;
    });
    entry.dispose();
  }

  void _makePrimary(_GuardianEntry entry) => setState(() {
        for (final g in _guardians) {
          g.primary = identical(g, entry);
        }
      });

  Future<void> _pickDob() async {
    final now = DateTime.now();
    final initial = DateTime.tryParse(_dob) ?? DateTime(now.year - 8, now.month, now.day);
    final picked = await showDatePicker(
      context: context,
      initialDate: initial.isAfter(now) ? now : initial,
      firstDate: DateTime(now.year - 30),
      lastDate: now,
      helpText: 'Date of birth',
    );
    if (picked != null && mounted) setState(() => _dob = Dates.iso(picked));
  }

  Future<void> _save() async {
    final rows = [for (final g in _guardians) g.draft];
    final blankParent = rows.any((g) => g.name.isEmpty || g.mobile.isEmpty);
    final String? problem = _name.text.trim().isEmpty
        ? 'Enter the student\'s name.'
        : _admissionNo.text.trim().isEmpty
            ? 'Enter the admission number.'
            : blankParent
                ? 'Each parent needs a name and a mobile number — or remove the empty one.'
                : null;
    setState(() => _localError = problem);
    if (problem != null) return;

    final profile = await _cubit.save(StudentDraft(
      name: _name.text.trim(),
      admissionNo: _admissionNo.text.trim(),
      gender: _gender,
      dob: _dob,
      grade: _grade.text.trim(),
      section: _section.text.trim(),
      guardians: rows,
    ));
    // The Navigator, not the router: a tablet hosts the form in a drawer.
    if (profile != null && mounted) Navigator.of(context).pop(profile);
  }

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final tablet = context.isTablet;
    final content = BlocBuilder<StudentFormCubit, StudentFormState>(
      bloc: _cubit,
      builder: (context, state) {
        if (state.profile != null) _fill(state.profile!);
        final Widget body;
        if (state.status == DataFetchStatus.failed && !_filled) {
          body = EmptyState(
            icon: Icons.cloud_off_outlined,
            title: 'Could not load the student',
            message: state.errorMessage,
            action: AstraButton(label: 'Try again', expand: false, onTap: _cubit.load),
          );
        } else if (!_filled) {
          body = const Center(child: CircularProgressIndicator());
        } else {
          body = _form(p, state);
        }
        return Column(
          children: [
            StudentPageBar(
              title: _isNew ? 'Add student' : 'Edit student',
              subtitle: _isNew ? 'The student, then at least one parent.' : state.profile?.card.name,
              close: true,
            ),
            Expanded(child: MaxWidthBox(maxWidth: tablet ? 1180 : 640, child: body)),
            if (_filled)
              _SaveBar(
                wide: tablet,
                label: _isNew ? 'Add student' : 'Save changes',
                busy: state.saving,
                error: _localError ?? state.errorMessage,
                onSave: _save,
              ),
          ],
        );
      },
    );
    final screen = HideNewSaleFab(child: Scaffold(body: AstraBackground(child: content)));
    if (tablet) return screen;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: p.isDark ? SystemUiOverlayStyle.light : SystemUiOverlayStyle.dark,
      child: screen,
    );
  }

  /// Phone: one column. From [_pairedFrom] short fields share a row; from
  /// [_twoColumnsFrom] the student sits beside their parents, so a tablet form
  /// fills the screen instead of a strip down its middle.
  static const double _pairedFrom = 560;
  static const double _twoColumnsFrom = 880;

  /// Grow (or shrink back) so the form fills the height it has. The height
  /// with the keyboard up is not used, so typing does not resize the form.
  void _fitToRoom() {
    final box = _contentKey.currentContext?.findRenderObject() as RenderBox?;
    if (!mounted || box == null || !box.hasSize || box.size.height <= 0 || _room <= 0) return;
    final next = (_scale * _room / box.size.height).clamp(1.0, _maxScale);
    if ((next - _scale).abs() > 0.01) setState(() => _scale = next);
  }

  static const double _maxScale = 1.6;

  Widget _form(AstraPalette p, StudentFormState state) {
    return LayoutBuilder(
      builder: (context, c) {
        final paired = c.maxWidth >= _pairedFrom;
        final pad = paired ? 24.0 : 16.0;
        final fit = _Fit(scale: _scale, child: const SizedBox.shrink());
        final top = fit.v(12), bottom = fit.v(16);
        _room = c.maxHeight + MediaQuery.viewInsetsOf(context).bottom - top - bottom;
        WidgetsBinding.instance.addPostFrameCallback((_) => _fitToRoom());
        final Widget content;
        if (c.maxWidth < _twoColumnsFrom) {
          content = Column(
            key: _contentKey,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              ..._studentSection(p, fit, paired: paired),
              SizedBox(height: fit.v(14)),
              ..._parentsSection(p, fit, paired: paired),
              if (_isNew) ...[SizedBox(height: fit.v(12)), _CardNote(p: p)],
            ],
          );
        } else {
          content = Row(
            key: _contentKey,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                flex: 5,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    ..._studentSection(p, fit, paired: true),
                    if (_isNew) ...[SizedBox(height: fit.v(12)), _CardNote(p: p)],
                  ],
                ),
              ),
              const SizedBox(width: 24),
              Expanded(
                flex: 6,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: _parentsSection(p, fit, paired: true),
                ),
              ),
            ],
          );
        }
        return SingleChildScrollView(
          padding: EdgeInsets.fromLTRB(pad, top, pad, bottom),
          child: _Fit(scale: _scale, child: content),
        );
      },
    );
  }

  List<Widget> _studentSection(AstraPalette p, _Fit fit, {required bool paired}) {
    final gender = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _ChoiceLabel(text: 'Gender', note: 'Optional'),
        _Choices(
          value: _gender,
          options: const [('male', 'Male'), ('female', 'Female')],
          onChanged: (v) => setState(() => _gender = _gender == v ? '' : v),
        ),
      ],
    );
    final dob = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _ChoiceLabel(text: 'Date of birth', note: 'Optional'),
        _DateField(value: _dob, onTap: _pickDob, onClear: _dob.isEmpty ? null : () => setState(() => _dob = '')),
      ],
    );
    final name = _Field(label: 'Full name', required: true, controller: _name, capitalization: TextCapitalization.words);
    final admissionNo = _Field(label: 'Admission no.', required: true, controller: _admissionNo, hint: 'Unique per student');
    return [
      const SectionLabel('Student'),
      SizedBox(height: fit.v(6)),
      AstraCard(
        padding: EdgeInsets.symmetric(horizontal: 14, vertical: fit.v(14)),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (paired)
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [Expanded(flex: 3, child: name), const SizedBox(width: 12), Expanded(flex: 2, child: admissionNo)],
              )
            else ...[
              name,
              admissionNo,
            ],
            if (paired)
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [Expanded(child: gender), const SizedBox(width: 12), Expanded(child: dob)],
              )
            else ...[
              gender,
              SizedBox(height: fit.v(10)),
              dob,
            ],
            SizedBox(height: fit.v(10)),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(child: _Field(label: 'Grade', controller: _grade, hint: 'e.g. Grade 5', last: true)),
                SizedBox(width: paired ? 12 : 10),
                Expanded(child: _Field(label: 'Section', controller: _section, hint: 'e.g. B', capitalization: TextCapitalization.characters, last: true)),
              ],
            ),
          ],
        ),
      ),
    ];
  }

  List<Widget> _parentsSection(AstraPalette p, _Fit fit, {required bool paired}) {
    return [
      const SectionLabel('Parents & guardians'),
      SizedBox(height: fit.v(2)),
      Text(
        'Parent portal login, matched by mobile — siblings share one.',
        style: ui(size: fit.f(11), weight: FontWeight.w600, color: p.textMuted),
      ),
      SizedBox(height: fit.v(6)),
      for (final g in _guardians) ...[
        _GuardianCard(
          key: g.key,
          entry: g,
          canRemove: true,
          paired: paired,
          onRelation: (v) => setState(() => g.relation = v),
          onPrimary: () => _makePrimary(g),
          onRemove: () => _removeGuardian(g),
        ),
        SizedBox(height: fit.v(8)),
      ],
      OutlinedButton.icon(
        onPressed: _guardians.length >= 6 ? null : _addGuardian,
        icon: const Icon(Icons.add_rounded, size: 18),
        label: Text(_guardians.isEmpty ? 'Add a parent' : 'Add another parent', style: ui(size: fit.f(13), weight: FontWeight.w800, color: p.primary)),
        style: OutlinedButton.styleFrom(
          foregroundColor: p.primary,
          side: BorderSide(color: p.primary.withValues(alpha: 0.4)),
          padding: EdgeInsets.symmetric(vertical: fit.v(9)),
          visualDensity: VisualDensity.compact,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        ),
      ),
    ];
  }
}

/// How far the form has grown to fill a tall screen; 1 is compact.
class _Fit extends InheritedWidget {
  const _Fit({required this.scale, required super.child});

  final double scale;

  static const _compact = _Fit(scale: 1, child: SizedBox.shrink());

  static _Fit of(BuildContext context) => context.dependOnInheritedWidgetOfExactType<_Fit>() ?? _compact;

  /// A height, padding or vertical gap.
  double v(double x) => x * scale;

  /// A font size: grows half as fast, so labels stay labels.
  double f(double x) => x * (1 + (scale - 1) * 0.5);

  @override
  bool updateShouldNotify(_Fit old) => old.scale != scale;
}

/// A new student's card is linked afterwards, with the card in hand.
class _CardNote extends StatelessWidget {
  const _CardNote({required this.p});

  final AstraPalette p;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Icon(Icons.nfc_rounded, size: _Fit.of(context).f(16), color: p.textMuted),
        const SizedBox(width: 8),
        Expanded(
          child: Text('Link the student\'s card afterwards from Link Student Card, with the card in hand.',
              style: ui(size: _Fit.of(context).f(11.5), weight: FontWeight.w600, color: p.textMuted)),
        ),
      ],
    );
  }
}

class _SaveBar extends StatelessWidget {
  const _SaveBar({required this.label, required this.busy, required this.onSave, this.wide = false, this.error});

  /// Tablet: the button sits at the right, the error beside it, across the
  /// form's full width instead of a stretched bar.
  final bool wide;

  final String label;
  final bool busy;
  final VoidCallback onSave;
  final String? error;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return Container(
      decoration: BoxDecoration(color: p.cardSolid, border: Border(top: BorderSide(color: p.hairline))),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
          child: MaxWidthBox(
            maxWidth: wide ? 1180 : 640,
            child: wide
                ? Row(
                    children: [
                      Expanded(child: error == null ? const SizedBox.shrink() : _ErrorNote(error!)),
                      const SizedBox(width: 16),
                      SizedBox(
                        width: 220,
                        child: AstraButton(label: label, icon: Icons.check_rounded, busy: busy, onTap: busy ? null : onSave),
                      ),
                    ],
                  )
                : Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      if (error != null) ...[_ErrorNote(error!), const SizedBox(height: 10)],
                      AstraButton(label: label, icon: Icons.check_rounded, busy: busy, onTap: busy ? null : onSave),
                    ],
                  ),
          ),
        ),
      ),
    );
  }
}

/// "Gender · Optional" — the label over a set of tap choices.
class _ChoiceLabel extends StatelessWidget {
  const _ChoiceLabel({required this.text, required this.note});

  final String text;
  final String note;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final fit = _Fit.of(context);
    return Padding(
      padding: EdgeInsets.only(bottom: fit.v(4)),
      child: Text.rich(TextSpan(children: [
        TextSpan(text: text, style: ui(size: fit.f(12), weight: FontWeight.w800, color: p.ink)),
        TextSpan(text: '  ·  $note', style: ui(size: fit.f(10.5), weight: FontWeight.w600, color: p.textMuted)),
      ])),
    );
  }
}

class _Field extends StatelessWidget {
  const _Field({
    required this.label,
    required this.controller,
    this.required = false,
    this.hint,
    this.keyboard,
    this.capitalization = TextCapitalization.none,
    this.last = false,
  });

  /// The card's final field: no gap below it.
  final bool last;

  final String label;
  final TextEditingController controller;
  final bool required;
  final String? hint;
  final TextInputType? keyboard;
  final TextCapitalization capitalization;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final fit = _Fit.of(context);
    return Padding(
      padding: EdgeInsets.only(bottom: last ? 0 : fit.v(10)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _ChoiceLabel(text: label, note: required ? 'Required' : 'Optional'),
          TextField(
            controller: controller,
            keyboardType: keyboard,
            textCapitalization: capitalization,
            style: ui(size: fit.f(13.5), weight: FontWeight.w600, color: p.ink),
            decoration: InputDecoration(
              isDense: true,
              hintText: hint,
              hintStyle: ui(size: fit.f(13), weight: FontWeight.w500, color: p.textMuted),
              filled: true,
              fillColor: p.isDark ? Colors.white.withValues(alpha: 0.06) : Colors.black.withValues(alpha: 0.035),
              contentPadding: EdgeInsets.symmetric(horizontal: 12, vertical: fit.v(10)),
              border: OutlineInputBorder(borderRadius: BorderRadius.circular(10), borderSide: BorderSide.none),
            ),
          ),
        ],
      ),
    );
  }
}

class _DateField extends StatelessWidget {
  const _DateField({required this.value, required this.onTap, this.onClear});

  final String value;
  final VoidCallback onTap;
  final VoidCallback? onClear;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final fit = _Fit.of(context);
    return GestureDetector(
      onTap: onTap,
      child: Container(
        padding: EdgeInsets.symmetric(horizontal: 12, vertical: fit.v(9)),
        decoration: BoxDecoration(
          color: p.isDark ? Colors.white.withValues(alpha: 0.06) : Colors.black.withValues(alpha: 0.035),
          borderRadius: BorderRadius.circular(10),
        ),
        child: Row(
          children: [
            Icon(Icons.event_outlined, size: fit.f(17), color: p.textSecondary),
            const SizedBox(width: 8),
            Expanded(
              child: Text(value.isEmpty ? 'Pick a date' : Dates.human(value),
                  style: ui(size: fit.f(13.5), weight: FontWeight.w600, color: value.isEmpty ? p.textMuted : p.ink)),
            ),
            if (onClear != null)
              GestureDetector(onTap: onClear, child: Icon(Icons.close_rounded, size: 18, color: p.textMuted)),
          ],
        ),
      ),
    );
  }
}

/// A row of tap choices; the picked one is filled.
class _Choices extends StatelessWidget {
  const _Choices({required this.value, required this.options, required this.onChanged});

  final String value;
  final List<(String, String)> options;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final fit = _Fit.of(context);
    return Wrap(
      spacing: 6,
      runSpacing: 6,
      children: [
        for (final (key, label) in options)
          GestureDetector(
            onTap: () => onChanged(key),
            child: AnimatedContainer(
              duration: const Duration(milliseconds: 140),
              padding: EdgeInsets.symmetric(horizontal: fit.v(12), vertical: fit.v(7)),
              decoration: BoxDecoration(
                color: value == key ? p.tint : Colors.transparent,
                borderRadius: BorderRadius.circular(10),
                border: Border.all(color: value == key ? p.primary : p.hairline, width: value == key ? 1.5 : 1),
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (value == key) ...[Icon(Icons.check_rounded, size: fit.f(14), color: p.primary), const SizedBox(width: 4)],
                  Text(label, style: ui(size: fit.f(12.5), weight: FontWeight.w700, color: value == key ? p.primary : p.textSecondary)),
                ],
              ),
            ),
          ),
      ],
    );
  }
}

class _GuardianCard extends StatelessWidget {
  const _GuardianCard({
    super.key,
    required this.entry,
    required this.canRemove,
    required this.paired,
    required this.onRelation,
    required this.onPrimary,
    required this.onRemove,
  });

  final _GuardianEntry entry;
  final bool canRemove;

  /// Room for name and mobile side by side.
  final bool paired;
  final ValueChanged<String> onRelation;
  final VoidCallback onPrimary;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final fit = _Fit.of(context);
    return AstraCard(
      padding: EdgeInsets.symmetric(horizontal: 14, vertical: fit.v(14)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: _Choices(
                  value: entry.relation,
                  options: const [('father', 'Father'), ('mother', 'Mother'), ('guardian', 'Guardian')],
                  onChanged: onRelation,
                ),
              ),
              GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: onPrimary,
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 6),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(entry.primary ? Icons.star_rounded : Icons.star_outline_rounded, size: fit.f(18), color: entry.primary ? p.goldText : p.textMuted),
                      const SizedBox(width: 4),
                      Text(entry.primary ? 'Main contact' : 'Make main',
                          style: ui(size: fit.f(11.5), weight: FontWeight.w700, color: entry.primary ? p.goldText : p.textSecondary)),
                    ],
                  ),
                ),
              ),
              if (canRemove)
                IconButton(
                  tooltip: 'Remove this parent',
                  visualDensity: VisualDensity.compact,
                  icon: Icon(Icons.delete_outline_rounded, color: p.textMuted, size: fit.f(19)),
                  onPressed: onRemove,
                ),
            ],
          ),
          SizedBox(height: fit.v(10)),
          if (paired)
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(child: _Field(label: 'Name', required: true, controller: entry.name, capitalization: TextCapitalization.words)),
                const SizedBox(width: 12),
                Expanded(child: _Field(label: 'Mobile', required: true, controller: entry.mobile, keyboard: TextInputType.phone)),
              ],
            )
          else ...[
            _Field(label: 'Name', required: true, controller: entry.name, capitalization: TextCapitalization.words),
            _Field(label: 'Mobile', required: true, controller: entry.mobile, keyboard: TextInputType.phone),
          ],
          _Field(label: 'Email', controller: entry.email, keyboard: TextInputType.emailAddress, hint: 'Parent portal invite goes here', last: true),
        ],
      ),
    );
  }
}

class _ErrorNote extends StatelessWidget {
  const _ErrorNote(this.message);

  final String message;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(color: context.astra.dangerTint, borderRadius: BorderRadius.circular(12)),
      child: Row(
        children: [
          const Icon(Icons.error_outline, size: 18, color: AstraPalette.danger),
          const SizedBox(width: 8),
          Expanded(child: Text(message, style: ui(size: 12.5, weight: FontWeight.w700, color: AstraPalette.danger))),
        ],
      ),
    );
  }
}
