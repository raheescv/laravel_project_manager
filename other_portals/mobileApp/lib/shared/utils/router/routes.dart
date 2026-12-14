import 'package:invo/shared/domain/constants/mobile_permissions.dart';

/// Every route path in the app, in one place. `createRouter` declares its
/// `GoRoute`s from these and every `context.go` / `context.push` call site
/// navigates by constant — so renaming a path is a single edit the compiler
/// checks, instead of a silent runtime no-match.
class Routes {
  Routes._();

  // ---- Auth / shell ----
  static const String login = '/login';

  /// Which branch this session works as — held here after a sign-in (or an
  /// unlock) by a user with more than one branch. See `AuthState.branchPending`.
  static const String selectBranch = '/select-branch';
  static const String home = '/home';

  /// A user's first sign-in on this device asks where they want to land
  /// before landing anywhere. See `PosSettingsCubit.needsStartScreenFor`.
  static const String chooseStartScreen = '/choose-start-screen';

  /// The shell with a specific destination selected (tablet side rail / bottom
  /// nav both deep-link into it).
  static String homeTab(int tab) => '$home?tab=$tab';

  // ---- Sale flow ----
  static const String sale = '/sale';
  static const String cart = '/cart';
  static const String review = '/review';

  /// Where the sale flow sends someone who can't open the day themselves while
  /// it is closed — "ask your admin". See `DayGate`.
  static const String dayClosed = '/day-closed';

  /// Day Session opened *on the way to* New Sale: it says why they are there and
  /// carries on to the POS once the day is open. See `DayGate`.
  static const String daySessionForSale = '$daySession?for=sale';

  /// Requires a `Sale` in `extra`; guarded by the route's redirect.
  static const String invoice = '/invoice';
  static const String sales = '/sales';

  /// Sales taken while offline that the server has not acknowledged yet.
  static const String pendingSales = '/pending-sales';

  // ---- Sale returns ----
  static const String salesReturns = '/sales-returns';
  static const String saleReturn = '/sale-return';
  static const String saleReturnPick = '/sale-return/pick';
  static const String saleReturnReview = '/sale-return/review';

  /// Requires a `SaleReturn` in `extra`; guarded by the route's redirect.
  static const String returnReceipt = '/return-receipt';

  // ---- Stock check ----
  /// Link / replace a student's NFC card (`student card.assign`).
  static const String linkStudentCard = '/student-card/link';

  /// The Students page (`student.view`) and one student's page under it.
  static const String students = '/students';
  static String student(int accountId) => '$students/$accountId';

  /// Add (`student.create`) and edit (`student.edit`) a student.
  static const String studentNew = '$students/new';
  static String studentEdit(int accountId) => '$students/$accountId/edit';

  /// Families waiting from the public registration form
  /// (`student registration.view`). Not under [students], whose gate is
  /// `student.view`.
  static const String studentRegistrations = '/student-registrations';
  static const String stockCheck = '/stock-check';
  static const String stockCheckNew = '/stock-check/new';

  /// Requires a `StockCheckDetail` in `extra`; guarded by the route's redirect.
  static const String stockCheckCount = '/stock-check/count';

  // ---- Stock transfer (`inventory transfer.*`) ----
  static const String stockTransfer = '/stock-transfer';

  /// `?type=send|request`; a missing or unknown type means send.
  static const String stockTransferNew = '$stockTransfer/new';
  static String stockTransferNewOf(String type) => '$stockTransferNew?type=$type';
  static String stockTransferDetail(int id) => '$stockTransfer/$id';

  // ---- Salon appointments (`appointment.view`) ----
  static const String appointments = '/appointments';

  // ---- Queue tokens (`sale.queue token`) ----
  static const String token = '/token';
  static const String tokenSettings = '/token/settings';

  // ---- Account / settings ----
  static const String profile = '/profile';
  static const String editProfile = '/edit-profile';
  static const String changePin = '/change-pin';
  static const String changePassword = '/change-password';
  static const String daySession = '/day-session';
  static const String printSettings = '/print-settings';
  static const String permissions = '/permissions';

  /// What the till holds for selling with no network, and the controls for it.
  static const String offlineData = '/offline-data';

  // ---- Settings → Catalog (`product.*` / `service.*`) ----
  /// `<prefix>/<type>` lists, `/new` adds and `/<id>` edits — type is
  /// `product` or `service`.
  static const String catalogPrefix = '/settings/catalog';
  static String catalogList(String type) => '$catalogPrefix/$type';
  static String catalogNew(String type) => '$catalogPrefix/$type/new';
  static String catalogEdit(String type, int id) => '$catalogPrefix/$type/$id';
}

/// Where a signed-in session lands.
///
/// Device-local and per user (Settings → Start screen), because it is a
/// decision about *this terminal and this person*: the counter tablet a cashier
/// rings tickets on wants to open on the POS, while the manager signing in on
/// the same till — or on their own phone — still wants the dashboard. Storing
/// it on the server would make two devices fight over one value.
enum StartScreen {
  home('home', 'Dashboard', 'Today\'s figures and the module tiles', Routes.home),
  sale('sale', 'New Sale', 'Straight into the POS, ready to ring a ticket', Routes.sale,
      PermissionSlug.saleCreate),
  // The Sales tab *inside* the shell, not the standalone `/sales` route: landed
  // on directly that one has no bottom nav and nothing to go back to, which
  // strands the user on the screen they chose to start from.
  sales('sales', 'Sales', 'The invoice list, with the rest of the app around it',
      '${Routes.home}?tab=1', PermissionSlug.saleView),
  // The shell's Reports tab, for the same reason. It opens on whichever report
  // (Overview / Breakdown) the user last looked at.
  reports('reports', 'Reports', 'Sales reports, on the tab you left them',
      '${Routes.home}?tab=2', PermissionSlug.report),
  // The shell's Appointments page (`kAppointmentsTab`): the tablet shows it in
  // place beside the rail; a phone opens the dashboard with the calendar pushed
  // over it, so Back leads home (see HomeShell).
  appointments('appointments', 'Appointments', 'The salon calendar, on today',
      '${Routes.home}?tab=19', PermissionSlug.appointmentView);

  const StartScreen(this.key, this.label, this.blurb, this.location, [this.permission]);

  /// Stored in local storage — never rename a value, older installs hold them.
  final String key;
  final String label;
  final String blurb;

  /// The route this option lands on.
  final String location;

  /// What an account needs to land here; null = every signed-in user.
  final String? permission;

  static StartScreen fromKey(String? k) =>
      StartScreen.values.firstWhere((s) => s.key == k, orElse: () => StartScreen.home);

  /// Whether an account holding the permissions [can] answers for may land here.
  bool allowedFor(bool Function(String permission) can) => permission == null || can(permission!);

  /// The options an account can actually land on — each behind its own
  /// permission; the dashboard is open to every signed-in user.
  static List<StartScreen> optionsFor(bool Function(String permission) can) =>
      [for (final s in values) if (s.allowedFor(can)) s];

  /// Where this option lands for an account: one that has lost the option's
  /// permission since picking it opens on the dashboard instead of a
  /// "restricted" page.
  String resolve(bool Function(String permission) can) => allowedFor(can) ? location : home.location;
}
