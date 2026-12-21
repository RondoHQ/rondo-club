import { useCallback, useEffect, useRef, useState } from 'react';
import {
  Camera,
  CheckCircle2,
  Clock,
  Info,
  Keyboard,
  LogOut,
  Pause,
  Play,
  ScanLine,
  Ticket,
  UserRound,
  WifiOff,
  XCircle,
} from 'lucide-react';
import QRCode from 'qrcode';
import { prmApi } from '@/api/client';
import { useAuth } from '@/hooks/useAuth';
import useScannerFeedback from '@/hooks/useScannerFeedback';
import { TEST_CODE } from '@/utils/scanner';
import ScannerReader from './ScannerReader';

const states = {
  valid: [CheckCircle2, 'bg-green-800 text-white'],
  info: [Info, 'bg-blue-800 text-white'],
  used: [Clock, 'bg-amber-300 text-gray-950'],
  invalid: [XCircle, 'bg-red-800 text-white'],
  recovered: [Clock, 'bg-blue-800 text-white'],
  unknown: [WifiOff, 'bg-slate-700 text-white'],
};

function Outcome({ result, busy, prompt, ticket, samples }) {
  // Measure the first animation frame with this verdict. Keep only durations, never the scan.
  const started = result?.started;
  useEffect(() => {
    if (started === undefined) return;
    const frame = requestAnimationFrame(() =>
      samples.current.decisions.push(Math.round(performance.now() - started)),
    );
    return () => cancelAnimationFrame(frame);
  }, [started, samples]);
  const [failed, setFailed] = useState(false);
  const [Icon, colors] = states[result?.status] || [
    ScanLine,
    'bg-slate-100 text-slate-900 dark:bg-slate-800 dark:text-white',
  ];
  const Symbol = ticket ? Ticket : UserRound;
  return (
    <section
      role="status"
      aria-live="polite"
      className={
        'flex min-h-44 flex-col items-center justify-center gap-4 rounded-2xl p-5 text-center sm:flex-row sm:justify-start sm:gap-8 sm:text-left ' +
        colors
      }
    >
      {result?.photo && !failed ? (
        <img
          className="h-40 w-40 shrink-0 rounded-xl bg-white object-contain sm:h-56 sm:w-56"
          src={result.photo}
          onError={() => setFailed(true)}
          onLoad={() => {
            if (started !== undefined) samples.current.photos.push(Math.round(performance.now() - started));
          }}
          alt="Pasfoto"
          referrerPolicy="no-referrer"
        />
      ) : result?.name || ticket ? (
        <div className="flex shrink-0 flex-col items-center gap-2">
          <Symbol size={80} />
          {result?.member && <span>Geen foto beschikbaar</span>}
        </div>
      ) : null}
      <div className="min-w-0 space-y-3">
        <div className="flex flex-wrap items-center justify-center gap-3 text-2xl font-bold sm:justify-start sm:text-4xl">
          <Icon className="shrink-0" size={40} />
          {busy ? 'Bezig met controleren…' : result?.message || prompt}
        </div>
        {result?.name && <p className="break-words text-2xl font-semibold sm:text-3xl">{result.name}</p>}
        {result?.detail && <p className="text-xl">{result.detail}</p>}
      </div>
    </section>
  );
}

function TestPanel({ test, feedback, camera }) {
  const canvas = useRef(null);
  useEffect(() => {
    QRCode.toCanvas(canvas.current, TEST_CODE, { width: 156, margin: 3 }).catch(() => {});
  }, []);
  return (
    <section className="flex flex-wrap items-center gap-5 rounded-xl border border-gray-300 p-4">
      <canvas ref={canvas} aria-label="Testcode Rondo Scanner" />
      <div className="space-y-2">
        <h3 className="text-xl font-semibold">Test scanner · geen registratie</h3>
        <p>
          {camera
            ? 'Scan deze testcode vanaf een ander scherm.'
            : 'Scan de testcode hiernaast en sluit af met Enter.'}
        </p>
        <p role="status">Invoer · {test || 'Wacht op de testcode'}</p>
        <div className="flex flex-wrap items-center gap-2">
          {['valid', 'used', 'invalid'].map((status, i) => (
            <button
              key={status}
              type="button"
              className="btn-secondary"
              onClick={() => {
                feedback.unlock();
                feedback.signal(status);
              }}
            >
              {['Geldig', 'Dubbel', 'Afgewezen'][i]} beluisteren
            </button>
          ))}
        </div>
        <p className="text-sm">
          {feedback.sound
            ? 'Geluid actief. Controleer of je de drie signalen hoort.'
            : 'Geluid niet actief. Controleer de geluidsinstellingen.'}
        </p>
      </div>
    </section>
  );
}

