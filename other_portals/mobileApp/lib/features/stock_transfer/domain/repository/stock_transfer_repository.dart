import '../models/stock_transfer_models.dart';

abstract class StockTransferRepository {
  /// Method (direct / approval), working branch, the other branches, and how
  /// many transfers are waiting on this branch.
  Future<TransferMeta> meta();

  /// `scope`: `waiting` (only what this branch must approve / confirm) or null
  /// for everything this branch sends or receives.
  Future<StockTransferPage> list({String? scope, String? status, String? search, int page});

  Future<StockTransfer> show(int id);

  /// Branch stock of [sourceBranchId] (where the goods leave). [barcode] finds
  /// one exact row; otherwise [search] matches name, code, barcode or batch.
  Future<List<TransferStockRow>> stock({required int sourceBranchId, String? search, String? barcode});

  /// Send ([TransferType.send]) to, or request ([TransferType.request]) from,
  /// [otherBranchId]. The server decides whether it completes or waits.
  Future<StockTransfer> create({
    required String type,
    required int otherBranchId,
    required List<TransferDraftLine> lines,
    String? description,
  });

  /// [quantities] is keyed by transfer line id; a missing line keeps its quantity.
  Future<StockTransfer> approve(int id, {required Map<int, double> quantities, String? note});

  Future<StockTransfer> confirmReceipt(int id, {required Map<int, double> quantities, String? note});

  Future<StockTransfer> reject(int id, {String? note});

  Future<StockTransfer> cancel(int id);
}
