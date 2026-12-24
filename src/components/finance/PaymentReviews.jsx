import { useClosePaymentReviews } from '@/hooks/useInvoices';
import { formatStoredDateTime } from '@/utils/dateFormat';
import { formatCurrency } from '@/utils/formatters';

const reasons = {
  duplicate: 'Deze factuur of termijn was al betaald. Betaal het bedrag zo nodig terug.',
  surplus: 'Er is meer betaald dan er openstond. Betaal het verschil zo nodig terug.',
  amount: 'Het bedrag past niet bij wat er openstaat. Rondo heeft de betaling niet verwerkt.',
};

/** Received payments that Rondo could not match with what was owed. */
export default function PaymentReviews({ invoice, canEdit }) {
  const closeReviews = useClosePaymentReviews();

  return (
    <div role="alert" className="rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-900/20 p-4 text-sm space-y-3 text-gray-800 dark:text-gray-100">
      <h2 className="font-semibold">Ontvangen betaling controleren</h2>
      <ul className="space-y-1">
        {invoice.payment_reviews.map((review, index) => (
          <li key={index}>
            <strong>{formatCurrency(review.amount, 2)}</strong>
            {review.paid_at && ` op ${formatStoredDateTime(review.paid_at, 'd MMMM yyyy')}`}: {reasons[review.reason]}
          </li>
        ))}
      </ul>
      <p>Voor deze factuur worden geen automatische herinneringen en termijnmails verstuurd tot je dit hebt afgehandeld.</p>
      {canEdit && (
        <button type="button" className="btn-secondary" disabled={closeReviews.isPending} onClick={() => closeReviews.mutate(invoice.id)}>
          Markeer als afgehandeld
        </button>
      )}
      {closeReviews.isError && <p className="text-red-700 dark:text-red-300">Opslaan is mislukt. Probeer het opnieuw.</p>}
    </div>
  );
}
