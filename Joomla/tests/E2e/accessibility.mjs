/**
 * Opens every screen in Edge or Chrome, runs axe-core (WCAG 2.2 A and AA) in light and dark mode and at phone width,
 * and completes a booking and a quote with the keyboard alone. Run it after phase1.php and phase2.php.
 * The argument "website" or "administrator" runs one half, so both can run at the same time.
 * The argument "money" checks payments, refunds and invoices on the site that phase4.php has filled.
 * See TEST_PLAN.md for the settings.
 */
import { spawn, spawnSync } from 'node:child_process';
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const need = (name) => process.env[name] || (console.error(`Set ${name}. See TEST_PLAN.md.`), process.exit(1));
const site = need('KAAR_E2E_URL').replace(/\/$/, '');
if (need('KAAR_E2E') !== '1' || new URL(site).hostname !== '127.0.0.1') throw new Error('Only a disposable site on 127.0.0.1 is allowed.');
const axe = readFileSync(need('KAAR_E2E_AXE'), 'utf8');
const profile = mkdtempSync(join(tmpdir(), 'kaar-browser-'));
const port = 9300 + (process.pid % 500);
const browser = spawn(need('KAAR_E2E_BROWSER'), ['--headless=new', `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`, '--no-first-run', 'about:blank']);
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

let failure;
browser.on('error', (error) => { failure = error; });

let socket;
const connect = async (url) => {
  const connection = new WebSocket(url);
  await new Promise((resolve, reject) => { connection.onopen = resolve; connection.onerror = () => reject(new Error('The browser did not accept a connection.')); });
  return connection;
};
const start = async () => {
  let target;
  for (let i = 0; i < 60 && !target && !failure; i++) {
    await wait(250);
    target = await fetch(`http://127.0.0.1:${port}/json`).then((r) => r.json()).then((list) => list.find((t) => t.type === 'page')).catch(() => null);
  }
  if (!target) throw failure ?? new Error('The browser did not start.');
  socket = await connect(target.webSocketDebuggerUrl);
  socket.onmessage = receive;
};
// Ending the first process leaves the others running on Windows, so the browser is asked to close itself.
const stop = async () => {
  try {
    const { webSocketDebuggerUrl } = await fetch(`http://127.0.0.1:${port}/json/version`, { signal: AbortSignal.timeout(3000) }).then((r) => r.json());
    const main = await connect(webSocketDebuggerUrl);
    const closed = new Promise((resolve) => { main.onclose = resolve; });
    main.send(JSON.stringify({ id: 1, method: 'Browser.close' }));
    await Promise.race([closed, wait(5000)]);
  } catch { /* it did not start, or it is already closed */ }
  for (let i = 0; i < 20 && browser.pid && browser.exitCode === null && browser.signalCode === null; i++) await wait(100);
  if (browser.pid && browser.exitCode === null && browser.signalCode === null) {
    if (process.platform === 'win32') spawnSync('taskkill', ['/PID', String(browser.pid), '/T', '/F']);
    else browser.kill('SIGKILL');
  }
  for (let i = 0; i < 20; i++) {
    try { return rmSync(profile, { recursive: true, force: true }); } catch { await wait(250); } // Files are freed a moment after the browser closes.
  }
  console.warn(`Could not delete ${profile}. Is a browser still running?`);
};
process.once('SIGINT', () => stop().finally(() => process.exit(130)));

let id = 0;
const pending = new Map();
const loaded = [];
const receive = ({ data }) => {
  const message = JSON.parse(data);
  if (message.method === 'Page.loadEventFired') loaded.splice(0).forEach((resolve) => resolve());
  pending.get(message.id)?.(message);
  pending.delete(message.id);
};
const send = (method, params = {}) => new Promise((resolve) => { pending.set(++id, resolve); socket.send(JSON.stringify({ id, method, params })); });
const run = async (expression) => {
  const { result } = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
  if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description ?? 'Script failed');
  return result.result.value;
};
const load = async (action) => {
  const done = new Promise((resolve) => loaded.push(resolve));
  await action();
  await Promise.race([done, wait(20000)]);
};
const open = (url) => load(() => send('Page.navigate', { url }));
const width = (value) => send('Emulation.setDeviceMetricsOverride', { width: value, height: 900, deviceScaleFactor: 1, mobile: value < 500 });
const scheme = (value) => send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-color-scheme', value }] });

