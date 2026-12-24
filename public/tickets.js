(() => {
  window.addEventListener('pageshow', (event) => {
    if (event.persisted) window.location.reload();
  });
  const timer = document.querySelector('#timer');
  if (timer) {
    const showTime = () => {
      const seconds = Math.max(0, Math.ceil(Number(timer.dataset.expires) - Date.now() / 1000));
      if (!seconds) {
        window.location.replace(window.location.href.replace(/betalen\/$/, ''));
        return;
      }
      timer.textContent =
        'Tijd om te betalen ' + Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
    };
    showTime();
    setInterval(showTime, 1000);
    return;
  }
  const form = document.querySelector('#tickets');
  const submit = form.querySelector('button[type="submit"]');
  const sections = [...form.querySelectorAll('[data-session]')];
  const money = new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' });
  let submitting = false;

  const combo = form.elements.combo;
  const coupon = form.elements.coupon;
  const apply = form.querySelector('#apply');
  const { url, revision, request, nonce, auth } = form.dataset;
  let discount = { coupon: '', percent: 0 };
  let checking = false;

  async function post(endpoint, data) {
    const response = await fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', ...(auth ? { 'X-WP-Nonce': auth } : {}) },
      body: JSON.stringify({ ...data, nonce }),
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.message || 'Probeer het opnieuw.');
    return result;
  }

  apply?.addEventListener('click', async () => {
    const status = form.querySelector('#discount-result');
    if (discount.coupon) {
      discount = { coupon: '', percent: 0 };
      coupon.value = '';
      status.textContent = '';
      update();
      return;
    }
    checking = true;
    update();
    status.textContent = 'Code controleren…';
    try {
      discount = await post(form.dataset.discount, { coupon: coupon.value.trim() });
      status.textContent = discount.percent + '% korting op entree. Kluisjes blijven dezelfde prijs.';
    } catch (error) {
      status.textContent = error.message + ' Pas de code aan of maak het veld leeg.';
    } finally {
      checking = false;
      update();
    }
  });
  coupon?.addEventListener('input', () => {
    form.querySelector('#discount-result').textContent = coupon.value.trim()
      ? 'Kies Toepassen om de korting te controleren.'
      : '';
    update();
  });
  coupon?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
      event.preventDefault();
      apply.click();
    }
  });

  function discounted(price) {
    return Math.max(1, Math.round((price * (100 - discount.percent)) / 100));
  }

  function update() {
    const items = Object.create(null);
    let bundles = 0;
    let total = 0;
    function product(input, limit, price) {
      const quantity = Math.max(0, Math.min(+input.value, limit));
      input.value = quantity;
      input.previousElementSibling.disabled = quantity === 0;
      input.nextElementSibling.disabled = quantity >= limit;
      const subtotal = quantity * price;
      const productRow = input.closest('.product');
      productRow.querySelector('.unit-price').textContent = money.format(price / 100);
      productRow.querySelector('output').textContent = quantity ? money.format(subtotal / 100) : '';
      total += subtotal;
      return quantity;
    }
    if (combo) {
      const limit = Math.min(
        +combo.max,
        ...sections.map((s) => {
          const entry = s.querySelector('[name="entry"]');
          return +entry.max - +entry.value;
        }),
      );
      bundles = product(
        combo,
        limit,
        sections.reduce((sum, s) => sum + discounted(+s.dataset.combo), 0),
      );
    }
    for (const section of sections) {
      const entry = section.querySelector('[name="entry"]');
      if (!entry) continue;
      const row = { entry: product(entry, +entry.max - bundles, discounted(+entry.dataset.price)) };
      const locker = section.querySelector('[name="locker"]');
      if (locker)
        row.locker = product(locker, Math.min(+locker.max, row.entry + bundles), +locker.dataset.price);
      if (row.entry || bundles) items[section.dataset.session] = row;
    }
    const display = document.querySelector('#total');
    if (display) display.textContent = money.format(total / 100);
    if (apply) {
      coupon.readOnly = submitting || checking || !!discount.coupon;
      apply.disabled = submitting || checking || !coupon.value.trim();
      apply.textContent = discount.coupon ? 'Verwijderen' : 'Toepassen';
    }
    if (submit)
      submit.disabled = submitting || checking || !total || (!!coupon?.value.trim() && !discount.coupon);
    return { items, total, combo: bundles, coupon: discount.coupon };
  }

  form.addEventListener('click', (event) => {
    const step = event.target.closest('[data-step]');
    if (!step || submitting) return;
    const input = step.parentElement.querySelector('input');
    input.value = +input.value + Number(step.dataset.step);
    update();
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!submit || submitting) return;
    const cart = update();
    if (submit.disabled) return;
    const message = document.querySelector('#message');
    const data = new FormData(form);
    submitting = true;
    update();
    message.textContent = 'Je kaarten worden gereserveerd…';
    try {
      const result = await post(url, {
        ...cart,
        revision,
        request,
        buyer: data.get('buyer'),
        email: data.get('email'),
      });
      if (!result.checkout) throw new Error('Bestellen is nu niet mogelijk.');
      window.location.assign(result.checkout);
    } catch (error) {
      message.textContent =
        error instanceof TypeError
          ? 'De verbinding is verbroken. Vernieuw de pagina en controleer je bestelling.'
          : error.message;
      submitting = false;
      update();
    }
  });
  update();
})();
