import 'dart:async';
import 'dart:io' show Platform;

import 'dart:ui' show ImageFilter;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import 'package:invo/shared/utils/components/feedback_sound.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/domain/constants/mobile_permissions.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/domain/helpers/icons.dart';
import 'package:invo/shared/domain/helpers/responsive.dart';
import 'package:invo/shared/domain/models/index.dart';
import 'package:invo/shared/domain/repository/catalog_snapshot_repository.dart';
import 'package:invo/features/admin/logic/day_session_cubit/day_session_cubit.dart';
import 'package:invo/features/auth/logic/auth_cubit/auth_cubit.dart';
import 'package:invo/features/sale/logic/cart_cubit/cart_cubit.dart';
import 'package:invo/features/sale/logic/catalog_cubit/catalog_cubit.dart';
import 'package:invo/features/sale/logic/stylist_cubit/stylist_cubit.dart';
import 'package:invo/features/settings/logic/pos_settings_cubit/pos_settings_cubit.dart';
import 'package:invo/shared/utils/camera_permission.dart';
import 'package:invo/shared/utils/local_storage/local_storage_service.dart';
import 'package:invo/shared/utils/components/app_strings.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/utils/router/day_gate.dart';
import 'package:invo/shared/utils/router/route_observer.dart';
import 'package:invo/shared/utils/router/routes.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';
import 'package:invo/shared/widgets/continuous_scanner_screen.dart';
import 'package:invo/shared/widgets/offline_banner.dart';
import 'package:invo/shared/widgets/offline_image.dart';
import 'package:invo/features/sale/screens/v3/pending_sales_screen.dart';
import 'package:invo/features/sale/widgets/v3/cart_widgets.dart';
import 'package:invo/features/sale/widgets/v3/client_lookup_fields.dart';
import 'package:invo/features/sale/widgets/v3/stylist_sheet.dart';
import 'package:invo/features/sale/widgets/v3/option_picker_sheet.dart';
import 'package:invo/features/sale/widgets/v3/variant_picker_sheet.dart';
import 'package:invo/features/student_card/domain/models/student_card.dart';
import 'package:invo/features/student_card/domain/services/nfc_card_reader.dart';
import 'package:invo/features/student_card/domain/services/student_card_cache.dart';
import 'package:invo/features/student_card/logic/student_card_cubit/student_card_cubit.dart';
import 'package:invo/features/student_card/widgets/tap_card_sheet.dart';
import 'package:invo/shared/widgets/astra_snack.dart';

part 'new_sale_catalog_views.dart';

/// Mobile number the backend's default walk-in customer carries. Treated as
/// "no number given" in the client form so the cashier isn't editing a
/// placeholder — see [_NewSaleScreenState._pickClient].
///
/// TODO: this is tenant data, not code. It belongs in the sale settings the app
/// already syncs from the web (`/settings/sale`), or the API should return an
/// empty mobile for walk-in sales.
const String _walkInPlaceholderMobile = '9633155669';

/// How the catalog renders on the New Sale screen — a full-image tile grid or a
/// compact row list. Persisted per device (LocalStorageService.saleView).
enum _ProductView { grid, list }

class NewSaleScreen extends StatefulWidget {
  const NewSaleScreen({super.key});
  @override
  State<NewSaleScreen> createState() => _NewSaleScreenState();
}

class _NewSaleScreenState extends State<NewSaleScreen> with RouteAware {
  final _searchCtl = TextEditingController();
  final _scrollCtl = ScrollController();

  /// Follows the branch day while the POS is up — see [_watchDay].
  StreamSubscription<AuthState>? _daySub;

  /// The server's answer about a card that was taken from the device's list —
  /// a refusal is said out loud here (the cart has already dropped the student).
  StreamSubscription<StudentCardConfirmation>? _cardConfirmSub;
  late final AppLifecycleListener _lifecycle;

  /// The POS's listener on the shared card reader, registered for as long as
  /// this screen is alive — see [_listenForCards].
  final _cardReader = NfcCardReader();
  bool _cardListening = false;

  /// Bumped by every card tapped on the POS; only the latest tap's answer is
  /// used, so a card tapped while another is still being checked takes over.
  int _posCardSeq = 0;

  /// Grid (image tiles) vs list — restored from the last choice on this device.
  _ProductView _view = serviceLocator<LocalStorageService>().saleView == 'list'
      ? _ProductView.list
      : _ProductView.grid;

