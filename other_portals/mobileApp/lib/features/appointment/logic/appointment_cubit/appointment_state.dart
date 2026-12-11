part of 'appointment_cubit.dart';

/// State for [AppointmentCubit]: only the outcome of the last repository call.
/// Screens keep their own view state (day, hidden statuses, the open booking).
class AppointmentState extends Equatable {
  const AppointmentState({
    this.status = DataFetchStatus.idle,
    this.errorMessage,
  });

  final DataFetchStatus status;
  final String? errorMessage;

  bool get isBusy => status == DataFetchStatus.waiting;
  bool get failed => status == DataFetchStatus.failed;

  AppointmentState copyWith({
    DataFetchStatus? status,
    String? errorMessage,
    bool clearError = false,
  }) =>
      AppointmentState(
        status: status ?? this.status,
        errorMessage: clearError ? null : (errorMessage ?? this.errorMessage),
      );

  @override
  List<Object?> get props => [status, errorMessage];
}
