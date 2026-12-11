import 'dart:typed_data';

import 'package:invo/shared/api/end_points.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/domain/models/index.dart';
import 'package:invo/shared/utils/router/http_utils/http_service.dart';

import '../repository/admin_repository.dart';

class AdminService implements AdminRepository {
  HttpService get _http => serviceLocator<HttpService>();

  @override
  Future<DashboardData> dashboard({int? branchId}) async {
    final data = await _http.get(EndPoints.dashboard, query: {
      if (branchId != null) 'branch_id': branchId,
    });
    return DashboardData.fromJson(Map<String, dynamic>.from(data));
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
    final data = await _http.get(EndPoints.reports, query: {
      'type': type,
      if (startDate != null) 'startDate': startDate,
      if (endDate != null) 'endDate': endDate,
      if (page != null) 'page': page,
      if (perPage != null) 'per_page': perPage,
      if (sort != null) 'sort': sort,
      if (direction != null) 'direction': direction,
      if (productType != null) 'product_type': productType,
      if (employeeId != null) 'employee_id': employeeId,
    });
    return Map<String, dynamic>.from(data);
  }

  @override
  Future<DayStatus> dayStatus() async {
    final data = await _http.get(EndPoints.dayStatus);
    return DayStatus.fromJson(Map<String, dynamic>.from(data));
  }

  @override
  Future<DaySessionToggleResult> toggleDay(String dateTime) async {
    final data = await _http.post(EndPoints.dayStatus, body: {'date': dateTime});
    return DaySessionToggleResult.fromJson(Map<String, dynamic>.from(data));
  }

  @override
  Future<DaySessionSummary?> currentDaySession({DateTime? start, DateTime? end}) async {
    final data = await _http.get(EndPoints.currentDaySession, query: {
      if (start != null) 'start_date': Dates.iso(start),
      if (end != null) 'end_date': Dates.iso(end),
    });
    final session = data is Map ? data['session'] : null;
    return session is Map ? DaySessionSummary.fromJson(Map<String, dynamic>.from(session)) : null;
  }

  @override
  Future<DaySessionReport> daySessionReport(String id) async {
    final data = await _http.get(EndPoints.daySessionReport(id));
    return DaySessionReport.fromJson(Map<String, dynamic>.from(data));
  }

  @override
  Future<Uint8List> daySessionReportPdf(String id) => _http.getBytes(EndPoints.daySessionReportPdf(id));

  @override
  Future<Uint8List> walletExcel({required String startDate, required String endDate, String? sort, String? direction}) =>
      _http.getBytes(EndPoints.reportsWalletExcel, query: {
        'startDate': startDate,
        'endDate': endDate,
        if (sort != null) 'sort': sort,
        if (direction != null) 'direction': direction,
      });
}
