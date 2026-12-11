import 'dart:typed_data';

import 'package:invo/features/admin/domain/repository/admin_repository.dart';
import 'package:invo/features/auth/domain/repository/auth_repository.dart';
import 'package:invo/features/sale/domain/repository/sale_repository.dart';
import 'package:invo/shared/domain/models/index.dart';

/// A [SaleRepository] that returns a finished sale for createSale (so the
/// Charge → Invoice navigation can be exercised) and records the payload sent.
class FakeSaleRepository implements SaleRepository {
  Map<String, dynamic>? lastPayload;

  Sale _finishedSale() => Sale.fromJson({
        'id': '9001',
        'invoice_no': 'INV-9001',
        'date': '2026-06-14',
        'status': 'completed',
        'branch': 'Downtown',
        'customer': {'name': 'Walk-in', 'mobile': ''},
        'items': [
          {'name': 'Signature Cut', 'type': 'service', 'employee': 'Maya', 'quantity': 1, 'unit_price': 45, 'discount': 0, 'total': 45},
        ],
        'payments': [
          {'method': 'Cash', 'amount': 45}
        ],
        'summary': {'gross_amount': 45, 'item_discount': 0, 'other_discount': 0, 'tax_amount': 0, 'grand_total': 45, 'paid': 45, 'balance': 0},
        'created_by': 'Maya',
      });

  /// The receipt-ready snapshot the caller offered for offline capture, if any.
  /// This fake always "reaches the server", so it is recorded rather than used.
  Map<String, dynamic>? lastOfflineSale;

  /// How many sales this fake has been asked to post — what a test asserting that
  /// something did NOT re-post has to look at.
  int postedCount = 0;

  @override
  Future<Sale> createSale(Map<String, dynamic> payload, {Map<String, dynamic>? offlineSale}) async {
    lastPayload = payload;
    lastOfflineSale = offlineSale;
    postedCount++;
    return _finishedSale();
  }

  @override
  Future<Sale> updateSale(String id, Map<String, dynamic> payload) async {
    lastPayload = payload;
    return _finishedSale();
  }

  /// Ids passed to [deleteSale], so a test can assert the call went through.
  final deletedIds = <String>[];

  @override
  Future<void> deleteSale(String id) async => deletedIds.add(id);

  @override
  Future<SalesPage> sales({
    String? status,
    String? search,
    int? paymentMethodId,
    String? fromDate,
    String? toDate,
    String sortBy = 'date',
    String sortDirection = 'desc',
    bool mineOnly = false,
    int? createdById,
    int page = 1,
    int perPage = 30,
  }) async {
    salesRange = (from: fromDate, to: toDate);
    return SalesPage(
        rows: [
          {'id': '1', 'invoice_no': '#1042', 'customer_name': 'Walk-in', 'date': '2026-06-14', 'paid': 248.4, 'status': 'completed'},
          {'id': '2', 'invoice_no': '#1041', 'customer_name': 'A. Rivera', 'date': '2026-06-13', 'paid': 92.0, 'status': 'completed'},
        ],
        total: 2,
        totalPaid: 340.4,
        currentPage: 1,
        lastPage: 1,
      );
  }

  /// The from / to dates the last [sales] call asked for.
  ({String? from, String? to})? salesRange;

  @override
  Future<SaleItemsPage> saleItems({
    String? status,
    String? search,
    int? paymentMethodId,
    String? fromDate,
    String? toDate,
    String sortBy = 'date',
    String sortDirection = 'desc',
    int? createdById,
    int page = 1,
    int perPage = 30,
  }) async =>
      const SaleItemsPage(
        rows: [
          {'id': '11', 'sale_id': '1', 'invoice_no': '#1042', 'customer': 'Walk-in', 'date': '2026-06-14', 'status': 'completed', 'product': {'id': '5', 'name': 'Linen Shirt', 'code': 'LS-01'}, 'employee': 'Mariam', 'quantity': 2, 'unit_price': 124.2, 'discount': 0, 'total': 248.4},
        ],
        lines: 1,
        quantity: 2,
        total: 248.4,
      );

  @override
  Future<Sale> saleById(String id) async => _finishedSale();

