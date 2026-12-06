import 'package:equatable/equatable.dart';
import 'package:invo/features/student_card/domain/models/student_card.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/domain/models/index.dart';

/// A student's parent or guardian, as `GET /students/{id}` lists them.
class StudentGuardian extends Equatable {
  const StudentGuardian({
    required this.id,
    required this.name,
    this.mobile = '',
    this.email = '',
    this.relation = '',
    this.isPrimary = false,
  });

  factory StudentGuardian.fromJson(Map<String, dynamic> j) => StudentGuardian(
        id: asNum(j['id']).toInt(),
        name: asStr(j['name']),
        mobile: asStr(j['mobile']),
        email: asStr(j['email']),
        relation: asStr(j['relation']),
        isPrimary: j['is_primary'] == true || asStr(j['is_primary']) == '1',
      );

  final int id;
  final String name;
  final String mobile;
  final String email;
  final String relation;
  final bool isPrimary;

  @override
  List<Object?> get props => [id, name, mobile, email, relation, isPrimary];
}

/// The student page: the card summary a tap returns, plus the guardians and the
/// payment methods a top-up can be taken in (`App\Actions\V1\Student\DetailAction`).
class StudentProfile extends Equatable {
  const StudentProfile({
    required this.card,
    this.gender = '',
    this.dob = '',
    this.mobile = '',
    this.email = '',
    this.idNo = '',
    this.description = '',
    this.guardians = const [],
    this.topupMethods = const [],
  });

  factory StudentProfile.fromJson(Map<String, dynamic> j) => StudentProfile(
        card: StudentCard.fromJson(j),
        gender: asStr(j['gender']),
        dob: asStr(j['dob']),
        mobile: asStr(j['mobile']),
        email: asStr(j['email']),
        idNo: asStr(j['id_no']),
        description: asStr(j['description']),
        guardians: [
          for (final g in (j['guardians'] as List<dynamic>? ?? const []))
            StudentGuardian.fromJson(Map<String, dynamic>.from(g as Map)),
        ],
        topupMethods: [
          for (final m in (j['topup_methods'] as List<dynamic>? ?? const []))
            PaymentMethod.fromJson(Map<String, dynamic>.from(m as Map)),
        ],
      );

  final StudentCard card;

  /// `male` / `female`, or empty.
  final String gender;

  /// `yyyy-MM-dd`, or empty.
  final String dob;
  final String mobile;
  final String email;

  /// QID.
  final String idNo;
  final String description;
  final List<StudentGuardian> guardians;
  final List<PaymentMethod> topupMethods;

  @override
  List<Object?> get props => [card, gender, dob, mobile, email, idNo, description, guardians, topupMethods];
}

/// One parent row on the Add / Edit student form.
class GuardianDraft extends Equatable {
  const GuardianDraft({this.name = '', this.mobile = '', this.email = '', this.relation = 'father', this.isPrimary = false});

  final String name;
  final String mobile;
  final String email;

  /// `father` / `mother` / `guardian`.
  final String relation;
  final bool isPrimary;

  Map<String, dynamic> toJson() => {'name': name, 'mobile': mobile, 'email': email, 'relation': relation, 'isPrimary': isPrimary};

  @override
  List<Object?> get props => [name, mobile, email, relation, isPrimary];
}

/// What the Add / Edit student form sends (`POST /students`, `PUT /students/{id}`).
/// [guardians] is the whole list: the student's parents become exactly these.
class StudentDraft extends Equatable {
  const StudentDraft({
    required this.name,
    required this.admissionNo,
    this.gender = '',
    this.dob = '',
    this.grade = '',
    this.section = '',
    this.guardians = const [],
  });

  final String name;
  final String admissionNo;
  final String gender;
  final String dob;
  final String grade;
  final String section;
  final List<GuardianDraft> guardians;

  Map<String, dynamic> toJson() => {
        'name': name,
        'admissionNo': admissionNo,
        'gender': gender.isEmpty ? null : gender,
        'dob': dob.isEmpty ? null : dob,
        'grade': grade,
        'section': section,
        'guardians': [for (final g in guardians) g.toJson()],
      };

  @override
  List<Object?> get props => [name, admissionNo, gender, dob, grade, section, guardians];
}
