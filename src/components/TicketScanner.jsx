import { useCallback, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { prmApi } from '@/api/client';
import ScannerPanel from './ScannerPanel';

export function StationPicker({ stations, onSelect }) {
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
          {s.start.split('T')[0].split('-').reverse().join('-')} · {s.start.slice(-5)} – {s.end.slice(-5)} uur{' '}
          {!s.active && ' · Nog gesloten'}
        </button>
      ))}
    </div>
  );
}

function ScanPost({ station, close }) {
  const { event, session, point } = station;
  const { data, refetch, isError } = useQuery({
    queryKey: ['ticket-counts', event, session, point],
    queryFn: async () => (await prmApi.ticketCounts({ event, session, point })).data,
    refetchInterval: 15000,
    retry: false,
  });
  const check = useCallback(async () => {
    const { data: stations } = await prmApi.ticketStations();
    return stations.some((s) => s.event === event && s.session === session && s.point === point && s.active);
  }, [event, session, point]);
  async function scan({ code, request }) {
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
        title={[station.title, station.name, point === 'entry' ? 'Entree' : 'Kluisjes'].join(' · ')}
        prompt={point === 'entry' ? 'Scan een entreekaart' : 'Scan een kluisvoucher'}
        check={check}
        scan={scan}
        refresh={refetch}
      >
        <section className="card space-y-3 p-5">
          {data && (
            <p className="text-xl font-semibold">
              {point === 'entry'
                ? data.admitted + ' bezoekers toegelaten'
                : data.locker +
                  ' verkocht · ' +
                  data.issued +
                  ' uitgegeven · ' +
                  data.waiting +
                  ' nog af te halen'}
            </p>
          )}
          {isError && <p>Telling niet actueel. Controleer de post en verbinding.</p>}
        </section>
      </ScannerPanel>
    </div>
  );
}
export default function TicketScanner() {
  const [station, setStation] = useState(null);
  const q = useQuery({
    queryKey: ['ticket-stations'],
    queryFn: async () => (await prmApi.ticketStations()).data,
    refetchInterval: 30000,
    enabled: !station,
  });
  if (station) return <ScanPost station={station} close={() => setStation(null)} />;
  if (q.isError)
    return (
      <button className="btn-secondary" onClick={() => q.refetch()}>
        Posten opnieuw laden
      </button>
    );
  return q.data ? <StationPicker stations={q.data} onSelect={setStation} /> : <p>Posten ophalen…</p>;
}
