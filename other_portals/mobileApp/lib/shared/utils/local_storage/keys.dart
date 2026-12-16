/// All local-storage key strings. Values are kept exactly as the previous
/// `astra.*` keys so existing installs keep their saved token & preferences
/// after the restructure — do NOT rename the string values.
class LocalStorageKeys {
  LocalStorageKeys._();

  // Secure (keystore / keychain).
  static const String token = 'astra.token';
  static const String biometric = 'astra.biometric';

  // Config (shared prefs).
  static const String baseUrl = 'astra.baseUrl';
  static const String tenant = 'astra.tenant';
  static const String preset = 'astra.preset';
  static const String themeMode = 'astra.themeMode';
  static const String typeface = 'astra.typeface';
  /// How the tablet window is framed — an `AstraChrome.id`. Device-local:
  /// a till bolted to a counter and a manager's iPad can differ.
  static const String chrome = 'astra.chrome';
  static const String currency = 'astra.currency';
  static const String currencies = 'astra.currencies';
  static const String baseCurrency = 'astra.baseCurrency';
  static const String defaultQuantity = 'astra.defaultQuantity';
  static const String tipEnabled = 'astra.tipEnabled';
  /// Whether the grand total is rounded to a whole number. From the web.
  static const String roundOffEnabled = 'astra.roundOffEnabled';
  /// Whether the business runs the School module (student cards). From the web.
  static const String schoolEnabled = 'astra.schoolEnabled';
  /// Company logo URL, shown on catalog tiles without a photo. From the web.
  static const String companyLogoUrl = 'astra.companyLogoUrl';
  /// Checkout quick payment buttons, in order, as JSON. From the web.
  static const String posPaymentButtons = 'astra.posPaymentButtons';
  /// Link Student Card catalog rendering preference — 'grid' or 'list'.
  static const String studentCardView = 'astra.studentCardView';
  static const String defaultProductType = 'astra.defaultProductType';
  /// New Sale catalog order — 'name' | 'priority' and 'asc' | 'desc'. From the web.
  static const String productSortBy = 'astra.productSortBy';
  static const String productSortDirection = 'astra.productSortDirection';
  /// New Sale: fold size / colour variants into one family card. From the web.
  static const String groupVariants = 'astra.groupVariants';
  static const String haptics = 'astra.haptics';
  static const String branch = 'astra.branch';

  /// The branch the app last actually operated as — including one it resolved
  /// on its own, which [branch] deliberately does not record. Read only as a
  /// fallback, so a launch with no network still lands on the branch whose
  /// snapshot is on the device. See `BranchCubit`.
  static const String lastBranch = 'astra.branch.last';
  static const String user = 'astra.user';
  // New Sale — remembered choices, auto-selected on the next ticket.
  static const String saleView = 'astra.saleView'; // 'grid' | 'list'
  static const String saleType = 'astra.saleType'; // '' | 'product' | 'service'
  static const String saleStylistId = 'astra.saleStylistId';
  static const String saleStylistName = 'astra.saleStylistName';

  // Terminal lock: set while a session is alive but the till is locked, so a
  // force-quit can't walk back in past the lock screen.
  static const String authLocked = 'astra.auth.locked';

  // Set from a sign-in (or unlock) until the user picks the branch they are
  // working as, so a force-quit can't walk past the branch picker either.
  static const String authBranchPending = 'astra.auth.branchPending';

  // Point-of-sale flow — device-local.
  static const String posLockAfterSale = 'astra.pos.lockAfterSale';
  /// Whether unlocking the till asks a multi-branch user which branch again.
  /// Off keeps the last chosen branch. A sign-in always asks.
  static const String posAskBranchOnUnlock = 'astra.pos.askBranchOnUnlock';
  /// Where the tablet's floating New Sale button was left (`left|right:<0..1>`):
  /// the edge it snapped to and how far down the free height it sits. Device-
  /// local — it depends on the screen and on where this till's cashier reaches.
  static const String railFabPosition = 'astra.rail.newSaleFab';
  // How many product tiles the New Sale catalog grid fits across (2 | 3 | 4).
  static const String posGridColumns = 'astra.pos.gridColumns';
  /// How the New Sale category rail is drawn (a `CategoryDisplay.key`).
  /// Device-local, like the grid density beside it: whether a photo rail earns
  /// its header height depends on the screen it is on and on how much of that
  /// shop's catalog has actually been photographed.
  static const String posCategoryDisplay = 'astra.pos.categoryDisplay';
  /// Whether opening New Sale asks who the ticket is for before anything else.
  /// Device-local: a salon takes the name up front, a counter selling to a queue
  /// wants the catalog the moment the screen opens.
  static const String posAskClient = 'astra.pos.askClient';
  /// Whether the tip row is offered at checkout on THIS device. A device-local
  /// veto over the web's "Enable Tip" — a counter till that never takes tips can
  /// hide the row without turning it off for the salon's other tills. It can
  /// only hide: the web setting still has the final say. See [tipEnabled].
  static const String posShowTip = 'astra.pos.showTip';
  /// Which screen a signed-in session lands on (a `StartScreen.key`). Device-
  /// local: a counter till opens straight on the POS while the manager's own
  /// phone keeps the dashboard, on the same build and the same account.
  static const String posStartScreen = 'astra.pos.startScreen';

