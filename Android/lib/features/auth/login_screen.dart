import 'package:flutter/material.dart';

import '../../core/api/api_client.dart';
import '../../core/brand/brand.dart';
import '../../core/ui/brand_logo.dart';
import '../../core/ui/format.dart';
import '../../core/ui/help_links.dart';
import '../../core/ui/widgets.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key, required this.api, required this.onSignedIn});

  final ApiClient api;
  final VoidCallback onSignedIn;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _email = TextEditingController();
  final _code = TextEditingController();
  bool _sent = false;
  bool _needsBirthDate = false;
  DateTime? _birthDate;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    _code.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() => _error = null);
    final email = _email.text.trim();

    // The server gives the same answer for every address, so a slip must be caught here.
    if (!RegExp(r'^\S+@\S+\.\S+$').hasMatch(email)) {
      setState(() => _error = context.t.emailInvalid);

      return;
    }

    try {
      if (!_sent) {
        await widget.api.requestOtp(email);
        setState(() => _sent = true);

        return;
      }

      await widget.api.verifyOtp(email, _code.text.trim(), '${Brand.current.name} app', birthDate: _birthDate);
      widget.onSignedIn();
    } on ApiException catch (error) {
      if (!mounted) return;
      // The first answer for an unknown email. The same code still works once the date is added.
      final firstVisit = error.code == 'age_restricted' && _birthDate == null;
      setState(() {
        _needsBirthDate = _needsBirthDate || error.code == 'age_restricted';
        _error = firstVisit ? null : explain(context, error);
      });
    } on NoConnection catch (error) {
      if (mounted) setState(() => _error = explain(context, error));
    }
  }

  Future<void> _chooseBirthDate() async {
    final now = DateTime.now();
    final date = await showDatePicker(context: context, initialDate: _birthDate ?? DateTime(now.year - 30), firstDate: DateTime(1900), lastDate: now, initialDatePickerMode: DatePickerMode.year);
    if (date != null) setState(() => _birthDate = date);
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;

    return Scaffold(
      appBar: AppBar(title: Text(Brand.current.name)),
      body: SafeArea(
        child: ListView(padding: const EdgeInsets.all(24), children: [
          const BrandLogo(),
          const SizedBox(height: 24),
          Text(t.signIn, style: Theme.of(context).textTheme.headlineSmall),
          const SizedBox(height: 8),
          Text(_sent ? t.codeSent(_email.text.trim()) : t.signInHint),
          const SizedBox(height: 20),
          if (!_sent)
            TextField(key: const ValueKey('email'), controller: _email, keyboardType: TextInputType.emailAddress, autocorrect: false, autofillHints: const [AutofillHints.email], decoration: InputDecoration(labelText: t.email, border: const OutlineInputBorder()))
          else
            TextField(key: const ValueKey('code'), controller: _code, autofocus: true, keyboardType: TextInputType.number, autofillHints: const [AutofillHints.oneTimeCode], maxLength: 6, decoration: InputDecoration(labelText: t.code, border: const OutlineInputBorder())),
          if (_needsBirthDate) ...[
            const SizedBox(height: 8),
            Text(t.birthDateHint),
            ListTile(
              contentPadding: EdgeInsets.zero,
              title: Text(t.birthDate),
              subtitle: Text(_birthDate == null ? t.chooseDate : MaterialLocalizations.of(context).formatFullDate(_birthDate!)),
              trailing: const Icon(Icons.calendar_today),
              onTap: _chooseBirthDate,
            ),
          ],
          if (_error != null) Problem(_error!),
          const SizedBox(height: 12),
          BusyButton(label: _sent ? t.signIn : t.sendCode, onPressed: _submit),
          if (_sent)
            TextButton(
              onPressed: () => setState(() {
                _sent = _needsBirthDate = false;
                _birthDate = _error = null;
                _code.clear();
              }),
              child: Text(t.otherEmail),
            ),
          const SizedBox(height: 32),
          const HelpLinks(),
        ]),
      ),
    );
  }
}
