import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:kaar_booking/core/api/api_client.dart';
import 'package:kaar_booking/core/auth/token_store.dart';
import 'package:kaar_booking/core/payment/payment_launcher.dart';
import 'package:kaar_booking/core/ui/format.dart';
import 'package:kaar_booking/features/auth/login_screen.dart';
import 'package:kaar_booking/features/booking_form/booking_form_screen.dart';
import 'package:kaar_booking/features/bookings/booking_screen.dart';
import 'package:kaar_booking/features/driver/driver_screen.dart';
import 'package:kaar_booking/features/home/home_screen.dart';

import 'api_client_test.dart' show FakeTokenStore;

class FakePayments implements PaymentLauncher {
  FakePayments(this.proof);

  final PaymentProof? proof;

  @override
  Future<PaymentProof?> open(Map<String, dynamic> order) async => proof;
}

Json rupees(int amount) => {'amount': amount * 100, 'currency': 'INR'};

Json booking([Json change = const {}]) => {
      'reference': 'KB1', 'status': 'pending_payment', 'origin': 'Srinagar', 'destination': 'Gulmarg', 'stops': [], 'departureAt': '2030-05-01T03:30:00Z', 'returnAt': null,
      'passengers': 2, 'total': rupees(1000), 'paid': rupees(0), 'balance': rupees(1000), 'cancellation': 'cancel', 'cancellationRequested': false, 'payable': true, 'onlinePayment': true,
      'paymentChoices': [{'code': 'deposit', 'total': rupees(300)}, {'code': 'full', 'total': rupees(1000)}],
      'quote': {'lines': [{'code': 'base_fare', 'total': rupees(1000)}]}, 'payments': [], 'refunds': [], 'invoice': null, 'vehicle': null, 'driver': null,
      ...change,
    };

http.Response answer(Object data, [int status = 200]) => http.Response.bytes(utf8.encode(jsonEncode(status < 300 ? {'data': data} : data)), status);

ApiClient api(Future<http.Response> Function(http.Request) handler) => ApiClient(
      baseUri: Uri.parse('https://booking.example/kaar/'),
      tokens: FakeTokenStore(TokenPair(accessToken: 'a', refreshToken: 'r', expiresAt: DateTime.utc(2030))),
      httpClient: MockClient(handler),
    );

Future<void> show(WidgetTester tester, Widget screen, {double textScale = 1}) async {
  tester.view.physicalSize = const Size(360, 740);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(MaterialApp(
    localizationsDelegates: AppLocalizations.localizationsDelegates,
    supportedLocales: AppLocalizations.supportedLocales,
    builder: (context, child) => MediaQuery(data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(textScale)), child: child!),
    home: screen is Scaffold || screen is HomeScreen || screen is BookingScreen || screen is LoginScreen ? screen : Scaffold(body: screen),
  ));
  await tester.pumpAndSettle();
}

