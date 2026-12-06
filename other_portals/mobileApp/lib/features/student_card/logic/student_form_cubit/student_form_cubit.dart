import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:invo/features/student_card/domain/models/student_profile.dart';
import 'package:invo/features/student_card/domain/repository/student_repository.dart';
import 'package:invo/features/student_card/logic/student_updates_cubit/student_updates_cubit.dart';
import 'package:invo/shared/domain/constants/data_fetching_status.dart';
import 'package:invo/shared/utils/components/app_strings.dart';
import 'package:invo/shared/utils/router/http_utils/common_exception.dart';
import 'package:invo/shared/utils/router/http_utils/reachability.dart';

part 'student_form_state.dart';

/// Add a student ([accountId] null) or edit one.
class StudentFormCubit extends Cubit<StudentFormState> {
  StudentFormCubit(this._repo, this.accountId, {this.updates})
      : super(StudentFormState(status: accountId == null ? DataFetchStatus.success : DataFetchStatus.idle));

  final StudentRepository _repo;
  final int? accountId;

  /// Told about the saved student, so the Students list follows the edit.
  final StudentUpdatesCubit? updates;

  bool get isNew => accountId == null;

  /// The student to edit. No-op when adding.
  Future<void> load() async {
    final id = accountId;
    if (id == null) return;
    emit(state.copyWith(status: DataFetchStatus.waiting, clearError: true));
    try {
      final profile = await _repo.student(id);
      if (!isClosed) emit(state.copyWith(status: DataFetchStatus.success, profile: profile));
    } on ApiException catch (e) {
      if (!isClosed) emit(state.copyWith(status: DataFetchStatus.failed, errorMessage: e.message));
    } catch (e) {
      if (!isClosed) {
        emit(state.copyWith(status: DataFetchStatus.failed, errorMessage: networkErrorMessage(e, AppStrings.somethingWentWrong)));
      }
    }
  }

  /// Save [draft]. Returns the saved student, or null with [StudentFormState.errorMessage]
  /// set — the form stays as typed so the mistake can be fixed.
  Future<StudentProfile?> save(StudentDraft draft) async {
    if (state.saving) return null;
    emit(state.copyWith(saving: true, clearError: true));
    try {
      final id = accountId;
      final profile = id == null ? await _repo.create(draft) : await _repo.update(id, draft);
      if (!isClosed) emit(state.copyWith(saving: false, profile: profile));
      updates?.publish(profile.card);
      return profile;
    } on ApiException catch (e) {
      if (!isClosed) emit(state.copyWith(saving: false, errorMessage: e.message));
    } catch (e) {
      if (!isClosed) emit(state.copyWith(saving: false, errorMessage: networkErrorMessage(e, AppStrings.somethingWentWrong)));
    }
    return null;
  }
}
