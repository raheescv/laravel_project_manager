import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:google_fonts/google_fonts.dart';

import 'package:invo/features/stock_transfer/domain/models/stock_transfer_models.dart';
import 'package:invo/features/stock_transfer/widgets/v3/transfer_compose_widgets.dart';

import 'support/test_harness.dart';

/// The Send / Request Stock building blocks: stock rows with a meter and an
/// Add action, the All · In stock · Out chips, and the manifest line.
void main() {
  setUpAll(() => GoogleFonts.config.allowRuntimeFetching = false);

  Future<void> pump(WidgetTester tester, Widget child) async {
    final d = TestHarness();
    await d.init();
    addTearDown(d.dispose);
    tester.view.physicalSize = const Size(1280, 800);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(d.wrap(Scaffold(body: Column(children: [child]))));
    await tester.pump();
  }

  TransferStockTile tile(TransferStockRow row, {double inDraft = 0, bool disabled = false, VoidCallback? onAdd}) =>
      TransferStockTile(
        row: row,
        inDraft: inDraft,
        disabled: disabled,
        maxStock: 42,
        stockWord: 'in stock',
        onAdd: onAdd ?? () {},
        onMinus: () {},
        onPlus: () {},
        onTypeQty: () {},
      );

  const mulak = TransferStockRow(inventoryId: 1, productId: 1, name: 'mulak', code: 'mulak', batch: 'General', stock: 5);
  const empty = TransferStockRow(inventoryId: 2, productId: 2, name: 'Mulak pack', code: 'PRD529112', stock: 0);

  testWidgets('an in-stock row reads low stock and adds on tap', (tester) async {
    var added = 0;
    await pump(tester, tile(mulak, onAdd: () => added++));

    expect(find.text('Low · in stock'), findsOneWidget);
    expect(find.text('mulak · batch General'), findsOneWidget);

    await tester.tap(find.text('Add'));
    expect(added, 1);
  });

  testWidgets('an out-of-stock send row cannot be added', (tester) async {
    var added = 0;
    await pump(tester, tile(empty, disabled: true, onAdd: () => added++));

    expect(find.text('Out of stock'), findsOneWidget);
    expect(find.text('Add'), findsNothing);

    await tester.tap(find.text('Mulak pack'));
    expect(added, 0);
  });

  testWidgets('a row already on the transfer shows its quantity instead of Add', (tester) async {
    await pump(tester, tile(mulak, inDraft: 3));

    expect(find.text('Add'), findsNothing);
    expect(find.text('3'), findsOneWidget);
  });

  testWidgets('filter chips show counts and report the chosen filter', (tester) async {
    TransferStockFilter? picked;
    await pump(
      tester,
      TransferFilterChips(selected: TransferStockFilter.all, inStock: 4, out: 8, onChanged: (f) => picked = f),
    );

    expect(find.textContaining('12'), findsOneWidget);
    await tester.tap(find.textContaining('Out'));
    expect(picked, TransferStockFilter.out);
  });

  testWidgets('the route truck faces the way the stock moves', (tester) async {
    bool truckFlipped() {
      final t = tester.widget<Transform>(
        find.ancestor(of: find.byIcon(Icons.local_shipping_outlined), matching: find.byType(Transform)).first,
      );
      return t.transform.storage[0] < 0;
    }

    Widget strip({required bool inbound}) => TransferRouteStrip(
          homeLabel: 'From · your branch',
          homeName: 'AIA-LUSAIL',
          otherLabel: inbound ? 'Request from' : 'Send to',
          other: null,
          loading: false,
          onPickOther: () {},
          inbound: inbound,
        );

    await pump(tester, strip(inbound: false));
    expect(truckFlipped(), isFalse);

    await pump(tester, strip(inbound: true));
    expect(truckFlipped(), isTrue);
  });

  testWidgets('a manifest line removes itself and warns when a request asks for more than they have', (tester) async {
    var removed = false;
    await pump(
      tester,
      TransferManifestLine(
        line: const TransferDraftLine(row: mulak, quantity: 9),
        isRequest: true,
        onMinus: () {},
        onPlus: () {},
        onTypeQty: () {},
        onRemove: () => removed = true,
      ),
    );

    expect(find.text('They have 5 — they approve what they can'), findsOneWidget);
    await tester.tap(find.byTooltip('Remove'));
    expect(removed, isTrue);
  });
}
