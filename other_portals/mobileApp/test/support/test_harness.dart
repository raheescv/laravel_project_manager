import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import 'package:invo/features/admin/domain/repository/admin_repository.dart';
import 'package:invo/features/app_update/domain/models/app_release_model.dart';
import 'package:invo/features/app_update/domain/repository/app_update_repository.dart';
import 'package:invo/features/app_update/logic/app_update_cubit/app_update_cubit.dart';
import 'package:invo/features/admin/logic/admin_cubit/admin_cubit.dart';
import 'package:invo/features/admin/logic/day_session_cubit/day_session_cubit.dart';
import 'package:invo/features/auth/domain/repository/auth_repository.dart';
import 'package:invo/features/auth/logic/auth_cubit/auth_cubit.dart';
import 'package:invo/features/catalog/domain/repository/catalog_repository.dart';
import 'package:invo/features/catalog/logic/catalog_options_cubit/catalog_options_cubit.dart';
import 'package:invo/features/profile/domain/repository/profile_repository.dart';
import 'package:invo/features/profile/domain/services/profile_service.dart';
import 'package:invo/features/sale/domain/repository/sale_repository.dart';
import 'package:invo/features/sale/logic/cart_cubit/cart_cubit.dart';
import 'package:invo/features/sale/logic/catalog_cubit/catalog_cubit.dart';
import 'package:invo/features/sale/logic/stylist_cubit/stylist_cubit.dart';
import 'package:invo/features/sale_return/domain/repository/sale_return_repository.dart';
import 'package:invo/features/sale_return/logic/return_draft_cubit/return_draft_cubit.dart';
import 'package:invo/features/settings/logic/pos_settings_cubit/pos_settings_cubit.dart';
import 'package:invo/features/settings/logic/print_settings_cubit/print_settings_cubit.dart';
import 'package:invo/features/stock_check/domain/repository/stock_check_repository.dart';
import 'package:invo/features/stock_check/domain/services/stock_check_service.dart';
import 'package:invo/features/token/domain/repository/token_repository.dart';
import 'package:invo/features/token/domain/services/token_service.dart';
import 'package:invo/features/token/logic/token_cubit/token_cubit.dart';
import 'package:invo/shared/domain/constants/app_config.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/domain/constants/mobile_permissions.dart';
import 'package:invo/shared/domain/models/index.dart';
import 'package:invo/shared/domain/repository/lookup_repository.dart';
import 'package:invo/shared/logic/branch_cubit/branch_cubit.dart';
import 'package:invo/shared/logic/currency_cubit/currency_cubit.dart';
import 'package:invo/shared/logic/haptics_cubit/haptics_cubit.dart';
import 'package:invo/shared/logic/theme_cubit/theme_cubit.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/utils/local_storage/local_storage_service.dart';
import 'package:invo/shared/utils/router/http_utils/http_service.dart';
import 'package:invo/shared/utils/router/route_observer.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_catalog_repository.dart';
import 'fake_lookup_repository.dart';
import 'fake_repositories.dart';
import 'fake_sale_return_repository.dart';

/// Wires the service locator with concrete singletons + fake repositories and
/// exposes the app-wide cubits, mirroring `app.dart`'s provider list so screens
/// can be pumped in isolation.
class TestHarness {
  late final LocalStorageService storage;
  late final HttpService http;
  late final FakeLookupRepository lookup;
  late final FakeSaleRepository sale;
  late final FakeAuthRepository auth;
  late final FakeAdminRepository admin;
  late final FakeSaleReturnRepository saleReturn;
  late final FakeCatalogRepository catalog;
  late CatalogOptionsCubit catalogOptions;

  AuthCubit authCubit = AuthCubit();
  late CartCubit cart;

  // App-wide cubits that lib/ resolves straight from the locator (not only via
  // BlocProvider) — they must be the *same* instances in both places.
  late ThemeCubit theme;
  late HapticsCubit haptics;
  late CurrencyCubit currency;
  late BranchCubit branch;
  late PrintSettingsCubit printSettings;
  late PosSettingsCubit posSettings;
  late TokenCubit token;

