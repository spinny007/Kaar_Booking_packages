import 'package:flutter/material.dart';

import '../../core/api/api_client.dart';
import '../../core/brand/brand.dart';
import '../../core/ui/format.dart';
import '../../core/ui/help_links.dart';
import '../../core/ui/widgets.dart';

class AccountScreen extends StatelessWidget {
  const AccountScreen({super.key, required this.api});

  final ApiClient api;

  @override
  Widget build(BuildContext context) => Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Expanded(
          child: Loader<Json>(
            load: () async => (await api.get('customer/profile'))['data'] as Json,
            builder: (context, profile) => [
              Fact(context.t.name, '${profile['displayName']}'),
              Fact(context.t.birthDate, '${profile['dateOfBirth'] ?? '–'}'),
              const SizedBox(height: 16),
              Text(context.t.localTimes),
              if (Brand.current.hasLinks) Section(context.t.helpAndContact, const [HelpLinks()]),
            ],
          ),
        ),
        Padding(padding: const EdgeInsets.all(16), child: BusyButton(label: context.t.signOut, primary: false, onPressed: api.logout)),
      ]);
}
