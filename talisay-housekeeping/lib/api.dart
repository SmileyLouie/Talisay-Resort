import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';
import 'package:talisay_housekeeping/config.dart';

class ApiException implements Exception {
  ApiException(this.message);
  final String message;
  @override
  String toString() => message;
}

class HousekeepingApi {
  HousekeepingApi(this.token);

  String? token;
  Map<String, dynamic>? user;
  List<dynamic> modules = const [];

  static const _tokenKey = 'hk_staff_token';
  static const _userKey = 'hk_staff_user';
  static const serverKey = 'hk.serverAddress';

  static Future<void> saveServer(String? address) async {
    final prefs = await SharedPreferences.getInstance();
    var value = address?.trim() ?? '';
    while (value.endsWith('/')) {
      value = value.substring(0, value.length - 1);
    }
    if (value.isEmpty) {
      await prefs.remove(serverKey);
      AppConfig.savedBase = null;
    } else {
      await prefs.setString(serverKey, value);
      AppConfig.savedBase = value;
    }
  }

  static Future<HousekeepingApi> load() async {
    final prefs = await SharedPreferences.getInstance();
    AppConfig.savedBase = prefs.getString(serverKey);
    final api = HousekeepingApi(prefs.getString(_tokenKey));
    final rawUser = prefs.getString(_userKey);
    if (rawUser != null) {
      try {
        api.user = jsonDecode(rawUser) as Map<String, dynamic>;
      } catch (_) {}
    }
    if (api.token != null) {
      try {
        await api.dashboard();
      } catch (_) {
        await api.clear();
      }
    }
    return api;
  }

  bool get isSignedIn => token != null && token!.isNotEmpty;

  String get displayName => (user?['name'] ?? 'Staff').toString();
  String get staffId => (user?['staff_id'] ?? '').toString();
  String get position => (user?['position'] ?? 'Housekeeping').toString();

  Future<void> signIn(String login, String password) async {
    final body = await _post(
      '/api/mobile/staff/login',
      {
        'login': login.trim(),
        'email': login.trim(),
        'password': password,
      },
      auth: false,
    );
    await _storeSession(body);
  }

  Future<void> signOut() async {
    try {
      await _post('/api/logout', {});
    } catch (_) {}
    await clear();
  }

  Future<void> clear() async {
    token = null;
    user = null;
    modules = const [];
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_tokenKey);
    await prefs.remove(_userKey);
  }

  Future<Map<String, dynamic>> dashboard() async {
    return await _get('/api/housekeeping/staff/dashboard');
  }

  Future<List<String>> heroImages() async {
    try {
      final data = await _get('/api/mobile/site', auth: false);
      final hero = data['hero'];
      if (hero is Map && hero['images'] is List) {
        return (hero['images'] as List)
            .map((e) => e.toString())
            .where((u) => u.startsWith('http://') || u.startsWith('https://'))
            .toList();
      }
    } catch (_) {}
    return const [];
  }

  Future<Map<String, dynamic>> map({String? q, String? status}) async {
    final query = <String, String>{};
    if (q != null && q.trim().isNotEmpty) query['q'] = q.trim();
    if (status != null && status.isNotEmpty) query['status'] = status;
    return await _get('/api/housekeeping/staff/map', query: query);
  }

  Future<Map<String, dynamic>> tasks({String? status}) async {
    final query = <String, String>{};
    if (status != null && status.isNotEmpty) query['status'] = status;
    return await _get('/api/housekeeping/staff/tasks', query: query);
  }

  Future<Map<String, dynamic>> requests() async {
    return await _get('/api/housekeeping/staff/requests');
  }

  Future<Map<String, dynamic>> updateRequestStatus({
    required int requestId,
    required String status,
  }) async {
    return await _post('/api/housekeeping/staff/requests/$requestId/status', {
      'status': status,
    });
  }

  Future<Map<String, dynamic>> updateTaskStatus({
    required int taskId,
    required String status,
    String? notes,
    List<File> afterPhotos = const [],
    List<File> beforePhotos = const [],
  }) async {
    if (afterPhotos.isEmpty && beforePhotos.isEmpty) {
      return await _post('/api/housekeeping/staff/tasks/$taskId/status', {
        'status': status,
        if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
      });
    }

    final uri = Uri.parse('${AppConfig.apiBase}/api/housekeeping/staff/tasks/$taskId/status');
    final req = http.MultipartRequest('POST', uri);
    req.headers['Accept'] = 'application/json';
    req.headers['Authorization'] = 'Bearer $token';
    req.fields['status'] = status;
    if (notes != null && notes.trim().isNotEmpty) {
      req.fields['notes'] = notes.trim();
    }
    for (final file in beforePhotos) {
      req.files.add(await http.MultipartFile.fromPath('before_photos[]', file.path));
    }
    for (final file in afterPhotos) {
      req.files.add(await http.MultipartFile.fromPath('after_photos[]', file.path));
    }
    final streamed = await req.send().timeout(const Duration(seconds: 60));
    final response = await http.Response.fromStream(streamed);
    return _decode(response);
  }

  Future<void> _storeSession(Map<String, dynamic> body) async {
    final nextToken = body['token']?.toString();
    if (nextToken == null || nextToken.isEmpty) {
      throw ApiException('Login failed. No session token returned.');
    }
    token = nextToken;
    user = body['user'] is Map<String, dynamic>
        ? body['user'] as Map<String, dynamic>
        : Map<String, dynamic>.from(body['user'] as Map? ?? {});
    modules = body['modules'] is List ? body['modules'] as List : const [];
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_tokenKey, token!);
    await prefs.setString(_userKey, jsonEncode(user));
  }

  Future<Map<String, dynamic>> _get(
    String path, {
    Map<String, String>? query,
    bool auth = true,
  }) async {
    final uri = Uri.parse('${AppConfig.apiBase}$path').replace(queryParameters: query?.isEmpty == true ? null : query);
    final response = await http
        .get(uri, headers: _headers(auth: auth))
        .timeout(const Duration(seconds: 25));
    return _decode(response);
  }

  Future<Map<String, dynamic>> _post(
    String path,
    Map<String, dynamic> body, {
    bool auth = true,
  }) async {
    final response = await http
        .post(
          Uri.parse('${AppConfig.apiBase}$path'),
          headers: {
            ..._headers(auth: auth),
            'Content-Type': 'application/json',
          },
          body: jsonEncode(body),
        )
        .timeout(const Duration(seconds: 25));
    return _decode(response);
  }

  Map<String, String> _headers({required bool auth}) {
    return {
      'Accept': 'application/json',
      if (auth && token != null) 'Authorization': 'Bearer $token',
    };
  }

  Map<String, dynamic> _decode(http.Response response) {
    Map<String, dynamic> body = {};
    try {
      final decoded = jsonDecode(response.body);
      if (decoded is Map<String, dynamic>) {
        body = decoded;
      } else if (decoded is Map) {
        body = Map<String, dynamic>.from(decoded);
      }
    } catch (_) {}

    if (response.statusCode >= 200 && response.statusCode < 300) {
      return body;
    }

    final errors = body['errors'];
    if (errors is Map && errors.isNotEmpty) {
      final first = errors.values.first;
      if (first is List && first.isNotEmpty) {
        throw ApiException(first.first.toString());
      }
      throw ApiException(first.toString());
    }
    throw ApiException(
      body['message']?.toString() ??
          body['email']?.toString() ??
          'Request failed (${response.statusCode}).',
    );
  }
}
