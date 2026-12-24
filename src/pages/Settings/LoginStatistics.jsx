import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { prmApi } from '@/api/client';

const dateFormat = new Intl.DateTimeFormat('nl-NL', {
  day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC',
});

export default function LoginStatistics() {
  const [expanded, setExpanded] = useState(false);
  const { data: days = [], isPending, isError, refetch } = useQuery({
    queryKey: ['users', 'login-statistics'],
    queryFn: async () => (await prmApi.getLoginStatistics()).data,
    staleTime: 0,
    refetchOnWindowFocus: true,
    refetchOnMount: true,
  });

  return (
    <section className="card p-6">
      <h2 className="text-lg font-semibold text-brand-gradient mb-1">Inlogstatistieken</h2>
      <p className="text-sm text-gray-500 dark:text-gray-400 mb-4">
        Elk account telt één keer per dag. Elke geslaagde inlogactie telt mee, ook bij opnieuw inloggen. Wisselen van account telt niet mee.
      </p>
      {isPending ? (
        <p role="status">Statistieken laden…</p>
      ) : isError ? (
        <p role="alert">
          Inlogstatistieken laden is mislukt.{' '}
          <button type="button" className="underline" onClick={() => refetch()}>Opnieuw proberen</button>
        </p>
      ) : days.length === 0 ? (
        <p className="text-sm">Er zijn nog geen inlogacties geregistreerd.</p>
      ) : (
        <>
          <table className="w-full text-sm tabular-nums">
            <thead className="text-xs text-gray-500 dark:text-gray-400">
              <tr>
                <th scope="col" className="py-2 text-left">Datum</th>
                <th scope="col" className="py-2 text-right">Unieke accounts</th>
                <th scope="col" className="py-2 text-right">Inlogacties</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
              {(expanded ? days : days.slice(0, 2)).map(({ date, accounts, logins }, index) => (
                <tr key={date}>
                  <th scope="row" className="py-2 text-left font-medium">
                    <time dateTime={date}>{index === 0 ? 'Vandaag' : dateFormat.format(new Date(date))}</time>
                  </th>
                  <td className="text-right">{accounts}</td>
                  <td className="text-right">{logins}</td>
                </tr>
              ))}
            </tbody>
          </table>
          {days.length > 2 && (
            <button type="button" aria-expanded={expanded} onClick={() => setExpanded(!expanded)} className="mt-3 text-sm underline">
              {expanded ? 'Toon minder' : `Toon alle ${days.length} dagen`}
            </button>
          )}
        </>
      )}
    </section>
  );
}
