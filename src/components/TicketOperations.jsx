import { useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import { prmApi } from '@/api/client';
import { useCurrentUser } from '@/hooks/useCurrentUser';

import { euros, methods } from '@/utils/ticketSales';

export function ErrorText({ error }) {
  return error ? (
    <p className="text-red-600" role="alert">
      {error.response?.data?.message ||
        'Geen bevestiging ontvangen. Controleer de status voordat je verdergaat.'}
    </p>
  ) : null;
}
export function PaymentOptions({ event, change }) {
  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Betaalmethoden aan de kassa</legend>
      {Object.entries(methods).map(([key, title]) => (
        <label key={key} className="flex items-center gap-2">
          <input
            type="checkbox"
            checked={Boolean(event[key])}
            onChange={(e) => change({ [key]: e.target.checked })}
          />
          {title}
        </label>
      ))}
    </fieldset>
  );
}

export function Staff({ row, staff, change }) {
  return (
    <details>
      <summary className="cursor-pointer font-semibold">Kassa en toegangscontrole</summary>
      <p className="my-3 text-sm">
        Kies een begin op de evenementdatum en een eindtijd, eventueel na middernacht. Zonder tijden blijven
        de posten gesloten. Administrators hebben toegang tot alle posten.
      </p>
      <div className="grid gap-3 sm:grid-cols-2">
        {[
          ['scan_from', 'Start'],
          ['scan_until', 'Einde'],
        ].map(([key, title]) => (
          <label key={key}>
            {title}
            <input
              type="datetime-local"
              className="input w-full"
              value={row[key] || ''}
              onChange={(e) => change({ [key]: e.target.value })}
            />
          </label>
        ))}
      </div>
      <div className="mt-4 grid gap-4 sm:grid-cols-3">
        {[
          ['desk_staff', 'Kassa'],
          ['entry_staff', 'Entree'],
          ['locker_staff', 'Kluisjes'],
        ].map(([key, label]) => {
          const members = staff.filter((u) => (key === 'desk_staff' ? u.desk : u.scan));
          const selected = String(row[key] || '')
            .split(',')
            .filter(Boolean);
          return (
            <fieldset key={key} className="max-h-56 space-y-2 overflow-auto text-sm">
              <legend className="font-semibold">{label}</legend>
              {!members.length && <p>Geen medewerkers met dit recht.</p>}
              {members.map((u) => (
                <label className="flex items-center gap-2" key={u.id}>
                  <input
                    type="checkbox"
                    checked={selected.includes(String(u.id))}
                    onChange={(e) =>
                      change({
                        [key]: (e.target.checked
                          ? [...selected, String(u.id)]
                          : selected.filter((v) => v !== String(u.id))
                        ).join(','),
                      })
                    }
                  />
                  {u.name}
                </label>
              ))}
            </fieldset>
          );
        })}
      </div>
    </details>
  );
}

