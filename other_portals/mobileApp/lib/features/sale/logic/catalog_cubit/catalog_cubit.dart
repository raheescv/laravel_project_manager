import 'dart:async';

import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/domain/models/index.dart';
import 'package:invo/shared/domain/repository/catalog_snapshot_repository.dart';
import 'package:invo/shared/domain/repository/lookup_repository.dart';
import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:invo/shared/domain/constants/data_fetching_status.dart';
import 'package:invo/shared/logic/branch_cubit/branch_cubit.dart';
import 'package:invo/shared/utils/components/app_strings.dart';
import 'package:invo/shared/utils/local_storage/local_storage_service.dart';
import 'package:invo/shared/utils/router/http_utils/common_exception.dart';
import 'package:invo/shared/utils/router/http_utils/reachability.dart';

part 'catalog_state.dart';

/// Loads the sellable catalog (services + products) for the New Sale screen.
/// Server-paginated with debounced search and infinite-scroll append.
class CatalogCubit extends Cubit<CatalogState> {
  CatalogCubit() : super(const CatalogState()) {
    // When the active branch changes, drop the previous branch's catalog and
    // refetch (if it had already loaded) so the New Sale screen never shows
    // another branch's stock. If it was never opened, the first open fetches
    // fresh under the new branch header anyway.
    _branchSub = serviceLocator<BranchCubit>().onBranchChanged.listen((_) {
      if (!state.loaded) return;
      _categoriesFor = null; // refetch categories under the new branch
      unawaited(load());
    });
  }

  StreamSubscription<int>? _branchSub;

  LookupRepository get _repo => serviceLocator<LookupRepository>();
  CatalogSnapshotRepository get _snapshot => serviceLocator<CatalogSnapshotRepository>();
  LocalStorageService get _storage => serviceLocator<LocalStorageService>();

  static const int _pageSize = 20;

  // Read facade over `state`.
  bool get loading => state.loading;
  bool get loadingMore => state.loadingMore;
  String? get error => state.errorMessage;
  List<Product> get products => state.products;
  List<Category> get categories => state.categories;
  int? get selectedCategoryId => state.selectedCategoryId;
  String get search => state.search;
  String? get selectedType => state.selectedType;
  bool get hasMore => state.hasMore;
  bool get isEmpty => state.isEmpty;

  /// The type the cached [CatalogState.categories] were fetched for — null
  /// means "no categories cached", which forces a refetch on the next load.
  String? _categoriesFor;
  bool _categoriesCached = false;

  /// The rows as fetched, before size / colour variants are folded into family
  /// cards — kept so a family split across two pages joins up on [loadMore].
  List<Product> _rows = const [];

  bool _typeInitialised = false;
  bool _typeTouched = false;
  int _reqId = 0;
  Timer? _searchDebounce;

  /// Resolve the default type from the cached sale setting (Settings → Sale
  /// Configuration → Default Product Type). '' / missing = All Types.
  String? _resolveDefaultType() {
    final def = _storage.defaultProductType;
    return (def == 'product' || def == 'service') ? def : null;
  }

  /// Preferred initial type: the last type the user picked (remembered across
  /// tickets) wins; otherwise the Settings → Sale Configuration default.
  String? _resolveInitialType() {
    final last = _storage.saleType;
    if (last != null) {
      return (last == 'product' || last == 'service') ? last : null;
    }
    return _resolveDefaultType();
  }

  /// Seed [selectedType] on the first load, before any fetch.
  void _initDefaultType() {
    if (_typeInitialised) return;
    _typeInitialised = true;
    final t = _resolveInitialType();
    emit(state.copyWith(selectedType: t, clearType: t == null));
  }

  /// Adopt the freshly-synced default type once sale settings arrive from the
  /// server — but never override a type the user has picked this session, nor a
  /// remembered last-used type (that wins over the Settings default).
  void applyDefaultType() {
    if (_typeTouched) return;
    if (_storage.saleType != null) return;
    final resolved = _resolveDefaultType();
    _typeInitialised = true;
    if (resolved == state.selectedType) return;
    _categoriesCached = false; // refetch categories under the new type
    emit(state.copyWith(
        selectedType: resolved, clearType: resolved == null, clearCategory: true));
    unawaited(load());
  }

  /// The catalog order the products on screen were fetched in. A change from
  /// Settings (here or on the web, picked up by the sale-settings sync) makes
  /// the next [loadIfNeeded] refetch instead of keeping the old order.
  ProductSort? _loadedSort;

  /// Whether the products on screen were folded into family cards — the web's
  /// Product Display setting; a change reloads like [_loadedSort].
  bool? _loadedGrouping;

  Future<void> loadIfNeeded() async {
    if (state.loaded && _loadedSort == _storage.productSort && _loadedGrouping == _storage.groupVariants) return;
    await load();
  }