function failure(error) {
  const { status, data } = error.response || {};
  if (String(data?.code || '').startsWith('membership_pass_') && status < 500)
    return {
      status: 'invalid',
      message: data.code === 'membership_pass_expired' ? 'Pas verlopen' : 'Ongeldige pas',
    };
  if ([400, 404, 409, 422].includes(status) && data?.code)
    return {
      status: 'invalid',
      message:
        data.code === 'rondo_access_match_closed'
          ? 'Wedstrijd gesloten. Kies opnieuw.'
          : 'Ongeldige code voor deze controle',
    };
  return null;
}

function ActiveScanner({
  title,
  prompt,
  ticket,
  recovery,
  initial,
  check,
  scan,
  refresh,
  children,
  close,
  feedback,
}) {
  const { logoutUrl, userId } = useAuth();
  const dialog = useRef(null);
  const generation = useRef(0);
  const samples = useRef({ decisions: [], photos: [] });
  const [timing, setTiming] = useState('');
  const pending = useRef(initial.receipt);
  const running = useRef(false);
  const [mode, setMode] = useState(initial.mode);
  const [testing, setTesting] = useState(initial.testing);
  const [test, setTest] = useState('');
  const [result, setResult] = useState(null);
  const [again, setAgain] = useState(false);
  const [busy, setBusy] = useState(false);
  const [uncertain, setUncertain] = useState(!!initial.receipt);
  const [phase, setPhase] = useState('checking');
  const [notice, setNotice] = useState('');
  const [online, setOnline] = useState(navigator.onLine);
  const { setActive } = feedback;
  useEffect(() => {
    setActive(phase === 'ready');
    return () => setActive(false);
  }, [phase, setActive]);
  const camera = mode === 'camera';
  const blocked = busy || uncertain;
  const pause = useCallback((reason = 'Gepauzeerd. Kies Hervatten om verder te gaan.') => {
    generation.current++;
    const { decisions, photos } = samples.current;
    const percentile = (values) => [...values].sort((a, b) => a - b)[Math.ceil(values.length * 0.95) - 1];
    setTiming(
      decisions.length
        ? decisions.length +
            ' controles · 95% binnen ' +
            percentile(decisions) +
            ' ms' +
            (photos.length ? ' · ' + photos.length + ' foto’s, 95% binnen ' + percentile(photos) + ' ms' : '')
        : '',
    );
    setPhase('paused');
    setNotice(reason);
    setBusy(false);
    setAgain(false);
    setTest('');
    setResult(null);
    setUncertain(!!pending.current);
  }, []);

  const validate = useCallback(async () => {
    const turn = ++generation.current;
    setPhase('checking');
    setResult(null);
    setAgain(false);
    setTest('');
    try {
      const { data } = await prmApi.scannerSession();
      if (!data.can_access_toegangscontrole || Number(data.id) !== Number(userId)) throw Error('session');
      if (check && !(await check())) throw Error('station');
      if (turn === generation.current && !document.hidden) setPhase('ready');
    } catch (error) {
      if (turn !== generation.current) return;
      if (error.message === 'station')
        pause('Deze post is gesloten of niet meer toegewezen. Kies een andere post.');
      else if (error.message === 'session' || [401, 403].includes(error.response?.status))
        pause('Aanmelding verlopen of geen scanrecht. Meld je opnieuw aan.');
      else pause('Controle niet gelukt. Controleer de verbinding en hervat de dienst.');
    }
  }, [check, pause, userId]);

  useEffect(() => {
    const el = dialog.current;
    const epoch = generation;
    el.showModal();
    const overflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    return () => {
      epoch.current++;
      el.close();
      document.body.style.overflow = overflow;
    };
  }, []);
  useEffect(() => {
    validate();
  }, [validate]);
  useEffect(() => {
    function visibility() {
      if (document.hidden) pause();
    }
    function hide() {
      pause();
    }
    function blur() {
      if (!camera) pause('Invoer onderbroken. Tik op Hervatten en bied de volledige code opnieuw aan.');
    }
    function connection() {
      setOnline(navigator.onLine);
      if (!navigator.onLine)
        pause('Geen verbinding. Geef geen toegang of sleutel. Probeer een mobiele hotspot.');
    }
    document.addEventListener('visibilitychange', visibility);
    window.addEventListener('pagehide', hide);
    window.addEventListener('blur', blur);
    window.addEventListener('online', connection);
    window.addEventListener('offline', connection);
    return () => {
      document.removeEventListener('visibilitychange', visibility);
      window.removeEventListener('pagehide', hide);
      window.removeEventListener('blur', blur);
      window.removeEventListener('online', connection);
      window.removeEventListener('offline', connection);
    };
  }, [pause, camera]);
  useEffect(() => {
    if (!result) return;
    const timeout = setTimeout(() => {
      setResult(null);
      setAgain(false);
    }, 5000);
    return () => clearTimeout(timeout);
  }, [result]);

  async function read(code, retry = false) {
    if (phase !== 'ready' || document.hidden) return;
    if (running.current && retry) return;
    if (running.current || (pending.current && !retry)) {
      setAgain(true);
      return;
    }
    if (testing) {
      const ok = code === TEST_CODE;
      setTest(ok ? 'Testcode compleet' : 'Andere of onvolledige code. Controleer de toetsenbordindeling.');
      feedback.signal(ok ? 'test' : 'invalid');
      return;
    }
    setResult(null);
    setAgain(false);
    if (!retry && (!code || code === TEST_CODE)) {
      feedback.signal('invalid');
      setResult({
        status: 'invalid',
        message: code ? 'Testcode · geen registratie' : 'Onvolledige invoer. Scan opnieuw.',
      });
      return;
    }
    if (!navigator.onLine) {
      pause('Geen verbinding. Controleer je netwerk.');
      return;
    }
    const turn = generation.current;
    const started = performance.now();
    const attempt = pending.current ?? { code, request: crypto.randomUUID() };
    if (recovery && !retry) {
      pending.current = recovery.remember(attempt);
      if (!pending.current) {
        setResult({ status: 'invalid', message: 'Geen geldige evenementcode' });
        feedback.signal('invalid');
        return;
      }
    } else {
      pending.current = attempt;
    }
    running.current = true;
    setBusy(true);
    let response;
    try {
      response = await scan(attempt);
      if (!Object.hasOwn(states, response.status)) throw Error();
    } catch (error) {
      response = recovery && retry ? null : failure(error);
      if (!response && turn === generation.current && [401, 403].includes(error.response?.status)) {
        if (!recovery) pending.current = null;
        pause('Geen toegang. Controleer je aanmelding en de gekozen post.');
      }
    } finally {
      running.current = false;
    }
    if (turn !== generation.current) return;
    setBusy(false);
    if (!response) {
      setUncertain(true);
      feedback.signal('unknown');
      return;
    }
    pending.current = null;
    recovery?.clear();
    setUncertain(false);
    setResult({ ...response, key: attempt.request, started: retry ? undefined : started });
    feedback.signal(response.status);
    if (refresh) void refresh().catch(() => {});
  }
  function exit() {
    if (
      pending.current &&
      !window.confirm('De uitkomst is nog onbekend. Stoppen zonder controle van deze poging?')
    )
      return;
    recovery?.clear();
    pause();
    close();
  }
  function change(next, isTest) {
    feedback.unlock();
    if (next !== mode) samples.current = { decisions: [], photos: [] };
    setMode(next);
    setTesting(isTest);
    validate();
  }
  return (
    <dialog
      ref={dialog}
      onCancel={(e) => {
        e.preventDefault();
        pause();
      }}
      aria-label="Rondo Scanner"
      className="fixed inset-0 m-0 h-dvh max-h-none w-screen max-w-none overflow-y-auto bg-slate-50 p-0 text-gray-900 backdrop:bg-slate-950 dark:bg-slate-950 dark:text-white"
    >
      <div className="mx-auto flex min-h-full max-w-6xl flex-col gap-4 px-4 py-5 sm:px-7">
        <header className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 className="text-xl font-bold sm:text-2xl">{title}</h2>
            <p className="text-sm">
              {camera ? 'Camera' : 'Handscanner'} ·{' '}
              {!online
                ? 'Geen verbinding'
                : phase === 'checking'
                  ? 'Server controleren…'
                  : phase === 'ready'
                    ? uncertain
                      ? 'Uitkomst onbekend'
                      : 'Server bereikbaar'
                    : 'Gepauzeerd'}
            </p>
          </div>
          <div className="flex flex-wrap gap-2">
            {phase === 'ready' && (
              <button className="btn-secondary" onClick={() => pause()}>
                <Pause size={18} />
                Pauze
              </button>
            )}
            <button className="btn-secondary" onClick={exit}>
              Stoppen
            </button>
            <a
              className="btn-tertiary"
              href={logoutUrl}
              onClick={() => {
                recovery?.clear();
                pause();
              }}
            >
              <LogOut size={18} />
              Afmelden
            </a>
          </div>
        </header>
        {phase === 'checking' && <p role="status">Aanmelding en keuze controleren…</p>}
        {phase === 'paused' && (
          <section className="card space-y-4 p-6">
            <p role="alert">{notice}</p>
            {timing && <p className="text-sm">Vanaf volledige invoer · {timing}</p>}
            <button
              className="btn-primary"
              disabled={!online}
              onClick={() => {
                feedback.unlock();
                validate();
              }}
            >
              <Play size={18} />
              Hervatten
            </button>
          </section>
        )}
        {phase === 'ready' && (
          <>
            {testing ? (
              <TestPanel camera={camera} feedback={feedback} test={test} />
            ) : (
              <Outcome
                samples={samples}
                key={result?.key || 'empty'}
                busy={busy}
                ticket={ticket}
                result={
                  uncertain && !busy
                    ? {
                        status: 'unknown',
                        message: 'Uitkomst onbekend',
                        detail: 'Geen toegang of sleutel geven. Controleer dezelfde poging.',
                      }
                    : result
                }
                prompt={prompt}
              />
            )}
            {again && (
              <p role="alert" className="rounded-lg bg-amber-200 p-3 font-bold text-amber-950">
                De tweede code is niet verwerkt. Bied die opnieuw aan.
              </p>
            )}
            {uncertain && !busy && (
              <button className="btn-primary" onClick={() => read('', true)}>
                Controleer dezelfde poging
              </button>
            )}
            <div className="grid items-start gap-4 sm:grid-cols-2">
              <div className="card space-y-3 p-4">
                {/* Keep the camera gate and keyboard listener active while read() blocks new scans. */}
                <div hidden={uncertain && !camera}>
                  <ScannerReader key={mode} camera={camera} read={read} interrupt={pause} />
                </div>
                <div className="flex flex-wrap gap-2">
                  <button
                    className="btn-secondary"
                    disabled={blocked}
                    onClick={() => change(camera ? 'keyboard' : 'camera', testing)}
                  >
                    {camera ? (
                      <>
                        <Keyboard size={18} />
                        Handscanner
                      </>
                    ) : (
                      <>
                        <Camera size={18} />
                        Camera
                      </>
                    )}
                  </button>
                  <button
                    className={testing ? 'btn-primary' : 'btn-secondary'}
                    disabled={blocked}
                    onClick={() => change(mode, !testing)}
                  >
                    {testing ? 'Test stoppen' : 'Test scanner'}
                  </button>
                </div>
                {navigator.vibrate && (
                  <label className="flex items-center gap-2 text-sm">
                    <input
                      type="checkbox"
                      checked={feedback.vibrate}
                      onChange={(e) => feedback.setVibrate(e.target.checked)}
                    />
                    Trillen bij resultaat
                  </label>
                )}
                {!feedback.awake && (
                  <p className="text-sm">
                    Zet automatisch vergrendelen tijdelijk uit als het scherm in slaap valt.
                  </p>
                )}
              </div>
              {children}
            </div>
          </>
        )}
      </div>
    </dialog>
  );
}