const refundStates = { requested: 'Aangevraagd', confirmed: 'Bevestigd', failed: 'Mislukt' };
export function Reversals({ order, refresh }) {
  const { data: user } = useCurrentUser();
  const [chosen, setChosen] = useState([]);
  const [reason, setReason] = useState('');
  const guest = order.channel === 'guest';
  const canChange = guest ? user?.can_manage_ticket_events : user?.can_edit_financieel;
  const refunds = Object.entries(order.refunds || {});
  const voided = refunds.flatMap(([, r]) => r.numbers);
  const cards = order.lines.flatMap((l) => Array(l.quantity).fill(l));
  const amount = chosen.reduce((sum, n) => sum + cards[n - 1].price, 0);
  const mutation = useMutation({
    mutationFn: ({ key, manual }) =>
      key
        ? prmApi.refundStatus(order.id, key, manual)
        : prmApi.revokeTickets(order.id, { numbers: chosen, amount, reason }),
    onSuccess: () => {
      setChosen([]);
      setReason('');
    },
    onSettled: () => refresh(),
  });
  if (order.state !== 'paid') return null;
  return (
    <div className="space-y-2">
      {cards.map((card, i) => {
        const n = i + 1;
        const status = voided.includes(n)
          ? 'Ingetrokken'
          : order.archived
            ? 'Gearchiveerd'
            : order.used.includes(n)
              ? 'Gebruikt'
              : '';
        return (
          <label key={n} className="flex items-center gap-2">
            {canChange && !status && (
              <input
                type="checkbox"
                checked={chosen.includes(n)}
                onChange={(e) => setChosen(e.target.checked ? [...chosen, n] : chosen.filter((v) => v !== n))}
              />
            )}
            {order.id}-{n} · {card.label} · {euros(card.price)} {status && ' · ' + status}
          </label>
        );
      })}
      {canChange && chosen.length > 0 && (
        <div className="space-y-2">
          <input
            className="input w-full"
            placeholder="Reden voor intrekking"
            aria-label="Reden voor intrekking"
            value={reason}
            onChange={(e) => setReason(e.target.value)}
          />
          <button
            className="btn-secondary"
            disabled={!reason.trim() || mutation.isPending}
            onClick={() => {
              if (
                window.confirm(
                  'De gekozen codes worden direct ongeldig.' +
                    (guest
                      ? ''
                      : ' Terugbetaling ' +
                        euros(amount) +
                        (order.method === 'cash' || order.method === 'pin'
                          ? ' handmatig afhandelen.'
                          : ' via Mollie aanvragen.')) +
                    ' Doorgaan?',
                )
              )
                mutation.mutate({});
            }}
          >
            {guest ? 'Vrijkaarten intrekken' : 'Intrekken en ' + euros(amount) + ' terugbetalen'}
          </button>
        </div>
      )}
      {refunds.map(([key, r]) => (
        <div key={key} className="rounded-lg border p-3">
          <strong>
            {guest ? 'Intrekking' : 'Terugbetaling ' + euros(r.amount)} ·{' '}
            {r.uncertain ? 'Controle nodig' : refundStates[r.state]}
          </strong>
          <p>
            {r.reason} · {new Date(r.at * 1000).toLocaleString('nl-NL')} · medewerker #{r.user}
          </p>
          <p>Kaarten {r.numbers.map((n) => order.id + '-' + n).join(', ')}</p>
          {r.manual && r.state === 'requested' && (
            <p>Betaal dit bedrag zelf terug via {methods[order.method]}. Bevestig pas na uitbetaling.</p>
          )}
          {r.uncertain && <p>Controleer de status bij Mollie. Maak geen tweede terugbetaling aan.</p>}
          {r.state === 'requested' && user?.can_edit_financieel && (
            <button
              className="btn-secondary"
              disabled={mutation.isPending}
              onClick={() => {
                if (!r.manual || window.confirm(euros(r.amount) + ' daadwerkelijk terugbetaald?'))
                  mutation.mutate({ key, manual: r.manual });
              }}
            >
              {r.manual ? 'Uitbetaling bevestigen' : 'Status bij Mollie controleren'}
            </button>
          )}
        </div>
      ))}
      <ErrorText error={mutation.error} />
    </div>
  );
}

function saleCount(count) {
  return count + (count === 1 ? ' verkoop' : ' verkopen');
}

function emergencyList(orders, session) {
  const rows = ['Kaartnummer;Soort;Status'];
  for (const o of orders) {
    if (o.state !== 'paid' || o.archived) continue;
    const cancelled = new Set(Object.values(o.refunds).flatMap((r) => r.numbers));
    let n = 0;
    for (const line of o.lines) {
      for (let i = 0; i < line.quantity; i++) {
        n++;
        if (line.session !== session.code || cancelled.has(n)) continue;
        rows.push(
          [
            o.id + '-' + n,
            line.kind === 'entry' ? 'Entree' : 'Kluisje',
            o.used.includes(n) ? 'Gebruikt' : 'Ongebruikt',
          ].join(';'),
        );
      }
    }
  }
  const link = document.createElement('a');
  link.href = URL.createObjectURL(
    new Blob(['\ufeff' + rows.join('\r\n')], { type: 'text/csv;charset=utf-8' }),
  );
  link.download =
    'noodlijst-' + session.name + '-' + new Date().toISOString().slice(0, 16).replace(':', '-') + 'Z.csv';
  link.click();
  setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}

