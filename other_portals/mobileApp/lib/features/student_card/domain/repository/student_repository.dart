import 'package:invo/features/student_card/domain/models/student_profile.dart';
import 'package:invo/features/student_card/domain/models/student_registration.dart';
import 'package:invo/features/student_card/domain/models/student_statement.dart';
import 'package:invo/features/student_card/domain/models/students_page.dart';

/// Whether a counter entry puts money on the card or takes it off.
enum TopupDirection {
  add('add'),
  deduct('deduct');

  const TopupDirection(this.key);
  final String key;
}

/// The Students page: list, one student, their card statement, and top-ups
/// recorded at the counter. Throws [ApiException] — the caller surfaces it.
abstract class StudentRepository {
  /// [status] / [cardStatus] / [grade] / [section] empty = any.
  Future<StudentsPage> students({
    String search = '',
    String status = '',
    String cardStatus = '',
    String grade = '',
    String section = '',
    int page = 1,
  });

  Future<StudentProfile> student(int accountId);

  /// [fromDate] / [toDate] are `yyyy-MM-dd`; null = open-ended.
  Future<StudentStatement> statement(int accountId, {String? fromDate, String? toDate});

  /// Enrol a student. Returns them as [student] does.
  Future<StudentProfile> create(StudentDraft draft);

  Future<StudentProfile> update(int accountId, StudentDraft draft);

  /// Refused (422) for a student with card purchases, or with card
  /// transactions unless the user may delete those too.
  Future<void> delete(int accountId);

  /// Returns the student with the new balance.
  Future<StudentProfile> topup(
    int accountId, {
    required TopupDirection direction,
    required double amount,
    required int paymentMethodId,
    required String reason,
  });

  /// Families waiting from the registration form. [school] is a branch id;
  /// [parentType] is `new` / `existing`, or empty for both.
  Future<RegistrationsPage> registrations({String search = '', int? school, String parentType = '', int page = 1});

  /// The children become students; a new parent is sent their portal invite.
  Future<RegistrationDecision> approveRegistration(int guardianId);

  /// Removes what the form created. Returns the server's message.
  Future<String> rejectRegistration(int guardianId);
}
