import 'package:flutter_test/flutter_test.dart';
import 'package:invo/features/stock_transfer/domain/models/stock_transfer_models.dart';
import 'package:invo/features/stock_transfer/domain/repository/stock_transfer_repository.dart';
import 'package:invo/features/stock_transfer/logic/stock_transfer_cubit/stock_transfer_cubit.dart';
import 'package:invo/features/stock_transfer/logic/transfer_draft_cubit/transfer_draft_cubit.dart';
import 'package:invo/shared/utils/router/http_utils/common_exception.dart';

/// Stock Transfer in the app: the draft rules (a send can't exceed stock, a
/// request can), parsing of the API's transfer shape, and the cubit's error
/// contract (null + message, never a throw).
void main() {
  const pens = TransferStockRow(inventoryId: 7, productId: 3, name: 'Pens', stock: 5);
  const ink = TransferStockRow(inventoryId: 8, productId: 4, name: 'Ink', stock: 0);
  const doha = TransferBranch(id: 2, name: 'Doha');
  const lusail = TransferBranch(id: 3, name: 'Lusail');

  group('TransferDraftCubit', () {
    test('a send merges repeat adds and stops at the stock on hand', () {
      final draft = TransferDraftCubit(capToStock: true);
      expect(draft.add(pens, by: 3), isTrue);
      expect(draft.add(pens, by: 4), isTrue);
      expect(draft.state.lines, hasLength(1));
      expect(draft.state.quantityOf(7), 5);
      expect(draft.add(pens), isFalse);
      expect(draft.add(ink), isFalse, reason: 'nothing to send when out of stock');
      expect(draft.state.lines, hasLength(1));
    });

    test('a request may ask for more than the supplier holds', () {
      final draft = TransferDraftCubit(capToStock: false);
      draft.add(pens, by: 12);
      draft.add(ink, by: 2);
      expect(draft.state.quantityOf(7), 12);
      expect(draft.state.totalQuantity, 14);
    });

    test('setting zero removes the line; send quantities clamp to stock', () {
      final draft = TransferDraftCubit(capToStock: true)..add(pens);
      draft.setQuantity(7, 99);
      expect(draft.state.quantityOf(7), 5);
      draft.setQuantity(7, 0);
      expect(draft.state.isEmpty, isTrue);
    });

    test('changing the supplier of a request drops its lines; a send keeps them', () {
      final request = TransferDraftCubit(capToStock: false)
        ..setBranch(doha)
        ..add(pens);
      request.setBranch(lusail);
      expect(request.state.otherBranch, lusail);
      expect(request.state.isEmpty, isTrue);

      final send = TransferDraftCubit(capToStock: true)
        ..setBranch(doha)
        ..add(pens);
      send.setBranch(lusail);
      expect(send.state.lines, hasLength(1));
    });

    test('lines serialise to the API payload', () {
      final draft = TransferDraftCubit(capToStock: true)..add(pens, by: 2);
      expect(draft.state.lines.single.toJson(), {'inventory_id': 7, 'quantity': 2.0});
    });
  });

  group('StockTransfer.fromJson', () {
    test('reads a dispatched stock request from the receiving side', () {
      final t = StockTransfer.fromJson(_dispatched);
      expect(t.title, 'Stock Request #12');
      expect(t.isRequest, isTrue);
      expect(t.isIncoming, isTrue);
      expect(t.isAwaitingReceipt, isTrue);
      expect(t.waitingOnBranchName, 'Doha');
      expect(t.actions.canConfirmReceipt, isTrue);
      expect(t.actions.canApprove, isFalse);
      expect(t.editsQuantities, isTrue);
      expect(t.items.single.requestedQuantity, 15);
      expect(t.items.single.approvedQuantity, 6);
      expect(t.items.single.quantity, 6);
      expect(t.waitingOnUsers, ['Asha']);
    });

    test('a rejected delivery is told apart from a rejected request', () {
      final atReceipt = StockTransfer.fromJson({..._dispatched, 'status': 'rejected'});
      expect(atReceipt.rejectedAtReceipt, isTrue);
      final outright = StockTransfer.fromJson({..._dispatched, 'status': 'rejected', 'approved_by': null});
      expect(outright.rejectedAtReceipt, isFalse);
    });

    test('a list page carries the waiting count and pagination', () {
      final page = StockTransferPage.fromJson({
        'data': [_dispatched],
        'pagination': {'current_page': 1, 'last_page': 3, 'per_page': 20, 'total': 41},
        'waiting_count': '2',
      });
      expect(page.rows.single.id, 12);
      expect(page.lastPage, 3);
      expect(page.total, 41);
      expect(page.waitingCount, 2);
    });
  });

  group('StockTransferCubit', () {
    test('returns the updated transfer on success', () async {
      final cubit = StockTransferCubit(repository: _FakeRepository());
      final t = await cubit.confirmReceipt(12, quantities: {40: 5});
      expect(t?.status, 'completed');
      expect(cubit.state.failed, isFalse);
    });

    test('surfaces the server message instead of throwing', () async {
      final cubit = StockTransferCubit(repository: _FakeRepository());
      final t = await cubit.approve(12, quantities: {40: 99});
      expect(t, isNull);
      expect(cubit.state.failed, isTrue);
      expect(cubit.state.errorMessage, 'Pens: the approved quantity cannot be more than the requested 15.');
    });
  });
}