export function Evening({ event, session: s, report: r, refresh, orders }) {
  const { data: user } = useCurrentUser();
  const [email, setEmail] = useState('');
  const [count, setCount] = useState(1);
  const [request, setRequest] = useState(() => crypto.randomUUID());
  const [reason, setReason] = useState('');
  const issue = useMutation({
    mutationFn: () => prmApi.guestTickets(event.id, { session: s.code, entry: count, email, request }),
    onSuccess: () => {
      setRequest(crypto.randomUUID());
      setEmail('');
      setCount(1);
    },
    onSettled: () => refresh(),
  });
  const cancel = useMutation({
    mutationFn: () => prmApi.cancelEvening(event.id, { session: s.code, reason }),
    onSettled: () => refresh(),
  });
  if (!r) return null;
  return (
    <section className="card space-y-4 p-5">
      <header className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 className="text-xl font-bold">
          {s.name} {r.cancelled && '· Afgelast'}
        </h2>
        <strong>{r.admitted} bezoekers toegelaten</strong>
      </header>
      <p className="text-sm">De telling is cumulatief. Vertrek wordt niet geregistreerd.</p>
      <div className="grid gap-3 sm:grid-cols-2">
        {[
          ['Entree', r.online + ' online · ' + r.door + ' kassa · ' + r.guest + ' vrijkaarten'],
          [
            'Beschikbaar',
            r.cancelled
              ? 'Verkoop gesloten'
              : r.stock.entry +
                ' kaarten, waarvan ' +
                r.online_left +
                ' ook online · ' +
                r.stock.guest +
                ' gasten',
          ],
          [
            'Kluisjes',
            r.locker + ' verkocht · ' + r.issued + ' uitgegeven · ' + r.waiting + ' nog af te halen',
          ],
          ['Vrijkaarten', r.guest + ' uitgegeven · ' + r.guest_used + ' gescand'],
          ['Bruto ontvangen', euros(r.gross)],
          ['Terugbetalingen', euros(r.refunded) + ' bevestigd · ' + euros(r.outstanding) + ' open'],
        ].map(([label, value]) => (
          <div className="rounded-lg bg-gray-50 p-3 dark:bg-gray-800" key={label}>
            <div className="text-sm">{label}</div>
            <strong>{value}</strong>
          </div>
        ))}
      </div>
      <details>
        <summary className="cursor-pointer font-semibold">
          Kasafsluiting · {saleCount(r.sales)} · {euros(r.desk_gross)}
        </summary>
        {Object.entries(r.cashiers).map(([key, c]) => (
          <p className="mt-2" key={key}>
            {c.operator} · {methods[c.method]} · {saleCount(c.sales)} · {euros(c.amount)}
          </p>
        ))}
        {Object.entries(methods).map(([key, label]) => {
          const rows = Object.values(r.cashiers).filter((c) => c.method === key);
          return rows.length ? (
            <p key={key} className="font-semibold">
              {label} · {saleCount(rows.reduce((n, c) => n + c.sales, 0))} ·{' '}
              {euros(rows.reduce((n, c) => n + c.amount, 0))}
            </p>
          ) : null;
        })}
      </details>
      {!r.cancelled && user?.can_manage_ticket_events && (
        <details>
          <summary className="cursor-pointer font-semibold">Noodlijst</summary>
          <p>
            Momentopname van de geladen bestellingen, zonder persoonsgegevens of QR-codes. Laat bij uitval één
            coördinator de controle overnemen. Stop parallelle scans en verkoop en vergelijk bij herstel eerst
            de registraties.
          </p>
          <button className="btn-secondary mt-2" onClick={() => emergencyList(orders, s)}>
            Kaartnummers en gebruik downloaden
          </button>
        </details>
      )}
      {!r.cancelled && event.published && user?.can_manage_ticket_events && (
        <details>
          <summary className="cursor-pointer font-semibold">Vrijkaarten mailen</summary>
          <form
            className="mt-2 flex flex-wrap items-end gap-3"
            onSubmit={(e) => {
              e.preventDefault();
              issue.mutate();
            }}
          >
            <label>
              Aantal
              <input
                type="number"
                className="input block w-24"
                min="1"
                max={Math.min(r.stock.guest, 100)}
                required
                value={count}
                onChange={(e) => setCount(Number(e.target.value))}
              />
            </label>
            <label>
              E-mailadres
              <input
                type="email"
                className="input block"
                required
                value={email}
                onChange={(e) => setEmail(e.target.value)}
              />
            </label>
            <button className="btn-primary" disabled={issue.isPending || !r.stock.guest}>
              Versturen
            </button>
          </form>
          {issue.isSuccess && (
            <p role="status">
              #{issue.data.data.id} ·{' '}
              {issue.data.data.sent
                ? 'Vrijkaarten verstuurd.'
                : 'Aangemaakt. Probeer opnieuw te mailen via Bestellingen.'}
            </p>
          )}
          <ErrorText error={issue.error} />
        </details>
      )}
      {user?.can_edit_financieel && (
        <details>
          <summary className="cursor-pointer text-red-600">
            {r.cancelled ? 'Afgelasting controleren' : 'Avond afgelasten'}
          </summary>
          <p className="my-2">
            Hiermee sluit de verkoop definitief. Ook vrijkaarten en kluisjes vervallen. Rondo vraagt online
            terugbetalingen aan. Pin en contant handel je handmatig af.
          </p>
          <input
            className="input w-full"
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            placeholder="Reden van afgelasting"
            aria-label="Reden van afgelasting"
          />
          <button
            className="btn-secondary mt-2"
            disabled={!reason.trim() || cancel.isPending}
            onClick={() => {
              if (
                window.confirm(
                  s.name +
                    ' definitief afgelasten en alle resterende bedragen terugbetalen? Nog niet ingetrokken deel ' +
                    euros(r.gross - r.refunded - r.outstanding) +
                    '.',
                )
              )
                cancel.mutate();
            }}
          >
            {r.cancelled ? 'Ontbrekende intrekkingen verwerken' : 'Definitief afgelasten'}
          </button>
          <ErrorText error={cancel.error} />
          {cancel.isSuccess && (
            <p role="status">
              Nieuw te verwerken bedrag {euros(cancel.data.data.amount)}. Bekijk de status per bestelling.
            </p>
          )}
        </details>
      )}
    </section>
  );
}
