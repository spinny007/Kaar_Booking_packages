import 'package:flutter/material.dart';

import '../../core/api/api_client.dart';
import '../../core/payment/payment_launcher.dart';
import '../../core/ui/format.dart';
import '../../core/ui/widgets.dart';
import 'booking_screen.dart';

Future<void> openBooking(BuildContext context, ApiClient api, PaymentLauncher payments, String reference) =>
    Navigator.push(context, MaterialPageRoute<void>(builder: (_) => BookingScreen(api: api, payments: payments, reference: reference)));

class BookingsScreen extends StatefulWidget {
  const BookingsScreen({super.key, required this.api, required this.payments, required this.onBook});

  final ApiClient api;
  final PaymentLauncher payments;
  final VoidCallback onBook;

  @override
  State<BookingsScreen> createState() => _BookingsScreenState();
}

class _BookingsScreenState extends State<BookingsScreen> {
  final _loader = GlobalKey<LoaderState<List<Json>>>();
  final _more = <Json>[];
  String? _cursor;

  Future<List<Json>> _page(String? cursor) async {
    final answer = await widget.api.get('bookings${cursor == null ? '' : '?cursor=${Uri.encodeQueryComponent(cursor)}'}');
    _cursor = answer['meta']['pagination']['nextCursor'] as String?;

    return (answer['data'] as List).cast<Json>();
  }

  Future<List<Json>> _first() async {
    final page = await _page(null);
    _more.clear();

    return page;
  }

  Future<void> _showMore() async {
    final page = await _page(_cursor);
    if (mounted) setState(() => _more.addAll(page));
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;

    return Loader<List<Json>>(
      key: _loader,
      load: _first,
      builder: (context, first) => [
        if (first.isEmpty) ...[
          Text(t.noBookings),
          const SizedBox(height: 12),
          FilledButton(onPressed: widget.onBook, child: Text(t.bookTrip)),
        ],
        for (final booking in [...first, ..._more])
          Card(
            key: ValueKey(booking['reference']),
            child: ListTile(
              title: Text(route(booking, ' – '), style: const TextStyle(fontWeight: FontWeight.w700)),
              subtitle: Text([
                when(booking['departureAt'] as String?),
                statusText(t, booking),
                if (booking['balance'] != null && booking['balance']['amount'] as int > 0) t.stillToPay(money(booking['balance'] as Json)),
              ].join('\n')),
              trailing: const Icon(Icons.chevron_right),
              onTap: () async {
                await openBooking(context, widget.api, widget.payments, booking['reference'] as String);
                await _loader.currentState?.reload();
              },
            ),
          ),
        if (_cursor != null) BusyButton(label: t.showMore, primary: false, onPressed: _showMore),
      ],
    );
  }
}
