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

  function update() {
    const items = {};
    let total = 0;
    for (const section of sections) {
      const row = {};
      for (const input of section.querySelectorAll('input[data-price]')) {
        const limit = input.name === 'locker' ? Math.min(+input.max, row.entry) : +input.max;
        const quantity = Math.min(+input.value, limit);
        input.value = quantity;
        row[input.name] = quantity;
        input.previousElementSibling.disabled = quantity === 0;
        input.nextElementSibling.disabled = quantity >= limit;
        const subtotal = quantity * Number(input.dataset.price);
        input.closest('.product').querySelector('output').textContent = quantity
          ? money.format(subtotal / 100)
          : '';
        total += subtotal;
      }
      if (row.entry) items[section.dataset.session] = row;
    }
    const display = document.querySelector('#total');
    if (display) display.textContent = money.format(total / 100);
    if (submit) submit.disabled = submitting || !total;
    return { items, total };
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
    const { items, total } = update();
    if (!total) return;
    const message = document.querySelector('#message');
    const { url, revision, request, nonce, auth } = form.dataset;
    const data = new FormData(form);
    submitting = true;
    update();
    message.textContent = 'Je kaarten worden gereserveerd…';
    try {
      const response = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', ...(auth ? { 'X-WP-Nonce': auth } : {}) },
        body: JSON.stringify({
          items,
          total,
          revision,
          request,
          nonce,
          buyer: data.get('buyer'),
          email: data.get('email'),
        }),
      });
      const result = await response.json();
      if (!response.ok || !result.checkout) {
        message.textContent = result.message || 'Bestellen is nu niet mogelijk.';
        submitting = false;
        update();
        return;
      }
      window.location.assign(result.checkout);
    } catch {
      message.textContent = 'De verbinding is verbroken. Vernieuw de pagina en controleer je bestelling.';
    }
  });
  update();
})();
