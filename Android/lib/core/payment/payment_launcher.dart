import 'dart:async';

import 'package:razorpay_flutter/razorpay_flutter.dart';

import '../brand/brand.dart';

/// What the payment window reports. The server checks it; the app never decides that something is paid.
class PaymentProof {
  const PaymentProof({required this.orderId, required this.paymentId, required this.signature});

  final String orderId;
  final String paymentId;
  final String signature;
}

abstract interface class PaymentLauncher {
  /// Opens the payment window for an order of the server. Null when the customer closed it or the payment failed.
  Future<PaymentProof?> open(Map<String, dynamic> order);
}

class RazorpayLauncher implements PaymentLauncher {
  const RazorpayLauncher();

  @override
  Future<PaymentProof?> open(Map<String, dynamic> order) async {
    final razorpay = Razorpay();
    final result = Completer<PaymentProof?>();
    void finish(PaymentProof? proof) => result.isCompleted ? null : result.complete(proof);

    razorpay
      ..on(Razorpay.EVENT_PAYMENT_SUCCESS, (PaymentSuccessResponse r) => finish(PaymentProof(orderId: r.orderId ?? '', paymentId: r.paymentId ?? '', signature: r.signature ?? '')))
      ..on(Razorpay.EVENT_PAYMENT_ERROR, (PaymentFailureResponse _) => finish(null))
      ..open({'key': order['keyId'], 'order_id': order['orderId'], 'amount': order['amount'], 'currency': order['currency'], 'name': Brand.current.name, 'description': order['bookingReference']});

    try {
      return await result.future;
    } finally {
      razorpay.clear();
    }
  }
}
