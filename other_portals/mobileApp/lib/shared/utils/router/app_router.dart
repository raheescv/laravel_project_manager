import 'package:go_router/go_router.dart';
import 'package:invo/features/admin/screens/v3/day_session_screen.dart';
import 'package:invo/features/auth/logic/auth_cubit/auth_cubit.dart';
import 'package:invo/features/auth/screens/v3/branch_select_screen.dart';
import 'package:invo/features/auth/screens/v3/login_screen.dart';
import 'package:invo/features/catalog/domain/models/catalog_models.dart';
import 'package:invo/features/catalog/screens/v3/catalog_form_screen.dart';
import 'package:invo/features/catalog/screens/v3/catalog_list_screen.dart';
import 'package:invo/features/profile/screens/v3/change_password_screen.dart';
import 'package:invo/features/profile/screens/v3/change_pin_screen.dart';
import 'package:invo/features/profile/screens/v3/edit_profile_screen.dart';
import 'package:invo/features/profile/screens/v3/profile_screen.dart';
import 'package:invo/features/sale/screens/v3/cart_screen.dart';
import 'package:invo/features/sale/screens/v3/day_closed_screen.dart';
import 'package:invo/features/sale/screens/v3/invoice_screen.dart';
import 'package:invo/features/sale/screens/v3/new_sale_screen.dart';
import 'package:invo/features/sale/screens/v3/pending_sales_screen.dart';
import 'package:invo/features/sale/screens/v3/review_pay_screen.dart';
import 'package:invo/features/sale_return/screens/v3/new_sale_return_screen.dart';
import 'package:invo/features/sale_return/screens/v3/return_pick_invoice_screen.dart';
import 'package:invo/features/sale_return/screens/v3/return_receipt_screen.dart';
import 'package:invo/features/sale_return/screens/v3/return_review_screen.dart';
import 'package:invo/features/sales/screens/v3/sales_list_screen.dart';
import 'package:invo/features/sales_returns/screens/v3/sales_returns_list_screen.dart';
import 'package:invo/features/stock_check/domain/models/stock_check_models.dart';
import 'package:invo/features/stock_check/screens/v3/new_stock_check_screen.dart';
import 'package:invo/features/stock_check/screens/v3/stock_check_count_screen.dart';
import 'package:invo/features/stock_check/screens/v3/stock_check_list_screen.dart';
import 'package:invo/features/stock_transfer/domain/models/stock_transfer_models.dart';
import 'package:invo/features/appointment/screens/v3/appointments_screen.dart';
import 'package:invo/features/stock_transfer/screens/v3/new_stock_transfer_screen.dart';
import 'package:invo/features/stock_transfer/screens/v3/stock_transfer_detail_screen.dart';
import 'package:invo/features/stock_transfer/screens/v3/stock_transfer_list_screen.dart';
import 'package:invo/features/settings/logic/pos_settings_cubit/pos_settings_cubit.dart';
import 'package:invo/features/settings/screens/v3/choose_start_screen.dart';
import 'package:invo/features/settings/screens/v3/offline_data_screen.dart';
import 'package:invo/features/settings/screens/v3/permissions_screen.dart';
import 'package:invo/features/settings/screens/v3/print_settings_screen.dart';
import 'package:invo/features/shell/screens/v3/home_shell.dart';
import 'package:invo/features/token/screens/v3/token_screen.dart';
import 'package:invo/features/token/screens/v3/token_settings_screen.dart';
import 'package:invo/shared/widgets/astra_bottom_nav.dart';
import 'package:invo/shared/widgets/astra_side_rail.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/domain/constants/mobile_permissions.dart';
import 'package:invo/shared/domain/models/index.dart';

import 'day_gate.dart';
import 'go_router_refresh_stream.dart';
import 'route_observer.dart';
import 'routes.dart';
import 'package:invo/features/student_card/screens/link_card_screen.dart';
import 'package:invo/features/student_card/screens/registrations_screen.dart';
import 'package:invo/features/student_card/screens/student_detail_screen.dart';
import 'package:invo/features/student_card/screens/student_form_screen.dart';
import 'package:invo/features/student_card/screens/students_screen.dart';
import 'package:invo/shared/utils/local_storage/local_storage_service.dart';

