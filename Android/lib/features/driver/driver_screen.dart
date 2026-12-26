import 'package:flutter/material.dart';

import '../../core/api/api_client.dart';
import '../../core/ui/format.dart';
import '../../core/ui/widgets.dart';

class DriverScreen extends StatefulWidget {
  const DriverScreen({super.key, required this.api});

  final ApiClient api;

  @override
  State<DriverScreen> createState() => _DriverScreenState();
}

class _DriverScreenState extends State<DriverScreen> {
  final _loader = GlobalKey<LoaderState<List<Json>>>();

  Future<List<Json>> _load() async => ((await widget.api.get('driver/trips'))['data'] as List).cast<Json>();

  Future<void> _change(Json trip, String action) async {
    if (action == 'complete' && !await _finished()) return;

    try {
      await widget.api.post('driver/trips/${trip['reference']}/$action', {});
    } finally {
      // Also after a refusal: the office may have changed the trip.
      await _loader.currentState?.reload();
    }
  }

  Future<bool> _finished() async {
    final t = context.t;

    return await showDialog<bool>(
          context: context,
          builder: (context) => AlertDialog(title: Text(t.confirmComplete), actions: [
            TextButton(onPressed: () => Navigator.pop(context, false), child: Text(t.notYet)),
            FilledButton(onPressed: () => Navigator.pop(context, true), child: Text(t.completeTrip)),
          ]),
        ) ??
        false;
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;

    return Loader<List<Json>>(
      key: _loader,
      load: _load,
      builder: (context, trips) => [
        if (trips.isEmpty) Text(t.noTrips),
        for (final trip in trips)
          Card(
            key: ValueKey(trip['reference']),
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                Text(route(trip, ' – '), style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                Text(when(trip['departureAt'] as String)),
                const SizedBox(height: 8),
                Fact(t.customer, '${trip['customerName']}'),
                Fact(t.passengers, '${trip['passengers']}'),
                for (final stop in trip['stops'] as List) Text('$stop'),
                if (trip['vehicle'] != null) Fact(t.yourVehicle, '${trip['vehicle']['registrationNumber']}, ${trip['vehicle']['name']}'),
                if (trip['customerPhone'] != null) CallButton('${trip['customerPhone']}'),
                if (trip['problem'] != null) ...[
                  Padding(padding: const EdgeInsets.symmetric(vertical: 8), child: Text('${trip['problem']}')),
                  if (DateTime.parse(trip['startableFrom'] as String).isAfter(DateTime.now())) Text(t.startFrom(when(trip['startableFrom'] as String))),
                ],
                if (trip['action'] == 'start') BusyButton(label: t.startTrip, onPressed: () => _change(trip, 'start')),
                if (trip['action'] == 'complete') BusyButton(label: t.completeTrip, onPressed: () => _change(trip, 'complete')),
              ]),
            ),
          ),
      ],
    );
  }
}
