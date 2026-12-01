import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';

void main() => runApp(const YapiRotaApp());

class YapiRotaApp extends StatefulWidget {
  const YapiRotaApp({super.key});
  @override
  State<YapiRotaApp> createState() => _YapiRotaAppState();
}

class _YapiRotaAppState extends State<YapiRotaApp> {
  final server = TextEditingController(text: 'http://10.0.2.2/demirtas-yapi-market');
  final username = TextEditingController();
  final password = TextEditingController();
  final accountId = TextEditingController();
  final productId = TextEditingController();
  final quantity = TextEditingController();
  final price = TextEditingController();
  String status = 'Sunucu ayarlarını girin.';
  String? cookie;
  String? csrf;

  Future<void> login() async {
    setState(() => status = 'Giriş yapılıyor...');
    try {
      final http = HttpClient();
      http.badCertificateCallback = (_, __, ___) => true;
      final uri = Uri.parse('${server.text}/login.php');
      final request = await http.getUrl(uri);
      final response = await request.close();
      final body = await response.transform(utf8.decoder).join();
      final match = RegExp(r'name="csrf_token"\s+value="([^"]+)"').firstMatch(body);
      csrf = match?.group(1);
      cookie = response.headers['set-cookie']?.first.split(';').first;
      if (csrf == null || cookie == null) throw Exception('Giriş tokenı alınamadı.');

      final loginRequest = await http.postUrl(uri);
      loginRequest.headers.set(HttpHeaders.contentTypeHeader, 'application/x-www-form-urlencoded');
      loginRequest.headers.set(HttpHeaders.cookieHeader, cookie!);
      loginRequest.followRedirects = false;
      loginRequest.write(Uri(queryParameters: {
        'csrf_token': csrf!,
        'username': username.text,
        'password': password.text,
      }).query);
      final loginResponse = await loginRequest.close();
      await loginResponse.drain();
      final newCookie = loginResponse.headers['set-cookie']?.first.split(';').first;
      if (newCookie != null) cookie = newCookie;
      setState(() => status = 'Giriş hazır.');
    } catch (e) {
      setState(() => status = 'Giriş hatası: $e');
    }
  }

  Future<void> submitOrder() async {
    if (csrf == null || cookie == null) {
      await login();
      if (csrf == null || cookie == null) return;
    }
    setState(() => status = 'Sipariş gönderiliyor...');
    try {
      final http = HttpClient();
      http.badCertificateCallback = (_, __, ___) => true;
      final uri = Uri.parse('${server.text}/api-offline-order.php');
      final request = await http.postUrl(uri);
      request.headers.set(HttpHeaders.contentTypeHeader, 'application/x-www-form-urlencoded');
      request.headers.set(HttpHeaders.cookieHeader, cookie!);
      final id = 'APP-${DateTime.now().millisecondsSinceEpoch}';
      request.write(Uri(queryParameters: {
        'csrf_token': csrf!,
        'idempotency_key': id,
        'account_id': accountId.text,
        'order_date': DateTime.now().toIso8601String().substring(0, 10),
        'product_id[]': productId.text,
        'quantity[]': quantity.text,
        'unit_price[]': price.text,
        'line_discount[]': '0',
      }).query);
      final response = await request.close();
      final body = await response.transform(utf8.decoder).join();
      final data = jsonDecode(body);
      setState(() => status = data['message']?.toString() ?? body);
    } catch (e) {
      setState(() => status = 'Gönderilemedi: $e');
    }
  }

  Widget field(TextEditingController c, String label, {bool secret = false, TextInputType type = TextInputType.text}) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: TextField(
        controller: c,
        obscureText: secret,
        keyboardType: type,
        decoration: InputDecoration(labelText: label, border: const OutlineInputBorder()),
      ),
    );
  }

  @override
  void dispose() {
    for (final c in [server, username, password, accountId, productId, quantity, price]) {
      c.dispose();
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'YapıRota Saha',
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xFF17365D)),
        useMaterial3: true,
      ),
      home: Scaffold(
        appBar: AppBar(title: const Text('YapıRota Saha')),
        body: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              field(server, 'Sunucu adresi'),
              field(username, 'Kullanıcı adı'),
              field(password, 'Parola', secret: true),
              FilledButton(onPressed: login, child: const Text('Giriş')),
              const SizedBox(height: 16),
              field(accountId, 'Cari ID', type: TextInputType.number),
              field(productId, 'Ürün ID', type: TextInputType.number),
              field(quantity, 'Miktar', type: const TextInputType.numberWithOptions(decimal: true)),
              field(price, 'Birim fiyat', type: const TextInputType.numberWithOptions(decimal: true)),
              FilledButton(onPressed: submitOrder, child: const Text('Siparişi Gönder')),
              const SizedBox(height: 12),
              Text(status, textAlign: TextAlign.center),
            ],
          ),
        ),
      ),
    );
  }
}
