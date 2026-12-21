import { useCallback, useEffect, useRef, useState } from 'react';
import { CalendarClock } from 'lucide-react';
import ScannerPanel from '@/components/ScannerPanel';
import { prmApi } from '@/api/client';
import { passResult } from '@/utils/scanner';
import TicketScanner from '@/components/TicketScanner';
import AccessStats from '@/components/AccessStats';
import { useAccessEventMatches, useAccessEventStats, useSelectAccessEvent } from '@/hooks/useAccessEvents';
import {
  ACCESS_EVENT_SELECTION_KEY,
  chooseAccessMatch,
  createStoredAccessMatch,
  readStoredAccessMatch,
} from '@/utils/accessEvents';

function formatMatchDate(value) {
  if (!value) return '';
  return new Intl.DateTimeFormat('nl-NL', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  }).format(new Date(value));
}

function MatchSelector({
  feed,
  isLoading,
  error,
  selectedEvent,
  isSelecting,
  selectionError,
  manualSelectionOpen,
  onSelect,
  onChange,
}) {
  const matches = (feed?.matches || []).filter((match) => match.is_selectable);
  const activeCount = matches.filter((match) => match.is_active).length;

  if (selectedEvent && !manualSelectionOpen) {
    return (
      <div className="card p-5 space-y-3">
        <div className="flex items-start justify-between gap-4">
          <div className="flex min-w-0 items-start gap-3">
            <CalendarClock className="mt-0.5 h-5 w-5 shrink-0 text-electric-cyan" />
            <div className="min-w-0">
              <div className="text-sm text-gray-500 dark:text-gray-400">Scannen voor</div>
              <h2 className="font-semibold text-gray-900 dark:text-gray-100">
                {selectedEvent.home_team} – {selectedEvent.away_team}
              </h2>
              <div className="text-sm text-gray-600 dark:text-gray-400">
                {formatMatchDate(selectedEvent.starts_at)}
                {selectedEvent.pitch ? ` · ${selectedEvent.pitch}` : ''}
              </div>
            </div>
          </div>
          <button type="button" className="btn-tertiary shrink-0" onClick={onChange}>
            Wijzigen
          </button>
        </div>
      </div>
    );
  }

  return (
    <div className="card p-5 space-y-3">
      <div className="flex items-center gap-2">
        <CalendarClock className="h-5 w-5 text-electric-cyan" />
        <h2 className="font-semibold text-gray-900 dark:text-gray-100">Wedstrijd</h2>
      </div>

      {isLoading || isSelecting ? (
        <p className="text-sm text-gray-600 dark:text-gray-400">
          {isSelecting ? 'Wedstrijd selecteren…' : 'Sportlink-programma laden…'}
        </p>
      ) : null}

      {!isLoading && !isSelecting && matches.length > 0 ? (
        <>
          {activeCount > 1 ? (
            <p className="text-sm text-amber-700 dark:text-amber-400">
              Er zijn meerdere wedstrijden actief. Kies één keer voor welke wedstrijd je scant.
            </p>
          ) : (
            <p className="text-sm text-gray-600 dark:text-gray-400">
              Kies een wedstrijd wanneer automatische selectie niet mogelijk is.
            </p>
          )}
          <select
            className="input"
            defaultValue=""
            onChange={(event) => event.target.value && onSelect(event.target.value)}
          >
            <option value="" disabled>
              Wedstrijd kiezen…
            </option>
            {matches.map((match) => (
              <option key={match.id} value={match.id}>
                {formatMatchDate(match.starts_at)} · {match.home_team} – {match.away_team}
                {match.pitch ? ` · ${match.pitch}` : ''}
              </option>
            ))}
          </select>
        </>
      ) : null}

      {!isLoading && !isSelecting && matches.length === 0 ? (
        <p className="text-sm text-amber-700 dark:text-amber-400">
          Geen thuiswedstrijd beschikbaar. Kies Alleen pas controleren om zonder registratie te scannen.
        </p>
      ) : null}

      {feed?.source?.stale ? (
        <p className="text-xs text-amber-700 dark:text-amber-400">
          Sportlink is tijdelijk niet actueel; de laatst bekende wedstrijden worden getoond.
        </p>
      ) : null}

      {error || selectionError ? (
        <p className="text-sm text-red-600 dark:text-red-400">
          {selectionError?.response?.data?.message ||
            error?.response?.data?.message ||
            'Wedstrijden konden niet worden geladen.'}
        </p>
      ) : null}
    </div>
  );
}

