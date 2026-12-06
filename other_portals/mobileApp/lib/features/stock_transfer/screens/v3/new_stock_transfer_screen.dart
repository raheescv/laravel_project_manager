import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/domain/helpers/responsive.dart';
import 'package:invo/shared/utils/camera_permission.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/widgets/astra_snack.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';
import 'package:invo/shared/widgets/continuous_scanner_screen.dart';
import 'package:invo/shared/widgets/qty_input_sheet.dart';
import 'package:invo/shared/widgets/tablet_widgets.dart';

import '../../domain/models/stock_transfer_models.dart';
import '../../logic/stock_transfer_cubit/stock_transfer_cubit.dart';
import '../../logic/transfer_draft_cubit/transfer_draft_cubit.dart';
import '../../widgets/v3/transfer_compose_widgets.dart';
import '../../widgets/v3/transfer_widgets.dart';

/// Raise a transfer ([TransferType.send]) or a stock request
/// ([TransferType.request]) from the working branch.
///
/// A send picks from this branch's stock and is capped at what is on hand; a
/// request picks from the other branch's stock and may ask for more — the
/// supplier approves what it can spare. Pops the created [StockTransfer].
class NewStockTransferScreen extends StatelessWidget {
  const NewStockTransferScreen({super.key, required this.type, this.onClose});

  final String type;

  /// Set when the screen is a tablet shell destination rather than a pushed
  /// route: back and a successful save call it (with the created transfer, or
  /// null) instead of popping.
  final ValueChanged<StockTransfer?>? onClose;

  @override
  Widget build(BuildContext context) => BlocProvider(
        create: (_) => TransferDraftCubit(capToStock: type != TransferType.request),
        child: _NewTransferView(isRequest: type == TransferType.request, onClose: onClose),
      );
}

class _NewTransferView extends StatefulWidget {
  const _NewTransferView({required this.isRequest, this.onClose});
  final bool isRequest;
  final ValueChanged<StockTransfer?>? onClose;

  @override
  State<_NewTransferView> createState() => _NewTransferViewState();
}

class _NewTransferViewState extends State<_NewTransferView> {
  final _cubit = StockTransferCubit();
  final _searchCtl = TextEditingController();
  final _noteCtl = TextEditingController();
  Timer? _debounce;

  TransferMeta? _meta;
  String? _metaError;
  List<TransferStockRow> _results = [];
  bool _searching = false;
  bool _submitting = false;
  int _searchReq = 0;
  TransferStockFilter _filter = TransferStockFilter.all;

  bool get _isRequest => widget.isRequest;
  TransferDraftCubit get _draft => context.read<TransferDraftCubit>();

  /// Where the goods leave: this branch for a send, the other one for a request.
  int? get _sourceBranchId => _isRequest ? _draft.state.otherBranch?.id : _meta?.branch.id;

  @override
  void initState() {
    super.initState();
    unawaited(_loadMeta());
  }

  @override
  void dispose() {
    unawaited(_cubit.close());
    _debounce?.cancel();
    _searchCtl.dispose();
    _noteCtl.dispose();
    super.dispose();
  }

  Future<void> _loadMeta() async {
    setState(() => _metaError = null);
    final m = await _cubit.meta();
    if (!mounted) return;
    if (m == null) {
      setState(() => _metaError = _cubit.state.errorMessage ?? 'Could not load branches.');
      return;
    }
    setState(() => _meta = m);
    if (m.branches.length == 1) _draft.setBranch(m.branches.first);
    unawaited(_search());
  }

  Future<void> _pickBranch() async {
    final m = _meta;
    if (m == null) return;
    final b = await pickTransferBranch(
      context,
      branches: m.branches,
      selected: _draft.state.otherBranch,
      title: _isRequest ? 'Request from' : 'Send to',
    );
    if (b == null || !mounted) return;
    final hadLines = !_draft.state.isEmpty;
    final changed = b != _draft.state.otherBranch;
    _draft.setBranch(b);
    if (_isRequest && changed) {
      if (hadLines) AstraSnack.show(context, 'Items cleared — they were from the previous branch.');
      unawaited(_search());
    }
  }

