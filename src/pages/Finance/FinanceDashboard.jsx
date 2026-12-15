import { Coins, FileText, Receipt } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import PullToRefreshWrapper from '@/components/PullToRefreshWrapper';
import { financeFees, financeInvoices } from '@/api/pageQueries';
import { useAllInvoicedCaseIds } from '@/hooks/useInvoices';
import { feeKeys } from '@/hooks/useFees';
import { useCurrentSeason, useDisciplineCases } from '@/hooks/useDisciplineCases';
import { formatCurrency } from '@/utils/formatters';
import { useDocumentTitle } from '@/hooks/useDocumentTitle';
import { ContributieOverzicht } from '@/pages/Contributie/ContributieOverzicht';
import { isDoorbelastException, isDoorbelastNVT } from '@/utils/disciplineCases';

function FacturenStatusCard({ byStatus, href }) {
  const statusItems = [
    { key: 'draft', label: 'Concept', count: byStatus.draft || 0 },
    { key: 'overdue', label: 'Achterstallig', count: byStatus.overdue || 0 },
  ].filter((item) => item.count > 0);

  const content = (
    <div className="card p-4">
      <div className="flex items-center justify-between mb-2">
        <p className="text-sm font-medium text-gray-500 dark:text-gray-400">Facturen</p>
        <div className="p-2 bg-cyan-50 dark:bg-gray-700 rounded-lg">
          <Coins className="w-5 h-5 text-electric-cyan dark:text-electric-cyan" />
        </div>
      </div>
      {statusItems.length === 0 ? (
        <p className="text-xs text-gray-400 dark:text-gray-500 text-center py-3">Geen actieve statussen</p>
      ) : (
        <div className="grid grid-cols-2 gap-2">
          {statusItems.map((item) => (
            <div key={item.key} className="text-center">
              <p className="text-xl font-semibold dark:text-gray-50">{item.count}</p>
              <p className="text-xs text-gray-400 dark:text-gray-500">{item.label}</p>
            </div>
          ))}
        </div>
      )}
    </div>
  );

  return href ? <Link to={href}>{content}</Link> : content;
}

function FacturenBedragenCard({ openstaandBedrag, openstaandCount, href }) {
  const content = (
    <div className="card p-4">
      <div className="flex items-center justify-between mb-2">
        <p className="text-sm font-medium text-gray-500 dark:text-gray-400">Factuurbedragen</p>
        <div className="p-2 bg-cyan-50 dark:bg-gray-700 rounded-lg">
          <Receipt className="w-5 h-5 text-electric-cyan dark:text-electric-cyan" />
        </div>
      </div>
      <div className="text-center">
        <p className="text-xl font-semibold dark:text-gray-50">{formatCurrency(openstaandBedrag, 2)}</p>
        <p className="text-xs text-gray-400 dark:text-gray-500">Openstaand ({openstaandCount})</p>
      </div>
    </div>
  );

  return href ? <Link to={href}>{content}</Link> : content;
}

function NikkiStatsCard({ ontvangen, openstaand, href }) {
  const content = (
    <div className="card p-4">
      <div className="flex items-center justify-between mb-2">
        <p className="text-sm font-medium text-gray-500 dark:text-gray-400">Nikki</p>
        <div className="p-2 bg-cyan-50 dark:bg-gray-700 rounded-lg">
          <Coins className="w-5 h-5 text-electric-cyan dark:text-electric-cyan" />
        </div>
      </div>
      <div className="flex items-center justify-between gap-4">
        <div className="text-center flex-1">
          <p className="text-xl font-semibold dark:text-gray-50">{formatCurrency(ontvangen, 2)}</p>
          <p className="text-xs text-gray-400 dark:text-gray-500">Ontvangen</p>
        </div>
        <div className="text-center flex-1 border-l border-gray-200 dark:border-gray-600 pl-4">
          <p className="text-xl font-semibold dark:text-gray-50">{formatCurrency(openstaand, 2)}</p>
          <p className="text-xs text-gray-400 dark:text-gray-500">Nog te ontvangen</p>
        </div>
      </div>
    </div>
  );

  return href ? <Link to={href}>{content}</Link> : content;
}

