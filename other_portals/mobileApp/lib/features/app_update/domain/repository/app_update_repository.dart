import '../models/app_release_model.dart';

abstract class AppUpdateRepository {
  /// The newest published APK for [variant] (`sunmi`; empty = default build),
  /// or null when none has been published.
  Future<AppRelease?> latestRelease({String variant = ''});
}
