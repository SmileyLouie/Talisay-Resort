import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

/// Colors, fonts, and shapes taken from the guest website (client-resort.css).
class ResortTheme {
  static const ink = Color(0xFF0F172A);
  static const muted = Color(0xFF475569);
  static const soft = Color(0xFF64748B);
  static const line = Color(0xFFD7E6F0);
  static const paper = Color(0xFFF0F7FB);
  static const sand = Color(0xFFF59E0B);
  static const sandSoft = Color(0xFFFEF3C7);
  static const gold = Color(0xFFFDE68A);
  static const inkDeep = Color(0xFF0F172A);
  static const navy = Color(0xFF0C4A6E);
  static const navyDeep = Color(0xFF082F49);
  static const azure = Color(0xFF0284C7);
  static const azureBright = Color(0xFF0EA5E9);
  static const ocean900 = navy;
  static const ocean800 = Color(0xFF075985);
  static const ocean600 = azure;
  static const ocean100 = Color(0xFFE0F2FE);
  static const ocean50 = Color(0xFFF0F9FF);
  static const sky200 = Color(0xFFBAE6FD);

  static const brand = navy;
  static const accent = azure;

  /// Soft app chrome background (native-style screens).
  static const canvas = Color(0xFFF5F7FA);

  static const _mobileRadius = 16.0;
  static final _buttonShape = RoundedRectangleBorder(borderRadius: BorderRadius.circular(_mobileRadius));

  /// Bold Inter heading used on every app screen, so titles match the body text like a native app.
  static TextStyle title(double size, {Color color = navyDeep, FontWeight weight = FontWeight.w800, double height = 1.2}) {
    return GoogleFonts.inter(fontSize: size, fontWeight: weight, color: color, height: height, letterSpacing: size >= 20 ? -0.4 : -0.2);
  }

  /// Playfair Display, kept only for the resort name on the Home and log in photos.
  static TextStyle serif(double size, {Color color = navyDeep, FontWeight weight = FontWeight.w700, bool italic = false, double height = 1.1}) {
    return GoogleFonts.playfairDisplay(
      fontSize: size,
      fontWeight: weight,
      color: color,
      height: height,
      fontStyle: italic ? FontStyle.italic : FontStyle.normal,
    );
  }

  static ThemeData light() {
    final base = ThemeData(
      useMaterial3: true,
      scaffoldBackgroundColor: canvas,
      colorScheme: ColorScheme.fromSeed(
        seedColor: navy,
        primary: azure,
        secondary: sand,
        surface: Colors.white,
        surfaceContainerHighest: const Color(0xFFE8EEF3),
      ),
    );
    final text = GoogleFonts.interTextTheme(base.textTheme).apply(bodyColor: ink, displayColor: navyDeep);
    return base.copyWith(
      textTheme: text,
      appBarTheme: AppBarTheme(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.transparent,
        foregroundColor: navy,
        elevation: 0,
        scrolledUnderElevation: 0.5,
        shadowColor: const Color(0x0A082F49),
        centerTitle: false,
        toolbarHeight: 52,
        titleSpacing: 0,
        iconTheme: const IconThemeData(color: navy, size: 22),
        actionsIconTheme: const IconThemeData(color: navy, size: 22),
        titleTextStyle: GoogleFonts.inter(fontSize: 17, fontWeight: FontWeight.w700, color: navyDeep, letterSpacing: -0.2),
      ),
      navigationBarTheme: NavigationBarThemeData(
        height: 68,
        elevation: 0,
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.transparent,
        indicatorColor: ocean100,
        labelTextStyle: WidgetStateProperty.resolveWith(
          (states) => GoogleFonts.inter(
            fontSize: 11.5,
            fontWeight: states.contains(WidgetState.selected) ? FontWeight.w700 : FontWeight.w500,
            color: states.contains(WidgetState.selected) ? navy : soft,
          ),
        ),
        iconTheme: WidgetStateProperty.resolveWith(
          (states) => IconThemeData(size: 24, color: states.contains(WidgetState.selected) ? navy : soft),
        ),
      ),
      cardTheme: CardThemeData(
        color: Colors.white,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(18),
          side: BorderSide(color: line.withValues(alpha: 0.85)),
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: sand,
          foregroundColor: ink,
          disabledBackgroundColor: const Color(0xFFE2E8F0),
          minimumSize: const Size(64, 46),
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
          textStyle: GoogleFonts.inter(fontSize: 13.5, fontWeight: FontWeight.w700),
          shape: _buttonShape,
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: navy,
          side: const BorderSide(color: Color(0xFFCBD5E1), width: 1.2),
          minimumSize: const Size(64, 46),
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
          textStyle: GoogleFonts.inter(fontSize: 13.5, fontWeight: FontWeight.w700),
          shape: _buttonShape,
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(
          foregroundColor: azure,
          textStyle: GoogleFonts.inter(fontSize: 14, fontWeight: FontWeight.w600),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: Colors.white,
        hintStyle: GoogleFonts.inter(color: const Color(0xFF94A3B8), fontSize: 15),
        labelStyle: GoogleFonts.inter(color: soft, fontSize: 14),
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
        constraints: const BoxConstraints(minHeight: 52),
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(_mobileRadius), borderSide: const BorderSide(color: Color(0xFFE2E8F0))),
        enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(_mobileRadius), borderSide: const BorderSide(color: Color(0xFFE2E8F0))),
        focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(_mobileRadius), borderSide: const BorderSide(color: azure, width: 2)),
      ),
      dividerTheme: const DividerThemeData(color: Color(0xFFE2E8F0), space: 1),
      snackBarTheme: SnackBarThemeData(
        backgroundColor: navyDeep,
        behavior: SnackBarBehavior.floating,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.white,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(22)),
        titleTextStyle: title(18),
      ),
      drawerTheme: const DrawerThemeData(backgroundColor: Colors.white, surfaceTintColor: Colors.white),
      chipTheme: ChipThemeData(
        backgroundColor: ocean100,
        labelStyle: const TextStyle(color: navy, fontWeight: FontWeight.w700, fontSize: 12),
        side: BorderSide.none,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(999)),
      ),
      checkboxTheme: CheckboxThemeData(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(5)),
        fillColor: WidgetStateProperty.resolveWith((states) => states.contains(WidgetState.selected) ? azure : Colors.white),
      ),
      progressIndicatorTheme: const ProgressIndicatorThemeData(color: azure),
    );
  }
}
