import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';
import 'package:talisay_client/config.dart';
import 'package:url_launcher/url_launcher.dart';

class ApiException implements Exception {
  ApiException(this.message);
  final String message;
  @override
  String toString() => message;
}

class ResortRepository {
  ResortRepository(this.token);

  String? token;
  Map<String, dynamic>? user;

  static const _tokenKey = 'guest_token';
  static const rememberedEmailKey = 'talisay.rememberedEmail';

  static Future<String?> rememberedEmail() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getString(rememberedEmailKey);
  }

  static Future<void> rememberEmail(String? email) async {
    final prefs = await SharedPreferences.getInstance();
    final value = email?.trim() ?? '';
    if (value.isEmpty) {
      await prefs.remove(rememberedEmailKey);
    } else {
      await prefs.setString(rememberedEmailKey, value);
    }
  }

  static const serverKey = 'talisay.serverAddress';

  /// Saves the resort website address on the phone, or clears it to use the built-in one.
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

  static Future<ResortRepository> load() async {
    final prefs = await SharedPreferences.getInstance();
    AppConfig.savedBase = prefs.getString(serverKey);
    final repo = ResortRepository(prefs.getString(_tokenKey));
    if (repo.token != null) {
      try {
        repo.user = await repo.me();
      } catch (_) {
        await repo.clear();
      }
    }
    return repo;
  }

  Future<void> register({
    required String firstName,
    String middleName = '',
    required String lastName,
    required String email,
    required String password,
    required String phone,
  }) async {
    final body = await _post(
        '/api/mobile/register',
        {
          'first_name': firstName,
          'middle_name': middleName,
          'last_name': lastName,
          'email': email,
          'phone': phone,
          'password': password,
          'password_confirmation': password,
        },
        auth: false);
    await _storeSession(body);
  }

  /// Asks the resort whether one field looks real. Returns the problem, or null when it is fine
  /// or the server cannot be reached (the server checks everything again on save).
  /// [signup] false skips the "email already used" check and allows landlines, for profile edits.
  Future<String?> checkSignupField(String field, String value, {bool signup = true}) async {
    try {
      final body = await _post('/api/mobile/register/check', {'field': field, 'value': value, 'signup': signup}, auth: false);
      return body['ok'] == false ? (body['message']?.toString() ?? 'Check this field.') : null;
    } catch (_) {
      return null;
    }
  }

  Future<void> signIn(String email, String password) async {
    final body = await _post(
        '/api/mobile/login',
        {
          'email': email,
          'password': password,
        },
        auth: false);
    await _storeSession(body);
  }

  Future<void> signInWithProvider(String provider) async {
    final start = await _post('/api/mobile/auth/$provider/start', {}, auth: false);
    final attempt = start['attempt']?.toString();
    final url = start['url']?.toString();
    if (attempt == null || url == null) {
      throw ApiException('Could not start sign-in.');
    }
    final opened = await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
    if (!opened) {
      throw ApiException('Could not open the sign-in page.');
    }
    for (var i = 0; i < 45; i++) {
      await Future.delayed(const Duration(seconds: 2));
      final status = await _get('/api/mobile/auth/social/$attempt', auth: false);
      final state = status['status']?.toString();
      if (state == 'ok') {
        await _storeSession(status);
        return;
      }
      if (state == 'error') {
        throw ApiException(status['message']?.toString() ?? 'Sign-in failed.');
      }
      if (state == 'expired') {
        throw ApiException('Sign-in expired. Try again.');
      }
    }
    throw ApiException('Sign-in timed out. Finish it in the browser, then try again.');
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
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_tokenKey);
  }

  Future<Map<String, dynamic>> me() async {
    final body = await _get('/api/user');
    user = body;
    return body;
  }

  /// Saves the profile. A new email or phone waits for the emailed code, so this returns that code request.
  Future<Map<String, dynamic>?> saveProfile({
    required String name,
    required String email,
    String? phone,
    String? avatarPath,
  }) async {
    final Map<String, dynamic> body;
    if (avatarPath == null) {
      body = await _put('/api/profile', {
        'name': name,
        'email': email,
        'phone': phone,
      });
    } else {
      final request = http.MultipartRequest('POST', Uri.parse('${AppConfig.apiBase}/api/profile'));
      request.headers.addAll({
        'Accept': 'application/json',
        if (token != null) 'Authorization': 'Bearer $token',
      });
      request.fields.addAll({
        '_method': 'PUT',
        'name': name,
        'email': email,
        'phone': phone ?? '',
      });
      request.files.add(await http.MultipartFile.fromPath('avatar', avatarPath));
      final streamed = await request.send();
      body = _decode(await http.Response.fromStream(streamed));
    }
    if (body['user'] is Map) user = Map<String, dynamic>.from(body['user'] as Map);
    return _verification(body);
  }

  /// Starts a password change. The new password is saved after the emailed code is entered.
  Future<Map<String, dynamic>?> updatePassword({
    required String currentPassword,
    required String password,
  }) async {
    final body = await _put('/api/password', {
      'current_password': currentPassword,
      'password': password,
      'password_confirmation': password,
    });
    return _verification(body);
  }

  /// Confirms an email, phone, or password change with the code from the email. Returns the message to show.
  Future<String> confirmAccountChange(String purpose, String code) async {
    final body = await _post('/api/profile/verify', {'purpose': purpose, 'code': code});
    if (body['user'] is Map) user = Map<String, dynamic>.from(body['user'] as Map);
    return body['message']?.toString() ?? 'Saved.';
  }

  Future<Map<String, dynamic>?> resendAccountCode(String purpose) async {
    return _verification(await _post('/api/profile/verify/resend', {'purpose': purpose}));
  }

  Future<void> cancelAccountChange(String purpose) async {
    final response = await http.delete(
      Uri.parse('${AppConfig.apiBase}/api/profile/verify'),
      headers: _headers(true),
      body: jsonEncode({'purpose': purpose}),
    );
    _decode(response);
  }

  Map<String, dynamic>? _verification(Map<String, dynamic> body) {
    final value = body['verification'];
    return value is Map ? Map<String, dynamic>.from(value) : null;
  }

  Future<Map<String, dynamic>> paymentInfo() async {
    return await _get('/api/mobile/payment-info', auth: false);
  }

  /// The last site details loaded, so the header and footer can show them without waiting.
  Map<String, dynamic>? cachedSite;

  Future<Map<String, dynamic>> site() async {
    final body = await _get('/api/mobile/site', auth: false);
    cachedSite = body;
    return body;
  }

  Future<List<Map<String, dynamic>>> units() async {
    final body = await _get('/api/mobile/units', auth: false);
    return _list(body['units']);
  }

  Future<Map<String, dynamic>> checkStay({
    required int unitId,
    required DateTime checkIn,
    DateTime? checkOut,
    String stayType = 'night',
    int? hours,
    String? hourStart,
  }) async {
    final params = <String, String>{
      'check_in': _date(checkIn),
      'stay_type': stayType,
      if (checkOut != null) 'check_out': _date(checkOut),
      if (hours != null) 'hours_count': '$hours',
      if (hourStart != null) 'hour_start': hourStart,
    };
    final query = params.entries.map((entry) => '${entry.key}=${Uri.encodeQueryComponent(entry.value)}').join('&');
    return await _get('/api/mobile/units/$unitId/availability?$query', auth: false);
  }

  Future<Map<String, dynamic>> requestBooking({
    required int unitId,
    required DateTime checkIn,
    DateTime? checkOut,
    required int guests,
    int? adults,
    int? children,
    required String paymentMethod,
    String stayType = 'night',
    int? hours,
    String? hourStart,
    String paymentPlan = 'full',
    String gcashMethod = 'qr',
    String? cardLastFour,
    String? referenceNumber,
    String? proofPath,
    String? notes,
    bool agreeTerms = true,
    List<int> activityIds = const [],
    Map<int, int> activityPeople = const {},
    int? discountId,
    String? promoCode,
    String? discountIdName,
    String? discountIdNumber,
    String? discountIdProofPath,
  }) async {
    late final Map<String, dynamic> result;
    if (discountIdProofPath != null && discountIdProofPath.isNotEmpty) {
      final req = http.MultipartRequest('POST', Uri.parse('${AppConfig.apiBase}/api/bookings'));
      req.headers.addAll(_headers(true));
      req.fields['accommodation_unit_id'] = '$unitId';
      req.fields['booking_date'] = _date(checkIn);
      if (checkOut != null) req.fields['check_out_date'] = _date(checkOut);
      req.fields['stay_type'] = stayType;
      if (stayType == 'hour' && hours != null) req.fields['hours_count'] = '$hours';
      if (stayType == 'hour' && hourStart != null) req.fields['hour_start'] = hourStart;
      req.fields['guests_count'] = '$guests';
      if (adults != null) req.fields['adults'] = '$adults';
      if (children != null) req.fields['children'] = '$children';
      req.fields['payment_method'] = paymentMethod;
      req.fields['payment_plan'] = paymentPlan;
      req.fields['gcash_method'] = gcashMethod;
      if (cardLastFour != null && cardLastFour.isNotEmpty) req.fields['card_last_four'] = cardLastFour;
      if (referenceNumber != null && referenceNumber.trim().isNotEmpty) req.fields['reference_number'] = referenceNumber.trim();
      if (notes != null && notes.isNotEmpty) req.fields['special_requests'] = notes;
      req.fields['agree_terms'] = agreeTerms ? '1' : '0';
      for (var i = 0; i < activityIds.length; i++) {
        final id = activityIds[i];
        req.fields['activity_ids[$i]'] = '$id';
        req.fields['activity_people[$id]'] = '${activityPeople[id] ?? 1}';
      }
      if (discountId != null) req.fields['discount_id'] = '$discountId';
      if (promoCode != null && promoCode.trim().isNotEmpty) req.fields['promo_code'] = promoCode.trim();
      if (discountIdName != null && discountIdName.trim().isNotEmpty) req.fields['discount_id_name'] = discountIdName.trim();
      if (discountIdNumber != null && discountIdNumber.trim().isNotEmpty) req.fields['discount_id_number'] = discountIdNumber.trim();
      req.files.add(await http.MultipartFile.fromPath('discount_id_proof', discountIdProofPath));
      final streamed = await req.send().timeout(const Duration(seconds: 45));
      final response = await http.Response.fromStream(streamed);
      result = _decode(response);
    } else {
      result = await _post('/api/bookings', {
        'accommodation_unit_id': unitId,
        'booking_date': _date(checkIn),
        if (checkOut != null) 'check_out_date': _date(checkOut),
        'stay_type': stayType,
        if (stayType == 'hour') 'hours_count': hours,
        if (stayType == 'hour') 'hour_start': hourStart,
        'guests_count': guests,
        if (adults != null) 'adults': adults,
        if (children != null) 'children': children,
        'payment_method': paymentMethod,
        'payment_plan': paymentPlan,
        'gcash_method': gcashMethod,
        if (cardLastFour != null && cardLastFour.isNotEmpty) 'card_last_four': cardLastFour,
        if (referenceNumber != null && referenceNumber.trim().isNotEmpty) 'reference_number': referenceNumber.trim(),
        'special_requests': notes,
        'agree_terms': agreeTerms ? '1' : '0',
        if (activityIds.isNotEmpty) 'activity_ids': activityIds,
        if (activityIds.isNotEmpty) 'activity_people': _people(activityIds, activityPeople),
        if (discountId != null) 'discount_id': discountId,
        if (promoCode != null && promoCode.trim().isNotEmpty) 'promo_code': promoCode.trim(),
        if (discountIdName != null && discountIdName.trim().isNotEmpty) 'discount_id_name': discountIdName.trim(),
        if (discountIdNumber != null && discountIdNumber.trim().isNotEmpty) 'discount_id_number': discountIdNumber.trim(),
      });
    }
    return await _attachInitialProofIfPresent(result, referenceNumber: referenceNumber, proofPath: proofPath);
  }

  Future<Map<String, dynamic>> requestSpecialResort({
    required DateTime checkIn,
    required DateTime checkOut,
    required int guests,
    required String paymentMethod,
    required String notes,
    String paymentPlan = 'full',
    String gcashMethod = 'qr',
    String? cardLastFour,
    String? referenceNumber,
    String? proofPath,
    bool agreeTerms = true,
  }) async {
    final result = await _post('/api/bookings/special-resort', {
      'check_in_date': _date(checkIn),
      'check_out_date': _date(checkOut),
      'guests_count': guests,
      'payment_method': paymentMethod,
      'payment_plan': paymentPlan,
      'gcash_method': gcashMethod,
      if (cardLastFour != null && cardLastFour.isNotEmpty) 'card_last_four': cardLastFour,
      if (referenceNumber != null && referenceNumber.trim().isNotEmpty) 'reference_number': referenceNumber.trim(),
      'special_requests': notes,
      'agree_terms': agreeTerms ? '1' : '0',
    });
    return await _attachInitialProofIfPresent(result, referenceNumber: referenceNumber, proofPath: proofPath);
  }

  Future<Map<String, dynamic>> _attachInitialProofIfPresent(
    Map<String, dynamic> result, {
    String? referenceNumber,
    String? proofPath,
  }) async {
    if (proofPath == null || proofPath.isEmpty || referenceNumber == null || referenceNumber.trim().isEmpty) {
      return result;
    }
    final booking = result['booking'] is Map ? Map<String, dynamic>.from(result['booking'] as Map) : null;
    final payment = booking?['payment'] is Map ? Map<String, dynamic>.from(booking!['payment'] as Map) : null;
    final paymentId = (payment?['id'] as num?)?.toInt();
    if (paymentId == null) return result;
    final amountDue = payment?['amount']?.toString() ?? '0';
    final proofBody = await uploadProof(
      paymentId: paymentId,
      filePath: proofPath,
      referenceNumber: referenceNumber.trim(),
      amountSent: amountDue,
    );
    if (booking != null) {
      if (proofBody['payment'] is Map) {
        booking['payment'] = Map<String, dynamic>.from(proofBody['payment'] as Map);
      }
      if (proofBody['payment_state'] is Map) {
        booking['payment_state'] = Map<String, dynamic>.from(proofBody['payment_state'] as Map);
      }
      result['booking'] = booking;
      if (proofBody['message'] != null) {
        result['message'] = proofBody['message'];
      }
    }
    return result;
  }

  Future<bool> openBookingReceipt(int bookingId) async {
    final response = await http.get(
      Uri.parse('${AppConfig.apiBase}/api/bookings/$bookingId/receipt'),
      headers: _headers(true),
    );
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException('Could not download the receipt.');
    }
    final file = File('${Directory.systemTemp.path}/talisay-receipt-$bookingId.pdf');
    await file.writeAsBytes(response.bodyBytes, flush: true);
    return await launchUrl(Uri.file(file.path), mode: LaunchMode.externalApplication);
  }

  Map<String, int> _people(List<int> ids, Map<int, int> people) {
    return {for (final id in ids) '$id': people[id] ?? 1};
  }

  Future<Map<String, dynamic>> modifyBooking({
    required int bookingId,
    required int unitId,
    String? notes,
    String? paymentTiming,
  }) async {
    return await _post('/api/bookings/$bookingId/modify', {
      'new_accommodation_unit_id': unitId,
      'modification_notes': notes,
      if (paymentTiming != null && paymentTiming.isNotEmpty) 'payment_timing': paymentTiming,
    });
  }

  Future<List<Map<String, dynamic>>> bookings() async {
    final body = await _get('/api/my-bookings');
    return _list(body['data']);
  }

  Future<List<Map<String, dynamic>>> housekeepingCatalog() async {
    final body = await _get('/api/housekeeping/catalog');
    return _list(body['services']);
  }

  Future<List<Map<String, dynamic>>> myHousekeepingRequests() async {
    final body = await _get('/api/housekeeping/my-requests');
    return _list(body['data'] ?? body);
  }

  Future<Map<String, dynamic>> submitHousekeepingRequest({
    required int bookingId,
    required String serviceType,
    String priority = 'normal',
    String? notes,
    List<String> photoPaths = const [],
  }) async {
    if (photoPaths.isEmpty) {
      return await _post('/api/housekeeping/requests', {
        'booking_id': bookingId,
        'service_type': serviceType,
        'priority': priority,
        if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
      });
    }

    final request = http.MultipartRequest(
      'POST',
      Uri.parse('${AppConfig.apiBase}/api/housekeeping/requests'),
    );
    request.headers.addAll({
      'Accept': 'application/json',
      if (token != null) 'Authorization': 'Bearer $token',
    });
    request.fields['booking_id'] = bookingId.toString();
    request.fields['service_type'] = serviceType;
    request.fields['priority'] = priority;
    if (notes != null && notes.trim().isNotEmpty) {
      request.fields['notes'] = notes.trim();
    }
    for (final path in photoPaths.take(4)) {
      request.files.add(await http.MultipartFile.fromPath('photos[]', path));
    }
    final streamed = await request.send();
    return _decode(await http.Response.fromStream(streamed));
  }

  Future<String> cancellationPreview(int id) async {
    final body = await _get('/api/bookings/$id/cancellation-preview');
    return body['message']?.toString() ?? '';
  }

  Future<String> cancelBooking(int id, String reason) async {
    final body = await _post('/api/bookings/$id/cancel', {'cancellation_reason': reason});
    return body['message']?.toString() ?? 'Booking cancelled.';
  }

  Future<Map<String, dynamic>> previewExtension({
    required int bookingId,
    required String newCheckOut,
    int? requestedUnitId,
  }) async {
    return await _post('/api/bookings/$bookingId/extend/preview', {
      'new_check_out': newCheckOut,
      if (requestedUnitId != null) 'requested_unit_id': requestedUnitId,
    });
  }

  Future<Map<String, dynamic>> submitExtension({
    required int bookingId,
    required String newCheckOut,
    required String paymentMethod,
    int? requestedUnitId,
    String? notes,
    bool confirmTransfer = false,
  }) async {
    return await _post('/api/bookings/$bookingId/extend', {
      'new_check_out': newCheckOut,
      'payment_method': paymentMethod,
      if (requestedUnitId != null) 'requested_unit_id': requestedUnitId,
      if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
      'confirm_transfer': confirmTransfer,
    });
  }

  Future<Map<String, dynamic>> listExtensions(int bookingId) async {
    return await _get('/api/bookings/$bookingId/extensions');
  }

  Future<String> cancelExtension(int extensionId) async {
    final body = await _post('/api/extensions/$extensionId/cancel', {});
    return body['message']?.toString() ?? 'Extension request cancelled.';
  }

  Future<Map<String, dynamic>> previewScheduleRequest({
    required int bookingId,
    required String requestType,
    required String requestedTime,
  }) async {
    return await _post('/api/bookings/$bookingId/schedule/preview', {
      'request_type': requestType,
      'requested_time': requestedTime,
    });
  }

  Future<Map<String, dynamic>> submitScheduleRequest({
    required int bookingId,
    required String requestType,
    required String requestedTime,
    required String paymentMethod,
    String? notes,
  }) async {
    return await _post('/api/bookings/$bookingId/schedule', {
      'request_type': requestType,
      'requested_time': requestedTime,
      'payment_method': paymentMethod,
      if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
    });
  }

  Future<Map<String, dynamic>> listScheduleRequests(int bookingId) async {
    return await _get('/api/bookings/$bookingId/schedule-requests');
  }

  Future<String> cancelScheduleRequest(int scheduleRequestId) async {
    final body = await _post('/api/schedule-requests/$scheduleRequestId/cancel', {});
    return body['message']?.toString() ?? 'Schedule request cancelled.';
  }

  /// Sends the reference number, amount, and receipt. The server checks them
  /// (with Xendit for online payments) and returns the booking's new payment state.
  Future<Map<String, dynamic>> uploadProof({
    required int paymentId,
    required String filePath,
    required String referenceNumber,
    required String amountSent,
  }) async {
    final request = http.MultipartRequest(
      'POST',
      Uri.parse('${AppConfig.apiBase}/api/payments/$paymentId/upload-proof'),
    );
    request.headers.addAll({
      'Accept': 'application/json',
      if (token != null) 'Authorization': 'Bearer $token',
    });
    request.fields['reference_number'] = referenceNumber.trim();
    request.fields['amount_sent'] = amountSent.replaceAll(',', '').trim();
    request.files.add(await http.MultipartFile.fromPath('proof', filePath));
    final streamed = await request.send();
    return _decode(await http.Response.fromStream(streamed));
  }

  /// The Xendit page link for a booking paid online.
  Future<String> checkout(int paymentId) async {
    final body = await _post('/api/payments/$paymentId/checkout', {});
    final url = body['checkout_url']?.toString() ?? '';
    if (url.isEmpty) throw ApiException('The payment page could not open. Try again.');
    return url;
  }

  Future<Map<String, dynamic>> paymentStatus(int paymentId) async {
    return await _get('/api/payments/$paymentId/status');
  }

  /// Executes the integrated localhost GCash QR payment directly from the app.
  Future<Map<String, dynamic>> payWithLocalGcash({
    required int paymentId,
    required String mobileNumber,
    required String mpin,
  }) async {
    return await _post('/api/payments/$paymentId/gcash-pay', {
      'mobile_number': mobileNumber.trim(),
      'mpin': mpin.trim(),
    });
  }

  Future<Map<String, dynamic>> booking(int id) async {
    return await _get('/api/bookings/$id');
  }

  Future<bool> openPaymentPage(String url) async {
    return await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
  }

  Future<List<Map<String, dynamic>>> reviews() async {
    final body = await _get('/api/my-reviews');
    return _list(body['data']);
  }

  Future<void> submitReview({
    required int bookingId,
    required int rating,
    required String comment,
  }) async {
    await _post('/api/reviews', {
      'booking_id': bookingId,
      'rating': rating,
      'comment': comment,
    });
  }

  Future<List<Map<String, dynamic>>> notifications() async {
    final body = await _get('/api/notifications');
    if (body['data'] is List) return _list(body['data']);
    if (body['notifications'] is List) return _list(body['notifications']);
    return _list(body.values.firstWhere((value) => value is List, orElse: () => []));
  }

  /// Lightweight change stamps so screens only reload when something actually changed.
  Future<Map<String, dynamic>> realtimePulse() async {
    try {
      final body = await _get('/api/realtime/pulse');
      final stamps = body['stamps'];
      return {
        'unread': body['unread'] ?? 0,
        'latest_id': body['latest_id'] ?? 0,
        'stamps': stamps is Map ? Map<String, dynamic>.from(stamps) : <String, dynamic>{},
        'tick': stamps is Map ? (stamps['tick'] ?? 0) : 0,
      };
    } catch (_) {
      return const {'unread': 0, 'latest_id': 0, 'stamps': <String, dynamic>{}, 'tick': 0};
    }
  }

  Future<void> markAllNotificationsRead() async {
    await _put('/api/notifications/read-all', {});
  }

  Future<Map<String, dynamic>> chat(String message, {int? conversationId}) async {
    final payload = <String, dynamic>{'message': message};
    if (conversationId != null) payload['conversation_id'] = conversationId;
    final body = await _post('/api/mobile/chat', payload, auth: token != null);
    return {
      'response': body['response']?.toString() ?? body['reply']?.toString() ?? 'No answer was returned.',
      'conversation_id': body['conversation_id'],
      'title': body['title']?.toString(),
      'chips': body['chips'] is List ? List<String>.from((body['chips'] as List).map((c) => c.toString())) : const <String>[],
    };
  }

  Future<List<Map<String, dynamic>>> chatConversations({String? q}) async {
    final query = (q != null && q.trim().isNotEmpty) ? '?q=${Uri.encodeQueryComponent(q.trim())}' : '';
    final body = await _get('/api/mobile/chat/conversations$query');
    return _list(body['data']);
  }

  Future<Map<String, dynamic>> chatConversation(int id) async {
    final body = await _get('/api/mobile/chat/conversations/$id');
    if (body['data'] is Map) return Map<String, dynamic>.from(body['data'] as Map);
    return body;
  }

  Future<void> deleteChatConversation(int id) async {
    final response = await http.delete(
      Uri.parse('${AppConfig.apiBase}/api/mobile/chat/conversations/$id'),
      headers: _headers(true),
    );
    _decode(response);
  }

  Future<List<Map<String, dynamic>>> tourScenes() async {
    final response = await http.get(Uri.parse('${AppConfig.apiBase}/api/tour'));
    final decoded = jsonDecode(response.body);
    if (decoded is List) {
      return decoded.map((item) => Map<String, dynamic>.from(item as Map)).toList();
    }
    return [];
  }

  Future<void> _storeSession(Map<String, dynamic> body) async {
    token = body['token']?.toString();
    user = body['user'] is Map ? Map<String, dynamic>.from(body['user'] as Map) : null;
    final prefs = await SharedPreferences.getInstance();
    if (token != null) await prefs.setString(_tokenKey, token!);
  }

  Future<Map<String, dynamic>> _get(String path, {bool auth = true}) async {
    final response = await http.get(Uri.parse('${AppConfig.apiBase}$path'), headers: _headers(auth));
    return _decode(response);
  }

  Future<Map<String, dynamic>> _post(String path, Map<String, dynamic> payload, {bool auth = true}) async {
    final response = await http.post(
      Uri.parse('${AppConfig.apiBase}$path'),
      headers: _headers(auth),
      body: jsonEncode(payload),
    );
    return _decode(response);
  }

  Future<Map<String, dynamic>> _put(String path, Map<String, dynamic> payload) async {
    final response = await http.put(
      Uri.parse('${AppConfig.apiBase}$path'),
      headers: _headers(true),
      body: jsonEncode(payload),
    );
    return _decode(response);
  }

  Map<String, String> _headers(bool auth) {
    return {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      if (auth && token != null) 'Authorization': 'Bearer $token',
    };
  }

  Map<String, dynamic> _decode(http.Response response) {
    final decoded = response.body.isEmpty ? <String, dynamic>{} : jsonDecode(response.body);
    final body = decoded is Map ? Map<String, dynamic>.from(decoded) : <String, dynamic>{'data': decoded};
    if (response.statusCode >= 400) {
      final errors = body['errors'];
      if (errors is Map && errors.isNotEmpty) {
        final first = errors.values.first;
        if (first is List && first.isNotEmpty) throw ApiException(first.first.toString());
      }
      throw ApiException(body['message']?.toString() ?? body['error']?.toString() ?? 'Request failed.');
    }
    return body;
  }

  List<Map<String, dynamic>> _list(Object? value) {
    if (value is List) {
      return value.map((item) => Map<String, dynamic>.from(item as Map)).toList();
    }
    return [];
  }

  String _date(DateTime value) {
    final month = value.month.toString().padLeft(2, '0');
    final day = value.day.toString().padLeft(2, '0');
    return '${value.year}-$month-$day';
  }
}
