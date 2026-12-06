part of 'student_detail_cubit.dart';

/// The statement window on the student page.
enum StatementPeriod {
  days30('30 days'),
  month('This month'),
  all('All');

  const StatementPeriod(this.label);
  final String label;
}

class StudentDetailState extends Equatable {
  const StudentDetailState({
    this.status = DataFetchStatus.idle,
    this.profile,
    this.errorMessage,
    this.statementStatus = DataFetchStatus.idle,
    this.statement,
    this.statementError,
    this.period = StatementPeriod.days30,
    this.saving = false,
  });

  final DataFetchStatus status;
  final StudentProfile? profile;
  final String? errorMessage;

  final DataFetchStatus statementStatus;
  final StudentStatement? statement;
  final String? statementError;
  final StatementPeriod period;

  /// A top-up or deduction is being posted.
  final bool saving;

  bool get isLoading => status == DataFetchStatus.waiting && profile == null;

  StudentDetailState copyWith({
    DataFetchStatus? status,
    StudentProfile? profile,
    String? errorMessage,
    DataFetchStatus? statementStatus,
    StudentStatement? statement,
    String? statementError,
    StatementPeriod? period,
    bool? saving,
    bool clearError = false,
    bool clearStatementError = false,
  }) =>
      StudentDetailState(
        status: status ?? this.status,
        profile: profile ?? this.profile,
        errorMessage: clearError ? null : (errorMessage ?? this.errorMessage),
        statementStatus: statementStatus ?? this.statementStatus,
        statement: statement ?? this.statement,
        statementError: clearStatementError ? null : (statementError ?? this.statementError),
        period: period ?? this.period,
        saving: saving ?? this.saving,
      );

  @override
  List<Object?> get props => [status, profile, errorMessage, statementStatus, statement, statementError, period, saving];
}