  @override
  Future<Uint8List> saleReceiptPdf(String id) async => Uint8List(0);
}

/// A no-op [AuthRepository]; the widget tests never actually log in through it.
class FakeAuthRepository implements AuthRepository {
  @override
  Future<({String token, ApiUser user})> login(String pin) async => throw UnimplementedError();

  @override
  Future<({String token, ApiUser user})> loginCredential(String username, String password) async =>
      throw UnimplementedError();

  @override
  Future<void> logout() async {}

  @override
  Future<void> changePin(String current, String next) async {}

  @override
  Future<void> changePassword(String current, String next) async {}
}

/// An [AdminRepository] returning canned dashboard / report data so the admin
/// screens render with realistic content offline.
class FakeAdminRepository implements AdminRepository {
  /// Round-trip counts — the refresh tests count loads, not pixels.
  int dashboardCalls = 0;
  int dayStatusCalls = 0;

  /// The sort the last breakdown request carried, for the Reports tests.
  String? lastSort;
  String? lastDirection;

  /// The staff member the last commission request was narrowed to.
  int? lastEmployeeId;

  /// What the server says the day is; a test moves the day underneath the
  /// app by swapping this.
  DayStatus dayStatusAnswer = DayStatus(
    status: 'open',
    date: DateTime.now().toIso8601String().split('T').first,
    openedAt: '',
    lastClosedAt: '',
  );

  @override
  Future<DashboardData> dashboard({int? branchId}) async {
    dashboardCalls++;
    return DashboardData(
        today: [
          Metric(title: "Today's Sales", value: 4200, type: 'currency'),
          Metric(title: "Today's Bills", value: 18, type: 'count'),
        ],
        payments: [
          Metric(title: 'Cash', value: 2600, type: 'currency'),
          Metric(title: 'Card', value: 1600, type: 'currency'),
        ],
        business: [
          Metric(title: 'weekly sales', value: 21000, type: 'currency', percentage: '12%'),
          Metric(title: 'Monthly sales', value: 86000, type: 'currency', percentage: '-4%'),
        ],
      );
  }

