import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:google_fonts/google_fonts.dart';

import 'package:invo/features/student_card/domain/models/student_card.dart';
import 'package:invo/features/student_card/domain/repository/student_card_repository.dart';
import 'package:invo/features/student_card/domain/models/student_profile.dart';
import 'package:invo/features/student_card/domain/models/student_registration.dart';
import 'package:invo/features/student_card/domain/models/student_statement.dart';
import 'package:invo/features/student_card/domain/models/students_page.dart';
import 'package:invo/features/student_card/domain/repository/student_repository.dart';
import 'package:invo/features/student_card/logic/registrations_cubit/registrations_cubit.dart';
import 'package:invo/features/student_card/logic/student_card_cubit/student_card_cubit.dart';
import 'package:invo/features/student_card/logic/student_detail_cubit/student_detail_cubit.dart';
import 'package:invo/features/student_card/logic/student_form_cubit/student_form_cubit.dart';
import 'package:invo/features/student_card/logic/student_updates_cubit/student_updates_cubit.dart';
import 'package:invo/features/student_card/logic/students_cubit/students_cubit.dart';
import 'package:invo/features/student_card/screens/registrations_screen.dart';
import 'package:invo/features/student_card/screens/student_detail_screen.dart';
import 'package:invo/features/student_card/screens/student_form_screen.dart';
import 'package:invo/features/student_card/screens/students_screen.dart';
import 'package:invo/features/student_card/widgets/student_card_grid_tile.dart';
import 'package:invo/features/student_card/widgets/student_chrome.dart';
import 'package:invo/shared/domain/constants/mobile_permissions.dart';
import 'package:invo/shared/domain/models/index.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/utils/router/http_utils/common_exception.dart';
import 'package:invo/shared/widgets/astra_new_sale_fab.dart';
import 'package:invo/shared/widgets/astra_side_rail.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';

import 'support/test_harness.dart';

Map<String, dynamic> _row(int id, String name, double balance) => {
      'account_id': id,
      'name': name,
      'admission_no': 'NR$id',
      'grade': 'Grade 5',
      'section': 'B',
      'status': 'active',
      'card_uid': '04A21B${id}C',
      'card_status': 'active',
      'balance': balance,
    };

/// An in-memory school: the list, one student's page, a statement, and top-ups
/// that move the balance — or fail with [failTopupWith].
class _FakeStudents implements StudentRepository {
  final balances = <int, double>{1: 30, 2: 0};
  final lines = <Map<String, dynamic>>[
    {'id': 1, 'date': '2026-12-01', 'type': 'Top-up', 'description': 'Card top-up', 'credit': 30, 'debit': 0, 'balance': 30},
  ];
  String? failTopupWith;
  Map<String, String> lastFilters = const {};
  int statementCalls = 0;

  String _name(int id) => names[id] ?? (id == 1 ? 'Sara Ahmed' : 'Omar Ali');

  @override
  Future<StudentsPage> students({
    String search = '',
    String status = '',
    String cardStatus = '',
    String grade = '',
    String section = '',
    int page = 1,
  }) async {
    lastFilters = {'search': search, 'status': status, 'card_status': cardStatus, 'grade': grade, 'section': section};
    final q = search.toLowerCase();
    final rows = [
      for (final id in balances.keys) _row(id, _name(id), balances[id]!),
    ].where((r) => q.isEmpty || ['name', 'admission_no', 'card_uid'].any((k) => '${r[k]}'.toLowerCase().contains(q))).toList();
    return StudentsPage(
      rows: rows,
      total: rows.length,
      grades: const ['Grade 5', 'Grade 6'],
      sections: const ['B'],
    );
  }

  /// Cards linked through [_FakeCards], over the ones [_row] starts with.
  final cardUids = <int, String>{};