  /// One card per size / colour family, or every variant on its own.
  List<Product> _cards(List<Product> rows) => _storage.groupVariants ? groupFamilies(rows) : rows;

  String? get _searchParam =>
      state.search.trim().isEmpty ? null : state.search.trim();

  Future<void> load() async {
    _initDefaultType();
    _loadedSort = _storage.productSort;
    _loadedGrouping = _storage.groupVariants;
    final req = ++_reqId;
    final needCategories = !_categoriesCached || _categoriesFor != state.selectedType;
    emit(state.copyWith(status: DataFetchStatus.waiting, clearError: true));
    try {
      final results = await Future.wait([
        _repo.products(
          search: _searchParam,
          mainCategoryId: state.selectedCategoryId,
          type: state.selectedType,
          page: 1,
          perPage: _pageSize,
        ),
        if (needCategories) _repo.categories(type: state.selectedType),
      ]);
      if (req != _reqId) return;
      final paged = results[0] as Paginated<Product>;
      if (needCategories) {
        _categoriesCached = true;
        _categoriesFor = state.selectedType;
      }
      emit(state.copyWith(
        status: DataFetchStatus.success,
        products: _cards(_rows = paged.items),
        page: paged.currentPage,
        lastPage: paged.lastPage,
        categories: needCategories ? results[1] as List<Category> : null,
        servingCached: false,
      ));
    } on ApiException catch (e) {
      // The server answered and refused. That is a real answer, so it is shown
      // rather than papered over with a snapshot — falling back here would hide
      // an expired token behind a catalog that quietly stops updating.
      if (req == _reqId) {
        // The server was reachable, so whatever is on screen is no longer a
        // cached copy — clearing the flag stops the "Offline · catalog from …"
        // notice lingering, and stops loadMore() paging the snapshot.
        emit(state.copyWith(
            status: DataFetchStatus.failed, errorMessage: e.message, clearCached: true));
      }
    } catch (e) {
      if (req != _reqId) return;
      if (await _loadFromSnapshot(req, needCategories: needCategories)) return;
      if (req == _reqId) {
        // Nothing on the network and nothing on the device. Naming that
        // precisely is the difference between a cashier retrying a failed screen
        // all shift and one who knows the till has to be reconnected once before
        // it can ever sell offline — the generic "could not load" said neither.
        emit(state.copyWith(
          status: DataFetchStatus.failed,
          errorMessage: isServerUnreachable(e)
              ? AppStrings.noOfflineCatalog
              : AppStrings.couldNotLoadCatalog,
        ));
      }
    }
  }

  /// Serve the current filters out of the local snapshot. Returns false when
  /// there is nothing cached for this branch, so the caller can fall through to
  /// the normal error state.
  Future<bool> _loadFromSnapshot(int req, {required bool needCategories}) async {
    final branchId = serviceLocator<BranchCubit>().selectedId;
    if (branchId == null) return false;
    try {
      final meta = await _snapshot.meta(branchId);
      if (meta == null) return false;
      final paged = await _snapshot.products(
        branchId: branchId,
        search: _searchParam,
        mainCategoryId: state.selectedCategoryId,
        type: state.selectedType,
        page: 1,
        perPage: _pageSize,
      );
      final categories = needCategories
          ? await _snapshot.categories(branchId: branchId, type: state.selectedType)
          : null;
      if (req != _reqId || isClosed) return true;
      if (needCategories) {
        _categoriesCached = true;
        _categoriesFor = state.selectedType;
      }
      emit(state.copyWith(
        status: DataFetchStatus.success,
        products: _cards(_rows = paged.items),
        page: paged.currentPage,
        lastPage: paged.lastPage,
        categories: categories,
        servingCached: true,
        cachedAt: meta.syncedAt,
        clearError: true,
      ));
      return true;
    } catch (_) {
      // This already runs inside the network failure path, so anything thrown
      // here — an unreadable database, a payload written by an older build —
      // must not escape and become an unhandled async error on top of it. The
      // caller surfaces the original failure instead.
      return false;
    }
  }

