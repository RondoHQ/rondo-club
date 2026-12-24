import { useEffect, useRef, useState } from 'react';

const sounds = {
  valid: [720, 1080],
  info: [660],
  recovered: [560, 560],
  used: [430, 430],
  invalid: [300, 170],
  unknown: [230],
  test: [720, 1080],
};

export default function useScannerFeedback() {
  const audio = useRef(null);
  const [active, setActive] = useState(false);
  const [awake, setAwake] = useState(false);
  const [sound, setSound] = useState(false);
  const [vibrate, setVibrate] = useState(false);

  useEffect(
    () => () => {
      audio.current?.close().catch(() => {});
    },
    [],
  );
  useEffect(() => {
    if (!active) return;
    let cancelled = false,
      lock;
    async function acquire() {
      try {
        lock = await navigator.wakeLock.request('screen');
        if (cancelled) {
          await lock.release();
          return;
        }
        setAwake(true);
        lock.addEventListener('release', () => {
          if (!cancelled) setAwake(false);
        });
      } catch {
        if (!cancelled) setAwake(false);
      }
    }
    acquire();
    return () => {
      cancelled = true;
      lock?.release().catch(() => {});
    };
  }, [active]);

  function unlock() {
    try {
      const Context = window.AudioContext || window.webkitAudioContext;
      audio.current ??= new Context();
      audio.current
        .resume()
        .then(() => setSound(audio.current.state === 'running'))
        .catch(() => setSound(false));
    } catch {
      setSound(false);
    }
  }
  function signal(status) {
    try {
      if (vibrate) navigator.vibrate?.(status === 'valid' ? 70 : [70, 60, 70]);
      const ctx = audio.current;
      if (!ctx || ctx.state !== 'running') return;
      sounds[status]?.forEach((frequency, i) => {
        const start = ctx.currentTime + i * 0.15;
        const tone = ctx.createOscillator(),
          gain = ctx.createGain();
        tone.frequency.value = frequency;
        gain.gain.setValueAtTime(0.001, start);
        gain.gain.exponentialRampToValueAtTime(0.22, start + 0.01);
        gain.gain.exponentialRampToValueAtTime(0.001, start + 0.13);
        tone.connect(gain).connect(ctx.destination);
        tone.start(start);
        tone.stop(start + 0.14);
      });
    } catch {
      /* The visual result always remains authoritative. */
    }
  }
  return { awake, sound, unlock, signal, vibrate, setVibrate, setActive };
}
