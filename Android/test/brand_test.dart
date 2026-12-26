import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:kaar_booking/core/brand/brand.dart';
import 'package:kaar_booking/core/ui/format.dart';
import 'package:kaar_booking/core/ui/help_links.dart';

void main() {
  test('the address of the site becomes the address of the API', () {
    for (final server in ['https://cars.example', 'https://cars.example/', 'https://cars.example/api/index.php/v1/kaar', ' https://cars.example/api/index.php/v1/kaar/ ']) {
      expect(Brand(server: server).apiUri.toString(), 'https://cars.example/api/index.php/v1/kaar/');
    }
    expect(const Brand(server: 'https://cars.example/shop').apiUri.toString(), 'https://cars.example/shop/api/index.php/v1/kaar/');
  });

  test('every setting in brand/app.json is used', () {
    final settings = (jsonDecode(File('brand/app.json').readAsStringSync()) as Map<String, dynamic>).keys;
    final code = File('lib/core/brand/brand.dart').readAsStringSync() + File('android/app/build.gradle.kts').readAsStringSync();
    for (final name in settings) {
      expect(code, contains(name), reason: name);
    }
  });

  testWidgets('only links that are filled in are shown', (tester) async {
    await tester.pumpWidget(const MaterialApp(
      localizationsDelegates: AppLocalizations.localizationsDelegates,
      supportedLocales: AppLocalizations.supportedLocales,
      home: Scaffold(body: HelpLinks(brand: Brand(phone: '+91 98450 00001', terms: 'https://cars.example/terms'))),
    ));
    expect(find.byType(ListTile), findsNWidgets(2));
    expect(find.text('+91 98450 00001'), findsOneWidget);
    expect(find.text('Terms'), findsOneWidget);
    expect(const Brand(whatsApp: '+91 98450-00001').whatsAppUri.toString(), 'https://wa.me/919845000001');
    expect(const Brand().hasLinks, isFalse);
  });
}
