part of 'app_update_cubit.dart';

class AppUpdateState extends Equatable {
  const AppUpdateState({this.status = DataFetchStatus.idle, this.release, this.installedVersion = ''});

  final DataFetchStatus status;
  final AppRelease? release;
  final String installedVersion;

  /// A newer APK than the installed build is published on the site.
  bool get hasUpdate =>
      release != null && installedVersion.isNotEmpty && release!.isNewerThan(installedVersion);

  AppUpdateState copyWith({DataFetchStatus? status, AppRelease? release, String? installedVersion}) =>
      AppUpdateState(
        status: status ?? this.status,
        release: release ?? this.release,
        installedVersion: installedVersion ?? this.installedVersion,
      );

  @override
  List<Object?> get props => [status, release, installedVersion];
}
