import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:invo/features/admin/widgets/report_pdf.dart';
import 'package:invo/features/admin/widgets/report_thermal_pdf.dart';
import 'package:invo/shared/domain/models/index.dart';

/// The Card Recharges report on paper — A4 and both roll widths — for the
/// whole history and for one cashier's own entries.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  ReportExport export({bool ownOnly = false}) => ReportExport(
        kind: ReportExportKind.recharges,
        startDate: DateTime(2026, 12, 1),
        endDate: DateTime(2026, 12, 6),
        generatedAt: DateTime(2026, 12, 6, 9),
        lines: [
          ReportExportLine.recharge(const {
            'student_id': '31', 'student_name': 'Sara Ahmed', 'date': '2026-12-06', 'time': '10:42',
            'type': 'topup', 'channel': 'Office', 'method': 'Cash', 'reference': null, 'recorded_by': 'Maya Chen',
            'amount': 100,
          }),
          // A refund, an online payment and an Arabic name.
          ReportExportLine.recharge(const {
            'student_id': '32', 'student_name': 'عمر علي', 'date': '2026-12-05T00:00:00.000000Z', 'time': '09:15',
            'type': 'refund', 'channel': 'Online', 'method': 'QPay', 'reference': 'PUN123', 'recorded_by': 'Ahmed Saleh',
            'amount': -20,
          }),
        ],
        lineCount: 2,
        totalAmount: 80,
        totalRefunds: 20,
        staffCount: 2,
        ownOnly: ownOnly,
      );

  const brand = ReportPdfBrand(companyName: 'Astra School', branchName: 'Lusail', preparedBy: 'Maya Chen', preparedById: '14');

  bool isPdf(List<int> bytes) => bytes.length > 1000 && ascii.decode(bytes.sublist(0, 5)) == '%PDF-';

  test('the recharge line reads the API row', () {
    final lines = export().lines;
    expect(lines.first.name, 'Sara Ahmed');
    expect(lines.first.date, '2026-12-06 10:42');
    expect(lines.first.method, 'Office · Cash');
    expect(lines.first.staff, 'Maya Chen');
    expect(lines.first.isRefund, isFalse);
    expect(lines.last.date, '2026-12-05 09:15');
    expect(lines.last.method, 'Online · QPay · PUN123');
    expect(lines.last.isRefund, isTrue);
    expect(export().totalTopups, 100);
    expect(export().fileName, 'card-recharges_2026-12-01_2026-12-06.pdf');
  });

  test('builds the A4 recharge report for everyone and for one cashier', () async {
    expect(isPdf(await buildReportPdf(export(), brand)), isTrue);
    expect(isPdf(await buildReportPdf(export(ownOnly: true), brand)), isTrue);
  });

  test('builds the recharge report on both roll widths', () async {
    for (final width in PaperWidth.values) {
      expect(isPdf(await buildBreakdownThermalPdf(export(), brand, width)), isTrue, reason: width.label);
      expect(isPdf(await buildBreakdownThermalPdf(export(ownOnly: true), brand, width)), isTrue, reason: width.label);
    }
  });

  test('an empty period still prints', () async {
    final empty = ReportExport(
      kind: ReportExportKind.recharges,
      startDate: DateTime(2026, 12, 1),
      endDate: DateTime(2026, 12, 1),
      generatedAt: DateTime(2026, 12, 1),
    );
    expect(isPdf(await buildReportPdf(empty, brand)), isTrue);
    expect(isPdf(await buildBreakdownThermalPdf(empty, brand, PaperWidth.mm80)), isTrue);
  });
}