export default function MembershipPassScanner() {
  const [mode, setMode] = useState('Wedstrijd');
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap gap-2">
        {['Wedstrijd', 'Evenement', 'Alleen pas controleren'].map((label) => (
          <button
            key={label}
            type="button"
            aria-pressed={mode === label}
            className={mode === label ? 'btn-primary' : 'btn-secondary'}
            onClick={() => setMode(label)}
          >
            {label}
          </button>
        ))}
      </div>
      {mode === 'Evenement' ? (
        <TicketScanner />
      ) : mode === 'Wedstrijd' ? (
        <MatchScanner />
      ) : (
        <ScannerPanel
          title="Alleen pas controleren"
          prompt="Scan een ledenpas · geen registratie"
          scan={async ({ code }) => passResult((await prmApi.verifyMembershipPassQrToken(code)).data, false)}
        />
      )}
    </div>
  );
}

function MatchScanner() {
  const storedSelectionRef = useRef(
    typeof window !== 'undefined' ? readStoredAccessMatch(window.localStorage) : null,
  );
  const selectionAttemptRef = useRef('');

  const [selectedEvent, setSelectedEvent] = useState(null);
  const [manualSelectionOpen, setManualSelectionOpen] = useState(false);

  const matchesQuery = useAccessEventMatches();
  const {
    mutate: selectEvent,
    isPending: isSelecting,
    error: selectionError,
    reset: resetSelection,
  } = useSelectAccessEvent();
  const statsQuery = useAccessEventStats(selectedEvent?.id);
  const chooseMatch = useCallback(
    (sourceId) => {
      const match = (matchesQuery.data?.matches || []).find((candidate) => candidate.id === sourceId);
      if (!match) return;

      selectionAttemptRef.current = sourceId;
      resetSelection();
      selectEvent(sourceId, {
        onSuccess: (data) => {
          setSelectedEvent(data.event);
          setManualSelectionOpen(false);
          storedSelectionRef.current = createStoredAccessMatch(match, matchesQuery.data?.local_date);
          try {
            window.localStorage.setItem(
              ACCESS_EVENT_SELECTION_KEY,
              JSON.stringify(storedSelectionRef.current),
            );
          } catch {
            // Device storage is optional; the current scanner session still works.
          }
        },
      });
    },
    [matchesQuery.data, resetSelection, selectEvent],
  );

  useEffect(() => {
    if (!matchesQuery.data || selectedEvent || manualSelectionOpen || isSelecting) return;
    const match = chooseAccessMatch(
      matchesQuery.data.matches,
      storedSelectionRef.current,
      matchesQuery.data.local_date,
    );
    if (!match || selectionAttemptRef.current === match.id) return;
    chooseMatch(match.id);
  }, [chooseMatch, isSelecting, manualSelectionOpen, matchesQuery.data, selectedEvent]);

  const changeMatch = useCallback(() => {
    setSelectedEvent(null);
    setManualSelectionOpen(true);
    selectionAttemptRef.current = '';
    storedSelectionRef.current = null;
    try {
      window.localStorage.removeItem(ACCESS_EVENT_SELECTION_KEY);
    } catch {
      // Device storage is optional.
    }
  }, []);

  const check = useCallback(async () => {
    const feed = (await prmApi.getAccessEventMatches()).data;
    return feed.matches.some((match) => String(match.id) === selectedEvent.source_id && match.is_selectable);
  }, [selectedEvent]);
  return (
    <div className="space-y-4">
      <MatchSelector
        feed={matchesQuery.data}
        isLoading={matchesQuery.isLoading}
        error={matchesQuery.error}
        selectedEvent={selectedEvent}
        isSelecting={isSelecting}
        selectionError={selectionError}
        manualSelectionOpen={manualSelectionOpen}
        onSelect={chooseMatch}
        onChange={changeMatch}
      />
      {selectedEvent && (
        <ScannerPanel
          key={selectedEvent.id}
          title={selectedEvent.home_team + ' – ' + selectedEvent.away_team}
          prompt="Scan een ledenpas of gastpas"
          check={check}
          scan={async ({ code, request }) =>
            passResult((await prmApi.scanAccessEvent(selectedEvent.id, code, request)).data, true)
          }
        >
          <div>
            {statsQuery.isError && <p role="alert">Telling niet actueel. Volg het oordeel per scan.</p>}
            <AccessStats stats={statsQuery.data} isLoading={statsQuery.isLoading} />
          </div>
        </ScannerPanel>
      )}
    </div>
  );
}
