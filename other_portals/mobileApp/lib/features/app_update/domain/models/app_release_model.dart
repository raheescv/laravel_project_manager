import 'package:equatable/equatable.dart';
import 'package:invo/shared/domain/helpers/formatters.dart';

/// The newest APK published on the site — `/api/v1/app/latest-version`.
class AppRelease extends Equatable {
  const AppRelease({required this.version, required this.downloadUrl, this.variant, this.size = 0});

  factory AppRelease.fromJson(Map<String, dynamic> j) => AppRelease(
        version: asStr(j['version']),
        downloadUrl: asStr(j['download_url']),
        variant: j['variant'] == null ? null : asStr(j['variant']),
        size: asNum(j['size']).toInt(),
      );

  final String version;
  final String downloadUrl;
  final String? variant;
  final int size;

  /// True when [version] (`1.10.0`) is higher than [installed] (`1.9.2`),
  /// compared part by part so 10 sorts after 9.
  bool isNewerThan(String installed) {
    final a = _parts(version);
    final b = _parts(installed);
    for (var i = 0; i < 4; i++) {
      if (a[i] != b[i]) return a[i] > b[i];
    }
    return false;
  }

  static List<int> _parts(String v) {
    final parts = v.split('+').first.split('.').map((p) => int.tryParse(p) ?? 0).toList();
    return [...parts, 0, 0, 0, 0].take(4).toList();
  }

  @override
  List<Object?> get props => [version, downloadUrl, variant, size];
}
