part of 'registrations_cubit.dart';

/// The Registrations inbox's filters, the whole-inbox counts, and the family
/// being approved or rejected. Rows live in the shared [PaginatedListCubit].
class RegistrationsState extends Equatable {
  const RegistrationsState({
    this.search = '',
    this.school,
    this.parentType = '',
    this.families = 0,
    this.students = 0,
    this.existingParents = 0,
    this.schools = const [],
    this.deciding,
  });

  final String search;

  /// A branch id, or null for every school.
  final int? school;

  /// `new` / `existing`, or empty for both.
  final String parentType;
  final int families;
  final int students;
  final int existingParents;
  final List<RegistrationSchool> schools;

  /// The parent whose family is being approved or rejected right now.
  final int? deciding;

  bool get isFiltered => school != null || parentType.isNotEmpty;

  RegistrationsState copyWith({
    String? search,
    int? school,
    String? parentType,
    int? families,
    int? students,
    int? existingParents,
    List<RegistrationSchool>? schools,
    int? deciding,
    bool clearSchool = false,
    bool clearDeciding = false,
  }) =>
      RegistrationsState(
        search: search ?? this.search,
        school: clearSchool ? null : (school ?? this.school),
        parentType: parentType ?? this.parentType,
        families: families ?? this.families,
        students: students ?? this.students,
        existingParents: existingParents ?? this.existingParents,
        schools: schools ?? this.schools,
        deciding: clearDeciding ? null : (deciding ?? this.deciding),
      );

  @override
  List<Object?> get props => [search, school, parentType, families, students, existingParents, schools, deciding];
}
