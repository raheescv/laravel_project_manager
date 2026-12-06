import 'package:equatable/equatable.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';

/// One page of `GET /students/list`. Rows stay raw maps for the shared
/// paginated list ([StudentCard.fromJson] reads each); [grades] and [sections]
/// are the values the filters can take.
class StudentsPage extends Equatable {
  const StudentsPage({
    this.rows = const [],
    this.currentPage = 1,
    this.lastPage = 1,
    this.total = 0,
    this.grades = const [],
    this.sections = const [],
  });

  factory StudentsPage.fromJson(Map<String, dynamic> j) => StudentsPage(
        rows: [for (final r in (j['rows'] as List<dynamic>? ?? const [])) Map<String, dynamic>.from(r as Map)],
        currentPage: asNum(j['current_page']).toInt(),
        lastPage: asNum(j['last_page']).toInt(),
        total: asNum(j['total']).toInt(),
        grades: [for (final g in (j['grades'] as List<dynamic>? ?? const [])) asStr(g)],
        sections: [for (final s in (j['sections'] as List<dynamic>? ?? const [])) asStr(s)],
      );

  final List<Map<String, dynamic>> rows;
  final int currentPage;
  final int lastPage;
  final int total;
  final List<String> grades;
  final List<String> sections;

  @override
  List<Object?> get props => [rows, currentPage, lastPage, total, grades, sections];
}
