const form = document.querySelector('[data-kaar-razorpay-result]');
const options = window.Joomla?.getOptions('com_kaarbooking.razorpay', null);

if (form && options && typeof window.Razorpay === 'function') {
  const checkout = new window.Razorpay({
    key: options.keyId,
    amount: options.amount,
    currency: options.currency,
    order_id: options.orderId,
    name: options.siteName,
    description: options.bookingReference,
    prefill: {name: options.name, email: options.email, contact: options.phone},
    handler: (response) => {
      ['razorpay_order_id', 'razorpay_payment_id', 'razorpay_signature'].forEach((name) => {
        form.elements[name].value = response[name] || '';
      });
      form.requestSubmit();
    },
  });
  checkout.open();
}