  @override
  void initState() {
    super.initState();
    _scrollCtl.addListener(_onScroll);
    _watchDay();
    HardwareKeyboard.instance.addHandler(_onHardwareKey);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      _checkDay();
      final cat = context.read<CatalogCubit>();
      // The search field is rebuilt empty with this screen, but the cubit is
      // app-wide: clear its query first so a fresh open never lists yesterday's
      // search behind a blank box. No-op (and no extra fetch) on a first open.
      cat.resetSearch();
      cat.loadIfNeeded();
      // Warm the stylist list so the STAFF selector can show the assigned
      // staff's photo (e.g. when editing a sale) without opening the picker.
      final stylistsReady = context.read<StylistCubit>().loadIfNeeded();
      // Default stylist = logged-in user.
      final user = context.read<AuthCubit>().user;
      final cart = context.read<CartCubit>();
      // An edit emptied and then left has nothing to resume — leaving with no
      // lines asks no discard question, so nothing else ends it.
      if (cart.isEmpty && (cart.isEditing || cart.state.isEditingPending)) cart.clear();
      // Pull the latest sale settings (Settings → Sale Configuration) so the
      // default quantity, tip availability and default Product/Service filter
      // reflect the current web setting; then preselect that type on the catalog.
      final logoBefore = serviceLocator<LocalStorageService>().companyLogoUrl;
      cart.syncSaleSettings().then((_) {
        if (!mounted) return;
        cat.applyDefaultType();
        // A product order changed on the web refetches in the new order.
        cat.loadIfNeeded();
        // A first sync (or a new upload on the web) brings the logo that
        // photo-less tiles wear — repaint so they pick it up now.
        if (serviceLocator<LocalStorageService>().companyLogoUrl != logoBefore) setState(() {});
        // School mode may only just have come on with the synced settings.
        _warmCardList();
        unawaited(_listenForCards());
      });
      // Preselect the staff (skipped while editing, where the ticket already
      // carries its own stylist). Without the change-employee permission
      // (StylistCubit.canChoose) the staff is always the signed-in user — a
      // colleague left on the ticket by whoever used a shared till last must
      // not carry over.
      final selfOnly = !context.read<StylistCubit>().canChoose;
      final notSelf = user != null && cart.stylistId != int.tryParse(user.id);
      final editing = cart.isEditing || cart.state.isEditingPending;
      if (cart.stylistName.isEmpty || (selfOnly && !editing && notSelf)) {
        _preselectStylist(user, selfOnly: selfOnly, stylistsReady: stylistsReady);
      }
      // Prompt for the client up front so the ticket starts with who's in the
      // chair. Only on a fresh ticket (still the default Walk-in, no items), and
      // only where the till asked for it — Settings → New Sale. A counter
      // serving a queue dismisses this form on every sale.
      if (context.read<PosSettingsCubit>().askClientOnNewSale &&
          cart.customerName == AppStrings.walkInCustomer &&
          cart.isEmpty) {
        _pickClient();
      } else {
        unawaited(_listenForCards());
      }
      _warmCardList();
    });
    _cardConfirmSub = _cardCache?.confirmations.listen((c) {
      final error = c.error;
      if (error == null) return;
      FeedbackSound.cardRefused();
      if (mounted) AstraSnack.error(context, error);
    });
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final route = ModalRoute.of(context);
    if (route is PageRoute) routeObserver.subscribe(this, route);
  }

  @override
  void dispose() {
    routeObserver.unsubscribe(this);
    HardwareKeyboard.instance.removeHandler(_onHardwareKey);
    unawaited(_stopListeningForCards());
    _cardConfirmSub?.cancel();
    _daySub?.cancel();
    _lifecycle.dispose();
    _searchCtl.dispose();
    _scrollCtl.dispose();
    super.dispose();
  }

  // ─── Day gate ──────────────────────────────────────────────────────────────

  /// The router only lets New Sale open on a day the cached user says is open
  /// ([DayGate]). That copy can be stale — the day opened for the default
  /// branch at sign-in, or closed since from the web or another till — so the
  /// POS asks the server on the way in and whenever the app comes back to the
  /// foreground, and leaves for the gate if the day turns out to be closed.
  void _watchDay() {
    final auth = context.read<AuthCubit>();
    var open = auth.user?.dayOpen ?? false;
    _daySub = auth.stream.listen((s) {
      final was = open;
      open = s.user?.dayOpen ?? false;
      if (was && !open && s.status == AuthStatus.signedIn) _leaveClosedDay();
    });
    _lifecycle = AppLifecycleListener(onResume: _checkDay);
  }

  void _checkDay() {
    if (mounted) unawaited(context.read<DaySessionCubit>().refresh(statusOnly: true));
  }

  /// A page pushed over the POS came off — the day may have closed (or the
  /// branch changed) while it was covered, when leaving was not this screen's
  /// call to make.
  @override
  void didPopNext() {
    unawaited(_listenForCards());
    _warmCardList();
    final auth = context.read<AuthCubit>();
    if (auth.status == AuthStatus.signedIn && !(auth.user?.dayOpen ?? false)) _leaveClosedDay();
  }

  /// Hands over to the gate. The ticket stays in the cart for when the day is
  /// open again. Only from the top of the stack: navigating from under the cart
  /// or Review & Pay would yank the page the cashier is actually looking at.
  void _leaveClosedDay() {
    if (!mounted || ModalRoute.of(context)?.isCurrent != true) return;
    DayGate.toSale(context);
  }

  /// Add [product] to the ticket, warning when the cached catalog says there is
  /// none left.
  ///
  /// Only a warning, never a block. Offline the figure is as of the last
  /// snapshot less whatever queued sales have taken, so it is an estimate — and
  /// refusing a sale on an estimate, with the customer standing there, is worse
  /// than the server refusing it later. Services have no stock to check.
  ///
  /// A size / colour family card first asks which one (see [pickVariant]), and
  /// an item with option groups asks its base, flavour, add-ons… (see [pickOptions]).
  void _addToCart(Product product, {List<OptionPick>? options}) {
    if (product.isFamily) {
      unawaited(_pickVariantAndAdd(product));
      return;
    }
    if (options == null && product.hasOptions) {
      unawaited(_pickOptionsAndAdd(product));
      return;
    }
    final cart = context.read<CartCubit>();
    final cat = context.read<CatalogCubit>();
    final onTicket = cart.lines
        .where((l) => l.productId == product.id)
        .fold<double>(0, (sum, l) => sum + l.qty);
    cart.add(product, options: options ?? const []);
    if (!cat.state.servingCached || product.isService) return;
    if (product.totalStock > onTicket) return;
    AstraSnack.show(context, '${product.name} may be out of stock — the catalog is offline');
  }

  Future<void> _pickVariantAndAdd(Product family) async {
    final variant = await pickVariant(context, family);
    if (variant == null || !mounted) return;
    _addToCart(variant);
  }

  Future<void> _pickOptionsAndAdd(Product product) async {
    final picks = await pickOptions(context, product);
    if (picks == null || !mounted) return;
    _addToCart(product, options: picks);
  }

  /// Infinite scroll: pull the next page in once the user nears the bottom.
  void _onScroll() {
    if (!_scrollCtl.hasClients) return;
    final pos = _scrollCtl.position;
    if (pos.pixels >= pos.maxScrollExtent - 600) {
      context.read<CatalogCubit>().loadMore();
    }
  }

  /// Confirms discarding the ticket when it isn't empty, clearing it on
  /// confirmation. Returns whether it's safe to leave the screen. A ticket with
  /// no lines asks nothing but is still cleared, so a client picked on it goes
  /// back to Walk-in rather than greeting the next sale.
  Future<bool> _confirmDiscard() async {
    final cart = context.read<CartCubit>();
    if (cart.isEmpty) {
      cart.clear();
      return true;
    }
    final discard = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Discard this sale?'),
        content: const Text('The current ticket will be cleared.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Keep')),
          TextButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Discard')),
        ],
      ),
    );
    if (discard != true) return false;
    cart.clear();
    return true;
  }

  /// Back chevron: confirm if there are items, then retrace the stack — pop
  /// back to whatever pushed New Sale (dashboard, sales list, …) when there's
  /// one, otherwise land on the dashboard so the button is never a dead-end.
  Future<void> _close() async {
    unawaited(HapticFeedback.selectionClick());
    if (!await _confirmDiscard()) return;
    if (!mounted) return;
    if (context.canPop()) {
      context.pop();
    } else {
      context.go(Routes.home);
    }
  }

  /// The X: confirm if there are items, then always leave to the dashboard —
  /// unlike the back chevron, it never just pops to wherever New Sale was
  /// pushed from.
  Future<void> _closeToDashboard() async {
    unawaited(HapticFeedback.selectionClick());
    if (!await _confirmDiscard()) return;
    if (!mounted) return;
    context.go(Routes.home);
  }

  @override
  Widget build(BuildContext context) {
    final tablet = context.isTablet;
    final p = context.astra;
    // Flat "Clean Boutique" surface — a calm near-white (the preset canvas
    // lifted toward white in light, canvas as-is in dark) rather than the
    // app-wide aurora, so the product photos read on a clean ground.
    final surface = p.isDark ? p.canvas : Color.lerp(p.canvas, Colors.white, 0.5)!;

    // Scoped rather than one `context.watch` per cubit at the top: paging the
    // catalog appends 20 products and would otherwise rebuild the cart header
    // and bar, and editing the ticket would rebuild the whole product grid.
    Widget cartPart(Widget Function(CartCubit) build) =>
        BlocBuilder<CartCubit, CartState>(builder: (context, _) => build(context.read<CartCubit>()));

    // Tablet: two panes that each carry their own head, and no band across the
    // top of the window. The phone header stretched over ~1200pt put the title
    // and the client selector in a sea of empty space and pushed the first row
    // of products past halfway down the screen, so on a tablet the catalog
    // column keeps only the controls that filter it and everything about the
    // ticket — title, sale day, client, staff, lines, total — moves into the
    // rail on the right, where it is all one subject.
    if (tablet) {
      return Scaffold(
        backgroundColor: surface,
        body: SafeArea(
          top: false,
          bottom: false,
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Expanded(
                child: BlocBuilder<CatalogCubit, CatalogState>(
                  builder: (context, _) {
                    final cat = context.read<CatalogCubit>();
                    return Column(
                      children: [
                        _tabletToolbar(cat),
                        const Padding(
                          padding: EdgeInsets.fromLTRB(14, 0, 14, 2),
                          child: _CachedCatalogNotice(),
                        ),
                        _pinnedCategories(cat, tablet: true),
                        Expanded(child: _body(cat, tablet: true)),
                      ],
                    );
                  },
                ),
              ),
              cartPart(_tabletCartPanel),
            ],
          ),
        ),
      );
    }

    return Scaffold(
      backgroundColor: surface,
      body: Column(
        children: [
          cartPart(_header),
          Expanded(
            child: BlocBuilder<CatalogCubit, CatalogState>(
              builder: (context, _) {
                final cat = context.read<CatalogCubit>();
                return Column(
                  children: [
                    _phoneToolbar(cat),
                    Expanded(child: _body(cat)),
                  ],
                );
              },
            ),
          ),
        ],
      ),
      // The phone keeps its floating cart bar; the tablet rail is always there.
      bottomNavigationBar: cartPart((cart) => cart.isEmpty
          ? const SizedBox.shrink()
          : SafeArea(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(14, 0, 14, 12),
                child: _cartBar(cart),
              ),
            )),
    );
  }

  // ─── Header (Atelier — light editorial, token-driven) ──────────────────────

  /// A subtle recessed fill for the search field + segmented control. Neutral so
  /// it reads the same on every preset (light or dark) rather than picking up a
  /// brand tint.
  Color get _soft {
    final p = context.astra;
    return p.isDark
        ? Colors.white.withValues(alpha: 0.06)
        : Colors.black.withValues(alpha: 0.04);
  }

  /// Title, sale day and the two ghost buttons on one line, then the joined
  /// Client / Staff selector.
  ///
  /// The title used to be centred with the day pill on a line of its own, which
  /// spent a whole row on a pill and left the space either side of the title
  /// empty. Left-aligning it puts both on one line and gives the catalog the
  /// row back — the same move the tablet rail makes.
  Widget _header(CartCubit cart) {
    final p = context.astra;
    return SafeArea(
      bottom: false,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(11, 6, 14, 8),
        child: Column(
          children: [
            Row(
              children: [
                _ghostBtn(Icons.chevron_left, _close, size: 38),
                Text(cart.isEditing ? 'Edit Sale' : 'New Sale', style: serif(size: 21, color: p.ink)),
                const SizedBox(width: 9),
                const Expanded(
                  child: FittedBox(
                    fit: BoxFit.scaleDown,
                    alignment: Alignment.centerLeft,
                    child: _SessionDateLine(compact: true),
                  ),
                ),
                const SizedBox(width: 6),
                const PendingSalesBadge(),
                const SizedBox(width: 2),
                _closeBtn(38),
              ],
            ),
            const SizedBox(height: 11),
            _whoRow(cart),
            _preOrderBanner(cart),
            const _CachedCatalogNotice(),
          ],
        ),
      ),
    );
  }

  /// Borderless header icon button (back / close).
  Widget _ghostBtn(IconData icon, VoidCallback onTap, {double size = 42}) {
    final p = context.astra;
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () {
        HapticFeedback.selectionClick();
        onTap();
      },
      child: SizedBox(
        width: size,
        height: size,
        child: Icon(icon, size: size * 0.55, color: p.textSecondary),
      ),
    );
  }

  /// The X: a soft tinted circle rather than a bare ghost icon, so it reads
  /// as the one control that leaves the ticket entirely, not just another
  /// header glyph.
  Widget _closeBtn(double size) {
    final p = context.astra;
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () {
        HapticFeedback.selectionClick();
        _closeToDashboard();
      },
      child: Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          color: p.primary.withValues(alpha: 0.1),
          border: Border.all(color: p.primary.withValues(alpha: 0.25)),
        ),
        child: Icon(Icons.close, size: size * 0.5, color: p.primary),
      ),
    );
  }

  /// Joined Client | Staff selector — one rounded card split by a hairline, each
  /// half a tappable segment with a gold micro-label and circular avatar.
  Widget _whoRow(CartCubit cart) {
    final p = context.astra;
    return Container(
      decoration: BoxDecoration(
        color: p.card,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: p.hairline),
        boxShadow: context.astraTheme.softShadow,
      ),
      child: Row(
        children: [
          Expanded(child: _clientSeg(cart)),
          Container(width: 1, height: 46, color: p.hairline),
          Expanded(
            child: _whoSeg(
              Icons.brush,
              'STAFF',
              cart.stylistName.isEmpty ? 'Me' : cart.stylistName,
              _pickStylist,
              avatarUrl: _staffAvatarUrl(cart),
              avatarHeaders: context.read<AuthCubit>().config.assetHeaders,
              locked: !context.read<StylistCubit>().canChoose,
            ),
          ),
        ],
      ),
    );
  }

  /// The client half of the selector. A tapped student card shows the student
  /// and what the card can spend, so the cashier sees it before charging.
  Widget _clientSeg(CartCubit cart, {bool dense = false}) {
    final student = cart.student;
    if (student == null) return _whoSeg(Icons.person_outline, 'CLIENT', cart.customerName, _pickClient, dense: dense);
    return _whoSeg(Icons.school_outlined, 'STUDENT · ${Money.of(student.available)}', student.name, _pickClient,
        avatarUrl: student.imageUrl, avatarHeaders: context.read<AuthCubit>().config.assetHeaders, dense: dense);
  }

  /// Tap a student card: the student becomes the client and the card pays. A
  /// pre-order the parent set up for today goes straight into the cart; the
  /// cashier still checks it before charging.
  /// [uid] is a card the Client sheet already read; back returns to that sheet.
  Future<void> _tapStudentCard({String? uid}) async {
    final card = await showTapCardSheet(context, uid: uid, onBack: _pickClient);
    if (card == null || !mounted) return;
    _useStudentCard(card);
  }

  void _useStudentCard(StudentCard card) {
    final order = context.read<CartCubit>().tapStudentCard(card);
    if (order != null) {
      AstraSnack.success(context, '${card.name} · pre-order added (${order.count} ${order.count == 1 ? 'item' : 'items'})');
      return;
    }
    AstraSnack.success(context, '${card.name} · card ready', duration: const Duration(milliseconds: 1200));
  }

  // ─── Card reader on the POS itself ─────────────────────────────────────────

  /// Whether this till takes student cards at all. Android only, as on the
  /// Client sheet: on iOS a read session raises the system NFC sheet, which
  /// would cover the POS the whole time it is open.
  bool get _posTakesCards => Platform.isAndroid && _tillTakesCards;

  bool get _tillTakesCards =>
      context.read<CartCubit>().schoolEnabled &&
      context.read<AuthCubit>().hasPermission(PermissionSlug.studentCardAssign);

  /// Keep the device's card list current, so a tap is answered from memory.
  /// Cheap to call often: it refetches only once the list is [StudentCardCache.maxAge] old.
  void _warmCardList() {
    if (mounted && _tillTakesCards) unawaited(_cardCache?.refresh());
  }

  StudentCardCache? get _cardCache =>
      serviceLocator.isRegistered<StudentCardCache>() ? serviceLocator<StudentCardCache>() : null;

  /// Listen for a card for as long as the POS is alive, so a tap anywhere on it
  /// finds the customer — no Client sheet, no tap sheet — and Android never
  /// gets the tap to open its own "New tag collected" screen.
  ///
  /// The reader is shared ([NfcCardReader]): a sheet that listens itself (the
  /// Client sheet, the tap sheet) goes on top while it is open and hands back
  /// when it closes, so the POS never has to stop and restart around it.
  /// Idempotent; called on open, after the settings sync and on coming back.
  Future<void> _listenForCards() async {
    if (!mounted || _cardListening || !_posTakesCards) return;
    _cardListening = true;
    // Underneath: the POS registers after its settings sync, by which time the
    // Client sheet (opened on a fresh ticket) may already be listening — on top,
    // the POS would take that sheet's taps and drop them as "not current".
    await _cardReader.start(
      onUid: (raw) => unawaited(_onPosCardTap(raw)),
      underneath: true,
      accepts: () => mounted && ModalRoute.of(context)?.isCurrent == true,
    );
  }

  Future<void> _stopListeningForCards() async {
    if (!_cardListening) return;
    _cardListening = false;
    await _cardReader.stop();
  }

  /// A card tapped on the POS: find that student and make them the customer.
  /// Only acted on while the POS is what the cashier is looking at — with a
  /// page pushed on top, or a sheet that does not read cards itself, the tap
  /// is swallowed rather than changing the ticket out of sight.
  Future<void> _onPosCardTap(String raw) async {
    final uid = NfcCardReader.normalize(raw);
    if (uid.isEmpty || !mounted) return;
    if (ModalRoute.of(context)?.isCurrent != true) return;
    // The same card again is already the customer — say so, or the beep with
    // nothing happening reads as a failed read.
    final current = context.read<CartCubit>().student;
    if (current != null && NfcCardReader.normalize(current.cardUid) == uid) {
      AstraSnack.success(context, '${current.name} · already on this sale', duration: const Duration(milliseconds: 1200));
      return;
    }
    final seq = ++_posCardSeq;
    unawaited(HapticFeedback.mediumImpact());
    final lookup = serviceLocator<StudentCardCubit>();
    try {
      final card = await lookup.lookup(uid);
      // A newer tap took over while this one was being checked.
      if (!mounted || seq != _posCardSeq) return;
      if (card == null) {
        FeedbackSound.cardRefused();
        AstraSnack.error(context, lookup.state.errorMessage ?? 'This card is not linked to a student.');
        return;
      }
      _useStudentCard(card);
    } finally {
      unawaited(lookup.close());
    }
  }

  /// The parent's pre-order on the ticket — why these items are here, the
  /// parent's note for the canteen, and a one-tap way to take them off.
  Widget _preOrderBanner(CartCubit cart) {
    final order = cart.preOrder;
    if (order == null) return const SizedBox.shrink();
    final p = context.astra;
    return Padding(
      padding: const EdgeInsets.only(top: 8),
      child: Container(
        padding: const EdgeInsets.fromLTRB(12, 8, 4, 8),
        decoration: BoxDecoration(
          color: p.primary.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: p.primary.withValues(alpha: 0.25)),
        ),
        child: Row(
          children: [
            Icon(Icons.restaurant_menu, size: 18, color: p.primary),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(order.isWeekly ? 'WEEKLY PRE-ORDER FROM PARENT' : 'PRE-ORDER FROM PARENT',
                      style: ui(size: 9.5, weight: FontWeight.w800, color: p.primary, letterSpacing: 0.8)),
                  const SizedBox(height: 2),
                  Text(order.summary, maxLines: 2, overflow: TextOverflow.ellipsis, style: ui(size: 12.5, weight: FontWeight.w700, color: p.ink)),
                  if (order.note.isNotEmpty)
                    Text('Note: ${order.note}', maxLines: 2, overflow: TextOverflow.ellipsis,
                        style: ui(size: 11.5, weight: FontWeight.w600, color: p.textSecondary)),
                  if (order.missing > 0)
                    Text('${order.missing} ordered ${order.missing == 1 ? 'item is' : 'items are'} no longer sold',
                        style: ui(size: 11.5, weight: FontWeight.w600, color: AstraPalette.danger)),
                ],
              ),
            ),
            TextButton(onPressed: cart.removePreOrder, child: const Text('Remove')),
          ],
        ),
      ),
    );
  }

  /// One half of the joined selector — circular avatar (staff photo when set),
  /// gold micro-label, value and a chevron.
  /// [locked] shows the value read-only — no tap, a lock in place of the
  /// chevron — for a selector the signed-in user isn't allowed to change.
  /// [dense] (the tablet rail) shrinks the avatar and padding so the ticket
  /// lines below get the height.
  Widget _whoSeg(IconData icon, String label, String value, VoidCallback onTap,
      {String? avatarUrl, Map<String, String>? avatarHeaders, bool locked = false, bool dense = false}) {
    final p = context.astra;
    final avatar = dense ? 32.0 : 38.0;
    final fallback = Container(
      width: avatar,
      height: avatar,
      decoration: BoxDecoration(shape: BoxShape.circle, color: p.tint),
      child: Icon(icon, size: dense ? 15 : 17, color: p.primary),
    );
    final leading = (avatarUrl != null && avatarUrl.startsWith('http'))
        ? ClipOval(
            child: Image(
              image: OfflineImage.provider(
                avatarUrl,
                headers: avatarHeaders,
                cacheWidth: decodeWidthFor(context, avatar),
              ),
              width: avatar,
              height: avatar,
              fit: BoxFit.cover,
              gaplessPlayback: true,
              errorBuilder: (_, __, ___) => fallback,
            ),
          )
        : fallback;
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: locked
          ? null
          : () {
              HapticFeedback.selectionClick();
              onTap();
            },
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: dense ? 12 : 13, vertical: dense ? 8 : 12),
        child: Row(
          children: [
            leading,
            SizedBox(width: dense ? 10 : 11),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(label, style: ui(size: 9.5, weight: FontWeight.w800, color: p.goldText, letterSpacing: 1.5)),
                  const SizedBox(height: 1),
                  Text(value,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: ui(size: 14, weight: FontWeight.w700, color: p.ink)),
                ],
              ),
            ),
            Icon(locked ? Icons.lock_outline : Icons.keyboard_arrow_down, color: p.textMuted, size: locked ? 14 : 16),
          ],
        ),
      ),
    );
  }

  /// The catalog column's own chrome: search, scanner, type filter and the
  /// grid/list switch, on one line when there is room for it.
  ///
  /// This is all the tablet keeps at the top of the catalog — everything else
  /// the phone header carries belongs to the ticket, and lives in the rail.
  Widget _tabletToolbar(CatalogCubit cat) => Padding(
        padding: EdgeInsets.fromLTRB(14, 8 + MediaQuery.viewPaddingOf(context).top, 14, 4),
        child: LayoutBuilder(
          builder: (context, c) {
            // Under ~660pt (a small tablet in portrait, beside the rail) the
            // four controls can't share a line without the search field
            // shrinking to a slot, so the filters drop to their own row.
            if (c.maxWidth < 660) {
              return Column(
                children: [
                  _searchRow(cat, height: 46),
                  const SizedBox(height: 10),
                  _typeFilterRow(cat),
                ],
              );
            }
            return Row(
              children: [
                Expanded(child: _searchRow(cat, height: 46)),
                const SizedBox(width: 10),
                _typeSegmented(cat, compact: true),
                const SizedBox(width: 8),
                _viewToggle(),
              ],
            );
          },
        ),
      );

  /// Client and staff stacked in one card — the rail is too narrow for the
  /// phone's side-by-side pair, where each half would ellipsis away the name it
  /// exists to show.
  Widget _whoStack(CartCubit cart) {
    final p = context.astra;
    return Container(
      decoration: BoxDecoration(
        color: p.card,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: p.hairline),
        boxShadow: context.astraTheme.softShadow,
      ),
      child: Column(
        children: [
          _clientSeg(cart, dense: true),
          Container(height: 1, color: p.hairline),
          _whoSeg(
            Icons.brush,
            'STAFF',
            cart.stylistName.isEmpty ? 'Me' : cart.stylistName,
            _pickStylist,
            avatarUrl: _staffAvatarUrl(cart),
            avatarHeaders: context.read<AuthCubit>().config.assetHeaders,
            locked: !context.read<StylistCubit>().canChoose,
            dense: true,
          ),
        ],
      ),
    );
  }

  /// The ticket rail — the whole sale in one column: what screen this is, which
  /// day it books into, who it is for, what is on it and what it comes to.
  ///
  /// Width tracks the window so a 13" landscape gives the lines room to breathe
  /// without a small tablet in portrait handing the rail half its screen.
  /// Landscape takes a bigger share: the catalog has width to spare there, and
  /// the rail — short on a landscape till — makes up in width what it lacks in
  /// height.
  Widget _tabletCartPanel(CartCubit cart) {
    final p = context.astra;
    final screen = MediaQuery.sizeOf(context);
    final railW = screen.width > screen.height
        ? (screen.width * 0.36).clamp(340.0, 460.0)
        : (screen.width * 0.32).clamp(320.0, 430.0);
    // The keyboard (order discount, catalog search) leaves a landscape till
    // ~300pt — less than the rail's head, client card and total need, so the
    // rail overflowed. While it is up the rail scrolls instead, anchored at its
    // foot so the field being typed and the total stay in view, and the lines
    // hug their rows rather than fill the height.
    final keyboardUp = MediaQuery.viewInsetsOf(context).bottom > 0;
    return Container(
      width: railW,
      // Docked, not floating: the rail runs to the right and bottom edges of the
      // window so the total is at the foot of the screen instead of above a band
      // of empty canvas. Only the left corners are rounded — that edge is the
      // one that meets the catalog.
      padding: EdgeInsets.fromLTRB(
        14,
        10 + MediaQuery.viewPaddingOf(context).top,
        14,
        6 + MediaQuery.viewPaddingOf(context).bottom,
      ),
      decoration: BoxDecoration(
        color: p.sheet,
        borderRadius: const BorderRadius.horizontal(left: Radius.circular(26)),
        border: Border(left: BorderSide(color: p.hairline)),
      ),
      child: LayoutBuilder(
        builder: (context, box) => SingleChildScrollView(
          reverse: true,
          physics: keyboardUp ? null : const NeverScrollableScrollPhysics(),
          child: ConstrainedBox(
            constraints: keyboardUp
                ? BoxConstraints(minHeight: box.maxHeight)
                : BoxConstraints.tightFor(height: box.maxHeight),
            child: _tabletRailColumn(cart, railW, keyboardUp),
          ),
        ),
      ),
    );
  }

  Widget _tabletRailColumn(CartCubit cart, double railW, bool keyboardUp) {
    final p = context.astra;
    return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Text(cart.isEditing ? 'Edit Sale' : 'New Sale',
                  maxLines: 1, overflow: TextOverflow.ellipsis, style: serif(size: 21, color: p.ink)),
              const SizedBox(width: 10),
              const Expanded(
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: Alignment.centerLeft,
                  child: _SessionDateLine(compact: true),
                ),
              ),
              const SizedBox(width: 6),
              const PendingSalesBadge(),
              const SizedBox(width: 2),
              _closeBtn(34),
            ],
          ),
          const SizedBox(height: 10),
          _whoStack(cart),
          _preOrderBanner(cart),
          const SizedBox(height: 12),
          Row(
            children: [
              Icon(Icons.shopping_bag_outlined, size: 16, color: p.primary),
              const SizedBox(width: 8),
              Expanded(
                child: Text('Current ticket',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: ui(size: 12, weight: FontWeight.w800, color: p.ink, letterSpacing: 0.5)),
              ),
              Text('${cart.count} ${cart.count == 1 ? 'item' : 'items'}',
                  style: ui(size: 11.5, weight: FontWeight.w700, color: p.textMuted)),
            ],
          ),
          const SizedBox(height: 8),
          // One card of slim rows, the way a ticket reads, rather than a card
          // per line — on the till's short landscape rail the cards fit two.
          // The card hugs its lines and scrolls once they outgrow the rail.
          // Flex 0 under the keyboard, where the rail scrolls and has no height
          // to fill; one Flexible either way so the total below keeps its state
          // (and the discount field its focus) when the keyboard comes and goes.
          Flexible(
            flex: keyboardUp ? 0 : 1,
            fit: FlexFit.tight,
            child: cart.isEmpty
                ? EmptyState(
                    icon: Icons.add_shopping_cart,
                    title: 'No items yet',
                    message: 'Tap a service to add it.',
                  )
                : Align(
                    alignment: Alignment.topCenter,
                    child: Container(
                      decoration: BoxDecoration(
                        color: p.card,
                        borderRadius: BorderRadius.circular(16),
                        border: Border.all(color: p.hairline),
                      ),
                      clipBehavior: Clip.antiAlias,
                      child: ListView.builder(
                        shrinkWrap: true,
                        padding: const EdgeInsets.symmetric(horizontal: 12),
                        itemCount: cart.lines.length,
                        itemBuilder: (context, i) => cartLineRow(context, cart.lines[i],
                            thumb: railW >= 370, divider: i < cart.lines.length - 1),
                      ),
                    ),
                  ),
          ),
          // The discount and the total are pinned to the foot of the rail rather
          // than riding the end of the line list: on the phone you scroll to the
          // bottom to pay, but here the total is always on screen, and a discount
          // parked below the fold is a discount nobody applies. It also closes
          // the gap that was left under the Charge card.
          if (!cart.isEmpty) ...[
            const SizedBox(height: 10),
            cartSummaryCard(context, cart, onCharge: () => context.push(Routes.review), withDiscount: true, compact: true),
          ],
        ],
    );
  }

  /// The phone's catalog head — search, type filter and the category rail —
  /// held above the scroll view rather than riding the top of it. They used to
  /// be the first slivers in the list, so a couple of rows in they were gone
  /// and switching category or typing a code cost a scroll back to the top.
  ///
  /// The tablet keeps its own toolbar and only pins the rail; both end at the
  /// same hairline.
  Widget _phoneToolbar(CatalogCubit cat) => Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
            child: Column(
              children: [
                _searchRow(cat),
                const SizedBox(height: 16),
                _typeFilterRow(cat),
              ],
            ),
          ),
          _pinnedCategories(cat),
        ],
      );

  /// Category rail plus the hairline that marks where the fixed head stops and
  /// the products start scrolling under it.
  Widget _pinnedCategories(CatalogCubit cat, {bool tablet = false}) => Column(
        children: [
          Padding(
            padding: EdgeInsets.only(top: tablet ? 6 : 14, bottom: 10),
            child: _categoryChips(cat, tablet: tablet),
          ),
          Container(height: 1, color: context.astra.hairline),
        ],
      );

  Widget _body(CatalogCubit cat, {bool tablet = false}) {
    // Full-screen states only apply before anything has loaded; once products
    // exist we keep them on screen while a search/filter reloads in place.
    if (cat.loading && cat.isEmpty) {
      return const Center(child: CircularProgressIndicator());
    }
    if (cat.error != null && cat.isEmpty) {
      return EmptyState(
        icon: Icons.wifi_off,
        title: 'Couldn’t load services',
        message: cat.error,
        action: AstraButton(label: 'Retry', icon: Icons.refresh, expand: false, onTap: cat.load),
      );
    }
    return RefreshIndicator(
      onRefresh: cat.load,
      child: CustomScrollView(
        controller: _scrollCtl,
        keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
        slivers: [
          if (cat.isEmpty)
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.only(top: 60),
                child: EmptyState(
                    icon: Icons.search_off,
                    title: 'No services found',
                    message: 'Try another search or category.'),
              ),
            )
          else if (_view == _ProductView.grid)
            // Watched, so changing the density in Settings reflows the catalog
            // without the till having to leave and come back.
            _productGrid(cat, context.watch<PosSettingsCubit>().gridColumns, tablet: tablet)
          else
            _productList(cat, tablet: tablet),
          SliverToBoxAdapter(child: _footer(cat, tablet: tablet)),
        ],
      ),
    );
  }

  void _setView(_ProductView mode) {
    if (_view == mode) return;
    HapticFeedback.selectionClick();
    setState(() => _view = mode);
    serviceLocator<LocalStorageService>()
        .setSaleView(mode == _ProductView.list ? 'list' : 'grid');
  }

  /// Bottom of the list: a spinner while the next page loads, otherwise just
  /// breathing room so the floating cart bar never covers the last row.
  Widget _footer(CatalogCubit cat, {bool tablet = false}) {
    if (cat.loadingMore) {
      return const Padding(
        padding: EdgeInsets.symmetric(vertical: 22),
        child: Center(
          child: SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.4)),
        ),
      );
    }
    // Room for the phone's floating cart bar; on a tablet the rail sits beside
    // the grid and covers nothing, so the last row only needs breathing room —
    // plus whatever the home indicator takes, since the column runs to the edge.
    return SizedBox(height: tablet ? 24 + MediaQuery.viewPaddingOf(context).bottom : 120);
  }

  String _metaLine(Product s) => [
        if (s.isFamily) '${s.variants.length} items'
        else ...[
          s.code,
          s.variantLabel,
        ],
        if (s.duration.isNotEmpty && s.duration != '0') '${s.duration} min',
      ].where((e) => e.isNotEmpty).join(' · ');

  Widget _cartBar(CartCubit cart) {
    final p = context.astra;
    return GestureDetector(
      onTap: () {
        HapticFeedback.selectionClick();
        context.push(Routes.cart);
      },
      child: ClipRRect(
        borderRadius: BorderRadius.circular(22),
        child: BackdropFilter(
          filter: ImageFilter.blur(sigmaX: 18, sigmaY: 18),
          child: Container(
            margin: const EdgeInsets.symmetric(horizontal: 2),
            padding: const EdgeInsets.fromLTRB(13, 13, 15, 13),
            decoration: BoxDecoration(
              gradient: LinearGradient(colors: [
                p.primaryDark.withValues(alpha: 0.74),
                Color.lerp(p.primaryDark, Colors.black, 0.25)!.withValues(alpha: 0.8),
              ]),
              borderRadius: BorderRadius.circular(22),
              border: Border.all(color: p.accent.withValues(alpha: 0.3)),
              boxShadow: [BoxShadow(color: Colors.black.withValues(alpha: 0.3), blurRadius: 30, offset: const Offset(0, 14))],
            ),
            child: Row(
          children: [
            Stack(
              clipBehavior: Clip.none,
              children: [
                Container(
                  width: 42,
                  height: 42,
                  decoration: BoxDecoration(
                    color: Colors.white.withValues(alpha: 0.12),
                    borderRadius: BorderRadius.circular(13),
                  ),
                  child: Icon(Icons.shopping_bag_outlined, color: p.accent, size: 18),
                ),
                Positioned(
                  top: -6,
                  right: -6,
                  child: Container(
                    padding: const EdgeInsets.all(4),
                    constraints: const BoxConstraints(minWidth: 20, minHeight: 20),
                    decoration: BoxDecoration(gradient: p.accentGradient, shape: BoxShape.circle),
                    alignment: Alignment.center,
                    child: Text('${cart.count}',
                        style: ui(size: 10.5, weight: FontWeight.w800, color: p.primaryDark)),
                  ),
                ),
              ],
            ),
            const SizedBox(width: 13),
            Expanded(
              child: Column(
                // bottomNavigationBar gives a loose (full-screen) height; without
                // .min the column would expand and balloon the whole bar.
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('${cart.count} ${cart.count == 1 ? 'service' : 'services'} · Total',
                      style: ui(size: 10.5, weight: FontWeight.w600, color: Colors.white70)),
                  Text(Money.of(cart.total), style: serif(size: 21, color: Colors.white)),
                ],
              ),
            ),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 12),
              decoration: BoxDecoration(gradient: p.accentGradient, borderRadius: BorderRadius.circular(14)),
              child: Row(
                children: [
                  Text('View Cart', style: ui(size: 13.5, weight: FontWeight.w800, color: p.primaryDark)),
                  const SizedBox(width: 7),
                  Icon(Icons.arrow_forward, size: 15, color: p.primaryDark),
                ],
              ),
            ),
          ],
        ),
          ),
        ),
      ),
    );
  }

  /// Fresh-ticket staff: the signed-in user when they are on the staff list;
  /// otherwise the last employee picked on this device; otherwise the
  /// signed-in user anyway. The user goes on at once so the selector never
  /// shows blank, then is swapped for the remembered employee only once the
  /// loaded staff list proves the user isn't assignable staff.
  Future<void> _preselectStylist(ApiUser? user,
      {required bool selfOnly, required Future<void> stylistsReady}) async {
    final cart = context.read<CartCubit>();
    final stylists = context.read<StylistCubit>();
    final selfId = user == null ? null : int.tryParse(user.id);
    if (user != null) cart.setStylist(selfId, user.name);
    if (selfOnly) return;
    if (user != null) {
      await stylistsReady;
      if (!mounted || !stylists.state.loaded || cart.stylistId != selfId) return;
      if (stylists.byId(selfId) != null) return;
    }
    final storage = serviceLocator<LocalStorageService>();
    final savedId = storage.saleStylistId;
    final savedName = storage.saleStylistName;
    if (savedId != null && savedName != null && savedName.isNotEmpty) {
      cart.setStylist(savedId, savedName);
    }
  }

  Future<void> _pickStylist() async {
    if (!context.read<StylistCubit>().canChoose) return;
    final cart = context.read<CartCubit>();
    final chosen = await pickStylist(context, selectedId: cart.stylistId);
    if (chosen == null || !mounted) return;
    // Ticket-level stylist: applies to existing lines and becomes the default
    // for new ones. Per-line overrides can still be set in the edit sheet.
    cart.setStylist(chosen.id, chosen.name);
    // Remember this employee so the next new sale preselects them.
    unawaited(serviceLocator<LocalStorageService>().setSaleStylist(chosen.id, chosen.name));
  }

  /// Absolute avatar URL for the ticket's selected staff (or null). Resolves the
  /// logged-in user ("Me") from AuthCubit and any other stylist from the loaded
  /// stylist list — the cart only stores the stylist id + name.
  String? _staffAvatarUrl(CartCubit cart) {
    final auth = context.read<AuthCubit>();
    final user = auth.user;
    final id = cart.stylistId;
    var raw = '';
    if (id == null || (user != null && int.tryParse(user.id) == id)) {
      raw = user?.photoUrl ?? '';
    } else {
      raw = context.read<StylistCubit>().byId(id)?.photoUrl ?? '';
    }
    return raw.isEmpty ? null : auth.config.assetUrl(raw);
  }

  Future<void> _pickClient() async {
    final cart = context.read<CartCubit>();
    final takesCards = cart.schoolEnabled &&
        context.read<AuthCubit>().hasPermission(PermissionSlug.studentCardAssign);
    // The "Tap student card" button only while no student is on the ticket —
    // with one there, that slot is the student's own row with "Remove card".
    final canTapCard = takesCards && cart.student == null;
    // Listen for a card while the sheet is open, so a tap skips the "Tap student
    // card" button — with a student already on the ticket too: opening this
    // sheet is the deliberate change of client, so a tap here switches to the
    // new child (CartCubit.setStudent drops the previous one's pre-order).
    // Android only: on iOS a read session raises the system NFC sheet, which
    // would cover the form every time it opens.
    final reader = takesCards && Platform.isAndroid ? NfcCardReader() : null;
    BuildContext? sheetCtx;
    // The sheet pops with a card UID when one is tapped, '' for the "Tap student
    // card" button, and null when the client is set or the sheet is dismissed.
    String? tapped;
    try {
    if (reader != null && await reader.isAvailable) {
      await reader.start(onUid: (raw) {
        final uid = NfcCardReader.normalize(raw);
        final ctx = sheetCtx;
        if (uid.isEmpty || ctx == null || !ctx.mounted) return;
        sheetCtx = null;
        Navigator.pop(ctx, uid);
      });
    }
    if (!mounted) return;
    tapped = await showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) {
        sheetCtx = ctx;
        return _ClientSheet(cart: cart, canTapCard: canTapCard);
      },
    );
    } finally {
      sheetCtx = null;
      // Free the reader before the tap sheet starts its own session.
      await reader?.stop();
    }
    // A card this device holds is applied straight from the Client sheet — no
    // tap sheet opening and closing in between. Anything else (not held, or the
    // "Tap student card" button) goes through the tap sheet, which checks it
    // with the server and can say why it is refused.
    final held = tapped == null || tapped.isEmpty ? null : _cardCache?.find(tapped);
    if (held != null && mounted) {
      unawaited(HapticFeedback.mediumImpact());
      _useStudentCard(held);
      unawaited(_cardCache!.confirm(held));
    } else if (tapped != null && mounted) {
      await _tapStudentCard(uid: tapped.isEmpty ? null : tapped);
    }
  }

  Future<void> _scanBarcode(CatalogCubit cat) async {
    // Gate on camera access first (re-prompts, or routes to Settings).
    if (!await ensureCameraPermission(context)) return;
    if (!mounted) return;
    // Open the shared continuous scanner: it stays open and adds each scanned
    // product straight to the cart. The cart list updates live underneath.
    await ContinuousScannerScreen.open(
      context,
      title: 'ADD TO SALE',
      tallyLabel: 'ADDED THIS SESSION',
      emptyHint: 'Point the camera at a product barcode to add it to the sale.',
      onScan: _addScannedCode,
    );
  }

  /// Look [code] up and put the product on the ticket — the one path every
  /// scan takes, from the camera or a hardware barcode scanner.
  Future<ScanFeedback> _addScannedCode(String code) async {
    final cat = context.read<CatalogCubit>();
    final cart = context.read<CartCubit>();
    // Answered off the device when it can be. If the server's background
    // check then reports a newer price, move the lines this scan priced —
    // only those still at the cached price, so a hand-edited one is kept.
    final product = await cat.findByBarcode(code, onPriceChanged: (live, served) {
      final stale = cart.lines
          .where((l) => l.productId == live.id && l.unitPrice == served.mrp)
          .toList();
      for (final line in stale) {
        cart.updateLine(line, unitPrice: live.mrp);
      }
    });
    if (product == null) return ScanFeedback.error(code, _noProductForCode);
    final label = product.weighed;
    if (label != null) {
      cart.addWeighed(product);
      return ScanFeedback(
        title: product.name,
        detail: 'Added ${qtyLabel(label.quantity)} · ${Money.of(label.total)}',
        undo: () async {
          final matches = cart.lines.where((l) => l.weighedBarcodeId == label.id);
          if (matches.isEmpty) return null;
          cart.removeLine(matches.last);
          return ScanFeedback(title: product.name, detail: 'Removed from sale');
        },
      );
    }
    final onTicket = cart.lines
        .where((l) => l.productId == product.id)
        .fold<double>(0, (sum, l) => sum + l.qty);
    // A scanned drink still needs its base / flavour picked.
    var picks = const <OptionPick>[];
    if (product.hasOptions) {
      if (!mounted) return ScanFeedback.error(code, 'Pick the options first');
      final chosen = await pickOptions(context, product);
      if (chosen == null) return ScanFeedback.error(code, 'Not added: no options picked');
      picks = chosen;
    }
    cart.add(product, options: picks);
    final qty = cart.defaultQty;
    // The camera scanner owns the whole screen, so the low-stock warning rides
    // on its own feedback line rather than a snackbar nobody would see.
    final lowStock = cat.state.servingCached &&
        !product.isService &&
        product.totalStock <= onTicket;
    return ScanFeedback(
      title: product.name,
      detail: lowStock
          ? 'Added ${qtyLabel(qty)} · may be out of stock'
          : 'Added ${qtyLabel(qty)}${product.code.isEmpty ? '' : ' · ${product.code}'}',
      undo: () async {
        final matches = cart.lines.where((l) => l.productId == product.id);
        if (matches.isEmpty) return null;
        cart.changeQty(matches.first, -qty);
        return ScanFeedback(title: product.name, detail: 'Removed from sale');
      },
    );
  }

  // ─── Hardware barcode scanner ──────────────────────────────────────────────

  /// Keys a USB / Bluetooth scanner has typed so far, and when the last landed.
  final _wedgeBuffer = StringBuffer();
  DateTime _wedgeLastKey = DateTime.fromMillisecondsSinceEpoch(0);

  /// Scans run one after another, so a burst of beeps never races the cart.
  Future<void> _scanChain = Future.value();

  /// A scanner is a keyboard that types a whole code in a few milliseconds and
  /// presses Enter. With no text field focused those keys land here: a fast
  /// burst ended by Enter is a scan; anything slower is a person and is left
  /// alone. A focused search box gets the keys itself — see [_submitSearch].
  bool _onHardwareKey(KeyEvent event) {
    if (event is! KeyDownEvent) return false;
    if (!mounted || ModalRoute.of(context)?.isCurrent != true) return false;
    final focus = FocusManager.instance.primaryFocus?.context;
    if (focus != null && focus.findAncestorStateOfType<EditableTextState>() != null) return false;
    final now = DateTime.now();
    if (now.difference(_wedgeLastKey) > _wedgeKeyGap) _wedgeBuffer.clear();
    _wedgeLastKey = now;
    final key = event.logicalKey;
    if (key == LogicalKeyboardKey.enter || key == LogicalKeyboardKey.numpadEnter) {
      final code = _wedgeBuffer.toString().trim();
      _wedgeBuffer.clear();
      if (code.length < _wedgeMinLength) return false;
      _queueHardwareScan(code);
      return true;
    }
    final ch = event.character;
    if (ch != null && ch.length == 1 && ch.codeUnitAt(0) >= 0x20) _wedgeBuffer.write(ch);
    return false;
  }

  static const _noProductForCode = 'No product for this code';
  static const _wedgeKeyGap = Duration(milliseconds: 100);
  static const _wedgeMinLength = 3;

  void _queueHardwareScan(String code) {
    _scanChain = _scanChain.then((_) => _hardwareScan(code));
  }

  /// Adds a hardware-scanned code and says what happened on a snackbar — the
  /// POS is on screen, unlike the camera scanner which shows its own feed.
  /// [fromSearch]: the code was typed into the search box, so one that is no
  /// product's barcode is just a search and is not reported as a failed scan.
  /// Returns whether the code was a product that went on the ticket.
  Future<bool> _hardwareScan(String code, {bool fromSearch = false}) async {
    if (!mounted) return false;
    final snack = AstraSnack.capture(context);
    try {
      final result = await _addScannedCode(code);
      if (fromSearch && result.isError && result.detail == _noProductForCode) return false;
      final line = [result.title, if (result.detail != null) result.detail].join(' · ');
      if (result.isError) {
        FeedbackSound.cardRefused();
        snack.error(line);
        return false;
      }
      unawaited(HapticFeedback.mediumImpact());
      snack.success(line, duration: const Duration(seconds: 2));
      return true;
    } catch (_) {
      FeedbackSound.cardRefused();
      snack.error('$code · could not look this code up');
      return false;
    }
  }

  /// Enter in the search box. A scanner typing into the focused box ends with
  /// Enter, as does a cashier keying a barcode by hand: when the text is a
  /// product's barcode it goes on the ticket and the box clears for the next
  /// one. Anything else stays a search.
  void _submitSearch(String value) {
    final code = value.trim();
    if (code.length < _wedgeMinLength) return;
    _scanChain = _scanChain.then((_) async {
      if (!await _hardwareScan(code, fromSearch: true) || !mounted) return;
      if (_searchCtl.text.trim() != code) return;
      _searchCtl.clear();
      context.read<CatalogCubit>().setSearch('');
    });
  }
}

