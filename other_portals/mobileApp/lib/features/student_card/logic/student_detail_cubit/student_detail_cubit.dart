import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:invo/features/student_card/domain/models/student_profile.dart';
import 'package:invo/features/student_card/domain/models/student_statement.dart';
import 'package:invo/features/student_card/domain/repository/student_card_repository.dart';
import 'package:invo/features/student_card/domain/repository/student_repository.dart';
import 'package:invo/features/student_card/logic/student_updates_cubit/student_updates_cubit.dart';
import 'package:invo/shared/domain/constants/data_fetching_status.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/utils/components/app_strings.dart';
import 'package:invo/shared/utils/router/http_utils/common_exception.dart';
import 'package:invo/shared/utils/router/http_utils/reachability.dart';

part 'student_detail_state.dart';

/// One student: the card summary and guardians, the card statement for a
/// period, top-ups recorded from the counter, and linking the NFC card.
class StudentDetailCubit extends Cubit<StudentDetailState> {
  StudentDetailCubit(this._repo, this.accountId, {this.updates, this.cards}) : super(const StudentDetailState());

  final StudentRepository _repo;
  final int accountId;

  /// Told about a changed balance, so the Students list can follow it.
  final StudentUpdatesCubit? updates;

  /// Links a card (`student card.assign`). Null where linking isn't wired.
  final StudentCardRepository? cards;

  /// The student and their statement, side by side.
  Future<void> load() => Future.wait([_loadProfile(), loadStatement()]);

  Future<void> _loadProfile() async {
    emit(state.copyWith(status: DataFetchStatus.waiting, clearError: true));
    try {
      final profile = await _repo.student(accountId);
      if (!isClosed) emit(state.copyWith(status: DataFetchStatus.success, profile: profile));
    } on ApiException catch (e) {
      if (!isClosed) emit(state.copyWith(status: DataFetchStatus.failed, errorMessage: e.message));
    } catch (e) {
      if (!isClosed) {
        emit(state.copyWith(status: DataFetchStatus.failed, errorMessage: networkErrorMessage(e, AppStrings.somethingWentWrong)));
      }
    }
  }

  /// Reload the statement for [period] (the current one when null).
  Future<void> loadStatement([StatementPeriod? period]) async {
    final p = period ?? state.period;
    emit(state.copyWith(period: p, statementStatus: DataFetchStatus.waiting, clearStatementError: true));
    final now = DateTime.now();
    final from = switch (p) {
      StatementPeriod.days30 => Dates.iso(now.subtract(const Duration(days: 29))),
      StatementPeriod.month => Dates.iso(DateTime(now.year, now.month)),
      StatementPeriod.all => null,
    };
    try {
      final statement = await _repo.statement(accountId, fromDate: from);
      // A newer period was picked while this one loaded — its answer wins.
      if (isClosed || state.period != p) return;
      emit(state.copyWith(statementStatus: DataFetchStatus.success, statement: statement));
    } on ApiException catch (e) {
      if (!isClosed && state.period == p) emit(state.copyWith(statementStatus: DataFetchStatus.failed, statementError: e.message));
    } catch (e) {
      if (!isClosed && state.period == p) {
        emit(state.copyWith(statementStatus: DataFetchStatus.failed, statementError: networkErrorMessage(e, AppStrings.somethingWentWrong)));
      }
    }
  }

  /// The student as the Edit form saved them; the list hears it from the form.
  void setProfile(StudentProfile profile) => emit(state.copyWith(profile: profile));

  /// Delete this student. Returns null on success (the list is told), else the
  /// server's reason — usually that the card has transactions.
  Future<String?> delete() async {
    final card = state.profile?.card;
    if (card == null || state.saving) return null;
    emit(state.copyWith(saving: true));
    try {
      await _repo.delete(accountId);
      if (!isClosed) emit(state.copyWith(saving: false));
      updates?.publishDeleted(card);
      return null;
    } on ApiException catch (e) {
      if (!isClosed) emit(state.copyWith(saving: false));
      return e.message;
    } catch (e) {
      if (!isClosed) emit(state.copyWith(saving: false));
      return networkErrorMessage(e, AppStrings.somethingWentWrong);
    }
  }

  /// Link (or replace) this student's card with the [uid] just read. Returns
  /// null on success — the student is re-read and the list told — else the
  /// message to show (usually that another student holds the card).
  Future<String?> linkCard(String uid) async {
    final repo = cards;
    if (repo == null || state.saving) return null;
    emit(state.copyWith(saving: true));
    try {
      await repo.link(accountId, uid);
      final profile = await _repo.student(accountId);
      if (isClosed) return null;
      emit(state.copyWith(saving: false, profile: profile));
      updates?.publish(profile.card);
      return null;
    } on ApiException catch (e) {
      if (!isClosed) emit(state.copyWith(saving: false));
      return e.message;
    } catch (e) {
      if (!isClosed) emit(state.copyWith(saving: false));
      return networkErrorMessage(e, AppStrings.somethingWentWrong);
    }
  }

  /// Post a top-up or deduction. Returns null on success, else the message to
  /// show — the sheet stays open on a failure so nothing typed is lost.
  Future<String?> topup({
    required TopupDirection direction,
    required double amount,
    required int paymentMethodId,
    required String reason,
  }) async {
    if (state.saving) return null;
    emit(state.copyWith(saving: true));
    try {
      final profile = await _repo.topup(
        accountId,
        direction: direction,
        amount: amount,
        paymentMethodId: paymentMethodId,
        reason: reason,
      );
      if (isClosed) return null;
      emit(state.copyWith(saving: false, profile: profile));
      updates?.publish(profile.card);
      await loadStatement();
      return null;
    } on ApiException catch (e) {
      if (!isClosed) emit(state.copyWith(saving: false));
      return e.message;
    } catch (e) {
      if (!isClosed) emit(state.copyWith(saving: false));
      return networkErrorMessage(e, AppStrings.somethingWentWrong);
    }
  }
}
