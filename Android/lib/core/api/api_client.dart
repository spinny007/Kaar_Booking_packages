import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;

import '../auth/token_store.dart';

/// An answer other than success. [code] is stable; [message] is text from the server for people.
class ApiException implements Exception {
  const ApiException(this.statusCode, this.message, {this.code = '', this.fields = const {}});

  final int statusCode;
  final String message;
  final String code;

  /// Message for each wrong field.
  final Map<String, String> fields;

  @override
  String toString() => message;
}

/// The server could not be reached, or its answer was lost.
class NoConnection implements Exception {
  const NoConnection();
}

class ApiClient {
  ApiClient({required this.baseUri, required TokenStore tokens, http.Client? httpClient, this.onSignedOut})
      : _tokens = tokens,
        _http = httpClient ?? http.Client();

  static const _timeout = Duration(seconds: 25);

  final Uri baseUri;
  final TokenStore _tokens;
  final http.Client _http;

  /// Called when the server no longer accepts this session.
  void Function()? onSignedOut;
  Future<void>? _refreshing;

  Future<Map<String, dynamic>> get(String path, {bool authenticated = true}) => _call('GET', path, null, authenticated: authenticated);

  Future<Map<String, dynamic>> post(String path, Map<String, dynamic> body, {bool authenticated = true, Map<String, String> headers = const {}}) =>
      _call('POST', path, body, authenticated: authenticated, headers: headers);

  Future<Map<String, dynamic>> _call(String method, String path, Map<String, dynamic>? body, {required bool authenticated, Map<String, String> headers = const {}}) async {
    if (!authenticated) return _decode(await _send(method, path, body, headers));

    var pair = await _tokens.read();
    if (pair == null) throw const ApiException(401, '', code: 'authentication_required');
    var response = await _send(method, path, body, {...headers, 'Authorization': 'Bearer ${pair.accessToken}'});

    if (response.statusCode == 401) {
      // Requests that fail together share one refresh, because a refresh token works only once.
      final current = await _tokens.read();
      if (current?.accessToken == pair.accessToken) await (_refreshing ??= _refresh().whenComplete(() => _refreshing = null));
      pair = await _tokens.read();
      if (pair == null) throw const ApiException(401, '', code: 'authentication_required');
      response = await _send(method, path, body, {...headers, 'Authorization': 'Bearer ${pair.accessToken}'});
    }

    return _decode(response);
  }

  Future<http.Response> _send(String method, String path, Map<String, dynamic>? body, Map<String, String> headers) async {
    final request = http.Request(method, baseUri.resolve(path.replaceFirst(RegExp(r'^/'), '')))
      ..headers.addAll({'Accept': 'application/json', 'Content-Type': 'application/json', ...headers})
      ..body = body == null ? '' : jsonEncode(body);

    try {
      return await _http.send(request).then(http.Response.fromStream).timeout(_timeout);
    } on Exception {
      throw const NoConnection();
    }
  }

  Map<String, dynamic> _decode(http.Response response) {
    Map<String, dynamic> data;

    try {
      data = response.body.isEmpty ? {} : jsonDecode(utf8.decode(response.bodyBytes)) as Map<String, dynamic>;
    } catch (_) {
      // For example a maintenance page in HTML.
      throw ApiException(response.statusCode, '', code: 'unreadable');
    }

    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException(
        response.statusCode,
        '${data['detail'] ?? data['message'] ?? ''}',
        code: '${data['code'] ?? ''}',
        fields: {for (final entry in ((data['errors'] as Map?) ?? {}).entries) '${entry.key}': '${entry.value}'},
      );
    }

    return data;
  }

  Future<void> requestOtp(String email) => post('auth/challenge', {'email': email}, authenticated: false);

  /// A new customer must also send a [birthDate]; without it the server answers `age_restricted` and the code stays valid.
  Future<void> verifyOtp(String email, String otp, String deviceName, {DateTime? birthDate}) async => _save(await post(
      'auth/verify', {'email': email, 'otp': otp, 'deviceName': deviceName, if (birthDate != null) 'dateOfBirth': birthDate.toIso8601String().substring(0, 10)},
      authenticated: false));

  Future<void> _refresh() async {
    final pair = await _tokens.read();
    if (pair == null) return;

    try {
      await _save(await post('auth/refresh', {'refreshToken': pair.refreshToken}, authenticated: false));
    } on ApiException catch (error) {
      // Only a clear "no" ends the session. A server problem or a lost connection does not.
      if (error.statusCode != 401) rethrow;
      await _tokens.clear();
      onSignedOut?.call();
      rethrow;
    }
  }

  Future<void> _save(Map<String, dynamic> response) {
    final data = response['data'] as Map<String, dynamic>;

    return _tokens.write(TokenPair(
      accessToken: data['accessToken'] as String,
      refreshToken: data['refreshToken'] as String,
      expiresAt: DateTime.parse(data['accessExpiresAt'] as String),
    ));
  }

  Future<void> logout() async {
    try {
      await post('auth/logout', {});
    } catch (_) {
      // The tokens leave this phone either way.
    } finally {
      await _tokens.clear();
      onSignedOut?.call();
    }
  }
}
