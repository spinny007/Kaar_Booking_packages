import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../brand/brand.dart';
import 'format.dart';

/// Help, contact and legal links of the company. Links that brand/app.json leaves empty are not shown.
class HelpLinks extends StatelessWidget {
  const HelpLinks({super.key, this.brand = Brand.current});

  final Brand brand;

  Future<void> _open(BuildContext context, Uri uri, String text) async {
    final messenger = ScaffoldMessenger.of(context);
    final failed = context.t.cannotOpen(text);
    final opened = await launchUrl(uri, mode: LaunchMode.externalApplication).catchError((_) => false);
    if (!opened) messenger.showSnackBar(SnackBar(content: Text(failed)));
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final links = <(IconData, String, String, Uri Function())>[
      (Icons.help_outline, t.help, brand.help, () => Uri.parse(brand.help)),
      (Icons.call_outlined, t.callUs, brand.phone, () => Uri(scheme: 'tel', path: brand.phone.replaceAll(RegExp(r'[^+0-9]'), ''))),
      (Icons.chat_outlined, t.whatsApp, brand.whatsApp, () => brand.whatsAppUri),
      (Icons.mail_outline, t.emailUs, brand.email, () => Uri(scheme: 'mailto', path: brand.email)),
      (Icons.language, t.website, brand.website, () => Uri.parse(brand.website)),
      (Icons.description_outlined, t.terms, brand.terms, () => Uri.parse(brand.terms)),
      (Icons.privacy_tip_outlined, t.privacy, brand.privacy, () => Uri.parse(brand.privacy)),
    ].where((link) => link.$3.trim().isNotEmpty);

    return Column(children: [
      for (final (icon, title, value, uri) in links)
        ListTile(
          contentPadding: EdgeInsets.zero,
          leading: Icon(icon),
          title: Text(title),
          // Web addresses are long and say little; a number or an email address is worth reading.
          subtitle: value.startsWith('http') ? null : Text(value),
          onTap: () => _open(context, uri(), value),
        ),
    ]);
  }
}