function NogTeFacturerenCard({ contributieCount, tuchtzakenCount, href }) {
  const content = (
    <div className="card p-4">
      <div className="flex items-center justify-between mb-2">
        <p className="text-sm font-medium text-gray-500 dark:text-gray-400">Nog te factureren</p>
        <div className="p-2 bg-cyan-50 dark:bg-gray-700 rounded-lg">
          <FileText className="w-5 h-5 text-electric-cyan dark:text-electric-cyan" />
        </div>
      </div>
      <div className="flex items-center justify-between gap-4">
        <div className="text-center flex-1">
          <p className="text-xl font-semibold dark:text-gray-50">{contributieCount}</p>
          <p className="text-xs text-gray-400 dark:text-gray-500">Contributie</p>
        </div>
        <div className="text-center flex-1 border-l border-gray-200 dark:border-gray-600 pl-4">
          <p className="text-xl font-semibold dark:text-gray-50">{tuchtzakenCount}</p>
          <p className="text-xs text-gray-400 dark:text-gray-500">Tuchtzaken</p>
        </div>
      </div>
    </div>
  );

  return href ? <Link to={href}>{content}</Link> : content;
}

export default function FinanceDashboard() {
  useDocumentTitle('Financiën');

  const queryClient = useQueryClient();
  const { data: invoiceTotals, error: invoicesError } = useQuery(financeInvoices);
  const { data: feeTotals, error: feesError } = useQuery(financeFees);
  const { data: currentSeason, isLoading: isLoadingSeason } = useCurrentSeason();
  const { data: disciplineCases = [], isLoading: loadingCases } = useDisciplineCases({
    seizoen: currentSeason?.id || null,
    enabled: !isLoadingSeason,
  });
  const { data: invoicedCaseIds = [], isLoading: loadingCaseIds } = useAllInvoicedCaseIds();

  const handleRefresh = async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['invoices'] }),
      queryClient.invalidateQueries({ queryKey: feeKeys.all }),
      queryClient.invalidateQueries({ queryKey: ['discipline-cases'] }),
      queryClient.invalidateQueries({ queryKey: ['invoiced-case-ids'] }),
    ]);
  };

  if (invoicesError || feesError) {
    return (
      <div className="card p-8 text-center">
        <p className="text-red-600 dark:text-red-400">
          Financieel dashboard kon niet worden geladen: {(invoicesError || feesError).message}
        </p>
      </div>
    );
  }

  const invoicedCaseIdSet = new Set(invoicedCaseIds);
  const uninvoicedDisciplineCases = disciplineCases.filter((disciplineCase) => {
    if (invoicedCaseIdSet.has(disciplineCase.id)) return false;
    if (isDoorbelastNVT(disciplineCase.fields || {})) return false;
    if (isDoorbelastException(disciplineCase.fields || {})) return false;
    return true;
  });
  return (
    <PullToRefreshWrapper onRefresh={handleRefresh}>
      <div className="space-y-6">
        {invoiceTotals && feeTotals && !isLoadingSeason && !loadingCases && !loadingCaseIds ? (
          <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <FacturenBedragenCard
              openstaandBedrag={invoiceTotals.amountByStatus.sent + invoiceTotals.amountByStatus.overdue}
              openstaandCount={invoiceTotals.byStatus.sent + invoiceTotals.byStatus.overdue}
              href="/financien/facturen"
            />
            <NogTeFacturerenCard
              contributieCount={feeTotals.uninvoiced}
              tuchtzakenCount={uninvoicedDisciplineCases.length}
              href="/financien/contributie/nog-te-factureren"
            />
            <FacturenStatusCard byStatus={invoiceTotals.byStatus} href="/financien/facturen" />
            {feeTotals.billing_method === 'nikki' && (
              <NikkiStatsCard
                ontvangen={feeTotals.received}
                openstaand={feeTotals.outstanding}
                href="/financien/contributie"
              />
            )}
          </div>
        ) : <p role="status">Bedragen laden…</p>}

        <section className="card">
          <div className="px-4 py-3 border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
            <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">Contributie overzicht</h2>
          </div>
          <div className="p-4">
            <ContributieOverzicht summary={feeTotals?.summary} />
          </div>
        </section>

      </div>
    </PullToRefreshWrapper>
  );
}
