import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:invo/features/admin/widgets/report_pdf.dart';
import 'package:invo/shared/domain/models/index.dart';

/// Reports ▸ Wallet on paper: the school's sheet as an A4 landscape page.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  const summary = {
    'students': 2, 'total_opening': 377, 'total_added': 54, 'total_spent': 39,
    'total_order_placed': 30, 'total_amount': 362,
  };

  ReportExport export() => ReportExport(
        kind: ReportExportKind.wallet,
        startDate: DateTime(2026, 12, 1),
        endDate: DateTime(2026, 12, 11),
        generatedAt: DateTime(2026, 12, 11, 9),
        lines: [
          ReportExportLine.wallet(const {
            'id': '7', 'student_name': 'Adheem', 'admission_no': 'nr123', 'grade': '', 'section': '',
            'card_uid': '12345', 'card_status': 'active', 'opening': 377, 'added': 1, 'spent': 24,
            'order_placed_till': null, 'order_placed_amount': 0, 'closing': 354,
          }),
          ReportExportLine.wallet(const {
            'id': '9', 'student_name': 'Nadjoua Amir', 'admission_no': '121', 'grade': '12', 'section': 'A',
            'card_uid': '', 'card_status': '', 'opening': 0, 'added': 53, 'spent': 15,
            'order_placed_till': '2026-12-12', 'order_placed_amount': 30, 'closing': 8,
          }),
        ],
        lineCount: 2,
        totalAmount: 362,
        staffCount: 2,
        walletTotals: WalletFigures.totals(summary),
      );

  const brand = ReportPdfBrand(companyName: 'Astra School', branchName: 'Lusail', preparedBy: 'Office');

  test('the wallet line reads the API row', () {
    final line = export().lines.last;
    expect(line.name, 'Nadjoua Amir');
    expect(line.amount, 8);
    expect(line.wallet!.orderTill, '2026-12-12');
    expect(line.wallet!.ordered, 30);
    expect(line.wallet!.classLabel, '12 · A');
    expect(export().walletTotals!.closing, 362);
  });

  test('prints on an A4 landscape page', () async {
    final bytes = await buildReportPdf(export(), brand);
    final text = latin1.decode(bytes);
    expect(text.startsWith('%PDF-'), isTrue);
    final box = RegExp(r'/MediaBox\s*\[\s*0\s+0\s+([\d.]+)\s+([\d.]+)\s*\]').firstMatch(text);
    expect(box, isNotNull);
    expect(double.parse(box!.group(1)!), greaterThan(double.parse(box.group(2)!)));
  });

  test('an empty period still prints', () async {
    final empty = ReportExport(
      kind: ReportExportKind.wallet,
      startDate: DateTime(2026, 12, 1),
      endDate: DateTime(2026, 12, 1),
      generatedAt: DateTime(2026, 12, 1),
    );
    expect(latin1.decode(await buildReportPdf(empty, brand)).startsWith('%PDF-'), isTrue);
  });
}
