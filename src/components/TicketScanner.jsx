import { useCallback, useEffect, useRef, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Camera, CheckCircle2, Clock, Keyboard, WifiOff, XCircle } from 'lucide-react';
import jsQR from 'jsqr';
import { prmApi } from '@/api/client';

const results = {
  valid: [CheckCircle2, 'bg-green-800 text-white'],
  used: [Clock, 'bg-amber-300 text-gray-950'],
  invalid: [XCircle, 'bg-red-800 text-white'],
  recovered: [Clock, 'bg-blue-800 text-white'],
  unknown: [WifiOff, 'bg-slate-700 text-white'],
  test: [Keyboard, 'bg-slate-700 text-white'],
};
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

function CameraReader({ read }) {
  const video = useRef(null);
  const [error, setError] = useState(false);
  useEffect(() => {
    let stopped = false,
      stream,
      timer,
      last = '',
      seen = 0;
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', { willReadFrequently: true });
    async function start() {
      try {
        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: 'environment' } },
          audio: false,
        });
        if (stopped) {
          stream.getTracks().forEach((t) => t.stop());
          return;
        }
        video.current.srcObject = stream;
        await video.current.play();
        if (stopped) return;
        timer = setInterval(() => {
          const v = video.current;
          if (!v?.videoWidth || v.readyState < 2 || document.hidden) return;
          canvas.width = Math.min(800, v.videoWidth);
          canvas.height = Math.round((v.videoHeight * canvas.width) / v.videoWidth);
          context.drawImage(v, 0, 0, canvas.width, canvas.height);
          const { data } = context.getImageData(0, 0, canvas.width, canvas.height);
          const code = jsQR(data, canvas.width, canvas.height, { inversionAttempts: 'dontInvert' })?.data;
          if (!code) return;
          if (code !== last || Date.now() - seen > 1300) read(code);
          last = code;
          seen = Date.now();
        }, 140);
      } catch {
        if (!stopped) setError(true);
      }
    }
    start();
    return () => {
      stopped = true;
      clearInterval(timer);
      stream?.getTracks().forEach((t) => t.stop());
    };
  }, [read]);
  return error ? (
    <p role="alert">Geen cameratoegang. Controleer de toestemming of kies de handscanner.</p>
  ) : (
    <video ref={video} className="max-h-72 w-full rounded-xl bg-black object-cover" playsInline muted />
  );
}

function KeyboardReader({ read }) {
  const [active, setActive] = useState(document.hasFocus());
  useEffect(() => {
    let buffer = '',
      last = 0;
    function key(e) {
      if (e.altKey || e.ctrlKey || e.metaKey || e.repeat) return;
      if (Date.now() - last > 800) buffer = '';
      last = Date.now();
      if (e.key === 'Enter' && buffer) {
        e.preventDefault();
        e.stopPropagation();
        read(buffer);
        buffer = '';
      } else if (e.key.length === 1) {
        buffer = (buffer + e.key).slice(-512);
        e.preventDefault();
      }
    }
    function focus() {
      setActive(true);
    }
    function blur() {
      buffer = '';
      setActive(false);
    }
    window.addEventListener('keydown', key, true);
    window.addEventListener('focus', focus);
    window.addEventListener('blur', blur);
    return () => {
      window.removeEventListener('keydown', key, true);
      window.removeEventListener('focus', focus);
      window.removeEventListener('blur', blur);
    };
  }, [read]);
  return (
    <p className="rounded-lg border p-4">
      {active
        ? 'Klaar voor toetsenbordinvoer. Laat de scanner afsluiten met Enter.'
        : 'Invoer onderbroken. Tik in dit venster om verder te gaan.'}
    </p>
  );
}

