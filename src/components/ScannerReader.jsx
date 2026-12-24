import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { Keyboard } from 'lucide-react';
import jsQR from 'jsqr';
import { cameraGate, keyboardGate } from '@/utils/scanner';

export default function ScannerReader({ camera, read, interrupt }) {
  const video = useRef(null);
  const listener = useRef(read);
  const [problem, setProblem] = useState('');
  useLayoutEffect(() => {
    listener.current = read;
  }, [read]);

  useEffect(() => {
    if (camera) return;
    const collect = keyboardGate();
    function key(e) {
      if (
        document.hidden ||
        e.metaKey ||
        e.ctrlKey ||
        e.altKey ||
        ['Shift', 'CapsLock', 'AltGraph'].includes(e.key)
      )
        return;
      if (e.key.length > 1 && !['Enter', 'Backspace', 'Delete'].includes(e.key)) return;
      e.stopPropagation();
      e.preventDefault();
      const code = collect(e.repeat ? 'Repeat' : e.key, performance.now());
      if (code === null || code) listener.current(code);
    }
    window.addEventListener('keydown', key, true);
    return () => window.removeEventListener('keydown', key, true);
  }, [camera]);

  useEffect(() => {
    if (!camera) return;
    let stopped = false,
      stream,
      timer,
      detector;
    const element = video.current;
    const gate = cameraGate();
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', { willReadFrequently: true });
    function stop() {
      stopped = true;
      clearTimeout(timer);
      stream?.getTracks().forEach((track) => track.stop());
      element.srcObject = null;
    }
    async function frame() {
      if (stopped) return;
      if (element.readyState >= 2 && element.videoWidth && !document.hidden) {
        try {
          let code;
          if (detector) {
            code = (await detector.detect(element))[0]?.rawValue;
          } else {
            const width = Math.min(element.videoWidth, 960);
            const height = Math.round((element.videoHeight * width) / element.videoWidth);
            if (canvas.width !== width || canvas.height !== height) {
              canvas.width = width;
              canvas.height = height;
            }
            context.drawImage(element, 0, 0, width, height);
            code = jsQR(context.getImageData(0, 0, width, height).data, width, height, {
              inversionAttempts: 'dontInvert',
            })?.data;
          }
          if (!stopped && !document.hidden && gate(code, performance.now())) listener.current(code);
        } catch {
          if (stopped) return;
          if (!detector) {
            setProblem('Geen camerabeeld. Sluit andere camera-apps en start de camera opnieuw.');
            stop();
            return;
          }
          detector = null;
        }
      }
      if (!stopped) timer = setTimeout(frame, 105);
    }
    async function start() {
      try {
        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: 'environment' } },
          audio: false,
        });
        if (stopped) {
          stop();
          return;
        }
        stream.getVideoTracks()[0]?.addEventListener('ended', () => {
          if (!stopped) interrupt();
        });
        element.srcObject = stream;
        await element.play();
        try {
          if (
            window.BarcodeDetector &&
            (await window.BarcodeDetector.getSupportedFormats()).includes('qr_code')
          ) {
            detector = new window.BarcodeDetector({ formats: ['qr_code'] });
          }
        } catch {
          detector = null;
        }
        frame();
      } catch (error) {
        if (!stopped) {
          setProblem(
            error.name === 'NotAllowedError'
              ? 'Sta cameratoegang toe in de browserinstellingen of kies de handscanner.'
              : 'Camera niet beschikbaar. Sluit andere camera-apps of kies de handscanner.',
          );
          stop();
        }
      }
    }
    start();
    return stop;
  }, [camera, interrupt]);

  if (!camera)
    return (
      <p className="flex items-center gap-2 text-sm">
        <Keyboard size={20} />
        Invoer gereed · Sluit elke scan af met Enter.
      </p>
    );
  return problem ? (
    <p role="alert" className="font-medium text-red-600">
      {problem}
    </p>
  ) : (
    <video
      aria-label="Camerabeeld"
      ref={video}
      className="h-44 w-full rounded-xl bg-black object-contain sm:h-56"
      playsInline
      muted
    />
  );
}