  /// Register everything and seed a signed-in admin user. [permissions]
  /// replaces the persona's default set (every mobile slug for an admin, none
  /// for staff).
  Future<void> init({bool admin = true, List<String>? permissions}) async {
    SharedPreferences.setMockInitialValues({});
    await serviceLocator.reset();

    storage = await LocalStorageService.create();
    http = HttpService(
      storage: storage,
      config: AppConfig(baseUrl: 'http://test.local', tenant: ''),
    );
    lookup = DemoLookupRepository();
    sale = FakeSaleRepository();
    auth = FakeAuthRepository();
    this.admin = FakeAdminRepository();
    saleReturn = FakeSaleReturnRepository();
    catalog = FakeCatalogRepository();

    serviceLocator
      ..registerSingleton<LocalStorageService>(storage)
      ..registerSingleton<HttpService>(http)
      ..registerLazySingleton<LookupRepository>(() => lookup)
      ..registerLazySingleton<SaleRepository>(() => sale)
      ..registerLazySingleton<AuthRepository>(() => auth)
      ..registerLazySingleton<AdminRepository>(() => this.admin)
      ..registerLazySingleton<SaleReturnRepository>(() => saleReturn)
      ..registerLazySingleton<CatalogRepository>(() => catalog)
      // Not exercised by the layout tests, but resolved from the locator when
      // the profile / stock-check screens build.
      ..registerLazySingleton<ProfileRepository>(ProfileService.new)
      ..registerLazySingleton<StockCheckRepository>(StockCheckService.new)
      ..registerLazySingleton<TokenRepository>(TokenService.new);

    authCubit = AuthCubit();
    authCubit.seedSession(ApiUser(
      id: '14',
      name: 'Maya Chen',
      code: 'EMP-014',
      email: 'maya@astra.co',
      mobile: '+1 415 555 0142',
      isAdmin: admin,
      designation: 'Senior Stylist',
      role: admin ? 'admin' : 'staff',
      branchId: '3',
      daySessionStatus: 'open',
      daySessionDate: '2026-06-14',
      // `is_admin` grants nothing by itself (see ApiUser.hasPermission) — the
      // server checks the same way, so a harness "admin" needs every slug the
      // app gates on, same as a real Admin role, or every permission-guarded
      // screen and nav item would render as if signed in with none.
      permissions: permissions ?? (admin ? mobilePermissions.map((m) => m.slug).toList() : const []),
    ));
    // DaySessionCubit resolves AuthCubit from the locator.
    serviceLocator.registerSingleton<AuthCubit>(authCubit);

    theme = ThemeCubit();
    haptics = HapticsCubit();
    currency = CurrencyCubit();
    branch = BranchCubit(userBranchId: 3);
    printSettings = PrintSettingsCubit();
    posSettings = PosSettingsCubit();
    token = TokenCubit(serviceLocator());
    serviceLocator
      ..registerSingleton<ThemeCubit>(theme)
      ..registerSingleton<HapticsCubit>(haptics)
      ..registerSingleton<CurrencyCubit>(currency)
      ..registerSingleton<BranchCubit>(branch)
      ..registerSingleton<PrintSettingsCubit>(printSettings)
      ..registerSingleton<PosSettingsCubit>(posSettings)
      ..registerSingleton<TokenCubit>(token);

    cart = CartCubit();
    catalogOptions = CatalogOptionsCubit(catalog);
  }

  /// Convenience: the four demo catalog products (Signature Cut, etc).
  Future<List<Product>> demoProducts() async => (await lookup.products()).items;

  Future<void> dispose() async {
    await serviceLocator.reset();
  }

  /// The full provider stack (mirrors app.dart). [extraRoutes] lets a screen's
  /// navigation targets resolve when pumped behind a router.
  List<BlocProvider> providers() => [
        BlocProvider<AuthCubit>.value(value: authCubit),
        BlocProvider<ThemeCubit>.value(value: theme),
        BlocProvider<HapticsCubit>.value(value: haptics),
        BlocProvider<CurrencyCubit>.value(value: currency),
        BlocProvider<BranchCubit>.value(value: branch),
        BlocProvider<PrintSettingsCubit>.value(value: printSettings),
        BlocProvider<PosSettingsCubit>.value(value: posSettings),
        BlocProvider<TokenCubit>.value(value: token),
        BlocProvider<CatalogOptionsCubit>.value(value: catalogOptions),
        BlocProvider<AppUpdateCubit>(create: (_) => AppUpdateCubit(_NoAppRelease(), installedVersion: () async => '1.0.0')),
        BlocProvider<CartCubit>.value(value: cart),
        BlocProvider<ReturnDraftCubit>(create: (_) => ReturnDraftCubit()),
        BlocProvider<CatalogCubit>(create: (_) => CatalogCubit()),
        BlocProvider<StylistCubit>(create: (_) => StylistCubit()),
        BlocProvider<AdminCubit>(create: (_) => AdminCubit()),
        BlocProvider<DaySessionCubit>(create: (_) => DaySessionCubit()),
      ];

  /// Wrap [child] in the responsive frame + all cubits + a router whose home is
  /// the screen under test, plus catch-all stub routes for any navigation.
  Widget wrap(Widget child) {
    final router = GoRouter(
      // As in createRouter, so a screen's didPopNext fires here too.
      observers: [routeObserver],
      routes: [
        GoRoute(path: '/', builder: (_, __) => child),
        GoRoute(path: '/invoice', builder: (_, __) => const Scaffold()),
        GoRoute(path: '/new-sale', builder: (_, __) => const Scaffold()),
        GoRoute(path: '/sale', builder: (_, __) => const Scaffold(body: Text('sale route'))),
        GoRoute(path: '/cart', builder: (_, __) => const Scaffold()),
        GoRoute(path: '/review', builder: (_, __) => const Scaffold()),
        GoRoute(path: '/login', builder: (_, __) => const Scaffold()),
        GoRoute(path: '/home', builder: (_, __) => const Scaffold(body: Text('home route'))),
      ],
    );
    return MultiBlocProvider(
      providers: providers(),
      child: MaterialApp.router(
        theme: buildAstraTheme(AstraPresets.emeraldGold),
        routerConfig: router,
      ),
    );
  }
}

/// Nothing published: Settings renders without an update notice and no request.
class _NoAppRelease implements AppUpdateRepository {
  @override
  Future<AppRelease?> latestRelease({String variant = ''}) async => null;
}
