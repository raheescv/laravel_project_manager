import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';

import 'package:invo/features/auth/logic/auth_cubit/auth_cubit.dart';
import 'package:invo/shared/domain/constants/mobile_permissions.dart';
import 'package:invo/shared/domain/helpers/responsive.dart';
import 'package:invo/shared/logic/branch_cubit/branch_cubit.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/utils/router/routes.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';
import 'package:invo/shared/widgets/tablet_widgets.dart';

import '../../domain/models/stock_transfer_models.dart';
import '../../logic/stock_transfer_cubit/stock_transfer_cubit.dart';
import '../../widgets/v3/transfer_widgets.dart';
import 'stock_transfer_detail_screen.dart';

/// Transfers this branch sends or receives, and stock requests both ways.
///
/// "Waiting on me" narrows to what this branch must approve or confirm. On a
/// phone a transfer opens as its own page; on a tablet it opens beside the list.
/// The working branch is app-wide (BranchCubit) — switching it reloads.
class StockTransferListScreen extends StatefulWidget {
  const StockTransferListScreen({super.key, this.onNew, this.revision = 0, this.focusId});

  /// Set inside the tablet shell: opens Send / Request Stock in place (with the
  /// picked [TransferType]) instead of pushing a route.
  final ValueChanged<String>? onNew;

  /// Bumped by the shell when a Send / Request Stock form closed, so the list
  /// re-reads; [focusId] is the transfer it just created, opened beside it.
  final int revision;
  final int? focusId;

  @override
  State<StockTransferListScreen> createState() => _StockTransferListScreenState();
}

class _StockTransferListScreenState extends State<StockTransferListScreen> {
  final _cubit = StockTransferCubit();

  TransferMeta? _meta;
  bool _loading = true;
  bool _loadingMore = false;
  String? _error;
  List<StockTransfer> _rows = [];
  int _total = 0;
  int _waiting = 0;
  int _page = 1;
  int _lastPage = 1;
  int _reqId = 0;

  /// `waiting` or null (everything).
  String? _scope;
  String? _status;
  String _search = '';
  Timer? _debounce;
  final _searchCtl = TextEditingController();
  final _scrollCtl = ScrollController();
  StreamSubscription<int>? _branchSub;

  /// Tablet: the transfer open beside the list.
  int? _selectedId;

  bool get _hasMore => _page < _lastPage;

  bool get _canCreate => context.read<AuthCubit>().hasPermission(PermissionSlug.transferCreate);

  @override
  void initState() {
    super.initState();
    _scrollCtl.addListener(_onScroll);
    WidgetsBinding.instance.addPostFrameCallback((_) => _refresh());
    _branchSub = context.read<BranchCubit>().onBranchChanged.listen((_) {
      if (!mounted) return;
      setState(() => _selectedId = null);
      _refresh();
    });
  }

  @override
  void didUpdateWidget(covariant StockTransferListScreen old) {
    super.didUpdateWidget(old);
    if (old.revision == widget.revision) return;
    if (widget.focusId != null) _selectedId = widget.focusId;
    unawaited(_refresh());
  }

  @override
  void dispose() {
    unawaited(_cubit.close());
    _debounce?.cancel();
    _searchCtl.dispose();
    _scrollCtl.dispose();
    _branchSub?.cancel();
    super.dispose();
  }

  void _onScroll() {
    if (!_scrollCtl.hasClients) return;
    final pos = _scrollCtl.position;
    if (pos.pixels >= pos.maxScrollExtent - 400) _loadMore();
  }

  Future<void> _refresh() async {
    unawaited(_loadMeta());
    await _load();
  }

  Future<void> _loadMeta() async {
    final m = await _cubit.meta();
    if (mounted && m != null) setState(() => _meta = m);
  }

  Future<void> _load() async {
    final req = ++_reqId;
    setState(() {
      _loading = true;
      _error = null;
    });
    final res = await _cubit.list(scope: _scope, status: _status, search: _search);
    if (!mounted || req != _reqId) return;
    setState(() {
      _loading = false;
      if (res == null) {
        _error = _cubit.state.errorMessage ?? 'Could not load transfers.';
        return;
      }
      _rows = res.rows;
      _total = res.total;
      _waiting = res.waitingCount;
      _page = res.currentPage;
      _lastPage = res.lastPage;
    });
  }

