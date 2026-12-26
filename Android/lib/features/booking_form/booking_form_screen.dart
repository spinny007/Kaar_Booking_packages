import 'dart:convert';
import 'dart:math';

import 'package:flutter/material.dart';

import '../../core/api/api_client.dart';
import '../../core/ui/format.dart';
import '../../core/ui/widgets.dart';

/// Sends a request. The server decides on prices, availability and rules; this screen only collects answers.
class BookingFormScreen extends StatefulWidget {
  const BookingFormScreen({super.key, required this.api, required this.onSent});

  final ApiClient api;
  final void Function(String reference) onSent;

  @override
  State<BookingFormScreen> createState() => _BookingFormScreenState();
}

class _BookingFormScreenState extends State<BookingFormScreen> {
  static const _package = 'tour_package';
  static const _withDestination = ['outstation_one_way', 'outstation_round_trip', 'airport'];

  final _form = GlobalKey<FormState>();
  final _origin = TextEditingController();
  final _destination = TextEditingController();
  final _phone = TextEditingController();
  String _service = 'outstation_one_way';
  DateTime? _departure;
  DateTime? _return;
  int _passengers = 1;
  bool _selfDrive = false;
  Json? _chosenPackage;

  /// Prices for the answers as they are now. Any change to an answer removes them.
  Json? _prices;
  int? _vehicle;
  Map<String, String> _errors = const {};
  String? _problem;

  /// The key of the last request. The same request keeps its key, so sending it twice makes one booking.
  (String body, String key)? _sent;

  @override
  void dispose() {
    _origin.dispose();
    _destination.dispose();
    _phone.dispose();
    super.dispose();
  }

  bool get _isPackage => _service == _package;
  bool get _roundTrip => _service == 'outstation_round_trip';

  void _set(VoidCallback change) => setState(() {
        change();
        _prices = _vehicle = _problem = null;
        _errors = const {};
      });

  /// A wrong field is told next to it by the validators, so [_problem] is only for the rest.
  bool _valid() {
    setState(() {
      _problem = null;
      _errors = const {};
    });

    return _form.currentState!.validate();
  }

  Future<void> _refused(ApiException error) async {
    if (!mounted) return;
    setState(() {
      _errors = error.fields;
      _problem = explain(context, error);
    });
    _form.currentState!.validate();
  }

  String _utc(DateTime time) => '${time.toUtc().toIso8601String().substring(0, 19)}Z';

  Json get _trip => {
        if (_isPackage) 'packageId': _chosenPackage!['id'] else 'serviceType': _service,
        'departureAt': _utc(_departure!),
        if (_roundTrip) 'returnAt': _utc(_return!),
        'passengers': _passengers,
        if (!_isPackage) 'driverMode': _selfDrive ? 'self_drive' : 'with_driver',
      };

  Future<void> _showPrices() async {
    if (!_valid()) return;

    try {
      final prices = (await widget.api.post('estimates', _trip, authenticated: false))['data'] as Json;
      if (mounted) setState(() => _prices = prices);
    } on ApiException catch (error) {
      await _refused(error);
    }
  }

  Future<void> _send() async {
    if (!_valid()) return;

    final body = <String, dynamic>{
      ..._trip,
      'origin': _origin.text.trim(),
      if (_withDestination.contains(_service)) 'destination': _destination.text.trim(),
      if (_vehicle != null) 'vehicleTypeId': _vehicle,
      'phone': _phone.text.trim(),
    };
    final text = jsonEncode(body);

    if (_sent?.$1 != text) {
      final random = Random.secure();
      _sent = (text, List.generate(16, (_) => random.nextInt(256).toRadixString(16).padLeft(2, '0')).join());
    }

    try {
      final created = (await widget.api.post('bookings', body, headers: {'Idempotency-Key': _sent!.$2}))['data'] as Json;
      if (mounted) widget.onSent(created['reference'] as String);
    } on ApiException catch (error) {
      await _refused(error);
    }
  }

