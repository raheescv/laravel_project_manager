import 'package:flutter_test/flutter_test.dart';
import 'package:invo/features/app_update/domain/models/app_release_model.dart';
import 'package:invo/features/app_update/domain/repository/app_update_repository.dart';
import 'package:invo/features/app_update/logic/app_update_cubit/app_update_cubit.dart';
import 'package:invo/shared/domain/constants/data_fetching_status.dart';
import 'package:invo/shared/utils/router/http_utils/common_exception.dart';

class _FakeUpdates implements AppUpdateRepository {
  _FakeUpdates(this.release, {this.fail = false});

  final AppRelease? release;
  final bool fail;
  int calls = 0;

  @override
  Future<AppRelease?> latestRelease({String variant = ''}) async {
    calls++;
    if (fail) throw ApiException('offline');
    return release;
  }
}

AppRelease _release(String version) => AppRelease(version: version, downloadUrl: 'https://demo.example.com/app/download');

void main() {
  test('compares versions part by part', () {
    expect(_release('1.10.0').isNewerThan('1.9.9'), isTrue);
    expect(_release('1.4.1').isNewerThan('1.4.0'), isTrue);
    expect(_release('1.4.0').isNewerThan('1.4.0'), isFalse);
    expect(_release('1.4').isNewerThan('1.4.0'), isFalse);
    expect(_release('1.3.9').isNewerThan('1.4.0'), isFalse);
  });

  test('offers the update when the site has a newer build', () async {
    final cubit = AppUpdateCubit(_FakeUpdates(_release('1.5.0')), installedVersion: () async => '1.4.0');
    await cubit.check();
    expect(cubit.state.status, DataFetchStatus.success);
    expect(cubit.state.hasUpdate, isTrue);
  });

  test('stays quiet when this install is current or nothing is published', () async {
    final current = AppUpdateCubit(_FakeUpdates(_release('1.4.0')), installedVersion: () async => '1.4.0');
    await current.check();
    expect(current.state.hasUpdate, isFalse);

    final none = AppUpdateCubit(_FakeUpdates(null), installedVersion: () async => '1.4.0');
    await none.check();
    expect(none.state.hasUpdate, isFalse);
  });

  test('checks once per launch and swallows a failed check', () async {
    final repo = _FakeUpdates(_release('1.5.0'));
    final cubit = AppUpdateCubit(repo, installedVersion: () async => '1.4.0');
    await cubit.check();
    await cubit.check();
    expect(repo.calls, 1);

    final offline = AppUpdateCubit(_FakeUpdates(null, fail: true), installedVersion: () async => '1.4.0');
    await offline.check();
    expect(offline.state.status, DataFetchStatus.failed);
    expect(offline.state.hasUpdate, isFalse);
  });
}