  Future<void> _loadMore() async {
    if (_loadingMore || _loading || !_hasMore) return;
    final req = _reqId;
    setState(() => _loadingMore = true);
    try {
      final res = await _cubit.list(scope: _scope, status: _status, search: _search, page: _page + 1);
      if (!mounted || res == null || req != _reqId) return;
      setState(() {
        _rows = [..._rows, ...res.rows];
        _page = res.currentPage;
        _lastPage = res.lastPage;
        _total = res.total;
        _waiting = res.waitingCount;
      });
    } finally {
      // Clear even for a discarded page, or the entry guard blocks every later page.
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  void _setScope(String? s) {
    if (_scope == s) return;
    setState(() => _scope = s);
    _load();
  }

  void _setStatus(String? s) {
    if (_status == s) return;
    setState(() => _status = s);
    _load();
  }

  void _onSearch(String v) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 350), () {
      if (!mounted) return;
      setState(() => _search = v.trim());
      _load();
    });
  }

  Future<void> _openNew() async {
    final type = await pickTransferKind(context);
    if (type == null || !mounted) return;
    final onNew = widget.onNew;
    if (onNew != null) {
      onNew(type);
      return;
    }
    final created = await context.push<StockTransfer>(Routes.stockTransferNewOf(type));
    if (!mounted) return;
    unawaited(_refresh());
    if (created == null) return;
    if (context.isTablet) {
      setState(() => _selectedId = created.id);
    } else {
      unawaited(_open(created));
    }
  }

  Future<void> _open(StockTransfer t) async {
    if (context.isTablet) {
      setState(() => _selectedId = t.id);
      return;
    }
    await context.push(Routes.stockTransferDetail(t.id));
    if (mounted) unawaited(_refresh()); // status may have moved on the detail page
  }

  /// The open pane changed a transfer: update its row in place and the badge.
  void _onChanged(StockTransfer t) {
    setState(() {
      _rows = [for (final r in _rows) r.id == t.id ? t : r];
    });
    unawaited(_loadMeta());
    unawaited(_load());
  }

  String get _subtitle {
    final branch = _meta?.branch.name ?? context.watch<BranchCubit>().selected?.name ?? '';
    if (_loading && _rows.isEmpty) return 'Loading…';
    final method = _meta == null ? '' : (_meta!.requiresApproval ? ' · Request & Approval' : ' · Direct');
    return '$branch · $_total transfer${_total == 1 ? '' : 's'}$method';
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.transparent,
      body: AstraBackground(child: context.isTablet ? _tablet() : _phone()),
    );
  }

  // ── Phone ────────────────────────────────────────────────────────────────

  Widget _phone() {
    return Column(
      children: [
        EmeraldHeader(
          title: 'Stock Transfer',
          subtitle: _subtitle,
          leading: context.canPop()
              ? HeaderIconButton(icon: Icons.arrow_back_ios_new, onTap: () => context.pop())
              : null,
          trailing: _canCreate ? HeaderIconButton(icon: Icons.add, gold: true, onTap: _openNew) : null,
        ),
        Expanded(
          child: RefreshIndicator(
            onRefresh: _refresh,
            child: MaxWidthBox(
              maxWidth: 720,
              child: CustomScrollView(
                controller: _scrollCtl,
                physics: const AlwaysScrollableScrollPhysics(),
                slivers: [
                  SliverPadding(
                    padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
                    sliver: SliverToBoxAdapter(
                      child: AstraCard(
                        radius: 20,
                        padding: const EdgeInsets.all(12),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            _ScopeSegment(scope: _scope, waiting: _waiting, onChanged: _setScope),
                            const SizedBox(height: 10),
                            _StatusChips(status: _status, onChanged: _setStatus),
                            const SizedBox(height: 10),
                            _SearchBox(controller: _searchCtl, onChanged: _onSearch),
                          ],
                        ),
                      ),
                    ),
                  ),
                  SliverPadding(
                    padding: const EdgeInsets.symmetric(horizontal: 16),
                    sliver: _rowsSliver(
                      (t) => AstraCard(radius: 18, padding: const EdgeInsets.all(13), onTap: () => _open(t), child: TransferSummary(transfer: t)),
                      gap: 10,
                    ),
                  ),
                  ..._tail(bottom: 120),
                ],
              ),
            ),
          ),
        ),
      ],
    );
  }

  // ── Tablet ───────────────────────────────────────────────────────────────

  Widget _tablet() {
    return SafeArea(
      bottom: false,
      child: LayoutBuilder(
        builder: (ctx, c) {
          final m = TabletMetrics.forWidth(c.maxWidth);
          return Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              TabletPane(
                width: m.listColumn + 40,
                child: Column(
                  children: [
                    TabletPaneHead(
                      title: 'Stock Transfer',
                      subtitle: _subtitle,
                      leading: context.canPop()
                          ? TabletIconButton(icon: Icons.chevron_left, tooltip: 'Back', onTap: () => context.pop())
                          : null,
                      trailing: _canCreate
                          ? TabletActionButton(label: 'New', icon: Icons.add, primary: true, onTap: _openNew)
                          : null,
                      children: [
                        const SizedBox(height: 12),
                        _ScopeSegment(scope: _scope, waiting: _waiting, onChanged: _setScope),
                        const SizedBox(height: 10),
                        _StatusChips(status: _status, onChanged: _setStatus),
                        const SizedBox(height: 10),
                        _SearchBox(controller: _searchCtl, onChanged: _onSearch),
                      ],
                    ),
                    Expanded(
                      child: RefreshIndicator(
                        onRefresh: _refresh,
                        child: CustomScrollView(
                          controller: _scrollCtl,
                          physics: const AlwaysScrollableScrollPhysics(),
                          slivers: [
                            _rowsSliver(
                              (t) => TabletListRow(
                                selected: t.id == _selectedId,
                                onTap: () => _open(t),
                                child: TransferSummary(transfer: t, dense: true),
                              ),
                            ),
                            ..._tail(bottom: 24),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              Expanded(
                child: _selectedId == null
                    ? Center(
                        child: EmptyState(
                          icon: Icons.swap_horiz_rounded,
                          title: 'Select a transfer',
                          message: _waiting > 0
                              ? '$_waiting waiting on this branch — open one to approve or confirm it.'
                              : 'Its items, approvals and history open here.',
                        ),
                      )
                    : StockTransferDetailScreen(
                        key: ValueKey(_selectedId),
                        id: _selectedId!,
                        embedded: true,
                        onChanged: _onChanged,
                        onClose: () => setState(() => _selectedId = null),
                      ),
              ),
            ],
          );
        },
      ),
    );
  }

  // ── Shared ───────────────────────────────────────────────────────────────

  Widget _rowsSliver(Widget Function(StockTransfer) row, {double gap = 0}) {
    if (_loading && _rows.isEmpty) {
      return const SliverToBoxAdapter(
        child: Padding(padding: EdgeInsets.symmetric(vertical: 60), child: Center(child: CircularProgressIndicator())),
      );
    }
    if (_error != null && _rows.isEmpty) {
      return SliverToBoxAdapter(
        child: EmptyState(
          icon: Icons.wifi_off,
          title: 'Unavailable',
          message: _error,
          action: AstraButton(label: 'Retry', icon: Icons.refresh, expand: false, onTap: _refresh),
        ),
      );
    }
    if (_rows.isEmpty) {
      final waitingOnly = _scope == 'waiting';
      return SliverToBoxAdapter(
        child: EmptyState(
          icon: waitingOnly ? Icons.task_alt_rounded : Icons.swap_horiz_rounded,
          title: waitingOnly ? 'Nothing waiting on you' : 'No transfers',
          message: waitingOnly
              ? 'Transfers and requests this branch must approve or receive show here.'
              : 'Send stock to another branch, or request stock from one.',
          action: !waitingOnly && _canCreate
              ? AstraButton(label: 'New transfer', icon: Icons.add, expand: false, onTap: _openNew)
              : null,
        ),
      );
    }
    return SliverList.separated(
      itemCount: _rows.length,
      separatorBuilder: (_, __) => SizedBox(height: gap),
      itemBuilder: (_, i) => row(_rows[i]),
    );
  }

  List<Widget> _tail({required double bottom}) => [
        if (_loadingMore)
          const SliverToBoxAdapter(
            child: Padding(
              padding: EdgeInsets.symmetric(vertical: 16),
              child: Center(child: SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.4))),
            ),
          ),
        SliverToBoxAdapter(child: SizedBox(height: bottom)),
      ];
}

/// "Waiting on me (n)" / "All".
class _ScopeSegment extends StatelessWidget {
  const _ScopeSegment({required this.scope, required this.waiting, required this.onChanged});

  final String? scope;
  final int waiting;
  final ValueChanged<String?> onChanged;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    Widget seg(String label, String? value, {int? badge}) {
      final active = scope == value;
      return Expanded(
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: () => onChanged(value),
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 160),
            padding: const EdgeInsets.symmetric(vertical: 8),
            decoration: BoxDecoration(
              color: active ? p.cardSolid : Colors.transparent,
              borderRadius: BorderRadius.circular(10),
              boxShadow: active ? context.astraTheme.softShadow : null,
            ),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Flexible(
                  child: Text(label,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: ui(size: 11.5, weight: active ? FontWeight.w800 : FontWeight.w700, color: active ? p.primary : p.textSecondary)),
                ),
                if (badge != null && badge > 0) ...[
                  const SizedBox(width: 6),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 1),
                    decoration: BoxDecoration(color: AstraPalette.danger, borderRadius: BorderRadius.circular(10)),
                    child: Text('$badge', style: ui(size: 10, weight: FontWeight.w800, color: Colors.white)),
                  ),
                ],
              ],
            ),
          ),
        ),
      );
    }

    return Container(
      padding: const EdgeInsets.all(3),
      decoration: BoxDecoration(color: p.tint, borderRadius: BorderRadius.circular(13)),
      child: Row(children: [
        seg('All', null),
        seg('Waiting on me', 'waiting', badge: waiting),
      ]),
    );
  }
}

