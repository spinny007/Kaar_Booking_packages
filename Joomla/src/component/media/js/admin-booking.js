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
    output.textContent = format.format((subtotal + Math.round((subtotal * value('taxPercent')) / 100)) / 100);
  };
  group.addEventListener('input', update);
  update();
});

document.querySelectorAll('[data-kaar-select]').forEach((field) => field.addEventListener('focus', () => field.select()));
