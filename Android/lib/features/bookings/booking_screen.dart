import 'package:flutter/material.dart';

import '../../core/api/api_client.dart';
import '../../core/payment/payment_launcher.dart';
import '../../core/ui/format.dart';
import '../../core/ui/widgets.dart';
import 'invoice_screen.dart';

class BookingScreen extends StatefulWidget {
  const BookingScreen({super.key, required this.api, required this.payments, required this.reference});

  final ApiClient api;
  final PaymentLauncher payments;
  final String reference;

  @override
  State<BookingScreen> createState() => _BookingScreenState();
}

class _BookingScreenState extends State<BookingScreen> {
  final _loader = GlobalKey<LoaderState<Json>>();
  String? _notice;

  Future<Json> _load() async => (await widget.api.get('bookings/${widget.reference}'))['data'] as Json;

  Future<void> _pay(String choice) async {
    final t = context.t;
    String notice;

    try {
      final order = (await widget.api.post('payments/razorpay/order', {'bookingReference': widget.reference, 'choice': choice}))['data'] as Json;
      final proof = await widget.payments.open(order);
      notice = proof == null ? t.paymentStopped : await _report(proof) ? t.paymentReceived : t.paymentUnclear;
    } catch (error) {
      // Kept here and not on the button, because the button may be gone after loading again.
      if (!mounted) return;
      notice = explain(context, error);
    }

    // The price or the balance may have changed, whatever happened.
    await _loader.currentState?.reload();
    if (mounted) setState(() => _notice = notice);
  }

  /// The server checks the payment with Razorpay. Without a clear yes the customer must not pay a second time.
  Future<bool> _report(PaymentProof proof) async {
    try {
      await widget.api.post('payments/razorpay/verify', {'razorpay_order_id': proof.orderId, 'razorpay_payment_id': proof.paymentId, 'razorpay_signature': proof.signature});

      return true;
    } catch (_) {
      return false;
    }
  }

  Future<void> _cancel(bool ask) async {
    final t = context.t;
    final reason = await showDialog<String>(context: context, builder: (_) => _CancelDialog(ask: ask));
    if (reason == null) return;

    try {
      await widget.api.post('bookings/${widget.reference}/cancel', {'reason': reason});
      if (mounted) setState(() => _notice = ask ? t.helpCancelRequested : null);
    } finally {
      await _loader.currentState?.reload();
    }
  }

  /// One sentence about what happens next, or null when the status says enough.
  String? _help(AppLocalizations t, Json booking) {
    if (booking['cancellationRequested'] == true) return t.helpCancelRequested;

    return switch (booking['status']) {
      'draft' || 'pending_admin_review' || 'quoted' => t.helpReview,
      'pending_payment' when booking['payable'] != true => t.helpExpired,
      'pending_payment' => t.helpPay,
      'paid_pending_confirmation' => t.helpPaid,
      _ => null,
    };
  }

