part of 'transfer_draft_cubit.dart';

/// The transfer being raised: who the other branch is and what goes on it.
class TransferDraftState extends Equatable {
  const TransferDraftState({
    this.otherBranch,
    this.lines = const [],
  });

  final TransferBranch? otherBranch;
  final List<TransferDraftLine> lines;

  double get totalQuantity => lines.fold(0, (sum, l) => sum + l.quantity);
  bool get isEmpty => lines.isEmpty;

  double quantityOf(int inventoryId) =>
      lines.where((l) => l.row.inventoryId == inventoryId).fold(0, (sum, l) => sum + l.quantity);

  TransferDraftState copyWith({
    TransferBranch? otherBranch,
    List<TransferDraftLine>? lines,
  }) =>
      TransferDraftState(
        otherBranch: otherBranch ?? this.otherBranch,
        lines: lines ?? this.lines,
      );

  @override
  List<Object?> get props => [otherBranch, lines];
}
