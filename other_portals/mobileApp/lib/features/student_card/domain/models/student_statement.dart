import 'package:equatable/equatable.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';

/// One ledger line on a student's card, with the balance after it.
class StatementLine extends Equatable {
  const StatementLine({
    required this.id,
    required this.date,
    required this.type,
    this.description = '',
    this.reference = '',
    this.credit = 0,
    this.debit = 0,
    this.balance = 0,
  });

  factory StatementLine.fromJson(Map<String, dynamic> j) => StatementLine(
        id: asNum(j['id']).toInt(),
        date: asStr(j['date']),
        type: asStr(j['type']),
        description: asStr(j['description']),
        reference: asStr(j['reference']),
        credit: asNum(j['credit']).toDouble(),
        debit: asNum(j['debit']).toDouble(),
        balance: asNum(j['balance']).toDouble(),
      );

  final int id;
  final String date;

  /// "Top-up", "Purchase", "Return", "Top-up refund"…
  final String type;
  final String description;
  final String reference;

  /// Money onto the card.
  final double credit;

  /// Money off the card.
  final double debit;
  final double balance;

  bool get isIn => credit > 0;
  double get amount => isIn ? credit : debit;

  @override
  List<Object?> get props => [id, date, type, description, reference, credit, debit, balance];
}

/// A card statement for a period (`App\Actions\Student\GetStatementAction`) —
/// the same figures as the web Statement tab and the parent portal.
class StudentStatement extends Equatable {
  const StudentStatement({
    this.opening = 0,
    this.closing = 0,
    this.credit = 0,
    this.debit = 0,
    this.lines = const [],
  });

  factory StudentStatement.fromJson(Map<String, dynamic> j) => StudentStatement(
        opening: asNum(j['opening']).toDouble(),
        closing: asNum(j['closing']).toDouble(),
        credit: asNum(j['credit']).toDouble(),
        debit: asNum(j['debit']).toDouble(),
        lines: [
          for (final r in (j['rows'] as List<dynamic>? ?? const []))
            StatementLine.fromJson(Map<String, dynamic>.from(r as Map)),
        ],
      );

  final double opening;
  final double closing;
  final double credit;
  final double debit;

  /// Oldest first, as the ledger runs.
  final List<StatementLine> lines;

  @override
  List<Object?> get props => [opening, closing, credit, debit, lines];
}
