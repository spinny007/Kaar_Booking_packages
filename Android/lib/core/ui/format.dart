import 'package:flutter/widgets.dart';
import 'package:intl/intl.dart';

import '../../l10n/app_localizations.dart';
import '../api/api_client.dart';

export '../../l10n/app_localizations.dart';

typedef Json = Map<String, dynamic>;

extension Texts on BuildContext {
  AppLocalizations get t => AppLocalizations.of(this);
}

/// The API sends money in the smallest unit, for example paise.
String money(Json value) => NumberFormat.currency(
      locale: 'en_IN',
      name: value['currency'] as String,
      symbol: value['currency'] == 'INR' ? '₹' : '${value['currency']} ',
      decimalDigits: 2,
    ).format((value['amount'] as int) / 100);

String when(String? utc) => utc == null ? '' : whenLocal(DateTime.parse(utc).toLocal());

String whenLocal(DateTime time) => DateFormat('EEE d MMM y, h:mm a').format(time);

String route(Json trip, String separator) => [trip['origin'], if ('${trip['destination']}'.isNotEmpty) trip['destination']].join(separator);

/// Text for a person. A refusal of the server already is one.
String explain(BuildContext context, Object error) => switch (error) {
      NoConnection() => context.t.noConnection,
      ApiException(statusCode: 401, code: != 'invalid_code') => context.t.signInAgain,
      ApiException(:final message) when message.isNotEmpty => message,
      _ => context.t.badAnswer,
    };

String statusText(AppLocalizations t, Json booking) => booking['cancellationRequested'] == true
    ? t.statusCancelRequested
    : switch (booking['status']) {
        'draft' => t.statusDraft,
        'pending_admin_review' => t.statusPendingAdminReview,
        'quoted' => t.statusQuoted,
        'pending_payment' => t.statusPendingPayment,
        'paid_pending_confirmation' => t.statusPaidPendingConfirmation,
        'confirmed' => t.statusConfirmed,
        'allocated' => t.statusAllocated,
        'in_progress' => t.statusInProgress,
        'completed' => t.statusCompleted,
        'rejected' => t.statusRejected,
        'cancelled' => t.statusCancelled,
        'no_show' => t.statusNoShow,
        // A newer server may know more.
        _ => t.statusOther,
      };

String lineText(AppLocalizations t, Json line) => '${line['title'] ?? ''}'.isNotEmpty
    ? '${line['title']}'
    : switch (line['code']) {
        'base_fare' => t.lineBaseFare,
        'distance' => t.lineDistance,
        'driver_allowance' => t.lineDriverAllowance,
        'tolls' => t.lineTolls,
        'discount' => t.lineDiscount,
        'tax' => t.lineTax,
        'package' => t.linePackage,
        'price_reduction' => t.linePriceReduction,
        _ => '${line['code']}',
      };
