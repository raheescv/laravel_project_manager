import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import 'package:invo/shared/domain/constants/data_fetching_status.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/utils/components/app_strings.dart';
import 'package:invo/shared/utils/router/http_utils/common_exception.dart';
import 'package:invo/shared/utils/router/http_utils/reachability.dart';

import '../../domain/models/appointment_models.dart';
import '../../domain/repository/appointment_repository.dart';

part 'appointment_state.dart';

/// Owns [AppointmentRepository] for the salon calendar screens.
///
/// Every call returns null on failure and leaves the reason in
/// [AppointmentState.errorMessage], so screens branch on the result instead of
/// repeating the try/catch.
class AppointmentCubit extends Cubit<AppointmentState> {
  AppointmentCubit({AppointmentRepository? repository})
      : _repo = repository ?? serviceLocator<AppointmentRepository>(),
        super(const AppointmentState());

  final AppointmentRepository _repo;

  Future<T?> _run<T>(Future<T> Function() action) async {
    // A save goes through even when its screen was left meanwhile.
    if (!isClosed) emit(state.copyWith(status: DataFetchStatus.waiting, clearError: true));
    try {
      final result = await action();
      if (!isClosed) emit(state.copyWith(status: DataFetchStatus.success));
      return result;
    } on ApiException catch (e) {
      if (!isClosed) emit(state.copyWith(status: DataFetchStatus.failed, errorMessage: e.message));
      return null;
    } catch (e) {
      if (!isClosed) {
        emit(state.copyWith(
            status: DataFetchStatus.failed,
            errorMessage: networkErrorMessage(e, AppStrings.somethingWentWrong)));
      }
      return null;
    }
  }

  Future<CalendarDay?> calendar({required DateTime from, required DateTime to, DateTime? month}) =>
      _run(() => _repo.calendar(from: from, to: to, month: month));

  Future<List<SalonService>?> services() => _run(_repo.services);

  Future<SalonAppointment?> book(BookingDraft draft) => _run(() => _repo.book(draft));

  Future<SalonAppointment?> update(int id, BookingDraft draft) => _run(() => _repo.update(id, draft));

  Future<SalonAppointment?> addServices(int id, DateTime day, List<BookingLine> items) =>
      _run(() => _repo.addServices(id, day, items));

  Future<SalonAppointment?> updateStatus(int id, String status) => _run(() => _repo.updateStatus(id, status));
}
