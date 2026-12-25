import { Link } from 'react-router-dom';
import api from '@/api/client';
import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import TeamCalendarActions from '@/components/TeamCalendarActions';
import { prmApi } from '@/api/client';
import { currentSchedule } from '@/utils/teamSchedule';

const dateFormatter = new Intl.DateTimeFormat('nl-NL', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Europe/Amsterdam' });
// Short enough to keep the refresh note on one line on a phone, so the list does not move when it goes.
const updatedFormatter = new Intl.DateTimeFormat('nl-NL', { day: 'numeric', month: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Amsterdam' });

export default function TeamMatches({ teamId }) {
  const [filter, setFilter] = useState('all');
  const compensation = useQuery({ queryKey: ['match-compensation', 'settings'], queryFn: () => api.get('/rondo/v1/match-compensation/settings').then(({ data }) => data) });
  const fresh = useQuery({
    queryKey: ['team-matches', teamId],
    queryFn: async () => (await prmApi.getTeamMatches(teamId)).data,
    staleTime: 5 * 60 * 1000,
    // Another visitor's request is already fetching this schedule: look again until it is there.
    refetchInterval: ({ state }) => state.status === 'success' && state.data.refreshing ? 2000 : false,
  });
  // Requested alongside the normal request, so that one is never delayed.
  const stored = useQuery({
    queryKey: ['team-matches-stored', teamId],
    queryFn: async () => (await prmApi.getStoredTeamMatches(teamId)).data,
    enabled: !fresh.data,
    retry: false,
    gcTime: 0,
  });
  // The registration button sits above the list: wait for it, or it would push the stored list down.
  const { data, isLoading, refreshing, outdated } = currentSchedule(fresh, compensation.isLoading ? { isLoading: true } : stored);
  const { error, refetch } = fresh;

  if (isLoading) return <div className="card p-6 text-gray-500" role="status">Wedstrijden ophalen…</div>;
  if (!data) return <div className="card p-6 space-y-3"><p role="alert">{error?.response?.data?.message || 'Wedstrijden konden niet worden geladen.'}</p><button className="btn-secondary" onClick={() => refetch()}>Opnieuw proberen</button></div>;

  const updated = data.updated_at && updatedFormatter.format(new Date(data.updated_at));
  const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Amsterdam' }).format(new Date());
  const matches = data.matches.filter((match) => filter === 'all' || (filter === 'upcoming' ? match.date >= today : match.date < today));

  return (
    <div className="card p-4 sm:p-6 space-y-5">
      <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div><h2 className="font-semibold text-brand-gradient">Wedstrijden {data.season.replace('-', '–')}</h2><p className="text-sm text-gray-500 dark:text-gray-400 mt-1">Thuis- en uitwedstrijden van het hele seizoen, zodra Sportlink ze publiceert.</p></div>
        <TeamCalendarActions calendarUrl={data.calendar_url} />
      </div>
      {compensation.data?.teams.some((team) => team.team_id === Number(teamId) && team.can_register) ? <Link className="btn-secondary inline-flex" to={`/teams/${teamId}/registratie`}>Selecties registreren</Link> : null}
      <p className="text-sm text-gray-500 dark:text-gray-400">Voeg de ICS-link als agenda-abonnement toe om wijzigingen te ontvangen. Je agenda-app bepaalt hoe snel die zichtbaar worden.</p>
      {refreshing ? <p role="status" className="text-xs text-amber-700 dark:text-amber-300">Nieuwste gegevens ophalen…{updated && ` (van ${updated})`}</p> : outdated ? <div role="status" className="space-y-3 text-sm text-amber-700 dark:text-amber-300">
        <p>De nieuwste gegevens konden niet worden opgehaald. Deze wedstrijden{updated && ` van ${updated}`} kunnen verouderd zijn.</p>
        <button className="btn-secondary" onClick={() => refetch()}>Opnieuw proberen</button>
      </div> : updated && <p className="text-xs text-gray-500 dark:text-gray-400">Bijgewerkt: {updated}</p>}
      {data.stale && !refreshing && !outdated && <p role="status" className="text-sm text-amber-700 dark:text-amber-300">Sportlink is tijdelijk niet bereikbaar. Je ziet de laatst opgehaalde wedstrijden.</p>}
      {!data.matched ? <p className="text-sm text-gray-500 dark:text-gray-400">Dit team staat niet eenduidig in het huidige Sportlink-wedstrijdprogramma. De agenda is beschikbaar zodra Sportlink het team kan koppelen.</p> : <>
        <div className="flex flex-wrap gap-2" aria-label="Wedstrijden filteren">
          {[['all', 'Hele seizoen'], ['upcoming', 'Komend'], ['played', 'Eerder']].map(([value, label]) => <button key={value} aria-pressed={filter === value} onClick={() => setFilter(value)} className={filter === value ? 'btn-secondary' : 'btn-tertiary'}>{label}</button>)}
        </div>
        {matches.length === 0 ? <p className="text-sm text-gray-500 dark:text-gray-400">{refreshing ? 'Wedstrijden ophalen…' : outdated ? 'De laatst opgehaalde gegevens bevatten geen wedstrijden in deze periode.' : 'Geen wedstrijden in deze periode.'}</p> : <ul className="divide-y divide-gray-200 dark:divide-gray-700">
          {matches.map((match) => <li key={match.id} className="py-4 first:pt-0 last:pb-0 flex flex-col sm:flex-row gap-2 sm:gap-4">
            <div className="sm:w-40 shrink-0 text-sm"><p className="font-medium">{dateFormatter.format(new Date(match.starts_at))}</p><p className="text-gray-500 dark:text-gray-400">{match.time_known ? match.time : 'Tijd nog onbekend'} · {match.home ? 'Thuis' : 'Uit'}</p></div>
            <div className="min-w-0 flex-1"><p className={`font-medium break-words ${match.cancelled ? 'line-through text-gray-500' : ''}`}>{match.home_team} - {match.away_team}</p><p className="text-sm text-gray-500 dark:text-gray-400 break-words">{[match.location, match.pitch].filter(Boolean).join(' · ')}</p></div>
            <div className="sm:text-right text-sm shrink-0">{match.cancelled ? <span className="text-red-600 dark:text-red-400 font-medium">{match.status || 'Afgelast'}</span> : match.result ? <span className="font-bold text-lg">{match.result}</span> : <span className="text-gray-500 dark:text-gray-400">{match.date < today ? 'Geen uitslag bekend' : match.status || 'Te spelen'}</span>}</div>
          </li>)}
        </ul>}
      </>}
    </div>
  );
}
