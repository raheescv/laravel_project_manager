import 'package:equatable/equatable.dart';

import 'package:invo/shared/domain/helpers/formatters.dart';

/// The two kinds of transfer — mirrors `InventoryTransfer::TYPE_*` server-side.
class TransferType {
  const TransferType._();

  /// Stock leaves this branch for another one.
  static const String send = 'send';

  /// This branch asks another branch for stock.
  static const String request = 'request';
}

/// Transfer statuses — mirrors `InventoryTransfer::STATUSES`.
class TransferStatus {
  const TransferStatus._();

  static const String pending = 'pending';
  static const String requested = 'requested';
  static const String dispatched = 'dispatched';
  static const String completed = 'completed';
  static const String rejected = 'rejected';
  static const String cancelled = 'cancelled';

  /// Filter chips on the list, in lifecycle order (drafts are web-only).
  static const List<String> filters = [requested, dispatched, completed, rejected, cancelled];

  static String label(String status) => switch (status) {
        pending => 'Draft',
        requested => 'Awaiting Approval',
        dispatched => 'Awaiting Receipt',
        completed => 'Completed',
        rejected => 'Rejected',
        cancelled => 'Cancelled',
        _ => status.isEmpty ? '—' : status,
      };

  /// The short chip label used where space is tight.
  static String short(String status) => switch (status) {
        requested => 'Approval',
        dispatched => 'Receipt',
        _ => label(status),
      };
}

class TransferBranch extends Equatable {
  const TransferBranch({required this.id, required this.name});

  factory TransferBranch.fromJson(Map<String, dynamic> j) =>
      TransferBranch(id: asNum(j['id']).toInt(), name: asStr(j['name']));

  final int id;
  final String name;

  @override
  List<Object?> get props => [id, name];
}

/// One line of a transfer. [requestedQuantity] is what was asked, [approvedQuantity]
/// what a supplier approved to deliver (stock requests only), [quantity] the
/// current / final figure — the one stock moves by.
class StockTransferLine extends Equatable {
  const StockTransferLine({
    required this.id,
    required this.inventoryId,
    required this.productId,
    required this.name,
    this.code = '',
    this.barcode = '',
    this.batch = '',
    this.requestedQuantity,
    this.approvedQuantity,
    required this.quantity,
    this.fromStock = 0,
  });

  factory StockTransferLine.fromJson(Map<String, dynamic> j) => StockTransferLine(
        id: asNum(j['id']).toInt(),
        inventoryId: asNum(j['inventory_id']).toInt(),
        productId: asNum(j['product_id']).toInt(),
        name: asStr(j['name']),
        code: asStr(j['code']),
        barcode: asStr(j['barcode']),
        batch: asStr(j['batch']),
        requestedQuantity: j['requested_quantity'] == null ? null : asNum(j['requested_quantity']).toDouble(),
        approvedQuantity: j['approved_quantity'] == null ? null : asNum(j['approved_quantity']).toDouble(),
        quantity: asNum(j['quantity']).toDouble(),
        fromStock: asNum(j['from_stock']).toDouble(),
      );

  final int id;
  final int inventoryId;
  final int productId;
  final String name;
  final String code;
  final String barcode;
  final String batch;
  final double? requestedQuantity;
  final double? approvedQuantity;
  final double quantity;
  final double fromStock;

  @override
  List<Object?> get props => [id, inventoryId, productId, name, code, barcode, batch, requestedQuantity, approvedQuantity, quantity, fromStock];
}

/// The buttons the server allows for this user from the app's working branch.
class TransferActions extends Equatable {
  const TransferActions({
    this.canApprove = false,
    this.canConfirmReceipt = false,
    this.canReject = false,
    this.canCancel = false,
  });

  factory TransferActions.fromJson(Map<String, dynamic>? j) => TransferActions(
        canApprove: j?['can_approve'] == true,
        canConfirmReceipt: j?['can_confirm_receipt'] == true,
        canReject: j?['can_reject'] == true,
        canCancel: j?['can_cancel'] == true,
      );

  final bool canApprove;
  final bool canConfirmReceipt;
  final bool canReject;
  final bool canCancel;

  bool get any => canApprove || canConfirmReceipt || canReject || canCancel;

  @override
  List<Object?> get props => [canApprove, canConfirmReceipt, canReject, canCancel];
}