export default function ScannerPanel(props) {
  const [initial, setInitial] = useState(null);
  const feedback = useScannerFeedback();
  function start(mode, testing = false) {
    feedback.unlock();
    const receipt = props.recovery?.load();
    setInitial({ mode, testing: testing && !receipt, receipt });
  }
  if (initial)
    return <ActiveScanner {...props} feedback={feedback} initial={initial} close={() => setInitial(null)} />;
  return (
    <div className="space-y-4">
      <section className="card space-y-4 p-5">
        <h2 className="text-xl font-semibold">{props.title}</h2>
        {props.recovery?.load() && (
          <p role="alert" className="rounded-lg bg-amber-100 p-3 text-amber-950">
            De vorige scan is nog niet bevestigd. Start de scanner om de uitkomst te controleren.
          </p>
        )}
        <div className="flex flex-wrap gap-3">
          <button className="btn-primary" onClick={() => start('camera')}>
            <Camera size={19} />
            Start camera
          </button>
          <button className="btn-secondary" onClick={() => start('keyboard')}>
            <Keyboard size={19} />
            Handscanner
          </button>
          <button className="btn-secondary" onClick={() => start('keyboard', true)}>
            Test scanner
          </button>
        </div>
        <p className="text-sm">
          Stel de handscanner in als toetsenbord met Enter na elke code. Volg het oordeel op het scherm.
        </p>
        {!navigator.wakeLock && (
          <p className="text-sm">Zet automatisch vergrendelen tijdelijk uit tijdens je dienst.</p>
        )}
      </section>
      {props.children}
    </div>
  );
}
