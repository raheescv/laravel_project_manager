import 'package:equatable/equatable.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';

/// A child the registration form left pending.
class RegisteredChild extends Equatable {
  const RegisteredChild({
    required this.accountId,
    required this.name,
    this.idNo = '',
    this.admissionNo = '',
    this.grade = '',
    this.section = '',
    this.school = '',
    this.notes = '',
  });

  factory RegisteredChild.fromJson(Map<String, dynamic> j) => RegisteredChild(
        accountId: asNum(j['account_id']).toInt(),
        name: asStr(j['name']),
        idNo: asStr(j['id_no']),
        admissionNo: asStr(j['admission_no']),
        grade: asStr(j['grade']),
        section: asStr(j['section']),
        school: asStr(j['school']),
        notes: asStr(j['notes']),
      );

  final int accountId;
  final String name;

  /// QID.
  final String idNo;
  final String admissionNo;
  final String grade;
  final String section;

  /// The branch's location, as the form showed it.
  final String school;

  /// What the parent typed that did not fit a field.
  final String notes;

  String get classLabel => [grade, section].where((e) => e.isNotEmpty).join(' - ');

  @override
  List<Object?> get props => [accountId, name, idNo, admissionNo, grade, section, school, notes];
}

/// One family waiting in the Registrations inbox: the parent and the children
/// they registered (`App\Actions\V1\Student\Registration\ListAction::family`).
class RegistrationFamily extends Equatable {
  const RegistrationFamily({
    required this.id,
    required this.name,
    this.mobile = '',
    this.email = '',
    this.idNo = '',
    this.isNewParent = false,
    this.submittedAt = '',
    this.children = const [],
  });

  factory RegistrationFamily.fromJson(Map<String, dynamic> j) => RegistrationFamily(
        id: asNum(j['id']).toInt(),
        name: asStr(j['name']),
        mobile: asStr(j['mobile']),
        email: asStr(j['email']),
        idNo: asStr(j['id_no']),
        isNewParent: j['is_new_parent'] == true,
        submittedAt: asStr(j['submitted_at']),
        children: [
          for (final c in (j['students'] as List<dynamic>? ?? const []))
            RegisteredChild.fromJson(Map<String, dynamic>.from(c as Map)),
        ],
      );

  /// The parent (guardian) id — what approve / reject act on.
  final int id;
  final String name;
  final String mobile;
  final String email;
  final String idNo;

  /// New to the school: approving sends their portal invite. An existing
  /// parent already has a login.
  final bool isNewParent;
  final String submittedAt;
  final List<RegisteredChild> children;

  @override
  List<Object?> get props => [id, name, mobile, email, idNo, isNewParent, submittedAt, children];
}

/// A school (branch) with families waiting, for the inbox filter.
class RegistrationSchool extends Equatable {
  const RegistrationSchool({required this.id, required this.name, this.count = 0});

  factory RegistrationSchool.fromJson(Map<String, dynamic> j) =>
      RegistrationSchool(id: asNum(j['id']).toInt(), name: asStr(j['name']), count: asNum(j['count']).toInt());

  final int id;
  final String name;
  final int count;

  @override
  List<Object?> get props => [id, name, count];
}

/// One page of `GET /students/registrations`. [families], [students] and
/// [existingParents] count everything waiting, whatever the filters.
class RegistrationsPage extends Equatable {
  const RegistrationsPage({
    this.rows = const [],
    this.currentPage = 1,
    this.lastPage = 1,
    this.total = 0,
    this.families = 0,
    this.students = 0,
    this.existingParents = 0,
    this.schools = const [],
  });

  factory RegistrationsPage.fromJson(Map<String, dynamic> j) {
    final stats = j['stats'] is Map ? Map<String, dynamic>.from(j['stats'] as Map) : const <String, dynamic>{};
    return RegistrationsPage(
      rows: [for (final r in (j['rows'] as List<dynamic>? ?? const [])) Map<String, dynamic>.from(r as Map)],
      currentPage: asNum(j['current_page']).toInt(),
      lastPage: asNum(j['last_page']).toInt(),
      total: asNum(j['total']).toInt(),
      families: asNum(stats['families']).toInt(),
      students: asNum(stats['students']).toInt(),
      existingParents: asNum(stats['existing']).toInt(),
      schools: [
        for (final s in (j['schools'] as List<dynamic>? ?? const []))
          RegistrationSchool.fromJson(Map<String, dynamic>.from(s as Map)),
      ],
    );
  }

  final List<Map<String, dynamic>> rows;
  final int currentPage;
  final int lastPage;
  final int total;
  final int families;
  final int students;
  final int existingParents;
  final List<RegistrationSchool> schools;

  @override
  List<Object?> get props => [rows, currentPage, lastPage, total, families, students, existingParents, schools];
}

/// What approving a family said: the message to show, and whether a new
/// parent's invite reached them (null when the parent already had a login).
class RegistrationDecision extends Equatable {
  const RegistrationDecision({required this.message, this.delivered});

  final String message;
  final bool? delivered;

  @override
  List<Object?> get props => [message, delivered];
}