  void _onSearch(String _) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 300), _search);
  }

  Future<void> _search() async {
    final source = _sourceBranchId;
    if (source == null) {
      setState(() => _results = []);
      return;
    }
    final req = ++_searchReq;
    setState(() => _searching = true);
    final rows = await _cubit.stock(sourceBranchId: source, search: _searchCtl.text.trim());
    if (!mounted || req != _searchReq) return;
    setState(() {
      _searching = false;
      _results = rows ?? [];
    });
  }

  void _add(TransferStockRow row) {
    if (!_draft.add(row)) {
      AstraSnack.error(context, row.stock <= 0 ? '${row.name} is out of stock.' : 'Only ${qtyLabel(row.stock)} of ${row.name} in stock.');
    }
  }

  Future<void> _typeQty(TransferDraftLine line) async {
    final v = await showQtyInputSheet(
      context,
      current: line.quantity,
      min: 0,
      max: _isRequest ? 999999 : line.row.stock,
      title: line.row.name,
      subtitle: _isRequest ? 'They have ${qtyLabel(line.row.stock)}' : 'In stock ${qtyLabel(line.row.stock)}',
    );
    if (v != null && mounted) _draft.setQuantity(line.row.inventoryId, v);
  }

  Future<void> _scan() async {
    if (_sourceBranchId == null) {
      AstraSnack.error(context, 'Choose the branch to request from first.');
      return;
    }
    if (!await ensureCameraPermission(context)) return;
    if (!mounted) return;
    await ContinuousScannerScreen.open(
      context,
      title: _isRequest ? 'REQUEST STOCK' : 'SEND STOCK',
      tallyLabel: 'ADDED THIS SESSION',
      onScan: _scanOne,
    );
  }

  Future<ScanFeedback> _scanOne(String code) async {
    final source = _sourceBranchId;
    if (source == null) return ScanFeedback.error(code, 'No branch selected.');
    final rows = await _cubit.stock(sourceBranchId: source, barcode: code);
    if (!mounted) return ScanFeedback.error(code);
    if (rows == null) return ScanFeedback.error(code, _cubit.state.errorMessage ?? 'Scan failed — check your connection.');
    if (rows.isEmpty) return ScanFeedback.error(code, 'Not found in this branch’s stock.');
    final row = rows.first;
    if (!_draft.add(row)) {
      return ScanFeedback(
        title: row.name,
        detail: row.stock <= 0 ? 'out of stock' : 'only ${qtyLabel(row.stock)} in stock',
        status: ScanStatus.warn,
      );
    }
    final now = _draft.state.quantityOf(row.inventoryId);
    return ScanFeedback(
      title: row.name,
      detail: 'qty ${qtyLabel(now)} · stock ${qtyLabel(row.stock)}',
      undo: () async {
        _draft.setQuantity(row.inventoryId, _draft.state.quantityOf(row.inventoryId) - 1);
        return ScanFeedback(title: row.name, detail: 'removed one');
      },
    );
  }

  /// Back out (null) or hand back the created transfer — to the shell when
  /// embedded, otherwise by popping the route.
  void _close(StockTransfer? created) {
    final onClose = widget.onClose;
    if (onClose != null) {
      onClose(created);
    } else {
      context.pop(created);
    }
  }

  Future<void> _submit() async {
    final d = _draft.state;
    if (d.otherBranch == null) {
      AstraSnack.error(context, _isRequest ? 'Choose the branch to request from.' : 'Choose the branch to send to.');
      return;
    }
    if (d.isEmpty) {
      AstraSnack.error(context, 'Add at least one item.');
      return;
    }
    setState(() => _submitting = true);
    final created = await _cubit.create(
      type: _isRequest ? TransferType.request : TransferType.send,
      otherBranchId: d.otherBranch!.id,
      lines: d.lines,
      description: _noteCtl.text.trim(),
    );
    if (!mounted) return;
    setState(() => _submitting = false);
    if (created == null) {
      AstraSnack.error(context, _cubit.state.errorMessage ?? 'Could not save the transfer.');
      return;
    }
    AstraSnack.success(
      context,
      created.status == TransferStatus.completed
          ? 'Stock transferred to ${created.toBranch.name}'
          : 'Request sent — waiting on ${created.waitingOnBranchName ?? d.otherBranch!.name}',
    );
    _close(created);
  }

  String get _title => _isRequest ? 'Request Stock' : 'Send Stock';

  /// Direct sends complete at once; everything else waits on the other branch.
  bool get _direct => !_isRequest && !(_meta?.requiresApproval ?? false);

  String get _submitLabel => _direct ? 'Transfer now' : 'Send request';

  String get _subtitle {
    final m = _meta;
    if (m == null) return 'Loading…';
    if (_isRequest) return 'Into ${m.branch.name} · they approve what they send';
    return m.requiresApproval ? 'From ${m.branch.name} · receiver approves' : 'From ${m.branch.name} · moves at once';
  }

  String get _stockWord => _isRequest ? 'they have' : 'in stock';

  String _approvalNote(TransferBranch? other) {
    final name = other?.name ?? 'The other branch';
    if (_isRequest) return '$name approves what it can send';
    if (_direct) return 'Moves at once — no approval needed';
    return '$name confirms on receipt — stock moves then';
  }

  List<TransferStockRow> get _filtered => switch (_filter) {
        TransferStockFilter.inStock => _results.where((r) => r.stock > 0).toList(),
        TransferStockFilter.out => _results.where((r) => r.stock <= 0).toList(),
        TransferStockFilter.all => _results,
      };

  @override
  Widget build(BuildContext context) {
    final tablet = context.isTablet;
    return Scaffold(
      backgroundColor: Colors.transparent,
      body: AstraBackground(
        child: Column(
          children: [
            if (tablet)
              SafeArea(
                bottom: false,
                child: TabletPageHead(
                  leading: TabletIconButton(icon: Icons.chevron_left, tooltip: 'Back', onTap: () => _close(null)),
                  title: _title,
                  subtitle: _subtitle,
                ),
              )
            else
              EmeraldHeader(
                title: _title,
                subtitle: _subtitle,
                leading: HeaderIconButton(icon: Icons.arrow_back_ios_new, onTap: () => _close(null)),
                trailing: HeaderIconButton(icon: Icons.qr_code_scanner_rounded, gold: true, onTap: _scan),
              ),
            Expanded(child: _metaError != null ? _metaFailed() : (tablet ? _tablet() : _phone())),
          ],
        ),
      ),
    );
  }

  Widget _metaFailed() => Center(
        child: EmptyState(
          icon: Icons.wifi_off,
          title: 'Unavailable',
          message: _metaError,
          action: AstraButton(label: 'Retry', icon: Icons.refresh, expand: false, onTap: _loadMeta),
        ),
      );

  Widget _route(TransferDraftState d, {bool compact = false}) => TransferRouteStrip(
        homeLabel: _isRequest ? 'Into · your branch' : 'From · your branch',
        homeName: _meta?.branch.name ?? '',
        otherLabel: _isRequest ? 'Request from' : 'Send to',
        other: d.otherBranch,
        loading: _meta == null,
        onPickOther: _pickBranch,
        compact: compact,
        inbound: _isRequest,
      );

  Widget _chips() => TransferFilterChips(
        selected: _filter,
        inStock: _results.where((r) => r.stock > 0).length,
        out: _results.where((r) => r.stock <= 0).length,
        onChanged: (f) => setState(() => _filter = f),
      );

  // ── Phone: one column, the ticket summary pinned at the bottom ─────────────

  Widget _phone() {
    return BlocBuilder<TransferDraftCubit, TransferDraftState>(
      builder: (context, d) => Column(
        children: [
          Expanded(
            child: MaxWidthBox(
              maxWidth: 720,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(16, 14, 16, 20),
                children: [
                  _route(d, compact: true),
                  if (d.lines.isNotEmpty) ...[
                    const SizedBox(height: 16),
                    SectionLabel('On this ${_isRequest ? 'request' : 'transfer'} · ${d.lines.length}'),
                    const SizedBox(height: 8),
                    for (final l in d.lines) _manifestLine(l),
                  ],
                  const SizedBox(height: 16),
                  SectionLabel(_isRequest ? 'Their stock' : 'Your stock'),
                  const SizedBox(height: 8),
                  TransferSearchBox(controller: _searchCtl, onChanged: _onSearch, onScan: _scan),
                  const SizedBox(height: 10),
                  SingleChildScrollView(scrollDirection: Axis.horizontal, child: _chips()),
                  const SizedBox(height: 10),
                  AstraCard(
                    radius: 18,
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 2),
                    child: Column(children: _stockList(d, maxRows: 8, compact: true)),
                  ),
                  const SizedBox(height: 16),
                  _NoteField(controller: _noteCtl),
                  const SizedBox(height: 10),
                  TransferApprovalNote(text: _approvalNote(d.otherBranch), direct: _direct),
                ],
              ),
            ),
          ),
          _SubmitBar(
            lines: d.lines.length,
            quantity: d.totalQuantity,
            label: _submitLabel,
            busy: _submitting,
            onTap: _submit,
          ),
        ],
      ),
    );
  }

  // ── Tablet: route + stock on the left, the manifest on the right ───────────

  Widget _tablet() {
    return BlocBuilder<TransferDraftCubit, TransferDraftState>(
      builder: (context, d) => LayoutBuilder(
        builder: (ctx, c) {
          final m = TabletMetrics.forWidth(c.maxWidth);
          final p = context.astra;
          return Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Expanded(
                child: Padding(
                  padding: EdgeInsets.fromLTRB(m.detailPadding.left, 6, m.detailPadding.right, 0),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      _route(d),
                      const SizedBox(height: 14),
                      Row(
                        children: [
                          Expanded(child: TransferSearchBox(controller: _searchCtl, onChanged: _onSearch, onScan: _scan)),
                          const SizedBox(width: 12),
                          _chips(),
                        ],
                      ),
                      const SizedBox(height: 14),
                      Expanded(
                        child: Container(
                          decoration: BoxDecoration(
                            color: p.cardSolid,
                            borderRadius: const BorderRadius.vertical(top: Radius.circular(20)),
                            border: Border(
                              top: BorderSide(color: p.hairline),
                              left: BorderSide(color: p.hairline),
                              right: BorderSide(color: p.hairline),
                            ),
                            boxShadow: context.astraTheme.softShadow,
                          ),
                          clipBehavior: Clip.antiAlias,
                          child: ListView(
                            padding: const EdgeInsets.only(bottom: 16),
                            children: _stockList(d),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(width: 18),
              TabletPane(
                width: m.sidePanel + 80,
                edge: PaneEdge.left,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    TransferManifestHead(
                      kicker: d.otherBranch == null
                          ? 'Manifest · choose a branch'
                          : 'Manifest · ${_isRequest ? 'from' : 'to'} ${d.otherBranch!.name}',
                      title: _isRequest ? 'Request' : 'Transfer',
                      lines: d.lines.length,
                    ),
                    Expanded(
                      child: d.lines.isEmpty
                          ? _manifestEmpty()
                          : ListView(
                              padding: const EdgeInsets.fromLTRB(14, 12, 14, 4),
                              children: [for (final l in d.lines) _manifestLine(l)],
                            ),
                    ),
                    Container(
                      padding: const EdgeInsets.fromLTRB(18, 14, 18, 0),
                      decoration: BoxDecoration(border: Border(top: BorderSide(color: p.hairline))),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          TransferTotals(lines: d.lines.length, units: d.totalQuantity),
                          const SizedBox(height: 12),
                          TransferApprovalNote(text: _approvalNote(d.otherBranch), direct: _direct),
                          const SizedBox(height: 12),
                          _NoteField(controller: _noteCtl),
                        ],
                      ),
                    ),
                    SafeArea(
                      top: false,
                      child: Padding(
                        padding: const EdgeInsets.fromLTRB(18, 12, 18, 16),
                        child: AstraButton(
                          label: _submitLabel,
                          icon: Icons.send_rounded,
                          busy: _submitting,
                          onTap: d.isEmpty || _submitting ? null : _submit,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  Widget _manifestEmpty() {
    final p = context.astra;
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 60,
              height: 60,
              alignment: Alignment.center,
              decoration: BoxDecoration(color: p.tint, borderRadius: BorderRadius.circular(19)),
              child: Icon(Icons.inventory_2_outlined, size: 26, color: p.primary),
            ),
            const SizedBox(height: 12),
            Text('Nothing added yet', style: ui(size: 13.5, weight: FontWeight.w800, color: p.textSecondary)),
            const SizedBox(height: 3),
            Text('Tap Add on a product, or scan a barcode.',
                textAlign: TextAlign.center, style: ui(size: 12, weight: FontWeight.w600, color: p.textMuted)),
          ],
        ),
      ),
    );
  }

  Widget _manifestLine(TransferDraftLine l) => TransferManifestLine(
        key: ValueKey(l.row.inventoryId),
        line: l,
        isRequest: _isRequest,
        onMinus: () => _draft.setQuantity(l.row.inventoryId, l.quantity - 1),
        onPlus: !_isRequest && l.quantity >= l.row.stock ? null : () => _draft.add(l.row),
        onTypeQty: () => _typeQty(l),
        onRemove: () => _draft.remove(l.row.inventoryId),
      );

  /// The stock rows, split into what can go and what is out — or a message
  /// when there is nothing to list.
  List<Widget> _stockList(TransferDraftState d, {int? maxRows, bool compact = false}) {
    final p = context.astra;
    Widget message(String text) => Padding(
          padding: const EdgeInsets.symmetric(vertical: 28, horizontal: 10),
          child: Center(
            child: Text(text, textAlign: TextAlign.center, style: ui(size: 12.5, weight: FontWeight.w600, color: p.textMuted)),
          ),
        );
    if (_sourceBranchId == null) {
      return [message(_meta == null ? 'Loading…' : 'Choose the branch to request from to see its stock.')];
    }
    if (_searching && _results.isEmpty) {
      return [const Padding(padding: EdgeInsets.symmetric(vertical: 28), child: Center(child: CircularProgressIndicator()))];
    }
    final rows = _filtered;
    if (rows.isEmpty) {
      final q = _searchCtl.text.trim();
      if (_results.isNotEmpty) return [message('Nothing here — try another filter.')];
      return [message(q.isEmpty ? 'No stock in this branch.' : 'No match for “$q”.')];
    }

    final shown = maxRows == null ? rows : rows.take(maxRows).toList();
    final available = shown.where((r) => r.stock > 0).toList();
    final out = shown.where((r) => r.stock <= 0).toList();
    final maxStock = rows.fold<double>(0, (mx, r) => r.stock > mx ? r.stock : mx);

    Widget tile(TransferStockRow r, bool last) {
      final inDraft = d.quantityOf(r.inventoryId);
      return TransferStockTile(
        row: r,
        inDraft: inDraft,
        disabled: !_isRequest && r.stock <= 0,
        maxStock: maxStock,
        stockWord: _stockWord,
        compact: compact,
        last: last,
        onAdd: () => _add(r),
        onMinus: () => _draft.setQuantity(r.inventoryId, inDraft - 1),
        onPlus: !_isRequest && inDraft >= r.stock ? null : () => _add(r),
        onTypeQty: () {
          final line = d.lines.where((l) => l.row.inventoryId == r.inventoryId).firstOrNull;
          if (line != null) unawaited(_typeQty(line));
        },
      );
    }

    return [
      if (available.isNotEmpty) ...[
        TransferGroupHeader(label: 'Available', count: available.length, compact: compact),
        for (var i = 0; i < available.length; i++) tile(available[i], i == available.length - 1),
      ],
      if (out.isNotEmpty) ...[
        TransferGroupHeader(label: _isRequest ? 'None there' : 'Out of stock', count: out.length, compact: compact),
        for (var i = 0; i < out.length; i++) tile(out[i], i == out.length - 1),
      ],
      if (maxRows != null && rows.length > maxRows)
        Padding(
          padding: const EdgeInsets.only(top: 8, bottom: 8),
          child: Text('Showing $maxRows of ${rows.length} — search to narrow down.',
              textAlign: TextAlign.center, style: ui(size: 10.5, weight: FontWeight.w600, color: p.textMuted)),
        ),
    ];
  }
}


class _NoteField extends StatelessWidget {
  const _NoteField({required this.controller});
  final TextEditingController controller;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 2),
      decoration: BoxDecoration(color: p.tint, borderRadius: BorderRadius.circular(13)),
      child: TextField(
        controller: controller,
        maxLines: 2,
        minLines: 1,
        maxLength: 255,
        textCapitalization: TextCapitalization.sentences,
        style: ui(size: 12.5, weight: FontWeight.w600, color: p.ink),
        decoration: InputDecoration(
          border: InputBorder.none,
          counterText: '',
          icon: Icon(Icons.notes_rounded, size: 16, color: p.textMuted),
          hintText: 'Note (optional)',
          hintStyle: ui(size: 12.5, weight: FontWeight.w500, color: p.textMuted),
        ),
      ),
    );
  }
}

class _SubmitBar extends StatelessWidget {
  const _SubmitBar({
    required this.lines,
    required this.quantity,
    required this.label,
    required this.busy,
    required this.onTap,
  });

  final int lines;
  final double quantity;
  final String label;
  final bool busy;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final p = context.astra;
    return Container(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      decoration: BoxDecoration(color: p.cardSolid, border: Border(top: BorderSide(color: p.hairline))),
      child: SafeArea(
        top: false,
        child: Row(
          children: [
            Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('$lines item${lines == 1 ? '' : 's'}', style: ui(size: 10.5, weight: FontWeight.w700, color: p.textMuted)),
                Text('qty ${qtyLabel(quantity)}', style: serif(size: 18, color: p.ink)),
              ],
            ),
            const SizedBox(width: 14),
            Expanded(
              child: AstraButton(
                label: label,
                icon: Icons.send_rounded,
                busy: busy,
                onTap: lines == 0 || busy ? null : onTap,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