  @override
  Future<Map<String, dynamic>> report({
    required String type,
    String? startDate,
    String? endDate,
    int? page,
    int? perPage,
    String? sort,
    String? direction,
    String? productType,
    int? employeeId,
  }) async {
    if (type != 'overview' && type != 'billwise') {
      lastSort = sort;
      lastDirection = direction;
    }
    if (type == 'commission') {
      lastEmployeeId = employeeId;
      return {
        'rows': [
          {
            'employee_id': '14', 'product_id': '1', 'employee_name': 'Maya Chen', 'product_name': 'Balayage',
            'quantity': 6, 'sale_amount': 2400, 'return_amount': 0, 'net_amount': 2400,
            'commission_percentage': 10, 'commission': 240,
          },
          {
            'employee_id': '15', 'product_id': '2', 'employee_name': 'Liam Ortiz', 'product_name': 'Signature Cut',
            'quantity': 31, 'sale_amount': 1550, 'return_amount': 50, 'net_amount': 1500,
            'commission_percentage': 6, 'commission': 90,
          },
          {
            'employee_id': '15', 'product_id': '3', 'employee_name': 'Liam Ortiz', 'product_name': 'Styling Wax',
            'quantity': 9, 'sale_amount': 405, 'return_amount': 0, 'net_amount': 405,
            'commission_percentage': 0, 'commission': 0,
          },
        ],
        'summary': {
          'rows': 3, 'employees': 2, 'total_quantity': 46, 'total_sale_amount': 4355,
          'total_return_amount': 50, 'total_net_amount': 4305, 'total_commission': 330,
        },
        'pagination': {'current_page': 1, 'last_page': 1, 'total': 3},
      };
    }
    if (type == 'recharges') {
      return {
        'rows': [
          {
            'id': '901', 'student_id': '31', 'student_name': 'Sara Ahmed', 'date': '2026-06-14', 'time': '10:42',
            'type': 'topup', 'channel': 'Office', 'method': 'Cash', 'reference': null, 'recorded_by': 'Maya Chen',
            'amount': 100,
          },
          {
            'id': '902', 'student_id': '32', 'student_name': 'Omar Ali', 'date': '2026-06-14', 'time': '09:15',
            'type': 'refund', 'channel': 'Office', 'method': 'Cash', 'reference': null, 'recorded_by': 'Liam Ortiz',
            'amount': -20,
          },
        ],
        'summary': {'rows': 2, 'students': 2, 'total_topups': 100, 'total_refunds': 20, 'total_amount': 80},
        'pagination': {'current_page': 1, 'last_page': 1, 'total': 2},
      };
    }
    if (type == 'wallet') {
      return {
        'rows': [
          {
            'id': '31', 'student_name': 'Adheem', 'admission_no': 'nr123', 'grade': '', 'section': '', 'status': 'active',
            'card_uid': '12345', 'card_status': 'active', 'opening': 377, 'added': 1, 'spent': 24,
            'order_placed_till': null, 'order_placed_amount': 0, 'closing': 354,
          },
          {
            'id': '32', 'student_name': 'Nadjoua Amir', 'admission_no': '121', 'grade': '12', 'section': 'A',
            'status': 'active', 'card_uid': '', 'card_status': '', 'opening': 0, 'added': 53, 'spent': 15,
            'order_placed_till': '2026-12-12', 'order_placed_amount': 30, 'closing': 8,
          },
        ],
        'summary': {
          'students': 2, 'total_opening': 377, 'total_added': 54, 'total_spent': 39,
          'total_order_placed': 30, 'total_amount': 362, 'overdrawn_students': 0,
        },
        'pagination': {'current_page': 1, 'last_page': 1, 'total': 2},
      };
    }
    if (type == 'employeewise') {
      return {
        'rows': [
          {'employee_name': 'Maya Chen', 'bills_count': 94, 'items_count': 120, 'revenue': 2540},
          {'employee_name': 'Liam Ortiz', 'bills_count': 78, 'items_count': 90, 'revenue': 2110},
        ],
        'summary': {'total_revenue': 4650},
        'pagination': {'current_page': 1, 'last_page': 1, 'total': 2},
      };
    }
    if (type == 'itemwise') {
      return {
        'rows': [
          {'item_name': 'Signature Cut', 'quantity': 40, 'total': 1800, 'bills_count': 40},
          {'item_name': 'Balayage', 'quantity': 18, 'total': 3240, 'bills_count': 18},
        ],
        'summary': {'total_amount': 5040, 'total_quantity': 58},
        'pagination': {'current_page': 1, 'last_page': 1, 'total': 2},
      };
    }
    if (type == 'overview') {
      return {};
    }
    // billwise
    return {
      'rows': [
        {'invoice_no': '#1042', 'customer': 'Walk-in', 'date': '2026-06-14', 'paid': 248.4},
        {'invoice_no': '#1041', 'customer': 'A. Rivera', 'date': '2026-06-13', 'paid': 92.0},
      ],
      'summary': {'total_revenue': 340.4},
      'pagination': {'current_page': 1, 'last_page': 1, 'total': 2},
    };
  }

  @override
  Future<DaySessionToggleResult> toggleDay(String dateTime) async =>
      DaySessionToggleResult(message: 'ok', status: 'open', session: null);

  @override
  Future<DayStatus> dayStatus() async {
    dayStatusCalls++;
    return dayStatusAnswer;
  }

  /// The Sale Bill Report card's session; null (no card) unless a layout test sets it.
  DaySessionSummary? currentSessionAnswer;

  @override
  Future<DaySessionSummary?> currentDaySession({DateTime? start, DateTime? end}) async {
    currentSessionRange = (start: start, end: end);
    return currentSessionAnswer;
  }

  /// The date filter the last [currentDaySession] call was made with.
  ({DateTime? start, DateTime? end})? currentSessionRange;

  @override
  Future<DaySessionReport> daySessionReport(String id) async => throw UnimplementedError();

  @override
  Future<Uint8List> daySessionReportPdf(String id) async => Uint8List(0);

  @override
  Future<Uint8List> walletExcel({required String startDate, required String endDate, String? sort, String? direction}) async =>
      Uint8List(0);
}
