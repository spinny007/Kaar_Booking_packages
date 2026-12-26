import 'package:flutter/material.dart';

import '../../core/api/api_client.dart';
import '../../core/payment/payment_launcher.dart';
import '../../core/ui/format.dart';
import '../account/account_screen.dart';
import '../booking_form/booking_form_screen.dart';
import '../bookings/bookings_screen.dart';
import '../driver/driver_screen.dart';

/// Customer screens for everyone, and the driving tab for people the office has registered as drivers.
class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key, required this.api, required this.payments});

  final ApiClient api;
  final PaymentLauncher payments;

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  String _tab = 'bookings';
  bool _driver = false;

  @override
  void initState() {
    super.initState();
    _findRole();
  }

  /// This only decides which tab to show. The server checks the role again on every request.
  Future<void> _findRole() async {
    try {
      final trips = (await widget.api.get('driver/trips'))['data'] as List;
      if (!mounted) return;
      setState(() {
        _driver = true;
        if (trips.isNotEmpty) _tab = 'driving';
      });
    } catch (_) {
      // Not a driver, or no connection. The other tabs report a missing connection themselves.
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final tabs = <String, (IconData, String, Widget Function())>{
      'bookings': (Icons.list_alt, t.tabBookings, () => BookingsScreen(api: widget.api, payments: widget.payments, onBook: () => setState(() => _tab = 'book'))),
      'book': (Icons.add_road, t.tabBook, () => BookingFormScreen(api: widget.api, onSent: _openNew)),
      if (_driver) 'driving': (Icons.directions_car, t.tabDriving, () => DriverScreen(api: widget.api)),
      'account': (Icons.person_outline, t.tabAccount, () => AccountScreen(api: widget.api)),
    };
    final names = tabs.keys.toList();

    return Scaffold(
      appBar: AppBar(title: Text(tabs[_tab]!.$2)),
      body: SafeArea(child: tabs[_tab]!.$3()),
      bottomNavigationBar: NavigationBar(
        selectedIndex: names.indexOf(_tab),
        onDestinationSelected: (index) => setState(() => _tab = names[index]),
        destinations: [for (final (icon, label, _) in tabs.values) NavigationDestination(icon: Icon(icon), label: label)],
      ),
    );
  }

  void _openNew(String reference) {
    setState(() => _tab = 'bookings');
    openBooking(context, widget.api, widget.payments, reference);
  }
}