/// Says out loud that the grid is showing a stored copy of the catalog rather
/// than live data, and how old it is.
///
/// Prices and stock move on the web; a cashier selling from a snapshot is
/// selling from figures that were true at [CatalogState.cachedAt] and no later,
/// which is exactly the sort of thing that has to be on screen rather than in a
/// release note.
/// The sale day this ticket lands on, as a quiet pill under the title: the
/// business date the cashier is selling into, and whether a day is open at all.
///
/// Reads [AuthCubit] rather than [DaySessionCubit] — the signed-in user carries
/// the branch's session date, and [AuthCubit.syncDaySession] refreshes it the
/// moment the day is opened or closed, so this line follows without the POS
/// having to own a day-session cubit.
///
/// While the day is closed the cached date is only "today as of the last
/// sign-in", so the device's own date is shown instead; an open session keeps
/// its real date, which is the case worth seeing (a day opened yesterday and
/// never closed still books today's sales under yesterday).
class _SessionDateLine extends StatelessWidget {
  const _SessionDateLine({this.compact = false});

  /// Inline beside the screen title (the tablet rail), where the word SESSION
  /// only restates what the title already says. A closed day still shouts —
  /// that one is the whole reason the line is on screen.
  final bool compact;

  @override
  Widget build(BuildContext context) {
    return BlocSelector<AuthCubit, AuthState, ApiUser?>(
      selector: (state) => state.user,
      builder: (context, user) {
        final p = context.astra;
        final open = user?.dayOpen ?? false;
        final date = open ? DateTime.tryParse(user?.daySessionDate ?? '') : DateTime.now();
        if (date == null) return const SizedBox.shrink();
        final accent = open ? AstraPalette.success : AstraPalette.danger;
        final showLabel = !(compact && open);
        return Padding(
          padding: EdgeInsets.only(top: compact ? 0 : 2),
          child: Container(
            padding: const EdgeInsets.fromLTRB(9, 5, 11, 5),
            decoration: BoxDecoration(
              color: open ? p.tint : accent.withValues(alpha: 0.12),
              borderRadius: BorderRadius.circular(999),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Container(
                  width: 6,
                  height: 6,
                  decoration: BoxDecoration(color: accent, shape: BoxShape.circle),
                ),
                const SizedBox(width: 7),
                if (showLabel) ...[
                  Text(open ? 'SESSION' : 'DAY CLOSED',
                      style: ui(
                          size: 9.5,
                          weight: FontWeight.w800,
                          color: open ? p.goldText : accent,
                          letterSpacing: 1.2)),
                  const SizedBox(width: 7),
                ],
                Text(Dates.weekday(date),
                    style: ui(size: 11.5, weight: FontWeight.w700, color: p.ink)),
              ],
            ),
          ),
        );
      },
    );
  }
}

