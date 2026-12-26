import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../brand/brand.dart';

/// The icon of the brand file on its colour, as in the launcher. The name of the app stands beside it, so it has no label.
class BrandLogo extends StatefulWidget {
  const BrandLogo({super.key});

  @override
  State<BrandLogo> createState() => _BrandLogoState();
}

class _BrandLogoState extends State<BrandLogo> {
  static const _size = 72.0;

  Uint8List? _icon;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final icon = await const MethodChannel('kaar/brand').invokeMethod<Uint8List>('icon');
      if (mounted) setState(() => _icon = icon);
    } on MissingPluginException {
      // Only Android has the picture. The coloured square stays empty elsewhere.
    }
  }

  @override
  Widget build(BuildContext context) {
    final icon = _icon;

    return ExcludeSemantics(
      child: Align(
        alignment: AlignmentDirectional.centerStart,
        child: Container(
          width: _size,
          height: _size,
          padding: const EdgeInsets.all(11),
          decoration: BoxDecoration(color: Brand.current.seed, borderRadius: BorderRadius.circular(16)),
          child: icon == null ? null : Image.memory(icon, filterQuality: FilterQuality.medium),
        ),
      ),
    );
  }
}
