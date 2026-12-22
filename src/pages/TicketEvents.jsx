import { Staff, PaymentOptions, Evening, Reversals } from '@/components/TicketOperations';
import { euros } from '@/utils/ticketSales';
import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, ArrowUpRight, CalendarDays, Plus, Ticket } from 'lucide-react';
import { prmApi } from '@/api/client';
import { useDocumentTitle } from '@/hooks/useDocumentTitle';
import { ContentLoadingSpinner } from '@/components/LoadingSpinner';

const grid = 'grid gap-4 sm:grid-cols-2 lg:grid-cols-3';
const card = 'card space-y-4 p-5 sm:p-6';
const priceKeys = ['early', 'regular', 'box', 'locker_price', 'member_price', 'combo_price'];
const amounts = ['capacity', 'guests', 'door', 'lockers', 'minutes', 'limit', 'percent', 'uses'];
const states = { reserved: 'Gereserveerd', expired: 'Verlopen', paid: 'Betaald', review: 'Controle nodig' };
const mailStates = {
  revoked: 'Geen geldige kaarten',
  none: 'Geen e-mailadres',
  archived: 'Contactgegevens verwijderd',
  pending: 'Wacht op verzending',
  sending: 'Wordt verzonden',
  sent: 'Verzonden',
  failed: 'Verzending mislukt',
};

function session() {
  return {
    code: crypto.randomUUID(),
    name: '',
    door: 0,
    guests: 0,
    paused: false,
  };
}

function newEvent() {
  return {
    title: '',
    slug: '',
    minutes: 15,
    limit: 10,
    published: false,
    sessions: [session()],
    coupons: [],
  };
}

function Field({ item, change, field, label, type = 'text', ...props }) {
  const price = priceKeys.includes(field);
  const number = price || amounts.includes(field);
  const value = item[field] ?? '';
  return (
    <label className="block text-sm font-medium">
      {label}
      <input
        className="input mt-1 w-full"
        type={number ? 'number' : type}
        min={number ? 0 : undefined}
        step={price ? '0.01' : undefined}
        value={price && value !== '' ? value / 100 : value}
        onChange={(e) => {
          const v = e.target.value;
          change({ [field]: number && v !== '' ? (price ? Math.round(Number(v) * 100) : Number(v)) : v });
        }}
        {...props}
      />
    </label>
  );
}

function SessionEditor({ row, change, remove, staff, combo }) {
  const field = (key, label, type = 'text', props = {}) => (
    <Field field={key} item={row} change={change} label={label} type={type} {...props} />
  );
  return (
    <section className={card}>
      <div className="flex items-center justify-between gap-2">
        <h2 className="flex items-center gap-2 text-lg font-semibold">
          <CalendarDays size={20} />
          {row.name || 'Nieuwe avond'}
        </h2>
        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={row.paused}
            onChange={(e) => change({ paused: e.target.checked })}
          />
          Verkoop pauzeren
        </label>
      </div>
      <div className={grid}>
        {field('name', 'Avond', 'text', { required: true })}
        {field('day', 'Datum', 'date')}
        {field('closes', 'Verkoop sluit', 'time')}
        {field('opens', 'Deuren open', 'time')}
        {field('ends', 'Eindtijd', 'time')}
      </div>
      <label className="block text-sm font-medium">
        Programma
        <textarea
          className="input mt-1 w-full"
          value={row.program || ''}
          onChange={(e) => change({ program: e.target.value })}
        />
      </label>
      <h3 className="font-semibold">Plaatsen</h3>
      <div className={grid}>
        {field('capacity', 'Totale capaciteit')}
        {field('door', 'Apart voor kassa')}
        {field('guests', 'Gasten en vrijwilligers')}
      </div>
      <p className="text-sm text-gray-500">
        {row.capacity
          ? row.capacity - Number(row.door || 0) - Number(row.guests || 0) + ' plaatsen voor online verkoop'
          : 'Capaciteit nog te bepalen'}
      </p>
      <h3 className="font-semibold">Prijzen en kluisjes</h3>
      <div className={grid}>
        {field('early', 'Early Bird (€)')}
        {field('regular', 'Online (€)')}
        {field('box', 'Kassa (€)')}
        {field('member_price', 'Ledenprijs online (€)', 'number', { placeholder: 'Optioneel', min: 0.01 })}
        {combo && field('combo_price', 'Deel combiprijs (€)', 'number', { min: 0.01 })}
        {field('lockers', 'Aantal kluisjes')}
        {field('locker_price', 'Per kluisje (€)')}
      </div>
      <Staff row={row} change={change} staff={staff} />
      {remove && (
        <button type="button" className="btn-tertiary text-red-600" onClick={remove}>
          Avond verwijderen
        </button>
      )}
    </section>
  );
}

