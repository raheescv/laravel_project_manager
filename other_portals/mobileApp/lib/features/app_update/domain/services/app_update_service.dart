import 'package:invo/shared/api/end_points.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/utils/router/http_utils/http_service.dart';

import '../models/app_release_model.dart';
import '../repository/app_update_repository.dart';

class AppUpdateService implements AppUpdateRepository {
  HttpService get _http => serviceLocator<HttpService>();

  @override
  Future<AppRelease?> latestRelease({String variant = ''}) async {
    final data = await _http.get(EndPoints.appLatestVersion,
        query: {if (variant.isNotEmpty) 'variant': variant}, auth: false);
    if (data is! Map) return null;
    final release = AppRelease.fromJson(Map<String, dynamic>.from(data));
    return release.version.isEmpty || release.downloadUrl.isEmpty ? null : release;
  }
}