  /// Per-user prefixes: the stored key is `<prefix>.<tenant>.<userId>`, so two
  /// cashiers sharing a till each keep their own answer. See
  /// `LocalStorageService.userKey`.
  /// Where this user lands after sign-in — a `StartScreen.key`. Falls back to
  /// the device-wide [posStartScreen] until the user picks their own.
  static const String userStartScreen = 'astra.user.startScreen';
  /// The Reports tab this user last opened — 'overview' | 'breakdown'.
  static const String userReportsTab = 'astra.user.reportsTab';
  /// The Breakdown ranking this user last opened — an `AdminState.reportType`
  /// ('itemwise' | 'categorywise' | 'employeewise' | 'commission').
  static const String userReportsBreakdown = 'astra.user.reportsBreakdown';
  /// The Sales list tab and sorts this user last picked, as JSON. Filters and
  /// the date range are NOT kept: the list always opens on today, unfiltered.
  static const String userSalesList = 'astra.user.salesList';
  /// The Products / Services table this user last set up — view, visible
  /// columns and sort — as JSON, one entry per type. Filters are not kept.
  static const String userCatalogList = 'astra.user.catalogList';
  /// The appointment calendar as this user set it up (time format), as JSON.
  static const String userAppointmentCalendar = 'astra.user.appointmentCalendar';
  /// How far this user's Office Bill count has got on this till, as
  /// `yyyy-MM-dd:n`. See `StaffBillCounter`.
  static const String userStaffBill = 'astra.user.staffBill';

  /// Whether closing the day also prints its Sale Bill Report on the thermal
  /// roll. The device-wide answer from before it was kept per user — now only
  /// the starting point for a user who hasn't tapped the toggle yet.
  static const String daySessionPrintOnClose = 'astra.daySession.printOnClose';
  /// This user's last tap on the close sheet's "Print the Sale Bill Report"
  /// toggle.
  static const String userDaySessionPrintOnClose = 'astra.user.daySessionPrintOnClose';

  // Offline selling — device-local. The tag identifies this till in the
  // provisional references it prints; the sequence numbers them.
  static const String offlineDeviceTag = 'astra.offline.deviceTag';
  static const String offlineSequence = 'astra.offline.sequence';
  /// Whether provisioning also pre-downloads product photos. Device-local
  /// because it is a storage and data-plan decision, and a tablet on shop wifi
  /// and a phone on a metered SIM should be free to answer it differently.
  static const String offlineCachePhotos = 'astra.offline.cachePhotos';
  /// Office Bills the server renumbered on sync, as JSON, until someone has
  /// reprinted or dismissed them. Device-wide: whoever is at the till hands the
  /// biller the new slip.
  static const String offlineRenumberedBills = 'astra.offline.renumberedBills';

  /// Roster of users who have signed in on this device, so an offline till can
  /// authenticate a cashier who has used it before. SECURE storage only.
  static const String deviceAccounts = 'astra.auth.deviceAccounts';

  // Thermal print settings (mirror the web `thermal_printer_*` config).
  static const String printStyle = 'astra.print.style';
  static const String printWidth = 'astra.print.width';
  static const String printDiscount = 'astra.print.discount';
  static const String printTotalQty = 'astra.print.totalQty';
  static const String printBarcode = 'astra.print.barcode';
  static const String printFooterEn = 'astra.print.footerEn';
  static const String printFooterAr = 'astra.print.footerAr';
  static const String printQtyLabel = 'astra.print.qtyLabel';
  static const String printLogo = 'astra.print.logo';
  static const String printLogoVersion = 'astra.print.logoVersion';
  static const String printLogoData = 'astra.print.logoData';
  static const String printShowCompany = 'astra.print.showCompany';
  static const String printCompanyName = 'astra.print.companyName';
  static const String printNotes = 'astra.print.notes';

  // Auto-print — device-local (every till is paired with its own printer, so
  // these never sync to the shared web Sale Configuration).
  static const String printAuto = 'astra.print.auto';
  static const String printerTransport = 'astra.print.printerTransport';
  static const String printerUrl = 'astra.print.printerUrl';
  static const String printerName = 'astra.print.printerName';
  static const String printerFastTransfer = 'astra.print.printerFastTransfer';
  static const String printSkipInvoice = 'astra.print.skipInvoice';

  // Queue tokens — device-local. Settings are device-wide; the ledger key is
  // suffixed with `.<tenant>.<branch>` so each branch counts on its own.
  static const String tokenSettings = 'astra.token.settings';
  static const String tokenLedger = 'astra.token.ledger';
}
