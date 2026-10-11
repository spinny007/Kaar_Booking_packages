import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:kaar_booking/core/api/api_client.dart';
import 'package:kaar_booking/core/auth/token_store.dart';

final class FakeTokenStore extends TokenStore {
  FakeTokenStore([this.value]) : super(const FlutterSecureStorage());

  TokenPair? value;

  @override
  Future<TokenPair?> read() async => value;

  @override
  Future<void> write(TokenPair pair) async {
    value = pair;
  }

  @override
  Future<void> clear() async {
    value = null;
  }
}

void main() {
  final baseUri = Uri.parse('https://booking.example/api/index.php/v1/kaar/');

  test('OTP challenge is public and sends JSON to the expected endpoint', () async {
    late http.Request captured;
    final client = MockClient((request) async {
      captured = request;
      return http.Response(jsonEncode({'data': {'accepted': true}}), 202);
    });
    final api = ApiClient(baseUri: baseUri, tokens: FakeTokenStore(), httpClient: client);

    await api.requestOtp('passenger@example.test');

    expect(captured.url.toString(), '${baseUri}auth/challenge');
    expect(captured.method, 'POST');
    expect(captured.headers.containsKey('Authorization'), isFalse);
    expect(jsonDecode(captured.body), {'email': 'passenger@example.test'});
  });

  test('OTP verification stores the returned access and refresh tokens', () async {
    final store = FakeTokenStore();
    final client = MockClient((request) async => http.Response(jsonEncode({
          'data': {
            'accessToken': 'access-one',
            'refreshToken': 'refresh-one',
            'accessExpiresAt': '2026-10-11T08:00:00Z',
          }
        }), 200));
    final api = ApiClient(baseUri: baseUri, tokens: store, httpClient: client);

    await api.verifyOtp('passenger@example.test', '123456', 'Test phone');

    expect(store.value?.accessToken, 'access-one');
    expect(store.value?.refreshToken, 'refresh-one');
    expect(store.value?.expiresAt, DateTime.utc(2026, 10, 11, 8));
  });

  test('a 401 refreshes once and retries with the rotated token', () async {
    final store = FakeTokenStore(TokenPair(
      accessToken: 'expired-access',
      refreshToken: 'refresh-one',
      expiresAt: DateTime.utc(2026, 10, 11),
    ));
    var profileAttempts = 0;
    var refreshAttempts = 0;
    final client = MockClient((request) async {
      if (request.url.path.endsWith('/auth/refresh')) {
        refreshAttempts++;
        expect(jsonDecode(request.body)['refreshToken'], 'refresh-one');
        return http.Response(jsonEncode({
          'data': {
            'accessToken': 'access-two',
            'refreshToken': 'refresh-two',
            'accessExpiresAt': '2026-10-11T09:00:00Z',
          }
        }), 200);
      }
      profileAttempts++;
      if (profileAttempts == 1) {
        expect(request.headers['Authorization'], 'Bearer expired-access');
        return http.Response(jsonEncode({'message': 'Expired'}), 401);
      }
      expect(request.headers['Authorization'], 'Bearer access-two');
      return http.Response(jsonEncode({'data': {'id': 7}}), 200);
    });
    final api = ApiClient(baseUri: baseUri, tokens: store, httpClient: client);

    final response = await api.get('customer/profile');

    expect(response['data'], {'id': 7});
    expect(profileAttempts, 2);
    expect(refreshAttempts, 1);
    expect(store.value?.refreshToken, 'refresh-two');
  });

  test('failed refresh clears stored credentials', () async {
    final store = FakeTokenStore(TokenPair(
      accessToken: 'expired-access',
      refreshToken: 'bad-refresh',
      expiresAt: DateTime.utc(2026, 10, 11),
    ));
    final client = MockClient((request) async {
      if (request.url.path.endsWith('/auth/refresh')) {
        return http.Response(jsonEncode({'message': 'Refresh rejected'}), 401);
      }
      return http.Response(jsonEncode({'message': 'Expired'}), 401);
    });
    final api = ApiClient(baseUri: baseUri, tokens: store, httpClient: client);

    await expectLater(api.get('customer/profile'), throwsA(isA<ApiException>()));
    expect(store.value, isNull);
  });
}
