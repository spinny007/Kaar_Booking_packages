import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../core/api/api_client.dart';
import '../../core/ui/format.dart';
import '../../core/ui/widgets.dart';

class InvoiceScreen extends StatelessWidget {
  const InvoiceScreen({super.key, required this.api, required this.reference});

  final ApiClient api;
  final String reference;

  List<Widget> _party(AppLocalizations t, Json party) => [
        Text('${party['name']}'),
        if ('${party['address']}'.isNotEmpty) Text('${party['address']}'),
        if ('${party['taxId']}'.isNotEmpty) Text(t.invoiceTaxId('${party['taxId']}')),
      ];

  @override
  Widget build(BuildContext context) {
    final t = context.t;

    return Scaffold(
      appBar: AppBar(title: Text(t.booking)),
      body: SafeArea(
        child: Loader<Json>(
          load: () async => (await api.get('bookings/$reference/invoice'))['data'] as Json,
          builder: (context, invoice) => [
            Semantics(header: true, child: Text(t.invoice('${invoice['number']}'), style: Theme.of(context).textTheme.headlineSmall)),
            Text(reference),
            Text(DateFormat('d MMMM y').format(DateTime.parse('${invoice['issuedOn']}'))),
            Section(t.invoiceFrom, _party(t, invoice['seller'] as Json)),
            Section(t.invoiceTo, _party(t, invoice['buyer'] as Json)),
            Section(t.price, [
              for (final line in (invoice['lines'] as List).cast<Json>()) Fact(lineText(t, line), money(line['total'] as Json)),
              const Divider(),
              Fact(t.beforeTax, money(invoice['beforeTax'] as Json)),
              Fact(t.taxPercent(NumberFormat('0.##').format(invoice['taxPercent'])), money(invoice['tax'] as Json)),
              Fact(t.total, money(invoice['total'] as Json), strong: true),
            ]),
            if ('${invoice['note']}'.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 16), child: Text('${invoice['note']}')),
          ],
        ),
      ),
    );
  }
}