function ScanPost({ station, close }) {
  const { event, session, point } = station;
  const [result, setResult] = useState(null);
  const [mode, setMode] = useState('keyboard');
  const [testing, setTesting] = useState(false);
  const [busy, setBusy] = useState(false);
  const [again, setAgain] = useState(false);
  const [online, setOnline] = useState(navigator.onLine);
  const running = useRef(false);
  const pending = useRef(null);
  const trial = useRef(false);
  const { data, refetch, isError } = useQuery({
    queryKey: ['ticket-counts', event, session, point],
    queryFn: async () => (await prmApi.ticketCounts({ event, session, point })).data,
    refetchInterval: 15000,
    retry: false,
  });
  useEffect(() => {
    function update() {
      setOnline(navigator.onLine);
      if (!navigator.onLine)
        setResult({ status: 'unknown', message: 'Geen verbinding. Geef geen toegang of sleutel.' });
    }
    window.addEventListener('online', update);
    window.addEventListener('offline', update);
    return () => {
      window.removeEventListener('online', update);
      window.removeEventListener('offline', update);
    };
  }, []);
  useEffect(() => {
    if (!result || result.status === 'unknown') return;
    const timeout = setTimeout(() => setResult(null), 5500);
    return () => clearTimeout(timeout);
  }, [result]);
  const read = useCallback(
    async (code, retry = false) => {
      if (running.current || (pending.current && !retry)) {
        setAgain(true);
        return;
      }
      if (trial.current) {
        setResult({ status: 'test', message: 'Testcode ontvangen. Er is niets geregistreerd.' });
        return;
      }
      if (!navigator.onLine) {
        setResult({ status: 'unknown', message: 'Geen verbinding. Scan opnieuw na herstel.' });
        return;
      }
      running.current = true;
      setBusy(true);
      setResult(null);
      setAgain(false);
      pending.current ??= { event, session, point, code, request: crypto.randomUUID() };
      try {
        const response = await prmApi.scanTicket(pending.current);
        if (!results[response.data.status]) throw Error();
        pending.current = null;
        setResult(response.data);
        refetch();
      } catch (error) {
        if ([401, 403].includes(error.response?.status)) {
          pending.current = null;
          setResult({ status: 'invalid', message: 'Geen toegang tot deze post. Controleer je aanmelding.' });
        } else
          setResult({
            status: 'unknown',
            message: 'Uitkomst onbekend. Geen toegang of sleutel geven. Controleer dezelfde poging opnieuw.',
          });
      } finally {
        running.current = false;
        setBusy(false);
      }
    },
    [event, session, point, refetch],
  );
  const [Icon, colors] = results[result?.status] || [];
  const blocked = busy || Boolean(pending.current);
  return (
    <section className="card space-y-4 p-5">
      <header className="flex flex-wrap justify-between gap-2">
        <div>
          <p>{station.title}</p>
          <h2 className="text-2xl font-bold">
            {station.name} · {point === 'entry' ? 'Entree' : 'Kluisjes'}
          </h2>
          <p>
            {online ? 'Online' : 'Geen verbinding'} · {mode === 'camera' ? 'Camera' : 'Handscanner'}
          </p>
        </div>
        <button className="btn-secondary" disabled={blocked} onClick={close}>
          Andere post
        </button>
      </header>
      <div
        role="status"
        className={
          'flex min-h-36 items-center gap-4 rounded-xl p-5 text-2xl font-bold ' +
          (colors || 'bg-gray-100 text-gray-900')
        }
      >
        {Icon && <Icon size={56} className="shrink-0" />}
        {busy
          ? 'Bezig met controleren…'
          : result?.message ||
            (testing
              ? 'Testmodus · Geen registratie'
              : 'Scan een ' + (point === 'entry' ? 'entreekaart' : 'kluisvoucher'))}
      </div>
      {again && <p role="alert">Een volgende code is niet verwerkt. Bied die opnieuw aan.</p>}
      {pending.current && !busy && (
        <button className="btn-primary" disabled={!online} onClick={() => read('', true)}>
          Controleer dezelfde poging
        </button>
      )}
      {data && (
        <p className="font-semibold">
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
      {mode === 'camera' ? <CameraReader read={read} /> : <KeyboardReader read={read} />}
      <div className="flex flex-wrap gap-2">
        <button
          className="btn-secondary"
          disabled={blocked}
          onClick={() => {
            setResult(null);
            setMode(mode === 'camera' ? 'keyboard' : 'camera');
          }}
        >
          {mode === 'camera' ? (
            <>
              <Keyboard /> Handscanner
            </>
          ) : (
            <>
              <Camera /> Camera
            </>
          )}
        </button>
        <button
          className={testing ? 'btn-primary' : 'btn-secondary'}
          disabled={blocked}
          onClick={() => {
            trial.current = !testing;
            setTesting(!testing);
            setResult(null);
          }}
        >
          {testing ? 'Test stoppen' : 'Test scanner'}
        </button>
      </div>
    </section>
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
