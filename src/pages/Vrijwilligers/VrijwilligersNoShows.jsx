import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { prmApi } from '@/api/client';
import { useDocumentTitle } from '@/hooks/useDocumentTitle';
import { formatStoredDateTime } from '@/utils/dateFormat';

export default function VrijwilligersNoShows() {
  useDocumentTitle('No-shows — Vrijwilligers');
  const [search, setSearch] = useState('');
  const query = useQuery({
    queryKey: ['volunteer', 'no-shows'],
    queryFn: async () => (await prmApi.getShiftNoShows()).data,
    refetchOnMount: 'always',
  });
  const term = search.trim().toLowerCase();
  const rows = (query.data || []).filter((row) =>
    [row.name, row.title, row.note, row.start_datetime, formatStoredDateTime(row.start_datetime, 'd MMMM yyyy')].some((value) => value.toLowerCase().includes(term))
  );

  return (
    <div className="max-w-5xl mx-auto p-4 sm:p-6 space-y-5">
      <header>
        <h1 className="text-2xl font-bold">No-shows</h1>
        <p className="mt-2 text-sm text-gray-600 dark:text-gray-300">
          Registreer een no-show bij de aanmeldingen van een <Link className="underline" to="/vrijwilligers/diensten">inschrijftaak</Link>. De dienst telt dan niet als gewerkt. Open de dienst om de registratie ongedaan te maken.
        </p>
      </header>
      {query.isPending ? <p role="status">No-shows laden…</p> : query.isError ? (
        <p role="alert">Laden mislukt. <button className="underline" onClick={() => query.refetch()}>Opnieuw proberen</button></p>
      ) : !query.data.length ? <p className="card p-5">Er zijn nog geen no-shows geregistreerd.</p> : (
        <>
          <label className="block text-sm font-medium">
            Zoek op naam, dienst, datum of notitie
            <input type="search" className="input w-full mt-1" value={search} onChange={(event) => setSearch(event.target.value)} />
          </label>
          <p role="status" className="text-sm">{rows.length} van {query.data.length} no-shows</p>
          <ul className="card divide-y divide-gray-200 dark:divide-gray-700">
            {rows.map((row) => (
              <li key={`${row.shift_id}-${row.person_id}`} className="p-4 grid sm:grid-cols-3 gap-2 text-sm">
                <Link className="font-semibold hover:underline" to={`/people/${row.person_id}`}>{row.name}</Link>
                <div>
                  <Link className="text-bright-cobalt dark:text-electric-cyan underline" to={`/vrijwilligers/diensten/${row.shift_id}`}>{row.title}</Link>
                  <p className="mt-1 text-gray-600 dark:text-gray-300">{formatStoredDateTime(row.start_datetime, 'd MMMM yyyy · HH:mm')}</p>
                </div>
                <p className="whitespace-pre-wrap break-words">{row.note || 'Geen notitie'}</p>
              </li>
            ))}
          </ul>
        </>
      )}
    </div>
  );
}