  @override
  Future<StudentProfile> student(int accountId) async => StudentProfile.fromJson({
        ..._row(accountId, _name(accountId), balances[accountId]!),
        if (cardUids[accountId] != null) 'card_uid': cardUids[accountId],
        'overdraft_limit': 10,
        'available': balances[accountId]! + 10,
        'guardians': [
          {'id': 1, 'name': 'Ahmed Saleh', 'mobile': '55123456', 'relation': 'father', 'is_primary': true},
        ],
        'topup_methods': [
          {'id': 5, 'name': 'Cash'},
          {'id': 6, 'name': 'Bank Card'},
        ],
      });

  final names = <int, String>{};
  StudentDraft? lastDraft;
  String? failSaveWith;
  String? failDeleteWith;

  @override
  Future<StudentProfile> create(StudentDraft draft) async {
    if (failSaveWith != null) throw ApiException(failSaveWith!, statusCode: 422);
    lastDraft = draft;
    final id = balances.keys.reduce((a, b) => a > b ? a : b) + 1;
    balances[id] = 0;
    names[id] = draft.name;
    return student(id);
  }

  @override
  Future<StudentProfile> update(int accountId, StudentDraft draft) async {
    if (failSaveWith != null) throw ApiException(failSaveWith!, statusCode: 422);
    lastDraft = draft;
    names[accountId] = draft.name;
    return student(accountId);
  }

  @override
  Future<void> delete(int accountId) async {
    if (failDeleteWith != null) throw ApiException(failDeleteWith!, statusCode: 422);
    balances.remove(accountId);
  }

  @override
  Future<StudentStatement> statement(int accountId, {String? fromDate, String? toDate}) async {
    statementCalls++;
    return StudentStatement.fromJson({'opening': 0, 'closing': balances[accountId], 'credit': 30, 'debit': 0, 'rows': lines});
  }

  @override
  Future<StudentProfile> topup(
    int accountId, {
    required TopupDirection direction,
    required double amount,
    required int paymentMethodId,
    required String reason,
  }) async {
    if (failTopupWith != null) throw ApiException(failTopupWith!, statusCode: 422);
    balances[accountId] = balances[accountId]! + (direction == TopupDirection.add ? amount : -amount);
    lines.add({'id': lines.length + 1, 'date': '2026-12-06', 'type': 'Top-up', 'description': reason, 'credit': amount, 'debit': 0, 'balance': balances[accountId]});
    return student(accountId);
  }

  /// Parent id → their family row, as `GET /students/registrations` sends it.
  final families = <int, Map<String, dynamic>>{
    7: {
      'id': 7, 'name': 'Huda Karim', 'mobile': '55001122', 'email': 'huda@example.com', 'is_new_parent': true,
      'submitted_at': '2026-12-05T09:00:00+03:00',
      'students': [
        {'account_id': 21, 'name': 'Yusuf Karim', 'grade': 'Grade 3', 'section': 'A', 'school': 'Doha Campus', 'notes': 'Nut allergy'},
        {'account_id': 22, 'name': 'Mariam Karim', 'grade': 'KG 2', 'school': 'Doha Campus'},
      ],
    },
    8: {
      'id': 8, 'name': 'Ahmed Saleh', 'mobile': '55123456', 'is_new_parent': false,
      'students': [
        {'account_id': 23, 'name': 'Noor Saleh', 'grade': 'Grade 1', 'school': 'Wakra Campus'},
      ],
    },
  };
  Map<String, Object?> lastRegistrationFilters = const {};
  String? failDecisionWith;
  bool inviteDelivered = true;
  final decided = <String>[];

  @override
  Future<RegistrationsPage> registrations({String search = '', int? school, String parentType = '', int page = 1}) async {
    lastRegistrationFilters = {'search': search, 'school': school, 'parent_type': parentType};
    final rows = families.values.where((f) => switch (parentType) {
          'new' => f['is_new_parent'] == true,
          'existing' => f['is_new_parent'] != true,
          _ => true,
        });
    final kids = families.values.fold<int>(0, (n, f) => n + (f['students'] as List).length);
    return RegistrationsPage.fromJson({
      'rows': rows.toList(),
      'current_page': 1,
      'last_page': 1,
      'total': rows.length,
      'stats': {'families': families.length, 'students': kids, 'existing': families.values.where((f) => f['is_new_parent'] != true).length},
      'schools': [
        {'id': 3, 'name': 'Doha Campus', 'count': 1},
        {'id': 4, 'name': 'Wakra Campus', 'count': 1},
      ],
    });
  }