GoRouter createRouter(AuthCubit auth) {
  return GoRouter(
    initialLocation: Routes.login,
    refreshListenable: GoRouterRefreshStream(auth.stream),
    // Lets a screen hear a page pushed over it coming off — the dashboard
    // and Day Session re-read the server on that; see route_observer.dart.
    observers: [routeObserver],
    redirect: (context, state) {
      final loggedIn = auth.status == AuthStatus.signedIn;
      final atLogin = state.matchedLocation == Routes.login;
      if (auth.status == AuthStatus.unknown) return null;
      if (!loggedIn) return atLogin ? null : Routes.login;
      // Nothing else opens until a multi-branch user has said which branch
      // this session works as.
      final atBranchPicker = state.matchedLocation == Routes.selectBranch;
      if (auth.state.branchPending) return atBranchPicker ? null : Routes.selectBranch;
      // Landing after sign-in (and after an unlock, which comes back through
      // the login route the same way) is the till's own choice — see
      // [StartScreen], saved per user. The dashboard is open to every
      // signed-in user (the server scopes its figures to the account); every
      // other option needs its own permission and falls back to the dashboard
      // without it. A user signing in on this device for the first time picks
      // it first — unless the dashboard is the only place they may land.
      final pos = serviceLocator<PosSettingsCubit>();
      final atChooser = state.matchedLocation == Routes.chooseStartScreen;
      final mustChoose = pos.needsStartScreenFor(auth.user?.id) &&
          StartScreen.optionsFor(auth.hasPermission).length > 1;
      if (atChooser && mustChoose) return null;
      if (atLogin || atBranchPicker || atChooser) {
        if (mustChoose) return Routes.chooseStartScreen;
        return pos.startScreenFor(auth.user?.id).resolve(auth.hasPermission);
      }
      // Where a page the account may not open sends it instead: New Sale for
      // whoever may ring one up, the dashboard for everyone else.
      final fallback = auth.hasPermission(PermissionSlug.saleCreate) ? Routes.sale : Routes.home;
      if (state.matchedLocation == Routes.daySession &&
          !auth.hasPermission(PermissionSlug.daySession)) {
        return fallback;
      }
      final loc = state.matchedLocation;
      // The sale flow — New Sale is also where an existing sale is edited.
      if (DayGate.guards(loc) &&
          !auth.hasPermission(PermissionSlug.saleCreate) &&
          !auth.hasPermission(PermissionSlug.saleEdit)) {
        return Routes.home;
      }
      // The Sales list needs `sale.view`. An invoice and the parked/queued
      // tickets are also where a just-rung sale lands, so `sale.create` opens
      // them too.
      if (loc == Routes.sales && !auth.hasPermission(PermissionSlug.saleView)) return Routes.home;
      if ((loc == Routes.invoice || loc == Routes.pendingSales) &&
          !auth.hasPermission(PermissionSlug.saleView) &&
          !auth.hasPermission(PermissionSlug.saleCreate)) {
        return Routes.home;
      }
      // A primary tab deep-linked by index (`/home?tab=N`) keeps its gate.
      if (loc == Routes.home) {
        final tab = int.tryParse(state.uri.queryParameters['tab'] ?? '');
        if (tab != null && !astraTabAllowed(auth, tab)) return Routes.home;
      }
      // A closed day holds the whole sale flow — see [DayGate]. Every fallback
      // above lands on `/sale`, so they all come through here too.
      if (DayGate.guards(loc)) {
        final gate = DayGate.redirectFor(auth);
        if (gate != null) return gate;
      }
      if (loc == Routes.dayClosed && (auth.user?.dayOpen ?? false)) return fallback;
      // Sale-return module: viewing the list needs `.view`; the authoring flow
      // (pick/compose/review, shared by create AND edit) needs create OR edit.
      if (loc == Routes.salesReturns && !auth.hasPermission(PermissionSlug.saleReturnView)) {
        return fallback;
      }
      final canAuthorReturn = auth.hasPermission(PermissionSlug.saleReturnCreate) ||
          auth.hasPermission(PermissionSlug.saleReturnEdit);
      if (loc.startsWith(Routes.saleReturn) && !canAuthorReturn) {
        return fallback;
      }
      // Stock Check module — gated on the same permission as the web feature.
      if (loc.startsWith(Routes.stockCheck) && !auth.hasPermission(PermissionSlug.stockCheck)) {
        return fallback;
      }
      // Stock Transfer — viewing needs `.view`; raising one needs `.create`.
      if (loc.startsWith(Routes.stockTransfer)) {
        if (!auth.hasPermission(PermissionSlug.transferView)) return fallback;
        if (loc.startsWith(Routes.stockTransferNew) && !auth.hasPermission(PermissionSlug.transferCreate)) {
          return Routes.stockTransfer;
        }
      }
      // Salon appointments — the calendar's own gate, as on the web.
      if (loc.startsWith(Routes.appointments) && !auth.hasPermission(PermissionSlug.appointmentView)) {
        return fallback;
      }
      // Printer & receipt belongs to selling, like the Sale Configuration.
      if (loc == Routes.printSettings && !auth.hasPermission(PermissionSlug.saleCreate)) return Routes.home;
      // Queue tokens — the screen and its settings share one gate.
      if (loc.startsWith(Routes.token) && !auth.hasPermission(PermissionSlug.tokenIssue)) {
        return fallback;
      }
      // Settings → Catalog: each type is gated on its own web permissions, and
      // adding one needs `.create` on top of `.view`.
      if (loc.startsWith(Routes.catalogPrefix)) {
        final segments = state.uri.pathSegments;
        final type = CatalogType.fromKey(segments.length > 2 ? segments[2] : null);
        if (type == null || !auth.hasPermission(type.viewPermission)) return Routes.homeTab(3);
        if (segments.length > 3 && segments[3] == 'new' && !auth.hasPermission(type.createPermission)) {
          return Routes.catalogList(type.key);
        }
      }
      if (loc == Routes.linkStudentCard &&
          (!serviceLocator<LocalStorageService>().schoolEnabled ||
              !auth.hasPermission(PermissionSlug.studentCardAssign))) {
        return fallback;
      }
      if (loc.startsWith(Routes.students) &&
          (!serviceLocator<LocalStorageService>().schoolEnabled ||
              !auth.hasPermission(PermissionSlug.studentView))) {
        return fallback;
      }
      if (loc == Routes.studentRegistrations &&
          (!serviceLocator<LocalStorageService>().schoolEnabled ||
              !auth.hasPermission(PermissionSlug.studentRegistrationView))) {
        return fallback;
      }
      if (loc == Routes.studentNew && !auth.hasPermission(PermissionSlug.studentCreate)) return Routes.students;
      if (loc.startsWith(Routes.students) && loc.endsWith('/edit') && !auth.hasPermission(PermissionSlug.studentEdit)) {
        return Routes.students;
      }
      return null;
    },
    routes: [
      GoRoute(path: Routes.login, builder: (_, __) => const LoginScreen()),
      GoRoute(path: Routes.selectBranch, builder: (_, __) => const BranchSelectScreen()),
      GoRoute(path: Routes.chooseStartScreen, builder: (_, __) => const ChooseStartScreen()),
      GoRoute(
        path: Routes.home,
        builder: (_, state) => HomeShell(
            initialTab:
                int.tryParse(state.uri.queryParameters['tab'] ?? '') ?? 0),
      ),
      GoRoute(path: Routes.sale, builder: (_, __) => const NewSaleScreen()),
      GoRoute(path: Routes.cart, builder: (_, __) => const CartScreen()),
      GoRoute(path: Routes.review, builder: (_, __) => const ReviewPayScreen()),
      // `extra` is not preserved across a process restore and is absent on a deep
      // link, so the three routes that carry a model guard the cast and fall back
      // to their list instead of throwing on a bare `as`.
      GoRoute(
        path: Routes.invoice,
        redirect: (_, state) => state.extra is Sale ? null : Routes.sales,
        // `?line=` picks out the sale line an Items-tab row was opened from.
        builder: (_, state) => TabletRailScaffold(
            activeTab: 1,
            child: InvoiceScreen(
                sale: state.extra as Sale, highlightItemId: int.tryParse(state.uri.queryParameters['line'] ?? ''))),
      ),
      GoRoute(path: Routes.sales, builder: (_, __) => const SalesListScreen()),
      GoRoute(
          path: Routes.pendingSales,
          builder: (_, __) => const TabletRailScaffold(
              activeTab: 1, child: PendingSalesScreen())),
      // Pushed *destinations* keep the tablet side-rail (see [TabletRailScaffold])
      // so navigation stays reachable — a full-bleed screen with no rail strands
      // the user until they hit back. Task flows (New Sale, cart, review, the
      // return wizard) deliberately don't get it: they're meant to be finished
      // or cancelled, not navigated away from.
      GoRoute(
          path: Routes.salesReturns,
          builder: (_, __) => const TabletRailScaffold(
              activeTab: kReturnsTab, child: SalesReturnListScreen())),
      // On tablet Stock Check is a shell destination (`/home?tab=4`); this route
      // still serves phones and any deep link, and keeps the rail so the two
      // look the same.
      GoRoute(
          path: Routes.stockCheck,
          builder: (_, __) => const TabletRailScaffold(
              activeTab: kStockCheckTab, child: StockCheckListScreen())),
      GoRoute(
          path: Routes.stockCheckNew,
          builder: (_, __) => const TabletRailScaffold(
              activeTab: kStockCheckTab, child: NewStockCheckScreen())),
      GoRoute(
          path: Routes.stockCheckCount,
          redirect: (_, state) =>
              state.extra is StockCheckDetail ? null : Routes.stockCheck,
          builder: (_, state) => TabletRailScaffold(
              activeTab: kStockCheckTab,
              child: StockCheckCountScreen(detail: state.extra as StockCheckDetail))),
      // On tablet Appointments is a shell destination (`/home?tab=19`); this
      // route serves phones and deep links.
      GoRoute(
          path: Routes.appointments,
          builder: (_, __) => const TabletRailScaffold(
              activeTab: kAppointmentsTab, child: AppointmentsScreen())),
      // On tablet Stock Transfer is a shell destination (`/home?tab=16`) with
      // the transfer beside the list; these routes serve phones and deep links.
      GoRoute(
          path: Routes.stockTransfer,
          builder: (_, __) => const TabletRailScaffold(
              activeTab: kStockTransferTab, child: StockTransferListScreen())),
      // Before `/:id`, which would otherwise take "new" for an id. Keeps the
      // rail and page canvas like New Stock Check.
      GoRoute(
          path: Routes.stockTransferNew,
          builder: (_, state) => TabletRailScaffold(
              activeTab: kStockTransferTab,
              child: NewStockTransferScreen(
                  type: state.uri.queryParameters['type'] == TransferType.request
                      ? TransferType.request
                      : TransferType.send))),
      GoRoute(
          path: '${Routes.stockTransfer}/:id',
          redirect: (_, state) =>
              int.tryParse(state.pathParameters['id'] ?? '') == null ? Routes.stockTransfer : null,
          builder: (_, state) => TabletRailScaffold(
              activeTab: kStockTransferTab,
              child: StockTransferDetailScreen(id: int.parse(state.pathParameters['id']!)))),
      // On tablet Link Card is a shell destination (`/home?tab=9`); this route
      // still serves phones and any deep link, and keeps the rail so the two
      // look the same.
      GoRoute(
          path: Routes.linkStudentCard,
          builder: (_, __) => const TabletRailScaffold(
              activeTab: kLinkCardTab, child: LinkCardScreen())),
      // On tablet Students is a shell destination (`/home?tab=15`) with the
      // student beside the list; these routes serve phones and deep links.
      GoRoute(
          path: Routes.students,
          builder: (_, __) => const TabletRailScaffold(
              activeTab: kStudentsTab, child: StudentsScreen())),
      // Before `/:id`, which would otherwise take "new" for an id.
      GoRoute(
          path: Routes.studentNew,
          builder: (_, __) => const TabletRailScaffold(activeTab: kStudentsTab, child: StudentFormScreen())),
      GoRoute(
          path: '${Routes.students}/:id/edit',
          redirect: (_, state) =>
              int.tryParse(state.pathParameters['id'] ?? '') == null ? Routes.students : null,
          builder: (_, state) => TabletRailScaffold(
              activeTab: kStudentsTab,
              child: StudentFormScreen(accountId: int.parse(state.pathParameters['id']!)))),
      GoRoute(
          path: '${Routes.students}/:id',
          redirect: (_, state) =>
              int.tryParse(state.pathParameters['id'] ?? '') == null ? Routes.students : null,
          builder: (_, state) => TabletRailScaffold(
              activeTab: kStudentsTab,
              child: StudentDetailScreen(accountId: int.parse(state.pathParameters['id']!)))),
      GoRoute(
          path: Routes.studentRegistrations,
          builder: (_, __) => const TabletRailScaffold(activeTab: kStudentsTab, child: RegistrationsScreen())),
      GoRoute(
          path: Routes.saleReturn, builder: (_, __) => const NewSaleReturnScreen()),
      GoRoute(
          path: Routes.saleReturnPick,
          builder: (_, __) => const ReturnPickInvoiceScreen()),
      GoRoute(
          path: Routes.saleReturnReview,
          builder: (_, __) => const ReturnReviewScreen()),
      GoRoute(
        path: Routes.returnReceipt,
        redirect: (_, state) => state.extra is SaleReturn ? null : Routes.salesReturns,
        builder: (_, state) => TabletRailScaffold(
            activeTab: kReturnsTab, child: ReturnReceiptScreen(saleReturn: state.extra as SaleReturn)),
      ),
      // The account screens are *destinations*, not a task flow, so they all
      // keep the rail. On a tablet the last three normally never appear as
      // routes: Profile hosts them in its detail pane (see [ProfileScreen]) so
      // editing never takes the window. These entries still serve phones and
      // deep links, hence the rail here too.
      GoRoute(
          path: Routes.profile,
          builder: (_, __) => const TabletRailScaffold(child: ProfileScreen())),
      GoRoute(
          path: Routes.daySession,
          builder: (_, state) => TabletRailScaffold(
              activeTab: kDaySessionTab,
              child: DaySessionScreen(forSale: state.uri.queryParameters['for'] == 'sale'))),
      GoRoute(
          path: Routes.dayClosed,
          builder: (_, __) => const TabletRailScaffold(child: DayClosedScreen())),
      GoRoute(
          path: Routes.changePin,
          builder: (_, __) => const TabletRailScaffold(child: ChangePinScreen())),
      GoRoute(
          path: Routes.changePassword,
          builder: (_, __) => const TabletRailScaffold(child: ChangePasswordScreen())),
      GoRoute(
          path: Routes.editProfile,
          builder: (_, __) => const TabletRailScaffold(child: EditProfileScreen())),
      GoRoute(
          path: Routes.printSettings,
          builder: (_, __) => const TabletRailScaffold(child: PrintSettingsScreen())),
      GoRoute(
          path: Routes.permissions,
          builder: (_, __) => const TabletRailScaffold(child: PermissionsScreen())),
      // On tablet Token is a shell destination (`/home?tab=10`); this route serves
      // phones and deep links.
      GoRoute(
          path: Routes.token,
          builder: (_, __) => const TabletRailScaffold(activeTab: kTokenTab, child: TokenScreen())),
      GoRoute(
          path: Routes.tokenSettings,
          builder: (_, __) => const TabletRailScaffold(child: TokenSettingsScreen())),
      GoRoute(
          path: Routes.offlineData,
          builder: (_, __) => const TabletRailScaffold(child: OfflineDataScreen())),
      // Settings → Catalog. These screens bring their own navigation (the
      // rail on a tablet, the bottom nav on a phone) — see NavScaffold. The
      // top-level redirect has already checked the type and the permission.
      GoRoute(
          path: '${Routes.catalogPrefix}/:type',
          builder: (_, state) => CatalogListScreen(type: CatalogType.fromKey(state.pathParameters['type'])!)),
      GoRoute(
          path: '${Routes.catalogPrefix}/:type/new',
          builder: (_, state) => CatalogFormScreen(type: CatalogType.fromKey(state.pathParameters['type'])!)),
      GoRoute(
          path: '${Routes.catalogPrefix}/:type/:id',
          redirect: (_, state) => int.tryParse(state.pathParameters['id'] ?? '') == null
              ? Routes.catalogList(state.pathParameters['type'] ?? '')
              : null,
          builder: (_, state) => CatalogFormScreen(
              type: CatalogType.fromKey(state.pathParameters['type'])!, id: int.parse(state.pathParameters['id']!))),
    ],
  );
}
