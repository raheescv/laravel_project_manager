import 'package:invo/features/student_card/domain/models/student_profile.dart';
import 'package:invo/features/student_card/domain/models/student_registration.dart';
import 'package:invo/features/student_card/domain/models/student_statement.dart';
import 'package:invo/features/student_card/domain/models/students_page.dart';
import 'package:invo/features/student_card/domain/repository/student_repository.dart';
import 'package:invo/shared/api/end_points.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/utils/router/http_utils/http_service.dart';

class StudentService implements StudentRepository {
  HttpService get _http => serviceLocator<HttpService>();

  @override
  Future<StudentsPage> students({
    String search = '',
    String status = '',
    String cardStatus = '',
    String grade = '',
    String section = '',
    int page = 1,
  }) async {
    final data = await _http.get(EndPoints.studentsList, query: {
      if (search.isNotEmpty) 'search': search,
      if (status.isNotEmpty) 'status': status,
      if (cardStatus.isNotEmpty) 'card_status': cardStatus,
      if (grade.isNotEmpty) 'grade': grade,
      if (section.isNotEmpty) 'section': section,
      'page': page,
    });
    return StudentsPage.fromJson(Map<String, dynamic>.from(data as Map));
  }

  @override
  Future<StudentProfile> student(int accountId) async {
    final data = await _http.get(EndPoints.student(accountId));
    return StudentProfile.fromJson(Map<String, dynamic>.from(data as Map));
  }

  @override
  Future<StudentProfile> create(StudentDraft draft) async {
    final data = await _http.post(EndPoints.students, body: draft.toJson());
    return StudentProfile.fromJson(Map<String, dynamic>.from(data as Map));
  }

  @override
  Future<StudentProfile> update(int accountId, StudentDraft draft) async {
    final data = await _http.put(EndPoints.student(accountId), body: draft.toJson());
    return StudentProfile.fromJson(Map<String, dynamic>.from(data as Map));
  }

  @override
  Future<void> delete(int accountId) => _http.delete(EndPoints.student(accountId));

  @override
  Future<StudentStatement> statement(int accountId, {String? fromDate, String? toDate}) async {
    final data = await _http.get(EndPoints.studentStatement(accountId), query: {
      if (fromDate != null) 'from_date': fromDate,
      if (toDate != null) 'to_date': toDate,
    });
    return StudentStatement.fromJson(Map<String, dynamic>.from(data as Map));
  }

  @override
  Future<StudentProfile> topup(
    int accountId, {
    required TopupDirection direction,
    required double amount,
    required int paymentMethodId,
    required String reason,
  }) async {
    final data = await _http.post(EndPoints.studentTopup(accountId), body: {
      'direction': direction.key,
      'amount': amount,
      'paymentMethodId': paymentMethodId,
      'reason': reason,
    });
    return StudentProfile.fromJson(Map<String, dynamic>.from(data as Map));
  }

  @override
  Future<RegistrationsPage> registrations({String search = '', int? school, String parentType = '', int page = 1}) async {
    final data = await _http.get(EndPoints.studentRegistrations, query: {
      if (search.isNotEmpty) 'search': search,
      if (school != null) 'school': school,
      if (parentType.isNotEmpty) 'parent_type': parentType,
      'page': page,
    });
    return RegistrationsPage.fromJson(Map<String, dynamic>.from(data as Map));
  }

  @override
  Future<RegistrationDecision> approveRegistration(int guardianId) async {
    final data = Map<String, dynamic>.from(await _http.post(EndPoints.studentRegistrationApprove(guardianId)) as Map);
    return RegistrationDecision(message: asStr(data['message']), delivered: data['delivered'] is bool ? data['delivered'] as bool : null);
  }

  @override
  Future<String> rejectRegistration(int guardianId) async {
    final data = Map<String, dynamic>.from(await _http.post(EndPoints.studentRegistrationReject(guardianId)) as Map);
    return asStr(data['message']);
  }
}