  @override
  Future<RegistrationDecision> approveRegistration(int guardianId) async {
    if (failDecisionWith != null) throw ApiException(failDecisionWith!, statusCode: 422);
    final family = families.remove(guardianId)!;
    decided.add('approve $guardianId');
    final isNew = family['is_new_parent'] == true;
    return RegistrationDecision(message: 'Registration approved', delivered: isNew ? inviteDelivered : null);
  }

  @override
  Future<String> rejectRegistration(int guardianId) async {
    if (failDecisionWith != null) throw ApiException(failDecisionWith!, statusCode: 422);
    families.remove(guardianId);
    decided.add('reject $guardianId');
    return 'Registration rejected';
  }
}

/// Links a card by writing it onto [_FakeStudents]; [failWith] refuses.
class _FakeCards implements StudentCardRepository {
  _FakeCards(this.students);

  final _FakeStudents students;
  String? failWith;

  @override
  Future<StudentCard> link(int accountId, String uid) async {
    if (failWith != null) throw ApiException(failWith!, statusCode: 422);
    students.cardUids[accountId] = uid;
    return (await students.student(accountId)).card;
  }

  @override
  Future<StudentCard> lookup(String uid) => throw UnimplementedError();

  @override
  Future<List<Map<String, dynamic>>> cardsRaw() async => const [];

  @override
  Future<List<StudentCard>> search(String query) async => const [];
}

