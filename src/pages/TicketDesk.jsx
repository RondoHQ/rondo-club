import { useState, useEffect } from 'react';
import { useQuery, useMutation } from '@tanstack/react-query';
import QRCode from 'qrcode';
import { prmApi } from '@/api/client';
import { StationPicker } from '@/components/TicketScanner';
import { useDocumentTitle } from '@/hooks/useDocumentTitle';
import { methods, euros } from '@/utils/ticketSales';
import { ErrorText } from '@/components/TicketOperations';

function Qr({ url, label }) {
  const [src, setSrc] = useState('');
  useEffect(() => {
    let active = true;
    QRCode.toDataURL(url, { width: 320 })
      .then((value) => {
        if (active) setSrc(value);
      })
      .catch(() => {
        if (active) setSrc(null);
      });
    return () => {
      active = false;
    };
  }, [url]);
  return src ? (
    <img alt={label} src={src} width="280" className="mx-auto max-w-full" />
  ) : src === null ? (
    <p role="alert">QR-code niet beschikbaar.</p>
  ) : null;
}

function Sale({ id, close }) {
  const [outcome, setOutcome] = useState(null);
  const q = useQuery({
    queryKey: ['desk-order', id],
    queryFn: async () => (await prmApi.ticketSale(id, 'status')).data,
    retry: false,
    gcTime: 0,
  });
  const sale = q.data;
  const action = useMutation({
    mutationFn: async (type) => (await prmApi.ticketSale(id, type, sale.total)).data,
    onSuccess: (result, type) => {
      if (type === 'admit') setOutcome(result);
    },
    onSettled: () => q.refetch(),
  });
  const { mutate } = action;
  useEffect(() => {
    if (!sale?.pay || action.isPending) return;
    const timer = setTimeout(() => mutate('check'), 5000);
    return () => clearTimeout(timer);
  }, [sale, action.isPending, mutate]);
  if (!sale || q.isError)
    return q.isError ? (
      <div>
        <ErrorText error={q.error} />
        <button className="btn-secondary" onClick={() => q.refetch()}>
          Opnieuw controleren
        </button>{' '}
        <button className="btn-secondary" onClick={close}>
          Terug
        </button>
      </div>
    ) : (
      <p>Bestelling ophalen…</p>
    );
  const paid = sale.state === 'paid';
  const pending = sale.state === 'reserved';
  const ideal = sale.method === 'ideal';
  const count = sale.tickets?.filter((t) => t.entry && !t.used).length;
  return (
    <section className="card space-y-4 p-5">
      <p>
        Bestelling #{id} · {methods[sale.method]}
      </p>
      {sale.lines.map((l) => (
        <div key={l.kind} className="flex justify-between">
          <span>
            {l.quantity} × {l.label}
          </span>
          <strong>{euros(l.price * l.quantity)}</strong>
        </div>
      ))}
      <h2 className="text-2xl font-bold">
        {paid ? 'Ontvangen' : pending ? 'Te betalen' : 'Geen toegang'} · {euros(sale.total)}
      </h2>
      {pending && (
        <p>
          Gereserveerd tot{' '}
          {new Date(sale.expires * 1000).toLocaleTimeString('nl-NL', { timeZone: 'Europe/Amsterdam' })} uur.
          Geef pas toegang na bevestiging.
        </p>
      )}
      {pending && ideal && (
        <div className="text-center">
          {sale.pay && (
            <>
              <p>Scan om te betalen. Deze QR-code geeft geen toegang.</p>
              <Qr url={sale.pay} label="Betalen met iDEAL" />
            </>
          )}
          <button className="btn-secondary" disabled={action.isPending} onClick={() => mutate('check')}>
            Betaling controleren
          </button>
        </div>
      )}
      {pending && !ideal && (
        <div className="flex flex-wrap gap-3">
          <button
            className="btn-primary"
            disabled={action.isPending}
            onClick={() => {
              if (window.confirm(euros(sale.total) + ' ontvangen via ' + methods[sale.method] + '?'))
                mutate('confirm');
            }}
          >
            {sale.method === 'pin' ? 'Pinbetaling geslaagd' : 'Contant ontvangen'}
          </button>
          <button
            className="btn-secondary"
            disabled={action.isPending}
            onClick={() => {
              if (window.confirm('Geen geld ontvangen en reservering vrijgeven?')) mutate('abort');
            }}
          >
            Afbreken
          </button>
        </div>
      )}
      {paid && (
        <>
          {Boolean(count) && (
            <button
              className="btn-primary"
              disabled={action.isPending || q.isFetching}
              onClick={() => {
                if (window.confirm('Alle ' + count + ' resterende entreekaarten nu gebruiken?'))
                  mutate('admit');
              }}
            >
              Direct toelaten ({count})
            </button>
          )}
          {outcome && (
            <p role="status" className="text-xl font-bold">
              {outcome.message}
            </p>
          )}
          <p>
            Laat de bezoeker elke losse kaart of voucher op de eigen telefoon openen. Alleen de code op de
            geopende kaart geldt bij de scanner.
          </p>
          {sale.tickets.map((t) => (
            <details key={t.number} className="border-t py-2">
              <summary className="cursor-pointer">
                {t.label} · {t.number} · {t.used ? 'Al gebruikt' : 'Kaart ophalen'}
              </summary>
              {!t.used && (
                <>
                  <Qr url={t.url} label="Losse kaart openen" />
                  <a className="btn-secondary" href={t.url} target="_blank" rel="noreferrer">
                    Toon kaart
                  </a>
                </>
              )}
            </details>
          ))}
        </>
      )}
      {!pending && !paid && (
        <p role="alert">
          {sale.state === 'expired'
            ? 'Reservering verlopen of afgebroken.'
            : 'Betaling vereist controle. Vraag de coördinator.'}
        </p>
      )}
      <ErrorText error={action.error || q.error} />
      {(!pending || ideal) && (
        <button
          className="btn-secondary"
          disabled={action.isPending}
          onClick={() => {
            if (
              !pending ||
              window.confirm('Betaling nog open. Noteer bestelling #' + id + ' voor controle. Doorgaan?')
            )
              close();
          }}
        >
          Volgende bestelling
        </button>
      )}
    </section>
  );
}

