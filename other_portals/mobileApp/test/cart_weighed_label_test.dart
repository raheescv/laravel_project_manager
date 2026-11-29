import 'package:flutter_test/flutter_test.dart';
import 'package:invo/features/sale/logic/cart_cubit/cart_cubit.dart';
import 'package:invo/shared/domain/models/index.dart';

import 'support/test_harness.dart';

/// A scanned weighed label (web Barcode Cart in weight mode) goes on the ticket
/// as printed: the weight is the quantity, the line total is the label's total,
/// and it never merges with another scan of the same product.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  late TestHarness d;
  late CartCubit cart;

  setUp(() async {
    d = TestHarness();
    await d.init();
    cart = d.cart;
  });

  tearDown(() async => d.dispose());

  Map<String, dynamic> json({Map<String, dynamic>? weighed}) => {
        'id': 7, 'code': 'CH925', 'name': 'Chain Silver 925', 'barcode': '1008',
        'mrp': 1, 'tax': 10, 'type': 'product', 'total_stock': 50,
        if (weighed != null) 'weighed': weighed,
      };

  final label = {
    'weighed_barcode_id': 3, 'barcode': '2900000000032', 'quantity': 110,
    'unit_price': 1, 'tax': 10, 'total': 121,
  };

  test('reads the weighed label off the product JSON', () {
    final p = Product.fromJson(json(weighed: label));
    expect(p.weighed?.barcode, '2900000000032');
    expect(p.weighed?.quantity, 110);
    expect(Product.fromJson(json()).weighed, isNull);
  });

  test('adds the label as its own line at the printed total', () {
    cart.addWeighed(Product.fromJson(json(weighed: label)));
    final line = cart.lines.single;
    expect(line.qty, 110);
    expect(line.weighedBarcodeId, 3);
    expect(line.total, 121);
  });

  test('never merges a plain scan or a second label into a weighed line', () {
    final weighed = Product.fromJson(json(weighed: label));
    cart.addWeighed(weighed);
    cart.addWeighed(weighed);
    cart.add(Product.fromJson(json()));
    expect(cart.lines.length, 3);
    expect(cart.lines.where((l) => l.weighedBarcodeId == null).single.qty, cart.defaultQty);
  });
}
