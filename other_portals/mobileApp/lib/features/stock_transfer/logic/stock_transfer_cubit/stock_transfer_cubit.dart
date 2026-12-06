import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import 'package:invo/shared/domain/constants/data_fetching_status.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/utils/components/app_strings.dart';
import 'package:invo/shared/utils/router/http_utils/common_exception.dart';
import 'package:invo/shared/utils/router/http_utils/reachability.dart';

import '../../domain/models/stock_transfer_models.dart';
import '../../domain/repository/stock_transfer_repository.dart';

part 'stock_transfer_state.dart';

/// Owns [StockTransferRepository] for the stock-transfer screens.
///
/// Every call returns null on failure and leaves the reason in
/// [StockTransferState.errorMessage], so screens branch on the result instead
/// of repeating the try/catch.
class StockTransferCubit extends Cubit<StockTransferState> {
  StockTransferCubit({StockTransferRepository? repository})
      : _repo = repository ?? serviceLocator<StockTransferRepository>(),
        super(const StockTransferState());

  final StockTransferRepository _repo;

  Future<T?> _run<T>(Future<T> Function() action) async {
    emit(state.copyWith(status: DataFetchStatus.waiting, clearError: true));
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

  Future<TransferMeta?> meta() => _run(_repo.meta);

  Future<StockTransferPage?> list({String? scope, String? status, String? search, int page = 1}) =>
      _run(() => _repo.list(scope: scope, status: status, search: search, page: page));

  Future<StockTransfer?> show(int id) => _run(() => _repo.show(id));

  Future<List<TransferStockRow>?> stock({required int sourceBranchId, String? search, String? barcode}) =>
      _run(() => _repo.stock(sourceBranchId: sourceBranchId, search: search, barcode: barcode));

  Future<StockTransfer?> create({
    required String type,
    required int otherBranchId,
    required List<TransferDraftLine> lines,
    String? description,
  }) =>
      _run(() => _repo.create(type: type, otherBranchId: otherBranchId, lines: lines, description: description));

  Future<StockTransfer?> approve(int id, {required Map<int, double> quantities, String? note}) =>
      _run(() => _repo.approve(id, quantities: quantities, note: note));

  Future<StockTransfer?> confirmReceipt(int id, {required Map<int, double> quantities, String? note}) =>
      _run(() => _repo.confirmReceipt(id, quantities: quantities, note: note));

  Future<StockTransfer?> reject(int id, {String? note}) => _run(() => _repo.reject(id, note: note));

  Future<StockTransfer?> cancel(int id) => _run(() => _repo.cancel(id));
}