function Order({ order, refresh, financeOnly }) {
  const [email, setEmail] = useState(order.email);
  const hold = useMutation({
    mutationFn: () => prmApi.holdTicketOrder(order.id, !order.retention_hold),
    onSuccess: () => refresh(),
  });
  const action = useMutation({
    mutationFn: () =>
      order.state === 'paid' ? prmApi.resendTickets(order.id, email) : prmApi.checkTicketPayment(order.id),
    onSettled: () => refresh(),
  });
  return (
    <details className="border-t border-gray-200 py-3 dark:border-gray-700">
      <summary className="cursor-pointer">
        #{order.id} · {order.buyer} · {euros(order.total)} ·{' '}
        {order.check_needed
          ? 'Controle nodig'
          : order.channel === 'guest'
            ? 'Vrijkaart'
            : states[order.state]}{' '}
        {order.state === 'paid' && ' · ' + mailStates[order.mail_state]}
        {Object.values(order.refunds).some((r) => r.state !== 'confirmed') && (
          <strong className="text-amber-700 dark:text-amber-300"> · Terugbetaling controleren</strong>
        )}
      </summary>
      <div className="mt-2 space-y-2 text-sm">
        <p>
          {order.date} · {order.email}
        </p>
        {order.coupon && <p>Kortingscode {order.coupon}</p>}
        {order.lines.map((line, index) => (
          <div key={index}>
            {line.quantity} × {line.label} · {euros(line.quantity * line.price)}
          </div>
        ))}
        <Reversals order={order} refresh={refresh} />
        {!financeOnly && order.state === 'paid' && order.email && (
          <label className="block">
            E-mailadres voor de kaarten
            <input
              type="email"
              className="input mt-1 w-full"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
            />
          </label>
        )}
        {!financeOnly && order.email && (
          <label className="flex items-center gap-2">
            <input
              type="checkbox"
              checked={Boolean(order.retention_hold)}
              disabled={hold.isPending}
              onChange={() => hold.mutate()}
            />{' '}
            Bewaar gegevens tijdens geschil of terugbetaling
          </label>
        )}
        {hold.isError && <p role="alert">Bewaarinstelling niet opgeslagen.</p>}
        {!financeOnly && order.state !== 'expired' && order.email && (
          <button
            type="button"
            className="btn-secondary"
            disabled={action.isPending}
            onClick={() => {
              if (
                order.state === 'paid' &&
                !window.confirm(
                  email !== order.email
                    ? 'Adres wijzigen en nieuwe links sturen? De eerder verzonden links en codes vervallen.'
                    : 'Dezelfde kaarten opnieuw versturen?',
                )
              )
                return;
              action.mutate();
            }}
          >
            {order.state === 'paid' ? 'Kaarten opnieuw mailen' : 'Betaling controleren'}
          </button>
        )}
        {action.isError && <p role="alert">{action.error.response?.data?.message || 'Actie mislukt.'}</p>}
        {action.isSuccess && (
          <p role="status">{order.state === 'paid' ? 'E-mail verstuurd.' : 'Betaling gecontroleerd.'}</p>
        )}
      </div>
    </details>
  );
}

