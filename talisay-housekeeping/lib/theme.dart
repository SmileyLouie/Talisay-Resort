import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

class HkTheme {
  static const ink = Color(0xFF0F172A);
  static const muted = Color(0xFF64748B);
  static const line = Color(0xFFE2E8F0);
  static const canvas = Color(0xFFF5F7FA);
  static const navy = Color(0xFF0C4A6E);
  static const navyDeep = Color(0xFF082F49);
  static const azure = Color(0xFF0284C7);
  static const green = Color(0xFF16A34A);
  static const orange = Color(0xFFEA580C);
  static const yellow = Color(0xFFCA8A04);
  static const red = Color(0xFFDC2626);

  static Color statusColor(String? status) {
    switch ((status ?? '').toLowerCase()) {
      case 'clean':
      case 'completed':
      case 'approved':
        return green;
      case 'dirty':
      case 'requested':
      case 'pending':
      case 'urgent':
        return orange;
      case 'cleaning':
      case 'in_progress':
      case 'accepted':
        return yellow;
      case 'occupied':
      case 'inspection':
      case 'inspection_required':
      case 'assigned':
        return azure;
      case 'rejected':
      case 'cancelled':
        return muted;
      default:
        return muted;
    }
  }

  static ThemeData light() {
    final base = ThemeData(
      useMaterial3: true,
      scaffoldBackgroundColor: canvas,
      colorScheme: ColorScheme.fromSeed(
        seedColor: navy,
        primary: azure,
        surface: Colors.white,
      ),
    );
    final text = GoogleFonts.interTextTheme(base.textTheme).apply(
      bodyColor: ink,
      displayColor: navyDeep,
    );
    return base.copyWith(
      textTheme: text,
      appBarTheme: AppBarTheme(
        backgroundColor: Colors.white,
        foregroundColor: navy,
        elevation: 0,
        scrolledUnderElevation: 0.5,
        centerTitle: false,
        titleTextStyle: GoogleFonts.inter(
          fontSize: 17,
          fontWeight: FontWeight.w700,
          color: navyDeep,
        ),
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: Colors.white,
        indicatorColor: const Color(0xFFE0F2FE),
        labelTextStyle: WidgetStateProperty.resolveWith((states) {
          final selected = states.contains(WidgetState.selected);
          return GoogleFonts.inter(
            fontSize: 12,
            fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
            color: selected ? navy : muted,
          );
        }),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: azure,
          foregroundColor: Colors.white,
          minimumSize: const Size.fromHeight(48),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
          textStyle: GoogleFonts.inter(fontWeight: FontWeight.w700),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: navy,
          minimumSize: const Size.fromHeight(44),
          side: const BorderSide(color: line),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: Colors.white,
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: line),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: line),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: azure, width: 1.5),
        ),
      ),
      cardTheme: CardThemeData(
        color: Colors.white,
        elevation: 0,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: const BorderSide(color: line),
        ),
      ),
    );
  }
}