let checks = 0;
const problems = [];
const half = process.argv[2] ?? '';
const check = (name, ok, detail = '') => {
  checks++;
  console.log(`  ${ok ? 'ok  ' : 'FAIL'} ${name}${ok ? '' : `\n       ${detail}`}`);
  if (!ok) problems.push(name);
};

const audit = async (name) => {
  // The template's own chrome is Joomla's; this checks what Kaar Booking puts on the page, with the page title.
  const result = await run(`(async () => {
    const found = (await axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'], resultTypes: ['violations'] })).violations;
    const ours = (node) => { try { return !!document.querySelector(node.target[0])?.closest('.kaar-booking, #adminForm, #toolbar, #system-message-container'); } catch { return true; } };
    return {
      raw: document.body.innerText.match(/COM_KAARBOOKING_\\w+/)?.[0] ?? '',
      scope: !!document.querySelector('.kaar-booking'),
      wide: document.documentElement.scrollWidth > innerWidth + 1 ? [...document.querySelectorAll('.kaar-booking *')].filter((node) => node.getBoundingClientRect().right > innerWidth + 1).slice(0, 3).map((node) => node.outerHTML.slice(0, 90)).join(' ') || 'outside Kaar Booking' : '',
      found: found.flatMap((rule) => rule.nodes.filter(ours).map((node) => rule.id + ': ' + node.target.join(' ') + ' | ' + (node.any[0]?.message ?? node.all[0]?.message ?? node.none[0]?.message ?? '').slice(0, 160))),
    };
  })()`);
  check(name, result.scope && !result.raw && !result.wide && !result.found.length,
    [!result.scope && 'no .kaar-booking on the page', result.raw, result.wide && 'the page scrolls sideways: ' + result.wide, ...new Set(result.found.slice(0, 8))].filter(Boolean).join('\n       '));
};
const inspect = async (name, url, unfold = false) => {
  await width(1280);
  await scheme('light');
  await open(url);
  if (unfold) await run(`document.querySelectorAll('.kaar-booking details').forEach((item) => { item.open = true; })`);
  await run(axe);
  await audit(`${name}, light`);
  await scheme('dark');
  await wait(250); // Colours fade over 150 ms.
  await audit(`${name}, dark`);
  await width(360);
  await wait(250); // Colours fade over 150 ms.
  await audit(`${name}, phone`);
};

// Keyboard helpers. Nothing below uses a mouse or sets focus from a script.
const keys = { Tab: 9, Enter: 13, ' ': 32, ArrowRight: 39, ArrowDown: 40 };
const press = async (key, modifiers = 0) => {
  const common = { key, code: key === ' ' ? 'Space' : key, windowsVirtualKeyCode: keys[key], modifiers };
  await send('Input.dispatchKeyEvent', { type: 'keyDown', text: key === 'Enter' ? '\r' : key === ' ' ? ' ' : undefined, ...common });
  await send('Input.dispatchKeyEvent', { type: 'keyUp', ...common });
};
const tabTo = async (selector) => {
  for (let i = 0; i < 160; i++) {
    await press('Tab');
    const at = await run(`(() => {
      const element = document.activeElement, look = getComputedStyle(element), label = element.closest('label');
      const visible = (style) => style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0 || style.boxShadow !== 'none';
      return { there: element.matches(${JSON.stringify(selector)}), ours: !!element.closest('.kaar-booking'), visible: visible(look) || !!label && visible(getComputedStyle(label)), name: element.outerHTML.slice(0, 120) };
    })()`);
    if (at.ours && !at.visible) check('focus is visible', false, at.name);
    if (at.there) return true;
  }
  check(`Tab reaches ${selector}`, false);
  return false;
};
const type = (text) => send('Input.insertText', { text });
const replace = async (text) => {
  await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'a', code: 'KeyA', windowsVirtualKeyCode: 65, modifiers: 2, commands: ['selectAll'] });
  await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'a', code: 'KeyA', windowsVirtualKeyCode: 65, modifiers: 2 });
  await type(text);
};
const signIn = (form, name, password) => load(() => run(`(() => { const form = document.querySelector('${form}'); form.querySelector('[name=username]').value = '${name}'; form.querySelector('[name=${password[0]}]').value = '${password[1]}'; form.submit(); })()`));
const text = () => run('document.body.innerText');