function Orders({ event, financeOnly = false }) {
  const [filter, setFilter] = useState('');
  const [unresolved, setUnresolved] = useState(false);
  const query = useQuery({
    queryKey: ['ticket-orders', event.id],
    refetchInterval: 30000,
    queryFn: async () => (await prmApi.getTicketOrders(event.id)).data,
  });
  if (query.isLoading) return <ContentLoadingSpinner />;
  if (query.isError) return <p role="alert">Bestellingen konden niet worden geladen.</p>;
  const { orders, summary } = query.data;
  const needsReview = (o) => Object.values(o.refunds).some((r) => r.state !== 'confirmed');
  const filtered = orders.filter(
    (o) =>
      (!unresolved || needsReview(o)) &&
      [o.id, o.email, o.buyer].some((v) => String(v).toLowerCase().includes(filter.trim().toLowerCase())),
  );
  const sales = new Map();
  for (const order of orders) {
    if (order.state !== 'paid' || order.channel === 'guest') continue;
    const day = (order.paid_at || order.date).slice(0, 10);
    const row = sales.get(day) || { entry: 0, locker: 0, revenue: 0 };
    for (const line of order.lines) row[line.kind] += line.quantity;
    row.revenue += order.total;
    sales.set(day, row);
  }
  const totals = event.sessions.flatMap((s) =>
    ['entry', 'locker'].map((kind) => {
      const row = {
        kind,
        label: (kind === 'entry' ? 'Entree ' : 'Kluisje ') + s.name,
        sold: 0,
        early: 0,
        extension: 0,
        held: 0,
        revenue: 0,
        available: summary[s.code]?.cancelled ? 0 : (summary[s.code]?.stock[kind] ?? 0),
      };
      for (const order of orders) {
        for (const line of order.lines) {
          if (line.session !== s.code || line.kind !== kind) continue;
          if (order.state === 'paid' && order.channel !== 'guest') {
            row.sold += line.quantity;
            if (order.paid_at && order.paid_at <= event.first_deadline) row.early += line.quantity;
            else if (order.paid_at && event.first_deadline && order.paid_at <= event.early_until)
              row.extension += line.quantity;
            row.revenue += line.quantity * line.price;
          }
          if (order.state === 'reserved') row.held += line.quantity;
        }
      }
      return row;
    }),
  );
  return (
    <div className="space-y-5">
      <section className={card}>
        <div className="flex items-center justify-between">
          <h2 className="text-lg font-semibold">
            Bruto {euros(totals.reduce((sum, t) => sum + t.revenue, 0))}
          </h2>
          <button className="btn-secondary" onClick={() => query.refetch()}>
            Vernieuwen
          </button>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full whitespace-nowrap text-right text-sm tabular-nums">
            <thead>
              <tr>
                {['Product', 'Gereserveerd', 'Verkocht incl. retour', 'Beschikbaar', 'Bruto'].map((t) => (
                  <th key={t} className="p-2 first:text-left">
                    {t}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {totals.map((r, index) => (
                <tr key={index} className="border-t border-gray-200 dark:border-gray-700">
                  <td className="p-2 text-left">{r.label}</td>
                  <td className="p-2">{r.held}</td>
                  <td className="p-2">{r.sold}</td>
                  <td className="p-2">{r.available}</td>
                  <td className="p-2">{euros(r.revenue)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>
      {event.sessions.map((s) => (
        <Evening
          key={s.code}
          session={s}
          event={event}
          orders={orders}
          report={summary[s.code]}
          refresh={query.refetch}
        />
      ))}
      <section className={card}>
        {event.first_deadline && (
          <div>
            <h2 className="font-semibold">
              Early Bird t/m {event.first_deadline.split('T')[0].split('-').reverse().join('-')}
            </h2>
            {totals
              .filter((row) => row.kind === 'entry')
              .map((row, i) => (
                <p key={i}>
                  {row.label} · {row.early} betaald voor de oorspronkelijke deadline
                  {event.early_until > event.first_deadline &&
                    ' · ' + row.extension + ' tijdens de verlenging'}
                </p>
              ))}
          </div>
        )}
        {sales.size > 0 && (
          <details>
            <summary className="cursor-pointer font-semibold">Verkoop per dag</summary>
            {[...sales.keys()]
              .sort()
              .reverse()
              .map((day) => {
                const row = sales.get(day);
                return (
                  <div key={day} className="flex flex-wrap gap-3 justify-between py-2 text-sm tabular-nums">
                    <strong>{day.split('-').reverse().join('-')}</strong>
                    <span>
                      {row.entry} entree · {row.locker} kluisjes
                    </span>
                    <span>{euros(row.revenue)}</span>
                  </div>
                );
              })}
          </details>
        )}
        <h2 className="text-lg font-semibold">Bestellingen ({orders.length})</h2>
        <input
          type="search"
          className="input w-full"
          placeholder="Zoek op nummer, naam of e-mailadres"
          aria-label="Bestellingen zoeken"
          value={filter}
          onChange={(e) => setFilter(e.target.value)}
        />
        <label className="flex items-center gap-2 text-sm">
          <input type="checkbox" checked={unresolved} onChange={(e) => setUnresolved(e.target.checked)} />
          Alleen openstaande of mislukte terugbetalingen ({orders.filter(needsReview).length})
        </label>
        {filtered.map((o) => (
          <Order financeOnly={financeOnly} key={o.id} order={o} refresh={query.refetch} />
        ))}
        {!filtered.length && <p>Geen bestellingen gevonden.</p>}
      </section>
    </div>
  );
}

function Offers({ event, change }) {
  const coupons = event.coupons ?? [];
  const price = event.sessions.reduce((sum, s) => sum + Number(s.combo_price || 0), 0);
  return (
    <section className={card}>
      <h2 className="text-lg font-semibold">Online aanbod</h2>
      <label className="flex items-center gap-2 text-sm">
        <input
          type="checkbox"
          checked={!!event.members_only}
          onChange={(e) => change({ members_only: e.target.checked })}
        />
        Alleen voor actieve leden
      </label>
      <p className="text-sm text-gray-500">
        {event.members_only
          ? 'Alleen ingelogde leden kunnen de verkoop bekijken en bestellen.'
          : 'Ook gasten zonder account kunnen kaarten kopen.'}{' '}
        Bij losse kaarten geldt voor leden automatisch het laagste tarief van die avond.
      </p>
      <label className="flex items-center gap-2 text-sm">
        <input
          type="checkbox"
          checked={!!event.combo}
          disabled={!event.combo && event.sessions.length !== 2}
          onChange={(e) => change({ combo: e.target.checked })}
        />
        Combiticket voor twee avonden {event.combo && ' · ' + euros(price)}
      </label>
      <p className="text-sm text-gray-500">
        {event.combo
          ? 'Vul per avond het prijsdeel in. Bij afgelasting betalen we alleen het betaalde deel van die avond terug.'
          : 'Beschikbaar bij precies twee avonden. Elke avond krijgt een eigen kaart.'}
      </p>
      <h3 className="font-semibold">Kortingscodes</h3>
      {coupons.length > 0 && (
        <p className="text-sm text-gray-500">
          Eén code per bestelling, ook bij combi- en ledenprijzen. De korting geldt alleen voor entree.
          Reserveringen tellen mee tot ze vervallen.
        </p>
      )}
      {coupons.map((coupon, i) => {
        const field = (key, label, type = 'text', props = {}) => (
          <Field
            item={coupon}
            change={(patch) => change({ coupons: coupons.map((c, j) => (i === j ? { ...c, ...patch } : c)) })}
            field={key}
            label={label}
            type={type}
            {...props}
          />
        );
        return (
          <div key={i} className={grid}>
            {field('code', 'Code', 'text', { maxLength: 32 })}
            {field('percent', 'Korting (%)', 'number', { min: 1, max: 99 })}
            {field('uses', 'Max. bestellingen', 'number', { min: 1 })}
            {field('start', 'Geldig vanaf', 'datetime-local')}
            {field('end', 'Geldig t/m', 'datetime-local')}
            <button
              type="button"
              className="btn-tertiary self-end text-red-600"
              onClick={() => change({ coupons: coupons.filter((_, j) => i !== j) })}
            >
              Code verwijderen
            </button>
          </div>
        );
      })}
      <button type="button" className="btn-secondary" onClick={() => change({ coupons: [...coupons, {}] })}>
        <Plus size={16} />
        Kortingscode toevoegen
      </button>
    </section>
  );
}

function Editor({ initial, accounts, staff, defaultTerms }) {
  const [event, setEvent] = useState(initial);
  const [orders, setOrders] = useState(false);
  const navigate = useNavigate();
  const client = useQueryClient();
  const save = useMutation({
    mutationFn: async (body) => (await prmApi.saveTicketEvent(body)).data,
    onSuccess: (data) => {
      client.setQueryData(['ticket-events'], (old) => ({
        ...old,
        events: [data, ...old.events.filter((e) => e.id !== data.id)],
      }));
      setEvent(data);
      navigate('/evenementen/' + data.id, { replace: true });
    },
  });
  function change(patch) {
    save.reset();
    setEvent((old) => ({ ...old, ...patch }));
  }
  const field = (key, label, type = 'text', props = {}) => (
    <Field item={event} change={change} field={key} label={label} type={type} {...props} />
  );
  function submit(published) {
    if (
      published &&
      !initial.published &&
      !window.confirm('Publiceren en de verkoop openen op het ingestelde tijdstip?')
    )
      return;
    if (
      initial.published &&
      !published &&
      !window.confirm('De verkoop stoppen en terugzetten naar concept? Bestaande kaarten blijven bereikbaar.')
    )
      return;
    if (
      initial.published &&
      published &&
      initial.early_until !== event.early_until &&
      !window.confirm('Het reguliere tarief gaat direct na de nieuwe Early Bird-periode in. Doorgaan?')
    )
      return;
    save.mutate({ ...event, published });
  }
  return (
    <div className="mx-auto max-w-5xl space-y-5">
      <Link to="/evenementen" className="inline-flex items-center gap-2 text-sm">
        <ArrowLeft size={16} />
        Evenementen
      </Link>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-semibold">{event.title || 'Nieuw evenement'}</h1>
        {event.id && (
          <div className="flex flex-wrap gap-2">
            <a
              className="btn-secondary"
              href={event.url + (initial.published ? '' : 'voorbeeld/')}
              target="_blank"
              rel="noreferrer"
            >
              {initial.published ? 'Verkooppagina' : 'Opgeslagen voorbeeld'} <ArrowUpRight size={16} />
            </a>
            <button className="btn-secondary" onClick={() => setOrders(!orders)}>
              {orders ? 'Instellingen' : 'Verkoop en bestellingen'}
            </button>
          </div>
        )}
      </div>
      {orders && <Orders event={initial} />}
      <form
        hidden={orders}
        onSubmit={(e) => {
          e.preventDefault();
          submit(Boolean(initial.published));
        }}
      >
        <fieldset disabled={save.isPending} className="min-w-0 space-y-5">
          <section className={card}>
            <div className="flex justify-between">
              <h2 className="text-lg font-semibold">Verkooppagina</h2>
              <span className="text-sm font-medium">{initial.published ? 'Gepubliceerd' : 'Concept'}</span>
            </div>
            <div className={grid}>
              {field('title', 'Naam', 'text', { required: true })}
              {field('slug', 'Link na /tickets/', 'text', {
                required: true,
                disabled: !!event.id,
                pattern: '[a-z0-9\\-]+',
              })}
              {field('contact', 'Contactadres', 'email')}
              {field('location', 'Locatie')}
              {field('address', 'Adres')}
              {field('image', 'Campagnebeeld (https)', 'url')}
            </div>
            <label className="block text-sm font-medium">
              Praktische informatie
              <textarea
                className="input mt-1 w-full"
                value={event.info || ''}
                onChange={(e) => change({ info: e.target.value })}
              />
            </label>
            <label className="block text-sm font-medium">
              Extra tekst in de bevestigingsmail
              <textarea
                className="input mt-1 w-full"
                value={event.confirmation || ''}
                onChange={(e) => change({ confirmation: e.target.value })}
              />
            </label>
            <label className="block text-sm font-medium">
              Voorwaarden bij het bestellen
              <textarea
                className="input mt-1 w-full"
                rows={3}
                value={event.terms || ''}
                placeholder={defaultTerms}
                onChange={(e) => change({ terms: e.target.value })}
              />
              <span className="mt-1 block font-normal text-gray-500">
                Staat onder de gegevens van de koper. Laat leeg voor de standaardtekst. De tekst verandert
                niets aan de terugbetaling: bij afgelasting betalen we die avond altijd terug.
              </span>
            </label>
          </section>
          <section className={card}>
            <h2 className="text-lg font-semibold">Verkoop en betaling</h2>
            <div className={grid}>
              {field('sales_start', 'Start verkoop', 'datetime-local')}
              {field('early_until', 'Early Bird t/m', 'datetime-local')}
              <label className="block text-sm font-medium">
                Mollie-account
                <select
                  className="input mt-1 w-full"
                  value={event.account || ''}
                  onChange={(e) => change({ account: e.target.value })}
                >
                  <option value="">Kies een rekening</option>
                  {accounts.map((a) => (
                    <option key={a.id} value={a.id}>
                      {a.internal_name} · {a.environment}
                    </option>
                  ))}
                </select>
              </label>
              {field('limit', 'Max. kaarten per avond per bestelling')}
              {field('minutes', 'Betaaltermijn in minuten')}
            </div>
            <p className="text-sm text-gray-500">
              Alle tijden zijn Nederlands. Het reguliere tarief gaat in na de laatste minuut van Early Bird.
              Laat de einddatum leeg voor alleen reguliere verkoop.
            </p>
          </section>
          <section className={card}>
            <PaymentOptions event={event} change={change} />
          </section>
          <Offers event={event} change={change} />
          {event.sessions.map((row, i) => (
            <SessionEditor
              combo={event.combo}
              staff={staff}
              key={row.code}
              row={row}
              change={(patch) =>
                change({ sessions: event.sessions.map((s, j) => (i === j ? { ...s, ...patch } : s)) })
              }
              remove={
                event.sessions.length > 1
                  ? () => {
                      if (window.confirm('Deze avond verwijderen?'))
                        change({ sessions: event.sessions.filter((s) => s.code !== row.code) });
                    }
                  : null
              }
            />
          ))}
          <button
            type="button"
            className="btn-secondary"
            onClick={() => change({ sessions: [...event.sessions, session()] })}
          >
            <Plus size={16} /> Avond toevoegen
          </button>
          <div className="sticky bottom-2 z-10 rounded-xl border border-gray-200 bg-white p-3 shadow-lg dark:border-gray-700 dark:bg-gray-900">
            {save.isError && (
              <p role="alert" className="mb-2 text-red-600">
                {save.error.response?.data?.message || 'Opslaan mislukt.'}
              </p>
            )}
            <div className="flex flex-wrap items-center justify-end gap-3">
              {save.isSuccess && <span role="status">Opgeslagen</span>}
              {initial.published && (
                <button type="button" className="btn-secondary" onClick={() => submit(false)}>
                  Terug naar concept
                </button>
              )}
              <button type="submit" className={initial.published ? 'btn-primary' : 'btn-secondary'}>
                {initial.published ? 'Wijzigingen opslaan' : 'Concept opslaan'}
              </button>
              {!initial.published && (
                <button type="button" className="btn-primary" onClick={() => submit(true)}>
                  Publiceren
                </button>
              )}
            </div>
          </div>
        </fieldset>
      </form>
    </div>
  );
}

export default function TicketEvents() {
  useDocumentTitle('Evenementen');
  const { id } = useParams();
  const query = useQuery({
    queryKey: ['ticket-events'],
    queryFn: async () => (await prmApi.getTicketEvents()).data,
  });
  if (query.isLoading) return <ContentLoadingSpinner />;
  if (query.isError) return <p role="alert">Evenementen konden niet worden geladen.</p>;
  const { events, accounts, staff, default_terms: defaultTerms, finance_only: financeOnly } = query.data;
  if (id) {
    const event = id === 'nieuw' ? newEvent() : events.find((e) => e.id === Number(id));
    if (financeOnly)
      return event?.id ? (
        <>
          <Link className="btn-secondary" to="/evenementen">
            Evenementen
          </Link>
          <h1 className="my-4 text-xl font-bold">{event.title}</h1>
          <Orders key={id} event={event} financeOnly />
        </>
      ) : (
        <p>Evenement niet gevonden.</p>
      );
    return event ? (
      <Editor staff={staff} key={id} initial={event} accounts={accounts} defaultTerms={defaultTerms} />
    ) : (
      <p>Evenement niet gevonden.</p>
    );
  }
  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-semibold">Evenementen</h1>
        {!financeOnly && (
          <Link className="btn-primary" to="/evenementen/nieuw">
            <Plus size={18} />
            Nieuw evenement
          </Link>
        )}
      </div>
      {!events.length && (
        <div className="card p-10 text-center">
          <Ticket className="mx-auto mb-4 text-gray-400" size={40} />
          <h2 className="text-lg font-semibold">Nog geen evenementen</h2>
          <p className="mt-2 text-gray-500">
            Begin met een concept. Bekijk de verkooppagina voordat je de verkoop opent.
          </p>
        </div>
      )}
      {events.map((e) => (
        <Link
          className="card flex items-center justify-between gap-4 p-5"
          key={e.id}
          to={'/evenementen/' + e.id}
        >
          <div>
            <h2 className="text-lg font-semibold">{e.title}</h2>
            <p className="text-sm">
              {[e.location, e.sessions.map((s) => s.name).join(' · ')].filter(Boolean).join(' · ')}
            </p>
          </div>
          <span className="text-sm">{e.published ? 'Gepubliceerd' : 'Concept'}</span>
        </Link>
      ))}
    </div>
  );
}