class _CachedCatalogNotice extends StatelessWidget {
  const _CachedCatalogNotice();

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<CatalogCubit, CatalogState>(
      buildWhen: (a, b) => a.servingCached != b.servingCached || a.cachedAt != b.cachedAt,
      builder: (context, state) {
        if (!state.servingCached) return const SizedBox.shrink();
        final p = context.astra;
        final freshness = CatalogFreshness.of(
            state.cachedAt == null ? null : DateTime.now().difference(state.cachedAt!));
        // Past the staleness thresholds the notice stops being a quiet aside and
        // takes the warning colour, because by then the figures in the grid — not
        // the connection — are the thing to be careful about. It never stops the
        // cashier selling; see [CatalogFreshness].
        final stale = freshness == CatalogFreshness.stale;
        final colour = stale ? const Color(0xFFB4441F) : p.goldText;
        return Padding(
          padding: const EdgeInsets.only(top: 10),
          child: Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 8),
            decoration: BoxDecoration(
              color: stale ? colour.withValues(alpha: 0.12) : p.tint,
              borderRadius: BorderRadius.circular(11),
            ),
            child: Row(
              children: [
                Icon(stale ? Icons.warning_amber_rounded : Icons.cloud_off_outlined,
                    size: 14, color: colour),
                const SizedBox(width: 7),
                Expanded(
                  child: Text(
                    freshness.needsSaying
                        ? 'Catalog is ${catalogAgeLabel(state.cachedAt)} — verify prices'
                        : 'Offline · catalog from ${catalogAgeLabel(state.cachedAt)}',
                    style: ui(size: 11, weight: FontWeight.w700, color: colour),
                  ),
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}

/// The client sheet. It owns its Name and Mobile controllers: the future that
/// [showModalBottomSheet] returns completes as the sheet *starts* to close, and
/// the fields keep building through the exit animation — controllers disposed
/// by the opener at that point break the fields, and with them the keyboard.
///
/// Pops with a card UID when one is tapped (from the opener's NFC session), ''
/// for the "Tap student card" button, and null when the client is set.
class _ClientSheet extends StatefulWidget {
  const _ClientSheet({required this.cart, required this.canTapCard});

  final CartCubit cart;
  final bool canTapCard;

  @override
  State<_ClientSheet> createState() => _ClientSheetState();
}

class _ClientSheetState extends State<_ClientSheet> {
  late final TextEditingController _nameCtl;
  late final TextEditingController _mobileCtl;

  @override
  void initState() {
    super.initState();
    final cart = widget.cart;
    // An unnamed ticket carries the walk-in name and, from the server's default
    // customer record, the placeholder mobile. Blank both so the cashier types
    // into empty fields — but only together: a real customer who happens to have
    // the placeholder number must keep it rather than have it silently wiped.
    final isWalkIn = cart.customerName == AppStrings.walkInCustomer;
    _nameCtl = TextEditingController(text: isWalkIn ? '' : cart.customerName);
    _mobileCtl = TextEditingController(
        text: isWalkIn && cart.customerMobile == _walkInPlaceholderMobile ? '' : cart.customerMobile);
  }

  @override
  void dispose() {
    _nameCtl.dispose();
    _mobileCtl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    final cart = widget.cart;
    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
      child: Container(
        decoration: BoxDecoration(color: p.sheet, borderRadius: const BorderRadius.vertical(top: Radius.circular(30))),
        padding: EdgeInsets.fromLTRB(20, 16, 20, 24 + OfflineBanner.floatingClearance(context)),
        // Scrollable so the form never overflows when the keyboard is up on a
        // short phone or in landscape.
        child: SafeArea(
          top: false,
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const SectionLabel('Client'),
                const SizedBox(height: 4),
                Text('Client Details?', style: serif(size: 22, color: p.ink)),
                const SizedBox(height: 12),
                // Student card: tap the card instead of typing a name.
                if (cart.student != null)
                  AstraCard(
                    child: Row(
                      children: [
                        Icon(Icons.school_outlined, color: p.primary),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Text('${cart.student!.name} · ${Money.of(cart.student!.available)} available',
                              style: ui(size: 13, weight: FontWeight.w700, color: p.ink)),
                        ),
                        TextButton(
                          onPressed: () {
                            cart.clearStudent();
                            Navigator.pop(context);
                          },
                          child: const Text('Remove card'),
                        ),
                      ],
                    ),
                  )
                else if (widget.canTapCard)
                  AstraButton(
                    label: 'Tap student card',
                    icon: Icons.nfc,
                    onTap: () => Navigator.pop(context, ''),
                  ),
                const SizedBox(height: 16),
                ClientLookupFields(nameCtl: _nameCtl, mobileCtl: _mobileCtl),
                const SizedBox(height: 18),
                AstraButton(
                  label: 'Set client',
                  icon: Icons.check,
                  onTap: () {
                    HapticFeedback.lightImpact();
                    cart.setClient(_nameCtl.text.trim(), _mobileCtl.text.trim());
                    Navigator.pop(context);
                  },
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
