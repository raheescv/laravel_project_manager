import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../domain/models/stock_transfer_models.dart';

part 'transfer_draft_state.dart';

/// The lines of a transfer or stock request being raised. One line per
/// inventory row; adding the same row again adds to its quantity.
///
/// A send is capped at the stock on hand (it leaves this branch at once, or as
/// soon as it is approved). A request is not — the supplying branch approves
/// what it can actually spare.
class TransferDraftCubit extends Cubit<TransferDraftState> {
  TransferDraftCubit({required this.capToStock}) : super(const TransferDraftState());

  /// True for a send; false for a request.
  final bool capToStock;

  double _cap(TransferStockRow row, double qty) {
    if (qty < 0) return 0;
    return capToStock && qty > row.stock ? row.stock : qty;
  }

  void setBranch(TransferBranch branch) {
    if (branch == state.otherBranch) return;
    // A request's lines come from the other branch's stock, so they no longer
    // apply once the supplier changes.
    emit(TransferDraftState(otherBranch: branch, lines: capToStock ? state.lines : const []));
  }

  /// Adds [by] of [row]. Returns false when nothing could be added (no stock
  /// left to send).
  bool add(TransferStockRow row, {double by = 1}) {
    final i = state.lines.indexWhere((l) => l.row.inventoryId == row.inventoryId);
    final current = i < 0 ? 0.0 : state.lines[i].quantity;
    final next = _cap(row, current + by);
    if (next <= current) return false;
    final lines = [...state.lines];
    if (i < 0) {
      lines.insert(0, TransferDraftLine(row: row, quantity: next));
    } else {
      lines[i] = lines[i].copyWith(quantity: next);
    }
    emit(state.copyWith(lines: lines));
    return true;
  }

  /// Sets an exact quantity; zero removes the line.
  void setQuantity(int inventoryId, double qty) {
    final i = state.lines.indexWhere((l) => l.row.inventoryId == inventoryId);
    if (i < 0) return;
    final next = _cap(state.lines[i].row, qty);
    if (next <= 0) {
      remove(inventoryId);
      return;
    }
    final lines = [...state.lines];
    lines[i] = lines[i].copyWith(quantity: next);
    emit(state.copyWith(lines: lines));
  }

  void remove(int inventoryId) =>
      emit(state.copyWith(lines: state.lines.where((l) => l.row.inventoryId != inventoryId).toList()));

  void clear() => emit(TransferDraftState(otherBranch: state.otherBranch));
}