class StockTransfer extends Equatable {
  const StockTransfer({
    required this.id,
    required this.type,
    required this.status,
    required this.statusLabel,
    required this.date,
    this.description = '',
    required this.fromBranch,
    required this.toBranch,
    this.direction,
    this.waitingOnBranchId,
    this.waitingOnMe = false,
    this.linesCount = 0,
    this.totalQuantity = 0,
    this.createdBy = '',
    this.createdAt = '',
    this.approvedBy = '',
    this.approvedAt = '',
    this.receivedBy = '',
    this.receivedAt = '',
    this.rejectedBy = '',
    this.rejectedAt = '',
    this.responseNote = '',
    this.receivedNote = '',
    this.items = const [],
    this.actions = const TransferActions(),
    this.waitingOnUsers = const [],
  });

  factory StockTransfer.fromJson(Map<String, dynamic> j) => StockTransfer(
        id: asNum(j['id']).toInt(),
        type: asStr(j['type']).isEmpty ? TransferType.send : asStr(j['type']),
        status: asStr(j['status']),
        statusLabel: asStr(j['status_label']),
        date: asStr(j['date']),
        description: asStr(j['description']),
        fromBranch: TransferBranch.fromJson(Map<String, dynamic>.from(j['from_branch'] as Map? ?? const {})),
        toBranch: TransferBranch.fromJson(Map<String, dynamic>.from(j['to_branch'] as Map? ?? const {})),
        direction: j['direction'] == null ? null : asStr(j['direction']),
        waitingOnBranchId: j['waiting_on_branch_id'] == null ? null : asNum(j['waiting_on_branch_id']).toInt(),
        waitingOnMe: j['waiting_on_me'] == true,
        linesCount: asNum(j['lines_count']).toInt(),
        totalQuantity: asNum(j['total_quantity']).toDouble(),
        createdBy: asStr(j['created_by']),
        createdAt: asStr(j['created_at']),
        approvedBy: asStr(j['approved_by']),
        approvedAt: asStr(j['approved_at']),
        receivedBy: asStr(j['received_by']),
        receivedAt: asStr(j['received_at']),
        rejectedBy: asStr(j['rejected_by']),
        rejectedAt: asStr(j['rejected_at']),
        responseNote: asStr(j['response_note']),
        receivedNote: asStr(j['received_note']),
        items: (j['items'] as List<dynamic>? ?? [])
            .map((e) => StockTransferLine.fromJson(Map<String, dynamic>.from(e as Map)))
            .toList(),
        actions: TransferActions.fromJson(j['actions'] == null ? null : Map<String, dynamic>.from(j['actions'] as Map)),
        waitingOnUsers: (j['waiting_on_users'] as List<dynamic>? ?? []).map(asStr).toList(),
      );

  final int id;
  final String type;
  final String status;
  final String statusLabel;
  final String date;
  final String description;
  final TransferBranch fromBranch;
  final TransferBranch toBranch;

  /// `out` when the working branch sends, `in` when it receives.
  final String? direction;
  final int? waitingOnBranchId;
  final bool waitingOnMe;
  final int linesCount;
  final double totalQuantity;
  final String createdBy;
  final String createdAt;
  final String approvedBy;
  final String approvedAt;
  final String receivedBy;
  final String receivedAt;
  final String rejectedBy;
  final String rejectedAt;
  final String responseNote;
  final String receivedNote;

  /// Only filled on the detail call.
  final List<StockTransferLine> items;
  final TransferActions actions;
  final List<String> waitingOnUsers;

  bool get isRequest => type == TransferType.request;
  bool get isIncoming => direction == 'in';
  bool get isAwaitingApproval => status == TransferStatus.requested;
  bool get isAwaitingReceipt => status == TransferStatus.dispatched;
  bool get isOpen => isAwaitingApproval || isAwaitingReceipt;

  /// The quantity boxes are editable — the user is approving or confirming receipt.
  bool get editsQuantities => actions.canApprove || actions.canConfirmReceipt;

  /// "Stock Request #12" / "Transfer #12".
  String get title => '${isRequest ? 'Stock Request' : 'Transfer'} #$id';

  /// The branch whose turn it is, by name.
  String? get waitingOnBranchName => waitingOnBranchId == null
      ? null
      : (waitingOnBranchId == fromBranch.id ? fromBranch.name : toBranch.name);

