part of 'stock_transfer_cubit.dart';

/// State for [StockTransferCubit]: only the outcome of the last repository call.
/// Screens keep their own view state (filters, edited quantities).
class StockTransferState extends Equatable {
  const StockTransferState({
    this.status = DataFetchStatus.idle,
    this.errorMessage,
  });

  final DataFetchStatus status;
  final String? errorMessage;

  bool get isBusy => status == DataFetchStatus.waiting;
  bool get failed => status == DataFetchStatus.failed;

  StockTransferState copyWith({
    DataFetchStatus? status,
    String? errorMessage,
    bool clearError = false,
  }) =>
      StockTransferState(
        status: status ?? this.status,
        errorMessage: clearError ? null : (errorMessage ?? this.errorMessage),
      );

  @override
  List<Object?> get props => [status, errorMessage];
}
