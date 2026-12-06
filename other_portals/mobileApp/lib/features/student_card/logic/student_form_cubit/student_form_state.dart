part of 'student_form_cubit.dart';

/// Add / Edit student: the student being edited (null when adding), and the
/// save in flight.
class StudentFormState extends Equatable {
  const StudentFormState({
    this.status = DataFetchStatus.idle,
    this.profile,
    this.errorMessage,
    this.saving = false,
  });

  /// Loading the student to edit. Adding is [DataFetchStatus.success] at once.
  final DataFetchStatus status;
  final StudentProfile? profile;
  final String? errorMessage;
  final bool saving;

  StudentFormState copyWith({
    DataFetchStatus? status,
    StudentProfile? profile,
    String? errorMessage,
    bool? saving,
    bool clearError = false,
  }) =>
      StudentFormState(
        status: status ?? this.status,
        profile: profile ?? this.profile,
        errorMessage: clearError ? null : (errorMessage ?? this.errorMessage),
        saving: saving ?? this.saving,
      );

  @override
  List<Object?> get props => [status, profile, errorMessage, saving];
}
