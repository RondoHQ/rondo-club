import { useCallback, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { prmApi } from '@/api/client';
import { useAuth } from '@/hooks/useAuth';
import { ticketAttempt } from '@/utils/ticketAttempt';
import ScannerPanel from './ScannerPanel';

export function StationPicker({ stations, onSelect, operator }) {
  return (
    <div className="card space-y-3 p-5">
      <h2 className="text-xl font-semibold">Kies je post</h2>
      {!stations.length && <p>Er zijn geen posten aan je toegewezen met een ingeplande tijd.</p>}
      {stations.map((s) => (
        <button
          key={[s.event, s.session, s.point].join('/')}
          type="button"
          className="w-full rounded-xl border border-gray-300 p-4 text-left enabled:hover:border-electric-cyan disabled:opacity-60"
          disabled={!s.active}
          onClick={() => onSelect(s)}
        >
          <strong className="block">
            {s.title} · {s.name} · {{ entry: 'Entree', locker: 'Kluisjes', desk: 'Kassa' }[s.point]}
          </strong>
          {operator && ticketAttempt(operator, s).load() && (
            <span className="block font-semibold text-amber-700 dark:text-amber-300">Onbevestigde scan</span>
          )}
          {s.start.split('T')[0].split('-').reverse().join('-')} · {s.start.slice(-5)} – {s.end.slice(-5)} uur{' '}
          {!s.active && ' · Nog gesloten'}
        </button>
      ))}
    </div>
  );
}

function StationCounts({ point, data, isError, refetch }) {
  const entry = point === 'entry';
  const fields = entry
    ? [['admitted', 'Toegelaten']]
    : [
        ['locker', 'Verkocht'],
        ['issued', 'Uitgegeven'],
        ['waiting', 'Af te halen'],
      ];
  return (
    <section className="card space-y-3 p-5">
      <h3 className="font-semibold">{entry ? 'Bezoekers' : 'Kluisjes'}</h3>
      {data && (
        <dl className={entry ? '' : 'grid grid-cols-3 gap-3'}>
          {fields.map(([key, label]) => (
            <div key={key} className="flex flex-col-reverse gap-1">
              <dt className="text-sm text-gray-600 dark:text-gray-300">{label}</dt>
              <dd className="text-3xl font-semibold tabular-nums">{data[key]}</dd>
            </div>
          ))}
        </dl>
      )}
      {isError ? (
        <div className="space-y-2">
          <p role="alert">Telling niet actueel. Volg het oordeel per scan.</p>
          <button className="btn-secondary" onClick={() => refetch()}>
            Telling vernieuwen
          </button>
        </div>
      ) : (
        !data && <p>Telling ophalen…</p>
      )}
    </section>
  );
}

function ScanPost({ station, close, operator }) {
  const { event, session, point } = station;
  const { data, refetch, isError } = useQuery({
    queryKey: ['ticket-counts', operator, event, session, point],
    queryFn: async () => (await prmApi.ticketCounts({ event, session, point })).data,
    refetchInterval: 5000,
    retry: false,
  });
  const check = useCallback(async () => {
    const { data: stations } = await prmApi.ticketStations();
    return stations.some((s) => s.event === event && s.session === session && s.point === point && s.active);
  }, [event, session, point]);
  async function scan({ code, request, order }) {
    if (order) {
      const { data: result } = await prmApi.recoverTicketScan({ event, session, point, order, request });
      if (!['recovered', 'unknown'].includes(result.status)) throw Error();
      return result;
    }
    const { data: result } = await prmApi.scanTicket({ event, session, point, code, request });
    if (!['valid', 'invalid', 'used', 'recovered'].includes(result.status)) throw Error();
    return result;
  }
  return (
    <div className="space-y-4">
      <button className="btn-secondary" onClick={close}>
        Andere post
      </button>
      <ScannerPanel
        ticket
        recovery={ticketAttempt(operator, station)}
        title={[station.title, station.name, point === 'entry' ? 'Entree' : 'Kluisjes'].join(' · ')}
        prompt={point === 'entry' ? 'Scan een entreekaart' : 'Scan een kluisvoucher'}
        check={check}
        scan={scan}
        refresh={refetch}
      >
        <StationCounts point={point} data={data} isError={isError} refetch={refetch} />
      </ScannerPanel>
    </div>
  );
}
export default function TicketScanner() {
  const { userId } = useAuth();
  const [station, setStation] = useState(null);
  const q = useQuery({
    queryKey: ['ticket-stations', userId],
    queryFn: async () => (await prmApi.ticketStations()).data,
    refetchInterval: 30000,
    enabled: !station,
  });
  if (station) return <ScanPost operator={userId} station={station} close={() => setStation(null)} />;
  if (q.isError)
    return (
      <button className="btn-secondary" onClick={() => q.refetch()}>
        Posten opnieuw laden
      </button>
    );
  return q.data ? (
    <StationPicker operator={userId} stations={q.data} onSelect={setStation} />
  ) : (
    <p>Posten ophalen…</p>
  );
}