class _StatusChips extends StatelessWidget {
  const _StatusChips({required this.status, required this.onChanged});

  final String? status;
  final ValueChanged<String?> onChanged;

  @override
  Widget build(BuildContext context) {
    final options = <(String, String?)>[
      ('Any status', null),
      for (final s in TransferStatus.filters) (TransferStatus.label(s), s),
    ];
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        children: [
          for (final (label, s) in options) ...[
            TabletFilterChip(label: label, active: status == s, onTap: () => onChanged(s)),
            const SizedBox(width: 6),
          ],
        ],
      ),
    );
  }
}

class _SearchBox extends StatelessWidget {
  const _SearchBox({required this.controller, required this.onChanged});

  final TextEditingController controller;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 2),
      decoration: BoxDecoration(color: p.tint, borderRadius: BorderRadius.circular(12)),
      child: Row(
        children: [
          Icon(Icons.search, size: 16, color: p.primary),
          const SizedBox(width: 8),
          Expanded(
            child: TextField(
              controller: controller,
              onChanged: onChanged,
              style: ui(size: 12.5, weight: FontWeight.w700, color: p.ink),
              decoration: InputDecoration(
                isDense: true,
                border: InputBorder.none,
                hintText: 'Transfer # or note…',
                hintStyle: ui(size: 12.5, weight: FontWeight.w500, color: p.textMuted),
              ),
            ),
          ),
          ValueListenableBuilder<TextEditingValue>(
            valueListenable: controller,
            builder: (_, v, __) => v.text.isEmpty
                ? const SizedBox.shrink()
                : GestureDetector(
                    onTap: () {
                      controller.clear();
                      onChanged('');
                    },
                    child: Icon(Icons.close, size: 16, color: p.textMuted),
                  ),
          ),
        ],
      ),
    );
  }
}