  Future<void> loadMore() async {
    if (state.loadingMore || state.loading || !state.hasMore) return;
    final req = _reqId;
    final branchId = serviceLocator<BranchCubit>().selectedId;
    emit(state.copyWith(loadingMore: true));
    try {
      // Already paging a snapshot: keep paging it. Reaching for the network here
      // would splice live rows into a cached list and page them out of order.
      final paged = state.servingCached && branchId != null
          ? await _snapshot.products(
              branchId: branchId,
              search: _searchParam,
              mainCategoryId: state.selectedCategoryId,
              type: state.selectedType,
              page: state.page + 1,
              perPage: _pageSize,
            )
          : await _repo.products(
              search: _searchParam,
              mainCategoryId: state.selectedCategoryId,
              type: state.selectedType,
              page: state.page + 1,
              perPage: _pageSize,
            );
      if (req != _reqId) return;
      emit(state.copyWith(
        products: _cards(_rows = [..._rows, ...paged.items]),
        page: paged.currentPage,
        lastPage: paged.lastPage,
      ));
    } catch (_) {
      // Keep what we have; the next scroll can retry the same page.
    } finally {
      // Always clear, even for a discarded page, or the guard on entry blocks
      // every later page for the life of the screen.
      if (!isClosed) emit(state.copyWith(loadingMore: false));
    }
  }

  void setSearch(String v) {
    emit(state.copyWith(search: v));
    _searchDebounce?.cancel();
    _searchDebounce = Timer(const Duration(milliseconds: 350), load);
  }

  /// Drop a query left over from an earlier ticket. The search field is a
  /// fresh, empty [TextEditingController] every time New Sale is built, but
  /// this cubit lives for the life of the app — so without this the catalog
  /// came back still filtered by a word nothing on screen was showing.
  void resetSearch() {
    _searchDebounce?.cancel();
    if (state.search.isEmpty) return;
    emit(state.copyWith(search: ''));
    unawaited(load());
  }

  void selectCategory(int? id) {
    if (id == state.selectedCategoryId) return;
    emit(state.copyWith(selectedCategoryId: id, clearCategory: id == null));
    unawaited(load());
  }

  /// Switch the Product/Service filter. Both the product grid and the category
  /// list are re-fetched under the new type, and the category selection resets
  /// (the previous category may not exist for the new type).
  void selectType(String? type) {
    if (type == state.selectedType) return;
    _typeTouched = true;
    _typeInitialised = true;
    unawaited(_storage.setSaleType(type ?? '')); // remember for the next ticket
    _categoriesCached = false; // refetch categories scoped to the new type
    emit(state.copyWith(
        selectedType: type, clearType: type == null, clearCategory: true));
    unawaited(load());
  }

  /// Resolve a scanned barcode — off the device first.
  ///
  /// Scanning is the one interaction a cashier repeats hundreds of times a day,
  /// so a code the offline snapshot already holds is answered from SQLite in a
  /// few milliseconds instead of waiting on a server round trip per beep. The
  /// server is still asked, in the background: its answer is written over the
  /// cached row, and when its price differs from the one just served,
  /// [onPriceChanged] gets both so the caller can correct the line it added.
  ///
  /// A code the snapshot does not hold (a product added since the last sync, or
  /// a till never provisioned) goes to the server as before, and the answer is
  /// cached so the next scan of it is local too. With no snapshot hit and no
  /// server, the error is passed on — "not found" would be a lie.
  Future<Product?> findByBarcode(String code,
      {void Function(Product live, Product served)? onPriceChanged}) async {
    final branchId = serviceLocator<BranchCubit>().selectedId;
    if (branchId != null) {
      Product? local;
      try {
        local = await _snapshot.productByBarcode(branchId: branchId, barcode: code);
      } catch (_) {
        // An unreadable snapshot is no worse than an empty one: ask the server.
      }
      if (local != null) {
        unawaited(_recheckScanned(branchId, code, local, onPriceChanged));
        return local;
      }
    }
    final raw = await _repo.productByBarcodeRaw(code);
    if (raw == null) return null;
    if (branchId != null) unawaited(_cacheScanned(branchId, raw));
    return Product.fromJson(raw);
  }

  /// The background half of a snapshot-served scan. Silent on failure: offline
  /// or refused, the cached answer already stands and the sale itself is where
  /// an expired session surfaces.
  Future<void> _recheckScanned(int branchId, String code, Product served,
      void Function(Product live, Product served)? onPriceChanged) async {
    try {
      final raw = await _repo.productByBarcodeRaw(code);
      if (raw == null) return;
      await _cacheScanned(branchId, raw);
      final live = Product.fromJson(raw);
      if (live.id == served.id && live.mrp != served.mrp) onPriceChanged?.call(live, served);
    } catch (_) {
      // Nothing to do — see above.
    }
  }

  Future<void> _cacheScanned(int branchId, Map<String, dynamic> raw) async {
    try {
      // A weighed label belongs to that one scan, not to the product's cached row.
      await _snapshot.upsertProduct(branchId: branchId, json: Map.of(raw)..remove('weighed'));
    } catch (_) {
      // A cache that will not write must never fail the scan; the next full
      // sync writes the row.
    }
  }

  @override
  Future<void> close() {
    _searchDebounce?.cancel();
    _branchSub?.cancel();
    return super.close();
  }
}
