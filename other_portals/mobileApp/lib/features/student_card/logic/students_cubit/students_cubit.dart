import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:invo/features/student_card/domain/repository/student_repository.dart';
import 'package:invo/shared/logic/paginated_list_cubit/paginated_list_cubit.dart';

part 'students_state.dart';

/// Filters for the Students list, and the page fetcher the shared
/// [PaginatedListCubit] is driven by. A filter setter only changes state — the
/// screen reloads the list after it, as Sales does.
class StudentsCubit extends Cubit<StudentsState> {
  StudentsCubit(this._repo) : super(const StudentsState());

  final StudentRepository _repo;

  Future<PageResult> fetchPage(int page) async {
    final res = await _repo.students(
      search: state.search.trim(),
      status: state.status,
      cardStatus: state.cardStatus,
      grade: state.grade,
      section: state.section,
      page: page,
    );
    if (!isClosed) emit(state.copyWith(grades: res.grades, sections: res.sections));
    return PageResult(rows: res.rows, currentPage: res.currentPage, lastPage: res.lastPage, total: res.total);
  }

  void setSearch(String value) => emit(state.copyWith(search: value));
  void setStatus(String value) => emit(state.copyWith(status: value));
  void setCardStatus(String value) => emit(state.copyWith(cardStatus: value));
  void setGrade(String value) => emit(state.copyWith(grade: value));
  void setSection(String value) => emit(state.copyWith(section: value));

  /// Back to active students, any card, every class. The search is kept.
  void clearFilters() => emit(state.copyWith(status: 'active', cardStatus: '', grade: '', section: ''));
}
