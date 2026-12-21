import { useQuery } from '@tanstack/react-query';
import { Ticket } from 'lucide-react';
import { prmApi } from '@/api/client';
import { useDocumentTitle } from '@/hooks/useDocumentTitle';
import { ContentLoadingSpinner } from '@/components/LoadingSpinner';

export default function MyTickets() {
  useDocumentTitle('Mijn tickets');
  const orders = useQuery({
    queryKey: ['my-tickets', window.rondoConfig.userId],
    queryFn: async () => (await prmApi.getMyTickets()).data,
    staleTime: 0,
    gcTime: 0,
  });
  if (orders.isLoading) return <ContentLoadingSpinner />;
  if (orders.isError) return <p role="alert">Je tickets konden niet worden geladen.</p>;
  return (
    <div className="mx-auto max-w-3xl space-y-5">
      <h1 className="text-2xl font-semibold">Mijn tickets</h1>
      <p>
        Hier vind je betaalde bestellingen die je ingelogd hebt gedaan. Als gast besteld? Open de link in je
        bevestigingsmail.
      </p>
      {!orders.data.length && (
        <div className="card p-10 text-center">
          <Ticket className="mx-auto mb-4 text-gray-400" size={40} />
          <h2 className="text-lg font-semibold">Geen tickets beschikbaar</h2>
        </div>
      )}
      {orders.data.map((order) => (
        <section key={order.id} className="card p-5">
          <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
            <h2 className="text-lg font-semibold">{order.title}</h2>
            <a className="btn-secondary" href={order.url}>
              Bestelling #{order.id}
            </a>
          </div>
          {order.tickets.map((ticket) => (
            <div
              key={ticket.number}
              className="flex flex-wrap items-center justify-between gap-2 border-t border-gray-200 py-3 dark:border-gray-700"
            >
              <div>
                <p className="font-medium">{ticket.label}</p>
                <p className="text-sm text-gray-500">
                  {ticket.when} · Nr. {ticket.number}
                </p>
              </div>
              {ticket.used ? (
                <span className="text-sm font-semibold">Gebruikt</span>
              ) : (
                <a className="btn-primary" href={ticket.url}>
                  Open ticket
                </a>
              )}
            </div>
          ))}
        </section>
      ))}
    </div>
  );
}
