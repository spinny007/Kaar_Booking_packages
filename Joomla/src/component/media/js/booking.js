document.querySelectorAll('[data-kaar-booking]').forEach((root) => {
  const form = root.querySelector('form');
  const from = root.querySelector('[name="origin_text"]');
  const to = root.querySelector('[name="destination_text"]');
  root.querySelector('[data-kaar-swap]')?.addEventListener('click', () => {
    const value = from.value;
    from.value = to.value;
    to.value = value;
    from.focus();
  });
  const updateReturn = () => {
    const service = root.querySelector('[name="service_type"]:checked')?.value;
    const wrapper = root.querySelector('[data-kaar-return]');
    const field = wrapper?.querySelector('input');
    const required = service === 'outstation_round_trip';
    if (wrapper) wrapper.hidden = !required;
    if (field) field.required = required;
  };
  root.querySelectorAll('[name="service_type"]').forEach((item) => item.addEventListener('change', updateReturn));
  updateReturn();

  if (!root.dataset.estimate) return;

  // The server calculates every price; this only asks again when an answer that affects it changes.
  const affects = ['service_type', 'departure_at', 'return_at', 'passengers', 'driver_mode'];
  const status = root.querySelector('[data-kaar-status]');
  const packagePrice = root.querySelector('[data-kaar-package-price]');
  let timer;
  let request;
  const update = async () => {
    request?.abort();
    request = new AbortController();
    const url = new URL(root.dataset.estimate, document.baseURI);
    const data = new FormData(form);
    [...affects, 'package_id'].forEach((name) => data.get(name) && url.searchParams.set(name, data.get(name)));
    try {
      const response = await fetch(url, { signal: request.signal });
      const { data: result } = await response.json();
      if (packagePrice && result.package) packagePrice.textContent = result.package;
      (result.vehicles ?? []).forEach((vehicle) => {
        const row = root.querySelector(`[data-kaar-vehicle="${vehicle.id}"]`);
        if (!row) return;
        const input = row.querySelector('input');
        row.querySelector('[data-price]').textContent = vehicle.price;
        row.querySelector('[data-note]').textContent = vehicle.blocked || vehicle.note;
        input.disabled = vehicle.blocked !== '';
        if (input.disabled && input.checked) root.querySelector('[name="vehicle_type_id"][value=""]').checked = true;
      });
      if (status) status.textContent = status.dataset.text;
    } catch (error) {
      // The last prices stay on screen and the office confirms the final one, so the customer can go on.
      if (error.name !== 'AbortError') console.warn('Kaar Booking estimate:', error);
    }
  };
  form.addEventListener('input', ({ target }) => {
    if (!affects.includes(target.name)) return;
    if (status) status.textContent = '';
    clearTimeout(timer);
    timer = setTimeout(update, 300);
  });
});

document.querySelectorAll('[data-kaar-print]').forEach((button) => {
  button.hidden = false;
  button.addEventListener('click', () => window.print());
});
