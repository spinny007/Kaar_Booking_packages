import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import 'core/api/api_client.dart';
import 'core/auth/token_store.dart';
import 'core/payment/payment_launcher.dart';
import 'core/ui/format.dart';
import 'features/auth/login_screen.dart';
import 'features/home/home_screen.dart';

void main() => runApp(const KaarApp());

class KaarApp extends StatefulWidget {
  const KaarApp({
    super.key,
    this.apiUrl = const String.fromEnvironment('KAAR_API_URL', defaultValue: 'https://example.invalid/api/index.php/v1/kaar/'),
    this.payments = const RazorpayLauncher(),
    this.tokens = const TokenStore(FlutterSecureStorage(aOptions: AndroidOptions(encryptedSharedPreferences: true))),
  });

  final String apiUrl;
  final PaymentLauncher payments;
  final TokenStore tokens;

  @override
  State<KaarApp> createState() => _KaarAppState();
}

class _KaarAppState extends State<KaarApp> {
  final _navigator = GlobalKey<NavigatorState>();
  late final ApiClient _api;
  bool? _signedIn;

  @override
  void initState() {
    super.initState();
    _api = ApiClient(baseUri: Uri.parse(widget.apiUrl.endsWith('/') ? widget.apiUrl : '${widget.apiUrl}/'), tokens: widget.tokens, onSignedOut: () {
      _navigator.currentState?.popUntil((route) => route.isFirst);
      setState(() => _signedIn = false);
    });
    // Unreadable storage, for example after moving to a new phone, means signing in again.
    widget.tokens.read().then((pair) => pair != null, onError: (_) => false).then((value) {
      if (mounted) setState(() => _signedIn = value);
    });
  }

  ThemeData _theme(Brightness brightness) => ThemeData(colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xff1268e8), brightness: brightness));

  @override
  Widget build(BuildContext context) => MaterialApp(
        navigatorKey: _navigator,
        onGenerateTitle: (context) => context.t.appName,
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        theme: _theme(Brightness.light),
        darkTheme: _theme(Brightness.dark),
        home: switch (_signedIn) {
          null => const Scaffold(body: Center(child: CircularProgressIndicator())),
          true => HomeScreen(api: _api, payments: widget.payments),
          false => LoginScreen(api: _api, onSignedIn: () => setState(() => _signedIn = true)),
        },
      );
}