function DeskForm({ station, sold, close }) {
  const [entry, setEntry] = useState(0);
  const [locker, setLocker] = useState(0);
  const [email, setEmail] = useState('');
  const [method, setMethod] = useState('');
  const [request] = useState(() => crypto.randomUUID());
  const total = entry * station.box + locker * station.price;
  const mutation = useMutation({
    mutationFn: () =>
      prmApi.sellTickets(station.event, {
        session: station.session,
        entry,
        locker,
        email,
        method,
        request,
        total,
        revision: station.revision,
      }),
    onSuccess: ({ data }) => sold(data.id),
  });
  return (
    <form
      className="card space-y-4 p-5"
      onSubmit={(e) => {
        e.preventDefault();
        mutation.mutate();
      }}
    >
      <h2 className="text-xl font-bold">
        {station.title} · {station.name}
      </h2>
      <button className="btn-secondary" type="button" onClick={close}>
        Andere post
      </button>
      <fieldset disabled={mutation.isPending} className="space-y-4">
        {[
          [entry, setEntry, station.entry, station.box, 'Entree'],
          [locker, setLocker, station.locker, station.price, 'Kluisje'],
        ].map(([value, set, max, price, name]) => (
          <div key={name} className="flex flex-wrap items-center justify-between gap-3">
            <span>
              {name} · {euros(price)}
              <br />
              {max} beschikbaar
            </span>
            <div className="flex items-center gap-4">
              <button
                type="button"
                className="btn-secondary"
                disabled={!value}
                aria-label={'Minder ' + name}
                onClick={() => set(value - 1)}
              >
                −
              </button>
              <strong>{value}</strong>
              <button
                type="button"
                className="btn-secondary"
                disabled={!price || value >= Math.min(max, station.limit)}
                aria-label={'Meer ' + name}
                onClick={() => set(value + 1)}
              >
                +
              </button>
            </div>
          </div>
        ))}
        <label className="block">
          E-mail voor de kaarten (optioneel)
          <input
            className="input mt-1 w-full"
            type="email"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
          />
        </label>
        <div className="flex flex-wrap gap-2">
          {station.methods.map((m) => (
            <button
              key={m}
              type="button"
              aria-pressed={method === m}
              className={method === m ? 'btn-primary' : 'btn-secondary'}
              onClick={() => setMethod(m)}
            >
              {methods[m]}
            </button>
          ))}
          {!station.methods.length && <p>Er zijn nog geen betaalmethoden ingeschakeld.</p>}
        </div>
        <button
          type="submit"
          className="btn-primary w-full"
          disabled={!station.active || !total || !station.methods.includes(method)}
        >
          Reserveren · {euros(total)}
        </button>
      </fieldset>
      <ErrorText error={mutation.error} />
    </form>
  );
}

export default function TicketDesk() {
  useDocumentTitle('Evenementenkassa');
  const [station, setStation] = useState(null);
  const [id, setId] = useState(() => Number(sessionStorage.getItem('ticket-desk-order')) || 0);
  const q = useQuery({
    queryKey: ['ticket-desks'],
    queryFn: async () => (await prmApi.ticketDesks()).data,
    refetchInterval: 20000,
    enabled: !id,
  });
  function change(value) {
    sessionStorage.setItem('ticket-desk-order', String(value));
    setId(value);
  }
  const current = q.data?.find((s) => s.event === station?.event && s.session === station?.session);
  return (
    <main className="mx-auto max-w-xl space-y-4">
      <h1 className="text-2xl font-bold">Evenementenkassa</h1>
      {id ? (
        <Sale
          id={id}
          close={() => {
            change(0);
            q.refetch();
          }}
        />
      ) : current ? (
        <DeskForm station={current} sold={change} close={() => setStation(null)} />
      ) : (
        <>
          <ErrorText error={q.error} />
          {q.data && <StationPicker stations={q.data} onSelect={setStation} />}
          <form
            className="flex flex-wrap gap-2"
            onSubmit={(e) => {
              e.preventDefault();
              change(Number(new FormData(e.target).get('id')));
            }}
          >
            <input
              name="id"
              className="input"
              type="number"
              min="1"
              placeholder="Eigen bestelnummer"
              aria-label="Eigen bestelnummer"
              required
            />
            <button className="btn-secondary">Bestelling openen</button>
          </form>
        </>
      )}
    </main>
  );
}
