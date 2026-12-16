/// Every `api/v1` endpoint path used by the app, relative to `config.apiV1`
/// (the base URL is prepended by [HttpService]). Keeping them here removes the
/// scattered string literals the feature services used to carry.
class EndPoints {
  EndPoints._();

  // ---- Auth ----
  static const String login = '/login';
  static const String logout = '/logout';
  static const String changePin = '/change-pin';
  static const String changePassword = '/change-password';

  // ---- Profile ----
  static const String profile = '/profile';
  static const String profilePhoto = '/profile/photo';

  // ---- Catalog ----
  static const String products = '/products';
  static const String categories = '/categories';
  static const String branches = '/branches';
  static const String customers = '/customers';
  static const String employees = '/employees';
  static const String paymentMethods = '/payment-methods';

  // ---- Settings ----
  static const String currencies = '/settings/currencies';
  static const String saleSettings = '/settings/sale';
  static const String printSettings = '/settings/sale/print';
  static const String productSortSettings = '/settings/sale/product-sort';
  static const String logo = '/settings/logo';
  static const String productSettings = '/settings/product';

  // ---- Settings → Catalog (products & services) ----
  static const String catalogOptions = '/catalog/options';
  static String catalog(String type) => '/catalog/$type';
  static String catalogItem(String type, int id) => '/catalog/$type/$id';
  static String catalogImages(String type, int id) => '/catalog/$type/$id/images';
  static String catalogImage(String type, int id, int imageId) => '/catalog/$type/$id/images/$imageId';

  // ---- App update ----
  /// Newest APK published on the site (no login needed).
  static const String appLatestVersion = '/app/latest-version';

  // ---- Diagnostics ----
  /// Where CrashReporter posts uncaught client errors.
  static const String clientError = '/client-error';

  // ---- Sales ----
  static const String sale = '/sale';
  /// Every sold line, one row each — the Items tab of the Sales list.
  static const String saleItems = '/sale/items';
  static String saleById(String id) => '/sale/$id';
  static String saleReceipt(String id) => '/sale/$id/receipt';

  /// This till reports its offline queue and reads the rest of the branch's, so
  /// day close can see sales held on a device other than the one cashing up.
  static const String offlineTillState = '/offline-till-state';

  // ---- Sale Returns ----
  static const String saleReturn = '/sale-return';
  static String saleReturnById(String id) => '/sale-return/$id';
  static String returnableSale(String saleId) => '/sale-return/from-sale/$saleId';

  // ---- Admin ----
  static const String dashboard = '/admin/dashboard';
  static const String reports = '/admin/reports';
  /// Reports ▸ Wallet as the web Student Wallet report's .xlsx.
  static const String reportsWalletExcel = '/admin/reports/wallet/excel';
  static const String dayStatus = '/admin/day-status';
  static const String currentDaySession = '/admin/day-sessions/current';
  static String daySessionReport(String id) => '/admin/day-sessions/$id/report';
  static String daySessionReportPdf(String id) => '/admin/day-sessions/$id/report/pdf';

  // ---- Student cards ----
  static String studentCard(String uid) => '/students/card/${Uri.encodeComponent(uid)}';
  /// Every card the till can take, kept on the device (StudentCardCache).
  static const String studentCards = '/students/cards';
  static const String students = '/students';
  static String studentCardLink(int accountId) => '/students/$accountId/card';

  /// The Students page (`student.view`; top-up needs `student topup.create` / `.refund`).
  static const String studentsList = '/students/list';
  static String student(int accountId) => '/students/$accountId';
  static String studentStatement(int accountId) => '/students/$accountId/statement';
  static String studentTopup(int accountId) => '/students/$accountId/topup';

  /// The registration form's inbox (`student registration.view` / `.approve`).
  static const String studentRegistrations = '/students/registrations';
  static String studentRegistrationApprove(int guardianId) => '/students/registrations/$guardianId/approve';
  static String studentRegistrationReject(int guardianId) => '/students/registrations/$guardianId/reject';

  // ---- Stock Check ----
  static const String stockCheck = '/stock-check';
  static String stockCheckById(int id) => '/stock-check/$id';
  static String stockCheckItems(int id) => '/stock-check/$id/items';
  static String stockCheckScan(int id) => '/stock-check/$id/scan';
  static String stockCheckStatus(int id) => '/stock-check/$id/status';

  // ---- Salon appointments (`appointment.*`) ----
  static const String appointments = '/appointments';
  static String appointment(int id) => '/appointments/$id';
  static const String appointmentCalendar = '/appointments/calendar';
  static const String appointmentServices = '/appointments/services';
  static String appointmentServicesOf(int id) => '/appointments/$id/services';
  static String appointmentStatus(int id) => '/appointments/$id/status';

  // ---- Stock Transfer (`inventory transfer.*`) ----
  static const String stockTransfer = '/stock-transfer';
  static const String stockTransferMeta = '/stock-transfer/meta';
  static const String stockTransferInventory = '/stock-transfer/inventory';
  static String stockTransferById(int id) => '/stock-transfer/$id';
  static String stockTransferApprove(int id) => '/stock-transfer/$id/approve';
  static String stockTransferConfirmReceipt(int id) => '/stock-transfer/$id/confirm-receipt';
  static String stockTransferReject(int id) => '/stock-transfer/$id/reject';
  static String stockTransferCancel(int id) => '/stock-transfer/$id/cancel';
}