try {
  await start();
  await send('Page.enable');
  const front = `${site}/index.php?option=com_kaarbooking&view=`;
  const back = `${site}/administrator/index.php?option=com_kaarbooking&view=`;

  if (half !== 'administrator' && half !== 'money') {
    console.log('Website');
    await inspect('booking page', `${front}booking&service=outstation_round_trip`);
    await inspect('packages page', `${front}packages`);
    const packageLink = await run(`document.querySelector('.kaar-booking__package-card a').href`);
    await inspect('package booking', packageLink);

    console.log('Booking with the keyboard alone');
    await width(1280);
    await scheme('light');
    await open(`${front}booking`);
    await tabTo('[name="service_type"]');
    await press('ArrowRight');
    check('arrow keys change the trip type and show the return time', await run(`document.querySelector('[name="service_type"]:checked').value === 'outstation_round_trip' && !document.querySelector('[data-kaar-return]').hidden`));
    await open(`${front}booking`);
    await tabTo('[name="origin_text"]');
    await type('Srinagar');
    await tabTo('[name="destination_text"]');
    await type('Gulmarg');
    await tabTo('[name="passengers"]');
    await replace('8');
    for (let i = 0; i < 40 && !(await run(`document.querySelector('[data-kaar-status]').textContent !== ''`)); i++) await wait(100);
    check('new prices are announced and a small vehicle is switched off', await run(`document.querySelector('[data-kaar-status]').textContent !== '' && document.querySelector('[data-kaar-vehicle] input').disabled && document.querySelector('[data-kaar-vehicle] [data-note]').textContent.startsWith('Too small')`));
    await replace('2');
    for (let i = 0; i < 40 && (await run(`document.querySelector('[data-kaar-vehicle] input').disabled`)); i++) await wait(100);
    await tabTo('[name="vehicle_type_id"]');
    await press('ArrowDown');
    check('a vehicle is chosen with the arrow keys', await run(`document.querySelector('[name="vehicle_type_id"]:checked').value !== ''`));
    await tabTo('[name="customer_name"]');
    await type('Keyboard Person');
    await tabTo('[name="customer_phone"]');
    await type('9845011111');
    await tabTo('[name="customer_email"]');
    await type('keyboard@example.test');
    await tabTo('.kaar-booking button[type="submit"]');
    await load(() => press('Enter'));
    check('the request is sent', (await text()).includes('We received your request'), (await text()).slice(0, 600));
    await run(axe);
    await audit('trip page');

    console.log('Customer account');
    await open(`${front}mybookings`);
    await signIn('form.com-users-login__form, .com-users-login form', 'asha2@example.test', ['password', 'Customer-Pass-1']);
    await inspect('My bookings', `${front}mybookings`);
    const paid = await run(`[...document.querySelectorAll('.kaar-booking__list a')].at(-1).href`);
    await inspect('own trip', paid);

  }

  if (half === 'money') {
    await width(1280);
    await open(`${site}/administrator/index.php`);
    await signIn('#form-login', need('KAAR_E2E_ADMIN_USER'), ['passwd', need('KAAR_E2E_ADMIN_PASSWORD')]);
    const seen = new Set();

    for (const payment of ['unpaid', 'part_paid', 'paid', 'part_refunded', 'refunded']) {
      await open(`${back}bookings&queue=all&filter[search]=&filter[status]=${payment === 'unpaid' ? 'pending_payment' : ''}&filter[payment]=${payment}`);

      for (const booking of await run(`[...document.querySelectorAll('.kaar-list th a')].slice(0, 8).map((link) => link.href)`)) {
        await open(booking);
        const page = await run(`({
          invoice: document.querySelector('.kaar-booking a[href*="view=invoice"]')?.href, link: document.querySelector('#kaar-link')?.value,
          parts: [...document.querySelectorAll('.kaar-booking form [name="task"]')].map((input) => input.value).concat([...document.querySelectorAll('.kaar-booking form')].map((form) => new URL(form.action).searchParams.get('task'))).filter(Boolean),
        })`);
        // One page for each kind of form is enough.
        const news = [payment, page.invoice && 'invoice', ...page.parts].filter((part) => part && !seen.has(part));
        if (!news.length) continue;
        news.forEach((part) => seen.add(part));
        await inspect(`booking with ${news.join(', ')}`, booking, true);
        if (page.link) await inspect(`  customer page, ${payment}`, page.link, true);
        if (news.includes('invoice')) await inspect('  invoice', page.invoice);
      }
    }
    check('payments, refunds and an invoice were seen', ['unpaid', 'part_paid', 'part_refunded', 'invoice', 'booking.refund', 'booking.recordPayment'].every((part) => seen.has(part)), [...seen].join(', '));
  } else if (half !== 'website') {
    console.log('Administrator');
    await width(1280);
    await open(`${site}/administrator/index.php`);
    await signIn('#form-login', need('KAAR_E2E_ADMIN_USER'), ['passwd', need('KAAR_E2E_ADMIN_PASSWORD')]);
    await open(`${back}bookings&queue=action&filter[search]=Bulk 000`);
    const booking = await run(`document.querySelector('.kaar-list th a').href`);
    const day = await run(`new Date(Date.now() + 40 * 864e5).toISOString().slice(0, 10)`);

    for (const [name, url] of Object.entries({
      'bookings desk': `${back}bookings&queue=all&filter[search]=`, 'one booking': booking, 'phone booking': `${back}phonebooking`, calendar: `${back}calendar&date=${day}`,
      vehicles: `${back}vehicles`, drivers: `${back}drivers`, companies: `${back}companies`, papers: `${back}kyc`, 'add paper': `${back}kyc&layout=upload`, 'types of paper': `${back}kyc&layout=types`, 'one paper': `${back}kyc&layout=review&id=1`,
      inspections: `${back}inspections`, 'record inspection': `${back}inspections&layout=record`, readiness: `${back}onboarding`, 'live trips': `${back}livetrips`, customers: `${back}customers`, 'one customer': `${back}customer&id=1`,
      'identity checks': `${back}kyc&subject=customer`, packages: `${back}packages`, 'vehicle types': `${back}vehicletypes`, 'price plans': `${back}priceplans`,
      'vehicle form': `${site}/administrator/index.php?option=com_kaarbooking&task=vehicle.edit&id=1`, 'package form': `${site}/administrator/index.php?option=com_kaarbooking&task=package.edit&id=1`,
    })) await inspect(name, url);

    console.log('Quote with the keyboard alone');
    await width(1280);
    await open(`${back}bookings&queue=all&filter[search]=Bulk 000`);
    await tabTo('.kaar-list th a');
    await load(() => press('Enter'));
    check('Enter opens the booking', (await text()).includes('Bulk 000'));
    await tabTo('[name="price[distanceKm]"]');
    await replace('300');
    await tabTo('.kaar-desk__action button:not([type="button"])');
    await load(() => press('Enter'));
    check('the quote is sent', (await text()).includes('waiting for payment'), (await text()).slice(0, 900));
    await tabTo('.kaar-desk details summary');
    await press('Enter');
    check('Enter opens a menu of rare actions', await run('document.activeElement.parentElement.open'));
  }
} finally {
  await stop();
}

console.log(problems.length ? `\n${problems.length} of ${checks} checks failed.` : `\nAll ${checks} checks passed.`);
process.exit(problems.length ? 1 : 0);
