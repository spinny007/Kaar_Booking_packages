import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import 'format.dart';

/// Loads something, shows it, and offers to try again when that fails. Pull down to load again.
class Loader<T> extends StatefulWidget {
  const Loader({super.key, required this.load, required this.builder});

  final Future<T> Function() load;
  final List<Widget> Function(BuildContext context, T data) builder;

  @override
  State<Loader<T>> createState() => LoaderState<T>();
}

class LoaderState<T> extends State<Loader<T>> {
  T? _data;
  Object? _error;
  int _run = 0;

  @override
  void initState() {
    super.initState();
    reload();
  }

  Future<void> reload() async {
    final run = ++_run;

    try {
      final data = await widget.load();
      // An older, slower answer must not replace a newer one.
      if (mounted && run == _run) {
        setState(() {
          _data = data;
          _error = null;
        });
      }
    } catch (error) {
      if (mounted && run == _run) setState(() => _error = error);
    }
  }

  @override
  Widget build(BuildContext context) {
    final data = _data;

    if (data == null && _error == null) return const Center(child: CircularProgressIndicator());

    return RefreshIndicator(
      onRefresh: reload,
      // Not a lazy list: a form must be able to check fields that are scrolled out of view.
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        physics: const AlwaysScrollableScrollPhysics(),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          if (_error != null) ...[
            Problem(explain(context, _error!)),
            Align(alignment: AlignmentDirectional.centerStart, child: OutlinedButton(onPressed: reload, child: Text(context.t.tryAgain))),
            const SizedBox(height: 16),
          ],
          if (data != null) ...widget.builder(context, data),
        ]),
      ),
    );
  }
}

/// A problem that screen readers announce when it appears.
class Problem extends StatelessWidget {
  const Problem(this.text, {super.key});

  final String text;

  @override
  Widget build(BuildContext context) => Semantics(
        liveRegion: true,
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 12),
          child: Text(text, style: TextStyle(color: Theme.of(context).colorScheme.error, fontWeight: FontWeight.w600)),
        ),
      );
}

/// Runs its action once at a time and shows that it is busy. A problem appears below it, so that it never covers the button.
class BusyButton extends StatefulWidget {
  const BusyButton({super.key, required this.label, required this.onPressed, this.primary = true});

  final String label;
  final Future<void> Function() onPressed;
  final bool primary;

  @override
  State<BusyButton> createState() => _BusyButtonState();
}

class _BusyButtonState extends State<BusyButton> {
  bool _busy = false;
  Object? _error;

  Future<void> _press() async {
    setState(() {
      _busy = true;
      _error = null;
    });

    try {
      await widget.onPressed();
    } catch (error) {
      if (mounted) setState(() => _error = error);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    // Nothing turns while the action waits for an answer in a dialog.
    final turning = _busy && (ModalRoute.isCurrentOf(context) ?? true);
    final child = Row(mainAxisSize: MainAxisSize.min, children: [
      if (turning) const Padding(padding: EdgeInsetsDirectional.only(end: 10), child: SizedBox.square(dimension: 16, child: CircularProgressIndicator(strokeWidth: 2))),
      Flexible(child: Text(widget.label, textAlign: TextAlign.center)),
    ]);
    final action = _busy ? null : _press;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        widget.primary ? FilledButton(onPressed: action, child: child) : OutlinedButton(onPressed: action, child: child),
        if (_error != null) Problem(explain(context, _error!)),
      ]),
    );
  }
}

class Section extends StatelessWidget {
  const Section(this.title, this.children, {super.key});

  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(top: 24),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Semantics(header: true, child: Text(title, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700))),
          const SizedBox(height: 8),
          ...children,
        ]),
      );
}

class Fact extends StatelessWidget {
  const Fact(this.label, this.value, {super.key, this.strong = false});

  final String label;
  final String value;
  final bool strong;

  @override
  Widget build(BuildContext context) {
    final style = strong ? const TextStyle(fontWeight: FontWeight.w700) : null;

    return MergeSemantics(
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 4),
        child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Expanded(flex: 2, child: Text(label, style: style ?? TextStyle(color: Theme.of(context).colorScheme.onSurfaceVariant))),
          Expanded(flex: 3, child: Text(value, style: style)),
        ]),
      ),
    );
  }
}

class CallButton extends StatelessWidget {
  const CallButton(this.phone, {super.key});

  final String phone;

  @override
  Widget build(BuildContext context) {
    final number = phone.replaceAll(RegExp(r'[^+0-9]'), '');

    return number.length < 7
        ? const SizedBox.shrink()
        : OutlinedButton.icon(onPressed: () => launchUrl(Uri(scheme: 'tel', path: number)), icon: const Icon(Icons.call), label: Text('${context.t.call} $phone'));
  }
}
