import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:invo/shared/utils/components/app_strings.dart';
import 'package:invo/shared/utils/components/theme/index.dart';
import 'package:invo/shared/widgets/astra_snack.dart';
import 'package:invo/shared/widgets/astra_widgets.dart';

import '../../logic/app_update_cubit/app_update_cubit.dart';

/// "Update available" on Android when the site has a newer APK. Tapping opens
/// the download in the browser, which saves the APK and offers to install it.
/// Takes no space when there is nothing to offer (or on iOS, which can't
/// sideload).
class AppUpdateCard extends StatefulWidget {
  const AppUpdateCard({super.key});

  @override
  State<AppUpdateCard> createState() => _AppUpdateCardState();
}

class _AppUpdateCardState extends State<AppUpdateCard> {
  static const _channel = MethodChannel('qloud/files');

  static bool get _android => !kIsWeb && defaultTargetPlatform == TargetPlatform.android;

  @override
  void initState() {
    super.initState();
    if (_android) context.read<AppUpdateCubit>().check();
  }

  Future<void> _download(String url) async {
    var opened = false;
    try {
      opened = await _channel.invokeMethod<bool>('openUrl', {'url': url}) ?? false;
    } on PlatformException catch (_) {
      // No browser could take the link; reported below.
    }
    if (!opened && mounted) AstraSnack.error(context, AppStrings.couldNotOpenDownload);
  }

  @override
  Widget build(BuildContext context) {
    if (!_android) return const SizedBox.shrink();
    return BlocBuilder<AppUpdateCubit, AppUpdateState>(
      builder: (context, state) {
        final release = state.release;
        if (!state.hasUpdate || release == null) return const SizedBox.shrink();
        final p = context.astra;
        return Padding(
          padding: const EdgeInsets.only(bottom: 8),
          child: AstraCard(
            radius: 14,
            onTap: () => _download(release.downloadUrl),
            child: Row(
              children: [
                Icon(Icons.system_update_outlined, size: 20, color: p.primary),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('${AppStrings.updateAvailable} · v${release.version}',
                          style: ui(size: 13, weight: FontWeight.w700, color: p.ink)),
                      const SizedBox(height: 2),
                      Text(AppStrings.tapToDownloadUpdate, style: ui(size: 11.5, color: p.textMuted)),
                    ],
                  ),
                ),
                Icon(Icons.download_rounded, size: 18, color: p.primary),
              ],
            ),
          ),
        );
      },
    );
  }
}
