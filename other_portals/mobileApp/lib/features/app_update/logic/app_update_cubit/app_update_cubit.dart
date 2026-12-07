import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:package_info_plus/package_info_plus.dart';
import 'package:invo/shared/domain/constants/app_config.dart';
import 'package:invo/shared/domain/constants/data_fetching_status.dart';
import 'package:invo/shared/utils/router/http_utils/common_exception.dart';

import '../../domain/models/app_release_model.dart';
import '../../domain/repository/app_update_repository.dart';

part 'app_update_state.dart';

/// Whether the site has a newer APK than this install. Checked once per
/// launch; a failed check stays quiet — an update notice is never worth an
/// error on screen.
class AppUpdateCubit extends Cubit<AppUpdateState> {
  AppUpdateCubit(this._repo, {Future<String> Function()? installedVersion})
      : _installedVersion = installedVersion ?? _platformVersion,
        super(const AppUpdateState());

  final AppUpdateRepository _repo;
  final Future<String> Function() _installedVersion;

  static Future<String> _platformVersion() async => (await PackageInfo.fromPlatform()).version;

  Future<void> check() async {
    if (state.status == DataFetchStatus.waiting || state.status == DataFetchStatus.success) return;
    emit(state.copyWith(status: DataFetchStatus.waiting));
    try {
      final installed = await _installedVersion();
      final release = await _repo.latestRelease(variant: AppConfig.envAppVariant);
      emit(AppUpdateState(status: DataFetchStatus.success, release: release, installedVersion: installed));
    } on ApiException catch (_) {
      // Offline or the site is unreachable: try again on the next launch.
      emit(state.copyWith(status: DataFetchStatus.failed));
    } catch (_) {
      // No package info (tests / unsupported platform) or a malformed reply.
      emit(state.copyWith(status: DataFetchStatus.failed));
    }
  }
}