  Future<DateTime?> _pickTime(DateTime? current) async {
    final now = DateTime.now();
    final start = current ?? now.add(const Duration(days: 1));
    final date = await showDatePicker(context: context, initialDate: start.isBefore(now) ? now : start, firstDate: now, lastDate: now.add(const Duration(days: 730)));
    if (date == null || !mounted) return null;
    final time = await showTimePicker(context: context, initialTime: current == null ? const TimeOfDay(hour: 9, minute: 0) : TimeOfDay.fromDateTime(current));

    return time == null ? null : DateTime(date.year, date.month, date.day, time.hour, time.minute);
  }

  Widget _text(String field, String label, TextEditingController controller, {String? hint, TextInputType? keyboard, required String? Function(String) check}) => Padding(
        padding: const EdgeInsets.only(top: 16),
        child: TextFormField(
          key: ValueKey(field),
          controller: controller,
          keyboardType: keyboard,
          maxLength: field == 'phone' ? 40 : 500,
          decoration: InputDecoration(labelText: label, helperText: hint, counterText: '', border: const OutlineInputBorder()),
          validator: (value) => _errors[field] ?? check((value ?? '').trim()),
        ),
      );

  Widget _time(String field, String label, DateTime? value, void Function(DateTime) save, String? Function() check) => FormField<DateTime>(
        key: ValueKey(field),
        validator: (_) => _errors[field] ?? check(),
        builder: (state) => ListTile(
          contentPadding: EdgeInsets.zero,
          title: Text(label),
          subtitle: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(value == null ? context.t.chooseDate : whenLocal(value)),
            if (state.hasError) Text(state.errorText!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
          ]),
          trailing: const Icon(Icons.calendar_today),
          onTap: () async {
            final time = await _pickTime(value);
            if (time != null) _set(() => save(time));
          },
        ),
      );

  @override
  Widget build(BuildContext context) {
    final t = context.t;

    return Form(
      key: _form,
      child: Loader<(Json, List<Json>)>(
        load: () async {
          final (config, packages) = await (widget.api.get('config', authenticated: false), widget.api.get('packages', authenticated: false)).wait;

          return (config, (packages['data'] as List).cast<Json>());
        },
        builder: (context, data) {
          final (config, packages) = data;
          final required = t.required;
          final names = {
            'outstation_one_way': t.serviceOneWay,
            'outstation_round_trip': t.serviceRoundTrip,
            'airport': t.serviceAirport,
            'hourly': t.serviceHourly,
            'half_day': t.serviceHalfDay,
            'full_day': t.serviceFullDay,
            'wedding_event': t.serviceWedding,
            if (packages.isNotEmpty) _package: t.servicePackage,
          };

          return [
            DropdownButtonFormField<String>(
              initialValue: _service,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.tripType, border: const OutlineInputBorder()),
              items: [for (final MapEntry(:key, :value) in names.entries) DropdownMenuItem(value: key, child: Text(value))],
              onChanged: (value) => _set(() => _service = value!),
            ),
            if (_isPackage)
              Padding(
                padding: const EdgeInsets.only(top: 16),
                child: DropdownButtonFormField<int>(
                  initialValue: _chosenPackage?['id'] as int?,
                  isExpanded: true,
                  decoration: InputDecoration(labelText: t.servicePackage, border: const OutlineInputBorder()),
                  validator: (value) => value == null ? required : null,
                  items: [
                    for (final package in packages)
                      DropdownMenuItem(value: package['id'] as int, child: Text('${package['title']} (${t.packageDays(package['duration_days'] as int)})', overflow: TextOverflow.ellipsis)),
                  ],
                  onChanged: (id) => _set(() => _chosenPackage = packages.firstWhere((package) => package['id'] == id)),
                ),
              ),
            if (_isPackage && '${_chosenPackage?['summary'] ?? ''}'.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 8), child: Text('${_chosenPackage!['summary']}')),
            _text('origin', t.from, _origin, check: (value) => value.isEmpty ? required : null),
            if (_withDestination.contains(_service)) _text('destination', t.to, _destination, check: (value) => value.isEmpty ? required : null),
            _time('departureAt', t.departure, _departure, (time) => _departure = time, () => _departure == null ? required : _departure!.isBefore(DateTime.now()) ? t.inThePast : null),
            if (_roundTrip)
              _time('returnAt', t.returnTime, _return, (time) => _return = time, () => _return == null ? required : _departure != null && !_return!.isAfter(_departure!) ? t.stopsBeforeReturn : null),
            Row(children: [
              Expanded(child: Text(t.passengers)),
              IconButton(onPressed: _passengers > 1 ? () => _set(() => _passengers--) : null, icon: const Icon(Icons.remove_circle_outline), tooltip: '${t.passengers} −'),
              Semantics(liveRegion: true, child: Text('$_passengers', style: Theme.of(context).textTheme.titleMedium)),
              IconButton(onPressed: _passengers < 100 ? () => _set(() => _passengers++) : null, icon: const Icon(Icons.add_circle_outline), tooltip: '${t.passengers} +'),
            ]),
            if (!_isPackage && (config['bookingModes'] as List).contains('self_drive'))
              SwitchListTile(contentPadding: EdgeInsets.zero, title: Text(t.selfDrive), value: _selfDrive, onChanged: (value) => _set(() => _selfDrive = value)),
            if (_prices != null) ..._offers(t),
            if (_problem != null) Problem(_problem!),
            const SizedBox(height: 12),
            _prices == null ? BusyButton(key: const ValueKey('prices'), label: t.seePrices, onPressed: _showPrices) : BusyButton(key: const ValueKey('send'), label: t.sendRequest, onPressed: _send),
          ];
        },
      ),
    );
  }

  List<Widget> _offers(AppLocalizations t) {
    final package = _prices!['package'] as Json?;

    return [
      if (_isPackage && package != null)
        Section(t.price, [
          Fact('${package['title']}', money(package['total'] as Json), strong: true),
          if (package['fits'] != true) Problem(t.tooSmall),
        ])
      else
        Section(t.chooseVehicle, [
          RadioGroup<int?>(
            groupValue: _vehicle,
            onChanged: (value) => setState(() => _vehicle = value),
            child: Column(children: [
              RadioListTile<int?>(contentPadding: EdgeInsets.zero, value: null, title: Text(t.anyVehicle), subtitle: Text(t.anyVehicleHint)),
              for (final vehicle in (_prices!['vehicles'] as List).cast<Json>()) _offer(t, vehicle),
            ]),
          ),
        ]),
      const SizedBox(height: 8),
      Text(t.estimateNote),
      _text('phone', t.phone, _phone, hint: t.phoneHint, keyboard: TextInputType.phone, check: (value) => RegExp(r'\d').allMatches(value).length < 7 ? t.phoneInvalid : null),
    ];
  }

  Widget _offer(AppLocalizations t, Json vehicle) {
    final reason = vehicle['fits'] != true ? t.tooSmall : vehicle['offered'] != true ? t.notOffered : null;
    final total = vehicle['total'] as Json?;
    final extra = vehicle['perExtraKm'] as Json?;
    final km = vehicle['includedKm'] as num;

    return RadioListTile<int?>(
      contentPadding: EdgeInsets.zero,
      value: vehicle['vehicleTypeId'] as int,
      enabled: reason == null,
      title: Text('${vehicle['title']}'),
      subtitle: Text([
        reason ?? (total == null ? t.priceOnRequest : money(total)),
        t.seats(vehicle['passengerCapacity'] as int),
        if (reason == null && extra != null && km > 0) t.includedKm(km.toStringAsFixed(km == km.roundToDouble() ? 0 : 1), money(extra)),
      ].join('\n')),
    );
  }
}