void main() {
  setUpAll(() => GoogleFonts.config.allowRuntimeFetching = false);

  group('cubits', () {
    test('the list sends its filters and keeps the grades the server offers', () async {
      final repo = _FakeStudents();
      final cubit = StudentsCubit(repo)
        ..setSearch('sara')
        ..setCardStatus('none')
        ..setGrade('Grade 5');
      addTearDown(cubit.close);

      final page = await cubit.fetchPage(1);

      expect(page.rows, hasLength(1));
      expect(repo.lastFilters, {'search': 'sara', 'status': 'active', 'card_status': 'none', 'grade': 'Grade 5', 'section': ''});
      expect(cubit.state.grades, ['Grade 5', 'Grade 6']);
      expect(cubit.state.isFiltered, isTrue);

      cubit.clearFilters();
      expect(cubit.state.isFiltered, isFalse);
      expect(cubit.state.search, 'sara');
    });

    test('a top-up updates the student, tells the list and re-reads the statement', () async {
      final repo = _FakeStudents();
      final updates = StudentUpdatesCubit();
      final cubit = StudentDetailCubit(repo, 1, updates: updates);
      addTearDown(cubit.close);
      addTearDown(updates.close);
      await cubit.load();
      final before = repo.statementCalls;

      final error = await cubit.topup(direction: TopupDirection.add, amount: 25, paymentMethodId: 5, reason: 'Cash at the office');

      expect(error, isNull);
      expect(cubit.state.profile!.card.balance, 55);
      expect(updates.state?.card.accountId, 1);
      expect(updates.state?.card.balance, 55);
      expect(updates.state?.deleted, isFalse);
      expect(repo.statementCalls, before + 1);
      expect(cubit.state.statement!.lines.last.description, 'Cash at the office');
      expect(cubit.state.saving, isFalse);
    });

    test('a refused top-up hands back the server message and changes nothing', () async {
      final repo = _FakeStudents()..failTopupWith = 'The card holds QAR 30.00, so QAR 40.00 cannot be taken off it.';
      final updates = StudentUpdatesCubit();
      final cubit = StudentDetailCubit(repo, 1, updates: updates);
      addTearDown(cubit.close);
      addTearDown(updates.close);
      await cubit.load();

      final error = await cubit.topup(direction: TopupDirection.deduct, amount: 40, paymentMethodId: 5, reason: 'Refund');

      expect(error, contains('cannot be taken off'));
      expect(cubit.state.profile!.card.balance, 30);
      expect(updates.state, isNull);
      expect(cubit.state.saving, isFalse);
    });
  });

  group('student crud cubits', () {
    const draft = StudentDraft(
      name: 'Lina Hassan',
      admissionNo: 'ADM-7781',
      gender: 'female',
      guardians: [GuardianDraft(name: 'Hassan Ali', mobile: '55998877', isPrimary: true)],
    );

    test('adding a student returns them and tells the list', () async {
      final repo = _FakeStudents();
      final updates = StudentUpdatesCubit();
      final cubit = StudentFormCubit(repo, null, updates: updates);
      addTearDown(cubit.close);
      addTearDown(updates.close);

      final saved = await cubit.save(draft);

      expect(saved?.card.name, 'Lina Hassan');
      expect(repo.lastDraft!.toJson()['guardians'], [
        {'name': 'Hassan Ali', 'mobile': '55998877', 'email': '', 'relation': 'father', 'isPrimary': true},
      ]);
      expect(updates.state?.card.accountId, saved!.card.accountId);
    });

    test('a refused save keeps the message for the form', () async {
      final repo = _FakeStudents()..failSaveWith = 'The admission no has already been taken.';
      final cubit = StudentFormCubit(repo, 1);
      addTearDown(cubit.close);
      await cubit.load();

      expect(await cubit.save(draft), isNull);
      expect(cubit.state.errorMessage, 'The admission no has already been taken.');
      expect(cubit.state.saving, isFalse);
      expect(cubit.state.profile?.card.name, 'Sara Ahmed');
    });

    test('deleting tells the list, and a refusal changes nothing', () async {
      final repo = _FakeStudents()..failDeleteWith = 'This student already has card transactions.';
      final updates = StudentUpdatesCubit();
      final cubit = StudentDetailCubit(repo, 1, updates: updates);
      addTearDown(cubit.close);
      addTearDown(updates.close);
      await cubit.load();

      expect(await cubit.delete(), contains('card transactions'));
      expect(updates.state, isNull);

      repo.failDeleteWith = null;
      expect(await cubit.delete(), isNull);
      expect(updates.state?.deleted, isTrue);
      expect(updates.state?.card.accountId, 1);
    });
  });

  group('screen', () {
    Future<_FakeStudents> pump(WidgetTester tester, Size size, {List<String>? permissions, Widget home = const StudentsScreen()}) async {
      final d = TestHarness();
      await d.init(admin: true);
      addTearDown(d.dispose);
      await d.storage.setSchoolEnabled(true);
      if (permissions != null) {
        d.authCubit.seedSession(ApiUser(
          id: '14',
          name: 'Maya Chen',
          code: 'EMP-014',
          email: 'maya@astra.co',
          mobile: '',
          designation: 'Office',
          role: 'staff',
          isAdmin: false,
          branchId: '3',
          daySessionStatus: 'open',
          daySessionDate: '2026-06-14',
          permissions: permissions,
        ));
      }
      final repo = _FakeStudents();
      final cards = _FakeCards(repo);
      serviceLocator
        ..registerLazySingleton<StudentRepository>(() => repo)
        ..registerLazySingleton<StudentCardRepository>(() => cards)
        ..registerFactory<StudentCardCubit>(() => StudentCardCubit(serviceLocator()))
        ..registerLazySingleton<StudentUpdatesCubit>(StudentUpdatesCubit.new)
        ..registerFactory<StudentsCubit>(() => StudentsCubit(serviceLocator()))
        ..registerFactory<RegistrationsCubit>(() => RegistrationsCubit(serviceLocator()))
        ..registerFactoryParam<StudentDetailCubit, int, void>((id, _) => StudentDetailCubit(serviceLocator(), id, updates: serviceLocator(), cards: serviceLocator()))
        ..registerFactoryParam<StudentFormCubit, int?, void>((id, _) => StudentFormCubit(serviceLocator(), id, updates: serviceLocator()));

      tester.view.physicalSize = size;
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      await tester.pumpWidget(MultiBlocProvider(
        providers: d.providers(),
        child: MaterialApp.router(
          theme: buildAstraTheme(AstraPresets.emeraldGold),
          routerConfig: GoRouter(routes: [
            GoRoute(path: '/', builder: (_, __) => home),
            GoRoute(path: '/students/new', builder: (_, __) => const StudentFormScreen()),
            GoRoute(
                path: '/students/:id/edit',
                builder: (_, st) => StudentFormScreen(accountId: int.parse(st.pathParameters['id']!))),
            GoRoute(path: '/students/:id', builder: (_, st) => StudentDetailScreen(accountId: int.parse(st.pathParameters['id']!))),
          ]),
        ),
      ));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));
      return repo;
    }

    testWidgets('lists students with their balance on a phone', (tester) async {
      await pump(tester, const Size(390, 844));

      expect(tester.takeException(), isNull);
      expect(find.text('Students'), findsOneWidget);
      expect(find.text('2 students'), findsOneWidget);
      expect(find.text('Sara Ahmed'), findsOneWidget);
      expect(find.text(Money.of(30)), findsOneWidget);
      expect(find.text('Active'), findsOneWidget);
      expect(find.text('All grades'), findsOneWidget);
    });

    testWidgets('on a tablet a student opens in a drawer over the list and a top-up reaches the list', (tester) async {
      await pump(tester, const Size(1097, 686));
      // The list takes the whole width, with the rows/tiles switch.
      expect(find.byTooltip('Tiles'), findsOneWidget);

      await tester.tap(find.text('Sara Ahmed'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));

      expect(tester.takeException(), isNull);
      expect(find.text('CARD BALANCE'), findsOneWidget);
      // A drawer from the right; the list stays beside it.
      expect(tester.getRect(find.byType(StudentDetailScreen)).right, 1097);
      expect(tester.getRect(find.byType(StudentDetailScreen)).width, lessThan(1097 * 0.7));
      expect(find.text('Ahmed Saleh'), findsOneWidget);
      expect(find.text('Top up'), findsOneWidget);
      expect(find.text('Deduct'), findsOneWidget);

      await tester.tap(find.text('Top up'));
      await tester.pumpAndSettle();
      expect(find.text('TOP UP CARD'), findsOneWidget);

      // Nothing typed: the sheet says what is missing instead of posting.
      await tester.tap(find.text('Record top-up'));
      await tester.pump();
      expect(find.text('Enter an amount greater than zero.'), findsOneWidget);

      final sheet = find.descendant(of: find.byType(BottomSheet), matching: find.byType(TextField));
      await tester.enterText(sheet.at(0), '25');
      await tester.enterText(sheet.at(1), 'Cash at the office');
      await tester.tap(find.text('Record top-up'));
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(find.text('TOP UP CARD'), findsNothing);
      expect(find.text(Money.of(55)), findsWidgets);

      // Back on the list, the row already reads the new balance.
      await tester.tap(find.byTooltip('Close'));
      await tester.pumpAndSettle();
      expect(find.text('CARD BALANCE'), findsNothing);
      expect(find.text(Money.of(55)), findsOneWidget);
      expect(find.text(Money.of(30)), findsNothing);
    });

    testWidgets('on a tablet Students is the first module in the side rail', (tester) async {
      late List<String> labels;
      await pump(tester, const Size(1097, 686), home: Builder(builder: (context) {
        labels = [for (final d in railDestinations(context)) d.label];
        return const SizedBox();
      }));

      expect(labels.first, 'Students');
      expect(labels.where((l) => l == 'Students'), hasLength(1));
    });

    testWidgets('a user with only student.view gets no add, edit or delete', (tester) async {
      await pump(tester, const Size(1097, 686), permissions: [PermissionSlug.studentView]);

      expect(find.text('Add'), findsNothing);
      await tester.tap(find.text('Sara Ahmed'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));

      expect(tester.takeException(), isNull);
      expect(find.text('CARD BALANCE'), findsOneWidget);
      expect(find.byTooltip('Student options'), findsNothing);
      expect(find.text('Top up'), findsNothing);
      expect(find.text('Replace card'), findsNothing);
    });

    testWidgets('edit and delete sit in the student menu for whoever may use them', (tester) async {
      await pump(tester, const Size(1097, 686), permissions: [PermissionSlug.studentView, PermissionSlug.studentDelete]);
      await tester.tap(find.text('Sara Ahmed'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));

      await tester.tap(find.byTooltip('Student options'));
      await tester.pumpAndSettle();
      expect(find.text('Edit student'), findsNothing);
      expect(find.text('Delete student'), findsOneWidget);

      await tester.tap(find.text('Delete student'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Delete'));
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      // The row is gone and the list is back at full width.
      expect(find.text('Sara Ahmed'), findsNothing);
      expect(find.text('All students'), findsNothing);
      expect(find.byType(StudentDetailScreen), findsNothing);
      expect(find.text('Sara Ahmed deleted'), findsOneWidget);
    });

    testWidgets('adds a student from the list', (tester) async {
      final repo = await pump(tester, const Size(1097, 686));

      await tester.tap(find.text('Add'));
      await tester.pumpAndSettle();
      expect(find.text('Add student'), findsWidgets);

      // Nothing typed: the form says what is missing instead of sending.
      await tester.tap(find.widgetWithText(AstraButton, 'Add student'));
      await tester.pump();
      expect(find.text('Enter the student\'s name.'), findsOneWidget);

      final fields = find.descendant(of: find.byType(StudentFormScreen), matching: find.byType(TextField));
      await tester.enterText(fields.at(0), 'Lina Hassan');
      await tester.enterText(fields.at(1), 'ADM-7781');
      await tester.tap(find.text('Female'));
      // The first parent card, further down: its name and mobile.
      final form = find.descendant(of: find.byType(StudentFormScreen), matching: find.byType(Scrollable)).first;
      await tester.scrollUntilVisible(find.text('Father'), 300, scrollable: form);
      final parent = find.descendant(
        of: find.ancestor(of: find.text('Father'), matching: find.byType(AstraCard)),
        matching: find.byType(TextField),
      );
      await tester.enterText(parent.at(0), 'Hassan Ali');
      await tester.enterText(parent.at(1), '55998877');
      await tester.tap(find.widgetWithText(AstraButton, 'Add student'));
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(repo.lastDraft?.name, 'Lina Hassan');
      expect(repo.lastDraft?.gender, 'female');
      // Status and the student's own contact are not asked: the server keeps them.
      expect(repo.lastDraft?.toJson().keys.toSet().intersection({'status', 'mobile', 'email', 'idNo', 'description'}), isEmpty);
      expect(repo.lastDraft?.guardians.single.mobile, '55998877');
      // The new student opens in the drawer; the list under it reloaded.
      expect(find.text('CARD BALANCE'), findsOneWidget);
      await tester.tap(find.byTooltip('Close'));
      await tester.pumpAndSettle();
      expect(find.text('3 students'), findsOneWidget);
    });

    testWidgets('registrations: lists waiting families and approves one', (tester) async {
      final repo = await pump(tester, const Size(390, 844), home: const RegistrationsScreen());

      expect(tester.takeException(), isNull);
      expect(find.text('2 families · 3 children · 1 already a parent here'), findsOneWidget);
      expect(find.text('Huda Karim'), findsOneWidget);
      expect(find.text('Yusuf Karim'), findsOneWidget);
      expect(find.text('Grade 3 - A · Doha Campus'), findsOneWidget);
      expect(find.text('New parent'), findsOneWidget);
      expect(find.text('Existing parent'), findsOneWidget);
      expect(find.text('Approving sends Huda Karim their parent portal invite.'), findsOneWidget);

      await tester.tap(find.widgetWithText(AstraButton, 'Approve').first);
      await tester.pumpAndSettle();
      expect(find.text('Approve Huda Karim?'), findsOneWidget);
      await tester.tap(find.widgetWithText(TextButton, 'Approve'));
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(repo.decided, ['approve 7']);
      expect(find.text('Huda Karim'), findsNothing);
      expect(find.text('1 family · 1 child · 1 already a parent here'), findsOneWidget);
      expect(find.text('Registration approved'), findsOneWidget);
    });

    testWidgets('registrations: reject asks first, and Cancel changes nothing', (tester) async {
      final repo = await pump(tester, const Size(390, 844), home: const RegistrationsScreen());

      await tester.tap(find.text('Reject').first);
      await tester.pumpAndSettle();
      expect(find.text('Reject Huda Karim?'), findsOneWidget);
      await tester.tap(find.text('Cancel'));
      await tester.pumpAndSettle();
      expect(repo.decided, isEmpty);
      expect(find.text('Huda Karim'), findsOneWidget);

      await tester.tap(find.text('Reject').first);
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(TextButton, 'Reject'));
      await tester.pumpAndSettle();
      expect(repo.decided, ['reject 7']);
      expect(find.text('Huda Karim'), findsNothing);
    });

    testWidgets('registrations: an undelivered invite and a refusal are both said', (tester) async {
      final repo = await pump(tester, const Size(390, 844), home: const RegistrationsScreen());
      repo.inviteDelivered = false;

      await tester.tap(find.widgetWithText(AstraButton, 'Approve').first);
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(TextButton, 'Approve'));
      await tester.pumpAndSettle();
      expect(find.textContaining('The invite could not be sent'), findsOneWidget);

      repo.failDecisionWith = 'This registration has already been handled.';
      await tester.tap(find.widgetWithText(AstraButton, 'Approve').first);
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(TextButton, 'Approve'));
      await tester.pumpAndSettle();
      expect(find.text('This registration has already been handled.'), findsOneWidget);
      expect(find.text('Ahmed Saleh'), findsOneWidget);
    });

    testWidgets('registrations: the parent filter narrows the list', (tester) async {
      final repo = await pump(tester, const Size(390, 844), home: const RegistrationsScreen());

      await tester.tap(find.text('All parents'));
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(CheckedPopupMenuItem<int>, 'Existing parents'));
      await tester.pumpAndSettle();

      expect(repo.lastRegistrationFilters['parent_type'], 'existing');
      expect(find.text('Huda Karim'), findsNothing);
      expect(find.text('Ahmed Saleh'), findsOneWidget);
    });

    testWidgets('registrations: student registration.view alone shows no decision buttons', (tester) async {
      await pump(tester, const Size(390, 844), home: const RegistrationsScreen(), permissions: [PermissionSlug.studentRegistrationView]);

      expect(find.text('Huda Karim'), findsOneWidget);
      expect(find.text('Approve'), findsNothing);
      expect(find.text('Reject'), findsNothing);
    });

    testWidgets('on a tablet the form is a drawer over the list, and the New Sale button hides while it is open', (tester) async {
      await pump(tester, const Size(1097, 686));
      expect(AstraNewSaleFab.hiddenBy.value, 0);

      await tester.tap(find.text('Add'));
      await tester.pumpAndSettle();
      expect(AstraNewSaleFab.hiddenBy.value, 1);
      // A drawer from the right, not a page: the list is still there beside it.
      final drawer = tester.getRect(find.byType(StudentFormScreen));
      expect(drawer.right, 1097);
      expect(drawer.width, lessThan(1097 * 0.7));
      expect(find.text('Sara Ahmed'), findsOneWidget);

      await tester.tap(find.byTooltip('Close'));
      await tester.pumpAndSettle();
      expect(find.text('Add student'), findsNothing);
      expect(AstraNewSaleFab.hiddenBy.value, 0);

      // Tapping the dimmed list beside it closes it too.
      await tester.tap(find.text('Add'));
      await tester.pumpAndSettle();
      await tester.tapAt(const Offset(60, 400));
      await tester.pumpAndSettle();
      expect(find.byType(StudentFormScreen), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('on a tablet Edit is a drawer over the student page and the page takes the saved name', (tester) async {
      final repo = await pump(tester, const Size(1097, 686));
      await tester.tap(find.text('Sara Ahmed'));
      await tester.pumpAndSettle();

      await tester.tap(find.byTooltip('Student options'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Edit student'));
      await tester.pumpAndSettle();
      expect(find.byType(StudentFormScreen), findsOneWidget);
      expect(find.text('CARD BALANCE'), findsOneWidget);

      final fields = find.descendant(of: find.byType(StudentFormScreen), matching: find.byType(TextField));
      await tester.enterText(fields.at(0), 'Sara Al-Ahmed');
      await tester.tap(find.widgetWithText(AstraButton, 'Save changes'));
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(repo.lastDraft?.name, 'Sara Al-Ahmed');
      expect(find.byType(StudentFormScreen), findsNothing);
      expect(find.descendant(of: find.byType(StudentHero), matching: find.text('Sara Al-Ahmed')), findsOneWidget);
    });

    testWidgets('a card is linked from the student page', (tester) async {
      final repo = await pump(tester, const Size(1097, 686), permissions: [PermissionSlug.studentView, PermissionSlug.studentCardAssign]);
      await tester.tap(find.text('Sara Ahmed'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));

      await tester.tap(find.text('Replace card'));
      await tester.pumpAndSettle();
      await tester.enterText(find.descendant(of: find.byType(BottomSheet), matching: find.byType(TextField)), '04FFEE11');
      await tester.tap(find.widgetWithText(AstraButton, 'Go'));
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(repo.cardUids[1], '04FFEE11');
      expect(find.text('Card 04FFEE11'), findsWidgets);
      // Said once, in the drawer — not again on the list beneath.
      expect(find.text('Card 04FFEE11 linked to Sara Ahmed'), findsOneWidget);
    });

    testWidgets('scanning a card on the list opens its student, whatever the filters', (tester) async {
      final repo = await pump(tester, const Size(1097, 686));

      await tester.tap(find.byTooltip('Scan a student card'));
      await tester.pumpAndSettle();
      expect(find.text('Tap a student card'), findsOneWidget);

      await tester.enterText(find.descendant(of: find.byType(BottomSheet), matching: find.byType(TextField)), '04a21b2c');
      await tester.tap(find.widgetWithText(AstraButton, 'Go'));
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(repo.lastFilters, {'search': '04a21b2c', 'status': '', 'card_status': '', 'grade': '', 'section': ''});
      expect(find.text('Tap a student card'), findsNothing);
      expect(find.text('CARD BALANCE'), findsOneWidget);
      expect(find.descendant(of: find.byType(StudentDetailScreen), matching: find.text('Omar Ali')), findsWidgets);
    });

    testWidgets('a scan that matches several students leaves them on the list', (tester) async {
      await pump(tester, const Size(1097, 686));

      await tester.tap(find.byTooltip('Scan a student card'));
      await tester.pumpAndSettle();
      await tester.enterText(find.descendant(of: find.byType(BottomSheet), matching: find.byType(TextField)), 'NR');
      await tester.tap(find.widgetWithText(AstraButton, 'Go'));
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(find.text('CARD BALANCE'), findsNothing);
      expect(find.text('2 students'), findsOneWidget);
    });

    testWidgets('on a tablet the list stays full width; a student opens over it and closing keeps the view', (tester) async {
      await pump(tester, const Size(1097, 686));

      await tester.tap(find.byTooltip('Tiles'));
      await tester.pumpAndSettle();
      expect(find.byType(StudentCardGridTile), findsNWidgets(2));

      await tester.tap(find.text('Sara Ahmed'));
      await tester.pumpAndSettle();
      expect(find.text('CARD BALANCE'), findsOneWidget);

      await tester.tap(find.byTooltip('Close'));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expect(find.text('CARD BALANCE'), findsNothing);
      expect(find.byType(StudentCardGridTile), findsNWidgets(2));
    });
  });
}
