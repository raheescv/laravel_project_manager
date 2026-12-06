import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:invo/features/student_card/domain/models/student_card.dart';

/// A student changed on this device: edited, topped up, or [deleted].
class StudentChange extends Equatable {
  const StudentChange(this.card, {this.deleted = false});

  final StudentCard card;
  final bool deleted;

  @override
  List<Object?> get props => [card, deleted];
}

/// The last student changed on this device (an edit, a top-up or deduction, a
/// delete). The Students list listens and rewrites or drops that row, so it
/// never reads stale after going back — without refetching the list.
class StudentUpdatesCubit extends Cubit<StudentChange?> {
  StudentUpdatesCubit() : super(null);

  void publish(StudentCard card) => emit(StudentChange(card));

  void publishDeleted(StudentCard card) => emit(StudentChange(card, deleted: true));
}
