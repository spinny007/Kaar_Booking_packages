import 'package:flutter/painting.dart';

/// Everything that differs from one company to the next. The values come from brand/app.json when the app is built;
/// android/app/build.gradle.kts reads the name, ID, colour and icon from the same file.
class Brand {
  const Brand({
    this.server = '',
    this.name = 'Kaar Booking',
    this.color = '#1268E8',
    this.help = '',
    this.website = '',
    this.terms = '',
    this.privacy = '',
    this.phone = '',
    this.whatsApp = '',
    this.email = '',
  });

  static const current = Brand(
    server: String.fromEnvironment('KAAR_SERVER_URL'),
    name: String.fromEnvironment('KAAR_APP_NAME', defaultValue: 'Kaar Booking'),
    color: String.fromEnvironment('KAAR_COLOR', defaultValue: '#1268E8'),
    help: String.fromEnvironment('KAAR_HELP_URL'),
    website: String.fromEnvironment('KAAR_WEBSITE_URL'),
    terms: String.fromEnvironment('KAAR_TERMS_URL'),
    privacy: String.fromEnvironment('KAAR_PRIVACY_URL'),
    phone: String.fromEnvironment('KAAR_SUPPORT_PHONE'),
    whatsApp: String.fromEnvironment('KAAR_SUPPORT_WHATSAPP'),
    email: String.fromEnvironment('KAAR_SUPPORT_EMAIL'),
  );

  static const _apiPath = '/api/index.php/v1/kaar/';

  final String server, name, color, help, website, terms, privacy, phone, whatsApp, email;

  /// The address of the Joomla site is enough. A site in a folder, such as https://example.com/shop, works as well.
  Uri get apiUri {
    final address = server.trim().replaceFirst(RegExp(r'(/api/index\.php/v1/kaar)?/*$'), '');

    return Uri.parse('${address.isEmpty ? 'https://example.invalid' : address}$_apiPath');
  }

  Color get seed => Color(0xff000000 | int.parse(color.replaceFirst('#', ''), radix: 16));

  bool get hasLinks => [help, website, terms, privacy, phone, whatsApp, email].any((value) => value.isNotEmpty);

  /// Digits with the country code, the way wa.me needs them.
  Uri get whatsAppUri => Uri.parse('https://wa.me/${whatsApp.replaceAll(RegExp(r'\D'), '')}');
}