Future<void> press(WidgetTester tester, Finder finder) async {
  // A field that was just filled may still be scrolling into view.
  await tester.pumpAndSettle();
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

void main() {
  test('two refused requests share one refresh', () async {
    var refreshes = 0;
    final client = api((request) async {
      if (request.url.path.endsWith('auth/refresh')) {
        refreshes++;
        await Future<void>.delayed(const Duration(milliseconds: 20));
        return answer({'accessToken': 'b', 'refreshToken': 's', 'accessExpiresAt': '2030-01-01T00:00:00Z'});
      }
      return request.headers['Authorization'] == 'Bearer b' ? answer([]) : answer({'code': 'authentication_required'}, 401);
    });

    await Future.wait([client.get('bookings'), client.get('driver/trips')]);

    expect(refreshes, 1);
  });

  test('a server problem during refresh does not sign out', () async {
    var signedOut = false;
    final client = api((request) async => request.url.path.endsWith('auth/refresh') ? answer({'code': 'refresh_failed'}, 500) : answer({}, 401))..onSignedOut = () => signedOut = true;

    await expectLater(client.get('bookings'), throwsA(isA<ApiException>()));
    expect(signedOut, isFalse);
  });

  test('an HTML error page is not shown as text', () async {
    await expectLater(api((_) async => http.Response('<html>', 503)).get('bookings'), throwsA(isA<ApiException>().having((error) => error.code, 'code', 'unreadable')));
  });

  testWidgets('a new customer adds the date of birth and keeps the code', (tester) async {
    final sent = <Json>[];
    var signedIn = false;
    await show(
      tester,
      LoginScreen(
        onSignedIn: () => signedIn = true,
        api: api((request) async {
          if (request.url.path.endsWith('challenge')) return answer({}, 202);
          sent.add(jsonDecode(request.body) as Json);
          return sent.last.containsKey('dateOfBirth')
              ? answer({'accessToken': 'a', 'refreshToken': 'r', 'accessExpiresAt': '2030-01-01T00:00:00Z'})
              : answer({'code': 'age_restricted', 'detail': 'You must be 18.'}, 422);
        }),
      ),
    );
    await press(tester, find.text('Send code'));
    expect(find.text('Enter your email address.'), findsOneWidget);
    await tester.enterText(find.byType(TextField), 'new@example.test');
    await press(tester, find.text('Send code'));
    await tester.enterText(find.byType(TextField), '123456');
    await press(tester, find.widgetWithText(FilledButton, 'Sign in'));
    expect(find.text('You must be 18.'), findsNothing);
    await press(tester, find.text('Date of birth'));
    await press(tester, find.text('OK'));
    await press(tester, find.widgetWithText(FilledButton, 'Sign in'));

    expect(signedIn, isTrue);
    expect(sent.last['otp'], '123456');
    expect(sent.last['dateOfBirth'], matches(r'^\d{4}-\d{2}-\d{2}$'));
  });

  group('payment', () {
    const proof = PaymentProof(orderId: 'order_1', paymentId: 'pay_1', signature: 's');
    Future<List<http.Request>> pay(WidgetTester tester, PaymentProof? proof, int verifyStatus) async {
      final requests = <http.Request>[];
      await show(
        tester,
        BookingScreen(
          reference: 'KB1',
          payments: FakePayments(proof),
          api: api((request) async {
            requests.add(request);
            if (request.url.path.endsWith('order')) return answer({'orderId': 'order_1', 'keyId': 'k', 'amount': 30000, 'currency': 'INR', 'bookingReference': 'KB1'}, 201);
            if (request.url.path.endsWith('verify')) return answer({}, verifyStatus);
            return answer(booking());
          }),
        ),
      );
      expect(find.text('Pay the deposit to confirm. The other ₹700.00 can be paid later.'), findsOneWidget);
      await press(tester, find.text('Pay deposit of ₹300.00'));
      return requests;
    }

    testWidgets('is reported to the server', (tester) async {
      final requests = await pay(tester, proof, 200);
      expect(jsonDecode(requests[1].body), {'bookingReference': 'KB1', 'choice': 'deposit'});
      expect(jsonDecode(requests[2].body), {'razorpay_order_id': 'order_1', 'razorpay_payment_id': 'pay_1', 'razorpay_signature': 's'});
      expect(find.text('We received your payment.'), findsOneWidget);
    });

    testWidgets('without a clear answer asks not to pay twice', (tester) async {
      await pay(tester, proof, 502);
      expect(find.textContaining('do not pay again'), findsOneWidget);
    });

    testWidgets('can be stopped', (tester) async {
      final requests = await pay(tester, null, 200);
      expect(requests.where((request) => request.url.path.endsWith('verify')), isEmpty);
      expect(find.text('The payment was not completed. You can try again.'), findsOneWidget);
    });
  });

  testWidgets('a paid booking asks before it is cancelled and an unknown status is no error', (tester) async {
    Json? sent;
    await show(
      tester,
      BookingScreen(
        reference: 'KB1',
        payments: FakePayments(null),
        api: api((request) async {
          if (request.method == 'POST') sent = jsonDecode(request.body) as Json;
          return answer(booking({'status': 'something_new', 'cancellation': 'request', 'paymentChoices': [], 'payable': false, 'cancellationRequested': sent != null}));
        }),
      ),
    );
    expect(find.text('Being processed'), findsOneWidget);
    await press(tester, find.text('Ask to cancel'));
    expect(find.textContaining('Your trip stays booked until then'), findsOneWidget);
    await tester.enterText(find.byType(TextField), 'Ill');
    await press(tester, find.widgetWithText(FilledButton, 'Ask to cancel'));
    expect(sent, {'reason': 'Ill'});
    expect(find.text('Cancellation requested'), findsOneWidget);
  });

  testWidgets('a request that got no answer is sent again with the same key', (tester) async {
    final keys = <String?>[];
    final bodies = <Json>[];
    String? opened;
    await show(
      tester,
      BookingFormScreen(
        onSent: (reference) => opened = reference,
        api: api((request) async {
          final path = request.url.path;
          if (path.endsWith('config')) return http.Response(jsonEncode({'bookingModes': ['with_driver', 'self_drive']}), 200);
          if (path.endsWith('packages')) return answer([]);
          if (path.endsWith('estimates')) {
            return answer({
              'days': 1, 'package': null,
              'vehicles': [
                {'vehicleTypeId': 4, 'title': 'Sedan', 'passengerCapacity': 4, 'offered': true, 'fits': true, 'total': rupees(5250), 'includedKm': 250, 'perExtraKm': rupees(21)},
                {'vehicleTypeId': 5, 'title': 'Hatchback', 'passengerCapacity': 1, 'offered': true, 'fits': false, 'total': null, 'includedKm': 0, 'perExtraKm': null},
              ],
            });
          }
          keys.add(request.headers['Idempotency-Key']);
          bodies.add(jsonDecode(request.body) as Json);
          if (keys.length == 1) throw http.ClientException('lost');
          if (keys.length == 3) return answer({'detail': 'Check the form.', 'code': 'invalid', 'errors': {'origin': 'We do not drive there.'}}, 422);
          return answer({'reference': 'KB9', 'status': 'pending_admin_review'}, 201);
        }),
      ),
    );

    await press(tester, find.text('See vehicles and prices'));
    expect(find.text('Fill this in.'), findsNWidgets(3));
    await tester.enterText(find.byKey(const ValueKey('origin')), 'Srinagar');
    await tester.enterText(find.byKey(const ValueKey('destination')), 'Gulmarg');
    await press(tester, find.text('Departure'));
    await press(tester, find.text('OK'));
    await press(tester, find.text('OK'));
    await press(tester, find.text('See vehicles and prices'));
    expect(find.textContaining('Too small for your group'), findsOneWidget);
    expect(find.textContaining('Up to 250 km, then ₹21.00 per km'), findsOneWidget);
    await press(tester, find.text('Sedan'));
    await tester.enterText(find.byKey(const ValueKey('phone')), '9845000001');
    await press(tester, find.text('Send booking request'));
    expect(opened, isNull);
    await press(tester, find.text('Send booking request'));

    expect(opened, 'KB9');
    expect(keys[0], keys[1]);
    expect(bodies[0]['vehicleTypeId'], 4);
    expect(bodies[0]['departureAt'], endsWith('Z'));

    await tester.enterText(find.byKey(const ValueKey('origin')), 'Leh');
    await press(tester, find.text('Send booking request'));
    expect(keys[2], isNot(keys[1]));
    expect(find.text('We do not drive there.'), findsOneWidget);
  });

  testWidgets('the driving tab is only for drivers', (tester) async {
    for (final driver in [false, true]) {
      await show(
        tester,
        HomeScreen(
          key: ValueKey(driver),
          payments: FakePayments(null),
          api: api((request) async => request.url.path.endsWith('driver/trips')
              ? (driver ? answer([]) : answer({'code': 'driver_profile_required'}, 403))
              : http.Response(jsonEncode({'data': [], 'meta': {'pagination': {'nextCursor': null}}}), 200)),
        ),
      );
      expect(find.text('Driving'), driver ? findsOneWidget : findsNothing);
    }
  });

  testWidgets('the driver sees why a trip cannot start, also with large text', (tester) async {
    await show(
      tester,
      textScale: 2,
      DriverScreen(
        api: api((_) async => answer([
              {
                'reference': 'KB1', 'status': 'allocated', 'customerName': 'Leena', 'customerPhone': '9845000001', 'origin': 'Srinagar', 'destination': 'Gulmarg', 'stops': [],
                'departureAt': '2030-05-01T03:30:00Z', 'passengers': 2, 'vehicle': {'name': 'Dzire', 'registrationNumber': 'JK01AB1001'}, 'startableFrom': '2030-04-30T21:30:00Z',
                'action': 'none', 'problem': 'You can start this trip from 6 hours before departure.',
              },
            ])),
      ),
    );
    expect(find.text('You can start this trip from 6 hours before departure.'), findsOneWidget);
    expect(find.text('Start trip'), findsNothing);
    await expectLater(tester, meetsGuideline(androidTapTargetGuideline));
    await expectLater(tester, meetsGuideline(labeledTapTargetGuideline));
    await expectLater(tester, meetsGuideline(textContrastGuideline));
  });
}
