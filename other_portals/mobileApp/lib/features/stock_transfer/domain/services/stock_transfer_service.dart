import 'package:invo/shared/api/end_points.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/utils/router/http_utils/http_service.dart';

import '../models/stock_transfer_models.dart';
import '../repository/stock_transfer_repository.dart';

class StockTransferService implements StockTransferRepository {
  HttpService get _http => serviceLocator<HttpService>();

  StockTransfer _transfer(dynamic data) => StockTransfer.fromJson(Map<String, dynamic>.from(data as Map));

  Map<String, dynamic> _quantities(Map<int, double> quantities) =>
      {for (final e in quantities.entries) '${e.key}': e.value};

  @override
  Future<TransferMeta> meta() async {
    final data = await _http.get(EndPoints.stockTransferMeta);
    return TransferMeta.fromJson(Map<String, dynamic>.from(data as Map));
  }

  @override
  Future<StockTransferPage> list({String? scope, String? status, String? search, int page = 1}) async {
    final data = await _http.get(EndPoints.stockTransfer, query: {
      'page': page,
      if (scope != null && scope.isNotEmpty) 'scope': scope,
      if (status != null && status.isNotEmpty) 'status': status,
      if (search != null && search.isNotEmpty) 'search': search,
    });
    return StockTransferPage.fromJson(Map<String, dynamic>.from(data as Map));
  }

  @override
  Future<StockTransfer> show(int id) async => _transfer(await _http.get(EndPoints.stockTransferById(id)));

  @override
  Future<List<TransferStockRow>> stock({required int sourceBranchId, String? search, String? barcode}) async {
    final data = await _http.get(EndPoints.stockTransferInventory, query: {
      'source_branch_id': sourceBranchId,
      if (barcode != null && barcode.isNotEmpty) 'barcode': barcode,
      if (search != null && search.isNotEmpty) 'search': search,
    });
    return (data as List<dynamic>? ?? [])
        .map((e) => TransferStockRow.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  @override
  Future<StockTransfer> create({
    required String type,
    required int otherBranchId,
    required List<TransferDraftLine> lines,
    String? description,
  }) async {
    final data = await _http.post(EndPoints.stockTransfer, body: {
      'type': type,
      'other_branch_id': otherBranchId,
      'items': [for (final l in lines) l.toJson()],
      if (description != null && description.isNotEmpty) 'description': description,
    });
    return _transfer(data);
  }

  @override
  Future<StockTransfer> approve(int id, {required Map<int, double> quantities, String? note}) async =>
      _transfer(await _http.post(EndPoints.stockTransferApprove(id), body: {
        'quantities': _quantities(quantities),
        if (note != null && note.isNotEmpty) 'note': note,
      }));

  @override
  Future<StockTransfer> confirmReceipt(int id, {required Map<int, double> quantities, String? note}) async =>
      _transfer(await _http.post(EndPoints.stockTransferConfirmReceipt(id), body: {
        'quantities': _quantities(quantities),
        if (note != null && note.isNotEmpty) 'note': note,
      }));

  @override
  Future<StockTransfer> reject(int id, {String? note}) async =>
      _transfer(await _http.post(EndPoints.stockTransferReject(id), body: {
        if (note != null && note.isNotEmpty) 'note': note,
      }));

  @override
  Future<StockTransfer> cancel(int id) async => _transfer(await _http.post(EndPoints.stockTransferCancel(id)));
}
