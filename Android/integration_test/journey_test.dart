import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:integration_test/integration_test.dart';
import 'package:kaar_booking/core/payment/payment_launcher.dart';
import 'package:kaar_booking/core/ui/widgets.dart';
import 'package:kaar_booking/main.dart';

const _api = String.fromEnvironment('KAAR_API_URL');
const _mail = String.fromEnvironment('KAAR_TEST_MAIL', defaultValue: 'http://127.0.0.1:8097');
const _razorpay = String.fromEnvironment('KAAR_TEST_RAZORPAY', defaultValue: 'http://127.0.0.1:8098');

/// Pays at the Razorpay stand-in of the test site. The real payment window is not part of this test.
class StandInPayments implements PaymentLauncher {
  final amounts = <int>[];

  @override
  Future<PaymentProof?> open(Map<String, dynamic> order) async {
    amounts.add(order['amount'] as int);
    final answer = await http.post(Uri.parse('$_razorpay/test/pay'), headers: {'Content-Type': 'application/json'}, body: jsonEncode({'order_id': order['orderId']}));
    final payment = jsonDecode(answer.body) as Map<String, dynamic>;

    return PaymentProof(orderId: payment['order_id'] as String, paymentId: payment['id'] as String, signature: payment['signature'] as String);
  }
}

final _usedMails = <String>{};

Future<String> _codeFor(String email) async {
  for (var attempt = 0; attempt < 40; attempt++) {
    final list = jsonDecode((await http.get(Uri.parse('$_mail/api/v1/search?query=${Uri.encodeQueryComponent('to:$email')}'))).body)['messages'] as List;

    for (final item in list.cast<Map<String, dynamic>>()) {
      if (!'${item['Subject']}'.contains('verification code') || DateTime.parse(item['Created'] as String).isBefore(_started) || !_usedMails.add(item['ID'] as String)) continue;
      final text = jsonDecode((await http.get(Uri.parse('$_mail/api/v1/message/${item['ID']}'))).body)['Text'] as String;

      return RegExp(r'\b\d{6}\b').firstMatch(text)!.group(0)!;
    }
    await Future<void>.delayed(const Duration(milliseconds: 500));
  }

  throw StateError('No code for $email');
}

late DateTime _started;

/// Run tests/E2e/app-office.php of the Joomla package at the same time. See TEST_PLAN.md.
void main() {
  IntegrationTestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('a customer books and pays, and the driver drives', (tester) async {
    _started = DateTime.now().subtract(const Duration(seconds: 5));
    final payments = StandInPayments();

    /// Waits for something on the screen, and loads the page again meanwhile when the office has to act.
    Future<void> until(Finder finder, {bool reload = false, int seconds = 30}) async {
      final end = DateTime.now().add(Duration(seconds: seconds));

      while (finder.evaluate().isEmpty) {
        if (DateTime.now().isAfter(end)) {
          final seen = find.byType(Text).evaluate().map((element) => (element.widget as Text).data).whereType<String>().join(' | ');
          fail('Did not see $finder. On the screen: $seen');
        }
        if (reload) await tester.fling(find.byType(RefreshIndicator).last, const Offset(0, 500), 1500);
        await tester.pump(const Duration(milliseconds: 100));
        for (var i = 0; i < (reload ? 15 : 2); i++) {
          await tester.pump(const Duration(milliseconds: 100));
        }
      }
      await tester.pumpAndSettle();
    }

    Future<void> tap(Finder finder) async {
      await until(finder);
      // The keyboard of a real device slides away in its own time.
      FocusManager.instance.primaryFocus?.unfocus();
      await tester.pump(const Duration(milliseconds: 600));
      await tester.pumpAndSettle();
      await tester.ensureVisible(finder.first);
      await tester.pumpAndSettle();
      await tester.tap(finder.first);
      await tester.pump(const Duration(milliseconds: 300));
    }

    Future<void> signIn(String email, {bool first = false}) async {
      await until(find.text('Send code'));
      await tester.enterText(find.byType(TextField), email);
      await tap(find.text('Send code'));
      await until(find.text('Enter the 6 digits we sent to $email.'));
      final code = await _codeFor(email);
      await tester.enterText(find.byType(TextField), code);
      await until(find.text(code));
      await tap(find.widgetWithText(BusyButton, 'Sign in'));

      if (first) {
        await tap(find.text('Date of birth'));
        // The calendar opens thirty years ago.
        await tap(find.text('OK'));
        await tester.pumpAndSettle();
        await tap(find.widgetWithText(BusyButton, 'Sign in'));
      }
      await until(find.byType(NavigationBar));
    }

    Future<void> signOut() async {
      await tap(find.text('Account'));
      await tap(find.text('Sign out'));
      await until(find.text('Send code'));
    }

    await tester.pumpWidget(KaarApp(apiUrl: _api, payments: payments));

    await signIn('app-customer@example.test', first: true);
    expect(find.text('Driving'), findsNothing);
    await tap(find.text('Book a trip'));
    await until(find.text('See vehicles and prices'));
    await tap(find.text('See vehicles and prices'));
    await until(find.text('Fill this in.'));
    expect(find.text('Fill this in.'), findsNWidgets(3));

    await tester.enterText(find.byKey(const ValueKey('origin')), 'Srinagar airport');
    await tester.enterText(find.byKey(const ValueKey('destination')), 'Gulmarg');
    await tap(find.text('Departure'));
    await tap(find.text('OK'));
    await tester.pumpAndSettle();
    await tap(find.text('OK'));
    await tester.pumpAndSettle();
    await tap(find.text('See vehicles and prices'));
    await until(find.text('Any vehicle that fits'));
    await tap(find.byType(RadioListTile<int?>).at(1));
    await tester.enterText(find.byKey(const ValueKey('phone')), '9845000077');
    await tap(find.text('Send booking request'));
    await until(find.text('We check availability and send you a price. Nothing is due yet.'));

    // The office sends a price with a deposit.
    await until(find.text('Pay deposit of ₹3,150.00'), reload: true, seconds: 60);
    expect(find.text('Pay everything, ₹10,500.00'), findsOneWidget);
    await tap(find.text('Pay deposit of ₹3,150.00'));
    await until(find.text('We received your payment.'));

    // The office assigns a vehicle. The balance can be paid now.
    await until(find.text('Your vehicle'), reload: true, seconds: 60);
    expect(find.textContaining('Bilal Ahmad'), findsOneWidget);
    await tap(find.text('Pay ₹7,350.00'));
    await until(find.text('We received your payment.'));
    expect(find.text('Still to pay'), findsNothing);
    expect(payments.amounts, [315000, 735000]);
    await tester.pageBack();
    await tester.pumpAndSettle();
    await signOut();

    await signIn('app-driver@example.test');
    await until(find.text('Driving'));
    await tap(find.text('Start trip'));
    await tap(find.text('Complete trip'));
    await until(find.text('Is the trip finished?'));
    await tap(find.descendant(of: find.byType(AlertDialog), matching: find.text('Complete trip')));
    await until(find.byType(Card));
    await signOut();

    await signIn('app-customer@example.test');
    await tap(find.textContaining('Srinagar airport'));
    await until(find.textContaining('Invoice '), reload: true, seconds: 60);
    await tap(find.textContaining('Invoice '));
    await until(find.text('Before tax'));
    expect(find.text('₹10,000.00'), findsWidgets);
    expect(find.text('Kaar Test Travels'), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();
    await tester.pageBack();
    await tester.pumpAndSettle();
    await signOut();
  }, timeout: const Timeout(Duration(minutes: 9)));
}
