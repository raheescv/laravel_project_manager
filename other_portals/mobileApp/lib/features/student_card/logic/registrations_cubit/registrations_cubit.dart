import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:invo/features/student_card/domain/models/student_registration.dart';
import 'package:invo/features/student_card/domain/repository/student_repository.dart';
import 'package:invo/shared/logic/paginated_list_cubit/paginated_list_cubit.dart';
import 'package:invo/shared/utils/components/app_strings.dart';
import 'package:invo/shared/utils/router/http_utils/common_exception.dart';
import 'package:invo/shared/utils/router/http_utils/reachability.dart';

part 'registrations_state.dart';

/// The result of approving or rejecting a family: what to tell the user, and
/// whether it went through ([ok] false = refused, nothing changed).
typedef RegistrationOutcome = ({bool ok, String message, bool? delivered});

/// Filters, counts and decisions for the Registrations inbox, plus the page
/// fetcher the shared [PaginatedListCubit] is driven by.
class RegistrationsCubit extends Cubit<RegistrationsState> {
  RegistrationsCubit(this._repo) : super(const RegistrationsState());

  final StudentRepository _repo;

  Future<PageResult> fetchPage(int page) async {
    final res = await _repo.registrations(search: state.search.trim(), school: state.school, parentType: state.parentType, page: page);
    if (!isClosed) {
      emit(state.copyWith(families: res.families, students: res.students, existingParents: res.existingParents, schools: res.schools));
    }
    return PageResult(rows: res.rows, currentPage: res.currentPage, lastPage: res.lastPage, total: res.total);
  }

  void setSearch(String value) => emit(state.copyWith(search: value));
  void setSchool(int? value) => emit(value == null ? state.copyWith(clearSchool: true) : state.copyWith(school: value));
  void setParentType(String value) => emit(state.copyWith(parentType: value));
  void clearFilters() => emit(state.copyWith(clearSchool: true, parentType: ''));

  Future<RegistrationOutcome> approve(RegistrationFamily family) => _decide(family, approve: true);

  Future<RegistrationOutcome> reject(RegistrationFamily family) => _decide(family, approve: false);

  Future<RegistrationOutcome> _decide(RegistrationFamily family, {required bool approve}) async {
    if (state.deciding != null) return (ok: false, message: 'Another registration is still being saved.', delivered: null);
    emit(state.copyWith(deciding: family.id));
    try {
      if (approve) {
        final decision = await _repo.approveRegistration(family.id);
        return (ok: true, message: decision.message, delivered: decision.delivered);
      }
      return (ok: true, message: await _repo.rejectRegistration(family.id), delivered: null);
    } on ApiException catch (e) {
      return (ok: false, message: e.message, delivered: null);
    } catch (e) {
      return (ok: false, message: networkErrorMessage(e, AppStrings.somethingWentWrong), delivered: null);
    } finally {
      if (!isClosed) emit(state.copyWith(clearDeciding: true));
    }
  }
}
