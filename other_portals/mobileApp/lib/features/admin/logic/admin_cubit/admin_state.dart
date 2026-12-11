part of 'admin_cubit.dart';

/// State for [AdminCubit] — the §5 shape.
///
/// Covers three independently-loaded areas: the dashboard KPIs, the paginated
/// report (item-wise / category-wise / employee-wise / commission) and the sales overview. They share the
/// date range but nothing else, so each carries its own loading/error pair.
class AdminState extends Equatable {
  const AdminState({
    required this.startDate,
    required this.endDate,
    this.rangePreset = 'today',
    // dashboard
    this.loading = false,
    this.errorMessage,
    this.dashboard,
    this.topStylists = const [],
    this.topStylistsDate = '',
    this.trendPoints = const [],
    this.trendLabels = const [],
    // report
    this.reportLoading = false,
    this.reportLoadingMore = false,
    this.reportError,
    this.reportType = 'itemwise',
    this.sortKey = 'amount',
    this.sortAscending = false,
    this.itemProductType,
    this.commissionStaffId,
    this.commissionStaffName = '',
    this.reportRows = const [],
    this.reportTotal = 0,
    this.reportQuantityTotal = 0,
    this.reportNetTotal = 0,
    this.reportStaffCount = 0,
    this.walletTotals,
    this.reportRowCount = 0,
    this.reportPage = 1,
    this.reportLastPage = 1,
    this.reportTrendPoints = const [],
    this.reportTrendLabels = const [],
    // overview
    this.overviewLoading = false,
    this.overviewError,
    this.overview,
  });

  final DateTime startDate;
  final DateTime endDate;
  final String rangePreset;

  final bool loading;
  final String? errorMessage;
  final DashboardData? dashboard;
  final List<ReportRow> topStylists;

  /// `yyyy-MM-dd` the leaderboard was fetched for — the branch's open
  /// day-session date, which is what the card labels itself with.
  final String topStylistsDate;
  final List<double> trendPoints;
  final List<String> trendLabels;

  final bool reportLoading;
  final bool reportLoadingMore;
  final String? reportError;
  final String reportType;

  /// What the breakdown is ranked by — `amount`, `quantity`, `bills` or
  /// `name`, the four the API sorts on (App\Actions\V1\Report\GetAction).
  final String sortKey;

  /// Low → high when true; the list opens high → low, which is what a ranking
  /// means everywhere else in the app.
  final bool sortAscending;
  final String? itemProductType;

  /// The one staff member the commission report is narrowed to; null for
  /// everyone. Only an account that sees every record can set it — the server
  /// pins a rank-and-file employee to themselves whatever is sent.
  final int? commissionStaffId;
  final String commissionStaffName;
  final List<ReportRow> reportRows;
  final double reportTotal;

  /// Units across the whole range — the Qty column's total. Zero on the staff
  /// breakdown, whose summary carries revenue alone.
  final double reportQuantityTotal;

  /// Net sales across the commission report — its Net sales column's total.
  final double reportNetTotal;

  /// Staff members the commission report covers (students, on Recharges and
  /// Wallet).
  final int reportStaffCount;

  /// The Wallet report's column totals; null on every other breakdown.
  final WalletFigures? walletTotals;
  final int reportRowCount;
  final int reportPage;
  final int reportLastPage;
  final List<double> reportTrendPoints;
  final List<String> reportTrendLabels;

  final bool overviewLoading;
  final String? overviewError;
  final SalesOverview? overview;

  bool get reportHasMore => reportPage < reportLastPage;

  AdminState copyWith({
    DateTime? startDate,
    DateTime? endDate,
    String? rangePreset,
    bool? loading,
    String? errorMessage,
    DashboardData? dashboard,
    List<ReportRow>? topStylists,
    String? topStylistsDate,
    List<double>? trendPoints,
    List<String>? trendLabels,
    bool? reportLoading,
    bool? reportLoadingMore,
    String? reportError,
    String? reportType,
    String? sortKey,
    bool? sortAscending,
    String? itemProductType,
    int? commissionStaffId,
    String? commissionStaffName,
    List<ReportRow>? reportRows,
    double? reportTotal,
    double? reportQuantityTotal,
    double? reportNetTotal,
    int? reportStaffCount,
    WalletFigures? walletTotals,
    int? reportRowCount,
    int? reportPage,
    int? reportLastPage,
    List<double>? reportTrendPoints,
    List<String>? reportTrendLabels,
    bool? overviewLoading,
    String? overviewError,
    SalesOverview? overview,
    bool clearError = false,
    bool clearReportError = false,
    bool clearOverviewError = false,
    bool clearItemProductType = false,
    bool clearCommissionStaff = false,
    bool clearWalletTotals = false,
  }) =>
      AdminState(
        startDate: startDate ?? this.startDate,
        endDate: endDate ?? this.endDate,
        rangePreset: rangePreset ?? this.rangePreset,
        loading: loading ?? this.loading,
        errorMessage: clearError ? null : (errorMessage ?? this.errorMessage),
        dashboard: dashboard ?? this.dashboard,
        topStylists: topStylists ?? this.topStylists,
        topStylistsDate: topStylistsDate ?? this.topStylistsDate,
        trendPoints: trendPoints ?? this.trendPoints,
        trendLabels: trendLabels ?? this.trendLabels,
        reportLoading: reportLoading ?? this.reportLoading,
        reportLoadingMore: reportLoadingMore ?? this.reportLoadingMore,
        reportError: clearReportError ? null : (reportError ?? this.reportError),
        reportType: reportType ?? this.reportType,
        sortKey: sortKey ?? this.sortKey,
        sortAscending: sortAscending ?? this.sortAscending,
        itemProductType:
            clearItemProductType ? null : (itemProductType ?? this.itemProductType),
        commissionStaffId: clearCommissionStaff ? null : (commissionStaffId ?? this.commissionStaffId),
        commissionStaffName:
            clearCommissionStaff ? '' : (commissionStaffName ?? this.commissionStaffName),
        reportRows: reportRows ?? this.reportRows,
        reportTotal: reportTotal ?? this.reportTotal,
        reportQuantityTotal: reportQuantityTotal ?? this.reportQuantityTotal,
        reportNetTotal: reportNetTotal ?? this.reportNetTotal,
        reportStaffCount: reportStaffCount ?? this.reportStaffCount,
        walletTotals: clearWalletTotals ? null : (walletTotals ?? this.walletTotals),
        reportRowCount: reportRowCount ?? this.reportRowCount,
        reportPage: reportPage ?? this.reportPage,
        reportLastPage: reportLastPage ?? this.reportLastPage,
        reportTrendPoints: reportTrendPoints ?? this.reportTrendPoints,
        reportTrendLabels: reportTrendLabels ?? this.reportTrendLabels,
        overviewLoading: overviewLoading ?? this.overviewLoading,
        overviewError:
            clearOverviewError ? null : (overviewError ?? this.overviewError),
        overview: overview ?? this.overview,
      );

  @override
  List<Object?> get props => [
        startDate, endDate, rangePreset,
        loading, errorMessage, dashboard, topStylists, topStylistsDate,
        trendPoints, trendLabels,
        reportLoading, reportLoadingMore, reportError, reportType, sortKey,
        sortAscending, itemProductType, commissionStaffId, commissionStaffName, reportRows,
        reportTotal, reportQuantityTotal, reportNetTotal, reportStaffCount, walletTotals, reportRowCount, reportPage,
        reportLastPage, reportTrendPoints, reportTrendLabels,
        overviewLoading, overviewError, overview,
      ];
}
