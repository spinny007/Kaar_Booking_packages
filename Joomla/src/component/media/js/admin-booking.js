// Shows a running total while the operator types. The server calculates the price that is saved.
document.querySelectorAll('[data-kaar-price]').forEach((group) => {
  const output = group.closest('form').querySelector('[data-kaar-total]');
  const format = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' });
  const minor = (value) => Math.round(value * 100);
  const update = () => {
    const value = (name) => Number(group.querySelector(`[name="price[${name}]"]`).value) || 0;
    const days = Math.max(1, Math.trunc(value('days')));
    const km = value('perKm') > 0 ? Math.max(value('distanceKm'), value('minKmPerDay') * days) : 0;
    const subtotal = minor(value('baseFare')) + Math.round(km * minor(value('perKm')))
      + days * minor(value('driverAllowance')) + minor(value('tolls')) - minor(value('discount'));
    const total = subtotal + Math.round((subtotal * value('taxPercent')) / 100);
    output.textContent = format.format(total / 100);
    const percent = Number(group.querySelector('[name="deposit_percent"]').value) || 0;
    const deposit = Math.max(100, Math.round((total * percent) / 10000) * 100);
    const line = group.closest('form').querySelector('[data-kaar-deposit-line]');
    line.hidden = !(percent > 0 && percent < 100 && deposit < total);
    line.querySelector('[data-kaar-deposit]').textContent = format.format(deposit / 100);
  };
  group.addEventListener('input', update);
  update();
});

document.querySelectorAll('[data-kaar-select]').forEach((field) => field.addEventListener('focus', () => field.select()));
