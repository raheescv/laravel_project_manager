part of 'students_cubit.dart';

/// The Students list's filters, and the grades/sections the server says exist.
/// The rows themselves live in the shared [PaginatedListCubit].
class StudentsState extends Equatable {
  const StudentsState({
    this.search = '',
    this.status = 'active',
    this.cardStatus = '',
    this.grade = '',
    this.section = '',
    this.grades = const [],
    this.sections = const [],
  });

  final String search;

  /// `active` / `inactive` / `graduated`, or empty for every status. Opens on
  /// active, like the web list.
  final String status;

  /// `none` (no card) / `active` / `blocked`, or empty for any.
  final String cardStatus;
  final String grade;
  final String section;
  final List<String> grades;
  final List<String> sections;

  /// Anything narrowed beyond the default view — drives "Clear filters".
  bool get isFiltered => status != 'active' || cardStatus.isNotEmpty || grade.isNotEmpty || section.isNotEmpty;

  StudentsState copyWith({
    String? search,
    String? status,
    String? cardStatus,
    String? grade,
    String? section,
    List<String>? grades,
    List<String>? sections,
  }) =>
      StudentsState(
        search: search ?? this.search,
        status: status ?? this.status,
        cardStatus: cardStatus ?? this.cardStatus,
        grade: grade ?? this.grade,
        section: section ?? this.section,
        grades: grades ?? this.grades,
        sections: sections ?? this.sections,
      );

  @override
  List<Object?> get props => [search, status, cardStatus, grade, section, grades, sections];
}