  List<Widget> _paying(AppLocalizations t, Json booking) {
    final choices = (booking['paymentChoices'] as List).cast<Json>();
    if (choices.isEmpty) return const [];
    if (booking['onlinePayment'] != true) return [Text(t.payOffice(money(choices.first['total'] as Json)))];

    final deposit = choices.where((choice) => choice['code'] == 'deposit').firstOrNull;
    final total = booking['balance'] as Json;

    return [
      if (deposit != null) Text(t.helpDeposit(money({...total, 'amount': (total['amount'] as int) - (deposit['total']['amount'] as int)}))),
      for (final choice in choices)
        BusyButton(
          label: switch (choice['code']) {
            'deposit' => t.payDeposit(money(choice['total'] as Json)),
            'full' when deposit != null => t.payEverything(money(choice['total'] as Json)),
            _ => t.payFull(money(choice['total'] as Json)),
          },
          primary: choice == choices.first,
          onPressed: () => _pay(choice['code'] as String),
        ),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;

    return Scaffold(
      appBar: AppBar(title: Text(t.booking)),
      body: SafeArea(
        child: Loader<Json>(
          key: _loader,
          load: _load,
          builder: (context, booking) {
            final quote = booking['quote'] as Json?;
            final vehicle = booking['vehicle'] as Json?;
            final driver = booking['driver'] as Json?;
            final invoice = booking['invoice'] as Json?;
            final help = _help(t, booking);
            final cancel = booking['cancellation'];

            return [
              Semantics(header: true, child: Text(statusText(t, booking), style: Theme.of(context).textTheme.headlineSmall)),
              if (help != null) Text(help),
              if (_notice != null && _notice != help)
                Semantics(liveRegion: true, child: Padding(padding: const EdgeInsets.symmetric(vertical: 12), child: Text(_notice!, style: const TextStyle(fontWeight: FontWeight.w700)))),
              const SizedBox(height: 8),
              ..._paying(t, booking),
              if (vehicle != null || driver != null)
                Section(t.yourVehicle, [
                  if (vehicle != null) Text('${vehicle['registrationNumber']}, ${vehicle['name']}'),
                  if (driver != null) ...[Text('${driver['name']}'), CallButton('${driver['phone']}')],
                ]),
              Section(t.tripDetails, [
                Fact(t.from, '${booking['origin']}'),
                for (final stop in booking['stops'] as List) Fact('', '$stop'),
                if ('${booking['destination']}'.isNotEmpty) Fact(t.to, '${booking['destination']}'),
                Fact(t.departure, when(booking['departureAt'] as String?)),
                if (booking['returnAt'] != null) Fact(t.returnTime, when(booking['returnAt'] as String?)),
                Fact(t.passengers, '${booking['passengers']}'),
                Fact(t.reference, widget.reference),
              ]),
              if (booking['total'] != null)
                Section(t.price, [
                  for (final line in (quote?['lines'] as List? ?? const []).cast<Json>()) Fact(lineText(t, line), money(line['total'] as Json)),
                  Fact(t.total, money(booking['total'] as Json), strong: true),
                  if (booking['paid']['amount'] as int > 0) Fact(t.paid, money(booking['paid'] as Json)),
                  if (booking['balance']['amount'] as int > 0) Fact(t.balance, money(booking['balance'] as Json), strong: true),
                ]),
              if ((booking['payments'] as List).isNotEmpty || (booking['refunds'] as List).isNotEmpty)
                Section(t.payments, [
                  for (final payment in (booking['payments'] as List).cast<Json>())
                    Fact(payment['method'] == 'online' ? t.paidOnline : t.paidDirect, '${money(payment['total'] as Json)}\n${when(payment['receivedAt'] as String?)}'),
                  // A failed refund is for the office; the money is still in "paid".
                  for (final refund in (booking['refunds'] as List).cast<Json>().where((refund) => refund['status'] != 'failed'))
                    Fact(refund['status'] == 'processed' ? t.refund : t.refundPending, '${money(refund['total'] as Json)}\n${when(refund['createdAt'] as String?)}'),
                ]),
              if (invoice != null) ...[
                const SizedBox(height: 16),
                OutlinedButton(
                  onPressed: () => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => InvoiceScreen(api: widget.api, reference: widget.reference))),
                  child: Text(t.invoice('${invoice['number']}')),
                ),
              ],
              if (cancel == 'cancel' || cancel == 'request') ...[
                const SizedBox(height: 24),
                BusyButton(label: cancel == 'cancel' ? t.cancelBooking : t.askToCancel, primary: false, onPressed: () => _cancel(cancel == 'request')),
              ],
            ];
          },
        ),
      ),
    );
  }
}

class _CancelDialog extends StatefulWidget {
  const _CancelDialog({required this.ask});

  final bool ask;

  @override
  State<_CancelDialog> createState() => _CancelDialogState();
}

class _CancelDialogState extends State<_CancelDialog> {
  final _reason = TextEditingController();

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;

    return AlertDialog(
      title: Text(widget.ask ? t.askToCancel : t.cancelBooking),
      scrollable: true,
      content: Column(mainAxisSize: MainAxisSize.min, children: [
        Text(widget.ask ? t.cancelAsk : t.cancelNow),
        TextField(controller: _reason, maxLength: 500, minLines: 1, maxLines: 4, decoration: InputDecoration(labelText: t.cancelReason)),
      ]),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context), child: Text(t.keepBooking)),
        FilledButton(onPressed: () => Navigator.pop(context, _reason.text.trim()), child: Text(widget.ask ? t.askToCancel : t.cancelBooking)),
      ],
    );
  }
}