  /// The receipt of a stock request was refused (rather than the request itself).
  bool get rejectedAtReceipt => status == TransferStatus.rejected && isRequest && approvedBy.isNotEmpty;

  @override
  List<Object?> get props => [
        id, type, status, statusLabel, date, description, fromBranch, toBranch, direction, waitingOnBranchId,
        waitingOnMe, linesCount, totalQuantity, createdBy, createdAt, approvedBy, approvedAt, receivedBy,
        receivedAt, rejectedBy, rejectedAt, responseNote, receivedNote, items, actions, waitingOnUsers,
      ];
}

class StockTransferPage extends Equatable {
  const StockTransferPage({
    required this.rows,
    required this.currentPage,
    required this.lastPage,
    required this.total,
    required this.waitingCount,
  });

  factory StockTransferPage.fromJson(Map<String, dynamic> j) {
    final pagination = Map<String, dynamic>.from(j['pagination'] as Map? ?? const {});
    return StockTransferPage(
      rows: (j['data'] as List<dynamic>? ?? [])
          .map((e) => StockTransfer.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList(),
      currentPage: asNum(pagination['current_page'] ?? 1).toInt(),
      lastPage: asNum(pagination['last_page'] ?? 1).toInt(),
      total: asNum(pagination['total']).toInt(),
      waitingCount: asNum(j['waiting_count']).toInt(),
    );
  }

  final List<StockTransfer> rows;
  final int currentPage;
  final int lastPage;
  final int total;
  final int waitingCount;

  @override
  List<Object?> get props => [rows, currentPage, lastPage, total, waitingCount];
}

/// What the transfer screens need first: the method and the branches.
class TransferMeta extends Equatable {
  const TransferMeta({
    required this.method,
    required this.requiresApproval,
    required this.branch,
    required this.branches,
    required this.waitingCount,
  });

  factory TransferMeta.fromJson(Map<String, dynamic> j) => TransferMeta(
        method: asStr(j['method']),
        requiresApproval: j['requires_approval'] == true,
        branch: TransferBranch.fromJson(Map<String, dynamic>.from(j['branch'] as Map? ?? const {})),
        branches: (j['branches'] as List<dynamic>? ?? [])
            .map((e) => TransferBranch.fromJson(Map<String, dynamic>.from(e as Map)))
            .toList(),
        waitingCount: asNum(j['waiting_count']).toInt(),
      );

  final String method;
  final bool requiresApproval;

  /// The branch the app is working as — always one end of a new transfer.
  final TransferBranch branch;

  /// Every other branch, for the "send to" / "request from" picker.
  final List<TransferBranch> branches;
  final int waitingCount;

  @override
  List<Object?> get props => [method, requiresApproval, branch, branches, waitingCount];
}

/// A branch stock row that can be added to a transfer.
class TransferStockRow extends Equatable {
  const TransferStockRow({
    required this.inventoryId,
    required this.productId,
    required this.name,
    this.code = '',
    this.thumbnail = '',
    this.barcode = '',
    this.batch = '',
    this.stock = 0,
  });

  factory TransferStockRow.fromJson(Map<String, dynamic> j) => TransferStockRow(
        inventoryId: asNum(j['inventory_id']).toInt(),
        productId: asNum(j['product_id']).toInt(),
        name: asStr(j['name']),
        code: asStr(j['code']),
        thumbnail: asStr(j['thumbnail']),
        barcode: asStr(j['barcode']),
        batch: asStr(j['batch']),
        stock: asNum(j['stock']).toDouble(),
      );

  final int inventoryId;
  final int productId;
  final String name;
  final String code;
  final String thumbnail;
  final String barcode;
  final String batch;
  final double stock;

  @override
  List<Object?> get props => [inventoryId, productId, name, code, thumbnail, barcode, batch, stock];
}

/// A line on a transfer being raised in the app.
class TransferDraftLine extends Equatable {
  const TransferDraftLine({required this.row, required this.quantity});

  final TransferStockRow row;
  final double quantity;

  TransferDraftLine copyWith({double? quantity}) => TransferDraftLine(row: row, quantity: quantity ?? this.quantity);

  Map<String, dynamic> toJson() => {'inventory_id': row.inventoryId, 'quantity': quantity};

  @override
  List<Object?> get props => [row, quantity];
}