final Map<String, dynamic> _dispatched = {
  'id': 12,
  'type': 'request',
  'status': 'dispatched',
  'status_label': 'Awaiting Receipt',
  'date': '2026-12-06',
  'description': 'For the weekend',
  'from_branch': {'id': 2, 'name': 'Doha'},
  'to_branch': {'id': 3, 'name': 'Lusail'},
  'direction': 'in',
  'waiting_on_branch_id': 2,
  'waiting_on_me': false,
  'lines_count': 1,
  'total_quantity': '6',
  'created_by': 'Rahul',
  'created_at': '2026-12-06T09:00:00+03:00',
  'approved_by': 'Asha',
  'approved_at': '2026-12-06 10:00:00',
  'response_note': 'only 6 spare',
  'items': [
    {
      'id': 40,
      'inventory_id': 7,
      'product_id': 3,
      'name': 'Pens',
      'code': 'P3',
      'requested_quantity': 15,
      'approved_quantity': '6',
      'quantity': 6,
      'from_stock': 10,
    },
  ],
  'actions': {'can_approve': false, 'can_confirm_receipt': true, 'can_reject': true, 'can_cancel': false},
  'waiting_on_users': ['Asha'],
};

class _FakeRepository implements StockTransferRepository {
  @override
  Future<StockTransfer> approve(int id, {required Map<int, double> quantities, String? note}) async =>
      throw ApiException('Pens: the approved quantity cannot be more than the requested 15.', statusCode: 422);

  @override
  Future<StockTransfer> confirmReceipt(int id, {required Map<int, double> quantities, String? note}) async =>
      StockTransfer.fromJson({..._dispatched, 'status': 'completed', 'actions': null});

  @override
  Future<StockTransfer> cancel(int id) => throw UnimplementedError();

  @override
  Future<StockTransfer> create({
    required String type,
    required int otherBranchId,
    required List<TransferDraftLine> lines,
    String? description,
  }) =>
      throw UnimplementedError();

  @override
  Future<StockTransferPage> list({String? scope, String? status, String? search, int page = 1}) =>
      throw UnimplementedError();

  @override
  Future<TransferMeta> meta() => throw UnimplementedError();

  @override
  Future<StockTransfer> reject(int id, {String? note}) => throw UnimplementedError();

  @override
  Future<StockTransfer> show(int id) => throw UnimplementedError();

  @override
  Future<List<TransferStockRow>> stock({required int sourceBranchId, String? search, String? barcode}) =>
      throw UnimplementedError();
}
