// This is a basic Flutter widget test.
//
// To perform an interaction with a widget in your test, use the WidgetTester
// utility in the flutter_test package. For example, you can send tap and scroll
// gestures. You can also use WidgetTester to find child widgets in the widget
// tree, read text, and verify that the values of widget properties are correct.

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

import 'package:distribusi_jakhi_app/main.dart';
import 'package:distribusi_jakhi_app/features/auth/providers/auth_provider.dart';
import 'package:distribusi_jakhi_app/features/spv/providers/spv_provider.dart';
import 'package:distribusi_jakhi_app/features/gudang/providers/gudang_provider.dart';
import 'package:distribusi_jakhi_app/features/admin/providers/admin_provider.dart';
import 'package:distribusi_jakhi_app/features/admin/providers/notification_provider.dart';
import 'package:distribusi_jakhi_app/features/supir/providers/supir_provider.dart';

void main() {
  testWidgets('App renders login screen smoke test', (WidgetTester tester) async {
    await tester.pumpWidget(
      MultiProvider(
        providers: [
          ChangeNotifierProvider(create: (_) => AuthProvider()),
          ChangeNotifierProvider(create: (_) => SpvProvider()),
          ChangeNotifierProvider(create: (_) => GudangProvider()),
          ChangeNotifierProvider(create: (_) => AdminProvider()),
          ChangeNotifierProvider(create: (_) => NotificationProvider()),
          ChangeNotifierProvider(create: (_) => SupirProvider()),
        ],
        child: const MyApp(),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Logistik Navagreen'), findsOneWidget);
    expect(find.text('Masuk Sekarang'), findsOneWidget);
    expect(find.byType(TextField), findsNWidgets(2));
  });
}
