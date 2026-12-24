import { useState, useEffect } from 'react';
import { useParams, Link, useNavigate } from 'react-router-dom';
import { ArrowLeft, Send, CheckCircle, XCircle, RefreshCw, Download, FileText, Receipt, User, UserCheck, CreditCard, ExternalLink, QrCode, Trash2, Pencil, Copy, CalendarClock, Ban } from 'lucide-react';
import { useInvoice, useSendInvoice, useUpdateInvoiceStatus, useResendInvoice, useGenerateInvoicePdf, useRegeneratePaymentLink, useResetPaymentState, useDeleteInvoice, useToggleInstallments, useUpdateMembershipInvoiceDiscount, useAddDraftInvoiceLineItem, useUpdateDraftInvoice, useScheduleInvoice } from '@/hooks/useInvoices';
import { useCreatePaymentLink, useFinanceSettings } from '@/hooks/useFinanceSettings';
import { useCurrentUser } from '@/hooks/useCurrentUser';
import { useDocumentTitle } from '@/hooks/useDocumentTitle';
import { format, formatStoredDateTime, parseYmd } from '@/utils/dateFormat';
import { formatCurrency } from '@/utils/formatters';
import { prmApi } from '@/api/client';
import PaymentReviews from '@/components/finance/PaymentReviews';
import InvoiceDraftForm from '@/components/finance/InvoiceDraftForm';
import CreditSepaExport from '@/components/finance/CreditSepaExport';
import { mapInvoiceToInitialValues } from '@/utils/invoiceFormValues';

// Status badge colors (same as Facturen.jsx)
const statusColors = {
  draft: 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300',
  sent: 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
  paid: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
  overdue: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
  overdue_warning: 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
  cancelled: 'bg-gray-100 text-gray-500 line-through dark:bg-gray-800 dark:text-gray-400',
};

// Status display labels
const statusLabels = {
  draft: 'Concept',
  sent: 'Verstuurd',
  paid: 'Betaald',
  overdue: 'Achterstallig',
  cancelled: 'Vervallen',
};

// Installment status badge colors
const installmentStatusColors = {
  pending: 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300',
  sent: 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
  betaald: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
  overdue: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
};

const installmentStatusLabels = {
  pending: 'Openstaand',
  sent: 'Verstuurd',
  betaald: 'Betaald',
  overdue: 'Achterstallig',
};

// Mollie payment method display labels (Dutch)
const mollieMethodLabels = {
  ideal: 'iDEAL',
  creditcard: 'Creditcard',
  bancontact: 'Bancontact',
  sofort: 'SOFORT',
  banktransfer: 'Bankoverschrijving',
  eps: 'EPS',
  giropay: 'Giropay',
  przelewy24: 'Przelewy24',
  kbc: 'KBC',
  belfius: 'Belfius',
  paypal: 'PayPal',
  applepay: 'Apple Pay',
  in3: 'iDEAL in3',
  klarna: 'Klarna',
  twint: 'TWINT',
};

const getMollieMethodLabel = (method) => mollieMethodLabels[method] || method?.charAt(0).toUpperCase() + method?.slice(1) || 'Onbekend';

/**
 * Get a human-readable label for a payment plan.
 * Uses actual installment_count when available (dynamic plans may have fewer than 8).
 */
function getPlanLabel(plan, installmentCount) {
  if (!plan || plan === 'full') return 'Volledig';
  if (installmentCount) return `${installmentCount} termijnen`;
  if (plan === 'quarterly_3') return '3 termijnen';
  if (plan === 'monthly_8') return '8 termijnen';
  return plan;
}

/**
 * Status badge component
 */
function StatusBadge({ status, reminderCount = 0, scheduledSendDate = null }) {
  let colorKey = status;
  let label = statusLabels[status] || status;

  if (status === 'draft' && scheduledSendDate) {
    return (
      <span className="inline-flex items-center px-2 py-1 rounded-full text-sm font-medium bg-violet-100 text-violet-700 dark:bg-violet-900/30 dark:text-violet-300">
        Ingepland · {format(parseYmd(scheduledSendDate), 'd MMM yyyy')}
      </span>
    );
  }

  if (status === 'overdue' && reminderCount > 0) {
    if (reminderCount >= 2) {
      label = '2e herinnering';
      colorKey = 'overdue'; // red
    } else {
      label = '1e herinnering';
      colorKey = 'overdue_warning'; // amber/warning
    }
  }

  return (
    <span className={`inline-flex items-center px-2 py-1 rounded-full text-sm font-medium ${statusColors[colorKey] || statusColors.draft}`}>
      {label}
    </span>
  );
}

/**
 * Installment status badge component
 */
function InstallmentStatusBadge({ status }) {
  return (
    <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium ${installmentStatusColors[status] || installmentStatusColors.pending}`}>
      {installmentStatusLabels[status] || status}
    </span>
  );
}

function getCurrentFamilyDiscountPercent(invoice) {
  const discountLine = invoice?.line_items?.find((item) => /^Gezinskorting\s*\(([\d.,]+)%\)/i.test(item?.description || ''));
  if (!discountLine?.description) return 0;
  const match = discountLine.description.match(/^Gezinskorting\s*\(([\d.,]+)%\)/i);
  if (!match) return 0;
  const parsed = Number.parseFloat(match[1].replace(',', '.'));
  if (!Number.isFinite(parsed)) return 0;
  return Math.max(0, Math.min(100, parsed));
}

function getCurrentEntryDiscountPercent(invoice) {
  const discountLine = invoice?.line_items?.find((item) => /^Instapkorting\s*\(([\d.,]+)%\)/i.test(item?.description || ''));
  if (!discountLine?.description) return 0;
  const match = discountLine.description.match(/^Instapkorting\s*\(([\d.,]+)%\)/i);
  if (!match) return 0;
  const parsed = Number.parseFloat(match[1].replace(',', '.'));
  if (!Number.isFinite(parsed)) return 0;
  return Math.max(0, Math.min(100, parsed));
}

function getMembershipDiscountBlockReason(invoice) {
  if (invoice?.membership_discount_adjustment_block_reason) {
    return invoice.membership_discount_adjustment_block_reason;
  }
  const installments = Array.isArray(invoice?.installments) ? invoice.installments : [];
  if (installments.some((installment) => installment?.status === 'betaald')) {
    return 'Kortingen kunnen niet via dit formulier worden aangepast omdat al een termijn is betaald.';
  }
  return '';
}

function normalizeAttentionValue(value) {
  return String(value || '').replace(/^\s*(t\.?\s*a\.?\s*v\.?:?\s*)/i, '').trim();
}

function getDisplayCustomFields(customFields = []) {
  if (!Array.isArray(customFields)) return [];
  return customFields
    .map((field) => {
      const label = String(field?.label || '').trim();
      const text = String(field?.text || '').trim();
      if (!label && !text) return null;
      return {
        label,
        text: /^ter attentie van$/i.test(label) ? normalizeAttentionValue(text) : text,
      };
    })
    .filter(Boolean);
}

export default function FactuurDetail() {
  const { id } = useParams();
  const navigate = useNavigate();
  const { data: invoice, isLoading, error } = useInvoice(id);
  const sendInvoice = useSendInvoice();
  const updateInvoiceStatus = useUpdateInvoiceStatus();
  const resendInvoice = useResendInvoice();
  const generatePdf = useGenerateInvoicePdf();
  const createPaymentLink = useCreatePaymentLink();
  const regeneratePaymentLink = useRegeneratePaymentLink();
  const resetPaymentState = useResetPaymentState();
  const deleteInvoice = useDeleteInvoice();
  const toggleInstallments = useToggleInstallments();
  const updateMembershipDiscount = useUpdateMembershipInvoiceDiscount();
  const addDraftLineItem = useAddDraftInvoiceLineItem();
  const updateDraftInvoice = useUpdateDraftInvoice();
  const { data: currentUser } = useCurrentUser();
  const canEditFinancieel = currentUser?.can_edit_financieel ?? false;
  const { data: financeSettings } = useFinanceSettings({ enabled: canEditFinancieel });
  const [successMessage, setSuccessMessage] = useState('');
  const [errorMessage, setErrorMessage] = useState('');

  const [isEditingDraft, setIsEditingDraft] = useState(false);
  const [familyDiscountPercentInput, setFamilyDiscountPercentInput] = useState('');
  const [entryDiscountPercentInput, setEntryDiscountPercentInput] = useState('');
  const [draftAdjustmentDescription, setDraftAdjustmentDescription] = useState('Correctie');
  const [draftAdjustmentAmount, setDraftAdjustmentAmount] = useState('');
  const scheduleInvoice = useScheduleInvoice();
  const [scheduleDateInput, setScheduleDateInput] = useState('');
  const displayCustomFields = getDisplayCustomFields(invoice?.custom_fields);
  const customerAttention = normalizeAttentionValue(invoice?.customer_attention);
  const membershipDiscountBlockReason = getMembershipDiscountBlockReason(invoice);

  const isTestMode = (() => {
    if (!financeSettings) return false;
    const provider = financeSettings.active_payment_provider;
    if (provider === 'mollie') {
      const matchingAccount = (financeSettings.mollie_accounts || []).find((account) => account.id === invoice?.payment_account?.id);
      return matchingAccount?.environment === 'test';
    }
    if (provider === 'rabobank') return financeSettings.rabobank_environment === 'sandbox';
    return false;
  })();

  useDocumentTitle(invoice?.invoice_number || 'Factuur');

  // Auto-hide success message after 3 seconds
  useEffect(() => {
    if (successMessage) {
      const timer = setTimeout(() => setSuccessMessage(''), 3000);
      return () => clearTimeout(timer);
    }
  }, [successMessage]);

  // Clear error on invoice change
  useEffect(() => {
    setErrorMessage('');
  }, [invoice]);

  useEffect(() => {
    if (!invoice) return;
    setFamilyDiscountPercentInput(String(getCurrentFamilyDiscountPercent(invoice)));
    setEntryDiscountPercentInput(String(getCurrentEntryDiscountPercent(invoice)));
  }, [invoice]);

  useEffect(() => {
    if (invoice?.status !== 'draft') {
      setIsEditingDraft(false);
    }
  }, [invoice?.status]);

  // Seed the schedule date input from the invoice's stored schedule (Ymd -> Y-m-d).
  useEffect(() => {
    const value = invoice?.scheduled_send_date || '';
    setScheduleDateInput(/^\d{8}$/.test(value) ? `${value.slice(0, 4)}-${value.slice(4, 6)}-${value.slice(6, 8)}` : '');
  }, [invoice?.scheduled_send_date]);

  const todayInputValue = (() => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  })();

  const handleSchedule = async () => {
    if (!scheduleDateInput) return;
    setErrorMessage('');
    try {
      await scheduleInvoice.mutateAsync({ id: invoice.id, scheduledSendDate: scheduleDateInput.replaceAll('-', '') });
      setSuccessMessage('Factuur ingepland om automatisch te versturen.');
    } catch (err) {
      setErrorMessage(err?.response?.data?.message || 'Inplannen is mislukt.');
    }
  };

  const handleClearSchedule = async () => {
    setErrorMessage('');
    try {
      await scheduleInvoice.mutateAsync({ id: invoice.id, scheduledSendDate: '' });
      setSuccessMessage('Inplanning geannuleerd.');
    } catch (err) {
      setErrorMessage(err?.response?.data?.message || 'Annuleren is mislukt.');
    }
  };

  const handleSend = async () => {
    if (!window.confirm('Weet je zeker dat je deze factuur wilt versturen?')) {
      return;
    }
    setErrorMessage('');
    try {
      await sendInvoice.mutateAsync(id);
      setSuccessMessage('Factuur succesvol verstuurd!');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het versturen.');
    }
  };

  const handleMarkPaid = async ({ fromDraft = false } = {}) => {
    const confirmationMessage = fromDraft
      ? 'Weet je zeker dat je deze conceptfactuur direct als betaald wilt markeren zonder te versturen?'
      : 'Weet je zeker dat je deze factuur als betaald wilt markeren?';
    if (!window.confirm(confirmationMessage)) {
      return;
    }
    setErrorMessage('');
    try {
      await updateInvoiceStatus.mutateAsync({ id, status: 'paid' });
      setSuccessMessage(fromDraft
        ? 'Conceptfactuur gemarkeerd als betaald zonder te versturen.'
        : 'Factuur gemarkeerd als betaald!');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het markeren als betaald.');
    }
  };

  const handleMarkUnpaid = async () => {
    if (!window.confirm('Weet je zeker dat je deze factuur als onbetaald wilt markeren? De status wordt teruggezet naar "Verstuurd".')) {
      return;
    }
    setErrorMessage('');
    try {
      await updateInvoiceStatus.mutateAsync({ id, status: 'sent' });
      setSuccessMessage('Factuur gemarkeerd als onbetaald.');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het markeren als onbetaald.');
    }
  };

  const handleMarkCancelled = async () => {
    if (!window.confirm('Weet je zeker dat je deze factuur wilt laten vervallen? De factuur hoeft dan niet meer betaald te worden en bestaande betaallinks worden gedeactiveerd.')) {
      return;
    }
    setErrorMessage('');
    try {
      await updateInvoiceStatus.mutateAsync({ id, status: 'cancelled' });
      setSuccessMessage('Factuur gemarkeerd als vervallen.');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het laten vervallen van de factuur.');
    }
  };

  const handleReactivate = async () => {
    if (!window.confirm('Weet je zeker dat je deze vervallen factuur wilt heractiveren? De status wordt teruggezet naar "Verstuurd". Maak daarna zo nodig een nieuwe betaallink aan.')) {
      return;
    }
    setErrorMessage('');
    try {
      await updateInvoiceStatus.mutateAsync({ id, status: 'sent' });
      setSuccessMessage('Factuur geheractiveerd.');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het heractiveren van de factuur.');
    }
  };

  const handleResend = async () => {
    if (!window.confirm('Weet je zeker dat je deze factuur opnieuw wilt versturen?')) {
      return;
    }
    setErrorMessage('');
    try {
      await resendInvoice.mutateAsync(id);
      setSuccessMessage('Factuur opnieuw verstuurd!');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het opnieuw versturen.');
    }
  };

  const handleDownloadPdf = () => {
    if (invoice?.pdf_path) {
      window.open(prmApi.getInvoicePdfUrl(id), '_blank');
    }
  };

  const handleGeneratePdf = async () => {
    setErrorMessage('');
    try {
      await generatePdf.mutateAsync(id);
      setSuccessMessage('PDF succesvol gegenereerd!');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het genereren van de PDF.');
    }
  };

  const handleRegeneratePdf = async () => {
    if (!window.confirm('Weet je zeker dat je de PDF opnieuw wilt genereren? Dit overschrijft de bestaande PDF.')) {
      return;
    }
    setErrorMessage('');
    try {
      await generatePdf.mutateAsync(id);
      setSuccessMessage('PDF opnieuw gegenereerd!');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het opnieuw genereren van de PDF.');
    }
  };

  const handleCreatePaymentLink = async () => {
    setErrorMessage('');
    try {
      await createPaymentLink.mutateAsync(id);
      setSuccessMessage('Betaallink succesvol aangemaakt!');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het aanmaken van de betaallink.');
    }
  };

  const handleRegeneratePaymentLink = async () => {
    if (!window.confirm('Weet je zeker dat je een nieuwe betaallink wilt aanmaken? De bestaande link wordt vervangen.')) {
      return;
    }
    setErrorMessage('');
    try {
      await regeneratePaymentLink.mutateAsync(id);
      setSuccessMessage('Betaallink opnieuw aangemaakt!');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het opnieuw aanmaken van de betaallink.');
    }
  };

  const handleResetPaymentState = async () => {
    if (!window.confirm('Weet je zeker dat je de factuur wilt resetten? Dit wist de betaallink, factuur-PDF, en betaalstatus (alleen in testmodus).')) {
      return;
    }
    setErrorMessage('');
    try {
      await resetPaymentState.mutateAsync(id);
      setSuccessMessage('Betaalstatus gereset!');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het resetten van de betaalstatus.');
    }
  };

  const handleDelete = async () => {
    if (!window.confirm('Weet je zeker dat je deze conceptfactuur wilt verwijderen? Dit kan niet ongedaan worden gemaakt.')) {
      return;
    }
    setErrorMessage('');
    try {
      await deleteInvoice.mutateAsync(id);
      navigate('/financien/facturen');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het verwijderen van de factuur.');
    }
  };

  const handleAddDraftLineItem = async () => {
    const description = draftAdjustmentDescription.trim();
    const parsedAmount = Number.parseFloat(String(draftAdjustmentAmount).replace(',', '.'));

    if (!description) {
      setErrorMessage('Vul een omschrijving in voor de correctieregel.');
      return;
    }
    if (!Number.isFinite(parsedAmount) || Math.abs(parsedAmount) < 0.01) {
      setErrorMessage('Vul een geldig bedrag in (groter dan 0, positief of negatief).');
      return;
    }

    setErrorMessage('');
    try {
      await addDraftLineItem.mutateAsync({
        id,
        description,
        amount: parsedAmount,
      });
      setDraftAdjustmentAmount('');
      setSuccessMessage('Correctieregel toegevoegd. Totaalbedrag is bijgewerkt.');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het toevoegen van de correctieregel.');
    }
  };

  const handleUpdateMembershipDiscount = async () => {
    const parsedFamily = Number.parseFloat(String(familyDiscountPercentInput).replace(',', '.'));
    const parsedEntry = Number.parseFloat(String(entryDiscountPercentInput).replace(',', '.'));
    if (!Number.isFinite(parsedFamily) || parsedFamily < 0 || parsedFamily > 100 || !Number.isFinite(parsedEntry) || parsedEntry < 0 || parsedEntry > 100) {
      setErrorMessage('Vul geldige kortingspercentages in tussen 0 en 100.');
      return;
    }
    if (!window.confirm(`Weet je zeker dat je de gezinskorting (${parsedFamily}%) en instapkorting (${parsedEntry}%) wilt aanpassen?`)) {
      return;
    }
    setErrorMessage('');
    try {
      const updated = await updateMembershipDiscount.mutateAsync({
        id,
        familyDiscountPercent: parsedFamily,
        entryDiscountPercent: parsedEntry,
      });
      setFamilyDiscountPercentInput(String(getCurrentFamilyDiscountPercent(updated)));
      setEntryDiscountPercentInput(String(getCurrentEntryDiscountPercent(updated)));
      setSuccessMessage('Kortingen aangepast. Genereer de PDF opnieuw als je die wilt delen.');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het aanpassen van de kortingen.');
    }
  };

  const handleUpdateDraft = async (payload) => {
    setErrorMessage('');
    try {
      await updateDraftInvoice.mutateAsync({ id, data: payload });
      setIsEditingDraft(false);
      setSuccessMessage('Conceptfactuur bijgewerkt.');
    } catch (err) {
      setErrorMessage(err.response?.data?.message || 'Er is een fout opgetreden bij het bijwerken van de conceptfactuur.');
    }
  };

  const isPending = sendInvoice.isPending || updateInvoiceStatus.isPending || resendInvoice.isPending || generatePdf.isPending || createPaymentLink.isPending || regeneratePaymentLink.isPending || resetPaymentState.isPending || deleteInvoice.isPending || updateMembershipDiscount.isPending || addDraftLineItem.isPending || updateDraftInvoice.isPending || scheduleInvoice.isPending;

  if (isLoading) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-electric-cyan dark:border-electric-cyan"></div>
      </div>
    );
  }

  if (error) {
    return (
      <div className="card p-8 text-center">
        <p className="text-red-600 dark:text-red-400">
          Failed to load invoice: {error.message}
        </p>
        <Link to="/financien/facturen" className="text-electric-cyan dark:text-electric-cyan hover:underline mt-4 inline-block">
          Terug naar facturen
        </Link>
      </div>
    );
  }

  if (!invoice) {
    return (
      <div className="card p-8 text-center">
        <p className="text-gray-500 dark:text-gray-400">Factuur niet gevonden.</p>
        <Link to="/financien/facturen" className="text-electric-cyan dark:text-electric-cyan hover:underline mt-4 inline-block">
          Terug naar facturen
        </Link>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {/* Back link */}
      <Link
        to="/financien/facturen"
        className="inline-flex items-center text-sm text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200"
      >
        <ArrowLeft className="w-4 h-4 mr-1" />
        Terug naar facturen
      </Link>

      {/* Success message */}
      {successMessage && (
        <div className="rounded-lg border border-green-200 dark:border-green-800 bg-green-50 dark:bg-green-900/20 p-4">
          <p className="text-green-700 dark:text-green-400">{successMessage}</p>
        </div>
      )}

      {/* Error message */}
      {errorMessage && (
        <div className="rounded-lg border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 p-4">
          <p className="text-red-700 dark:text-red-400">{errorMessage}</p>
        </div>
      )}

      {/* Header */}
      <div className="card p-6">
        <div className="flex items-start justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold text-brand-gradient mb-2">
              {invoice.invoice_number}{invoice.invoice_kind === 'credit' ? ' · Credit' : ''}
            </h1>
            <div className="flex flex-wrap items-center gap-2">
              {invoice.status === 'draft' && !invoice.credit_calculation && canEditFinancieel && (
                <button
                  onClick={() => {
                    setIsEditingDraft((current) => !current);
                    setErrorMessage('');
                  }}
                  disabled={isPending && !isEditingDraft}
                  className="btn-tertiary gap-2"
                >
                  <Pencil className="w-4 h-4" />
                  {isEditingDraft ? 'Sluit bewerken' : 'Bewerk concept'}
                </button>
              )}
              {canEditFinancieel && invoice.invoice_type === 'membership' && invoice.invoice_kind !== 'credit' && invoice.person?.id && invoice.season && <Link to={`/financien/facturen/nieuw?injuryPerson=${invoice.person.id}&season=${invoice.season}`} className="btn-tertiary gap-2">Creditnota bij blessure</Link>}
              {canEditFinancieel && invoice.invoice_kind !== 'credit' && ['sent', 'paid', 'overdue'].includes(invoice.status) && (
                <Link to={`/financien/facturen/nieuw?creditFrom=${invoice.id}`} className="btn-tertiary gap-2"><Receipt className="w-4 h-4" />Creditnota maken</Link>
              )}
              {canEditFinancieel && (
                <button
                  onClick={() => navigate(`/financien/facturen/nieuw?copyFrom=${invoice.id}`)}
                  className="btn-tertiary gap-2"
                >
                  <Copy className="w-4 h-4" />
                  Kopiëren naar nieuwe factuur
                </button>
              )}
            </div>
          </div>
          <StatusBadge status={invoice.status} reminderCount={invoice.reminder_count || 0} scheduledSendDate={invoice.scheduled_send_date} />
        </div>
      </div>

      {invoice.payment_reviews?.length > 0 && <PaymentReviews invoice={invoice} canEdit={canEditFinancieel} />}

      {invoice.invoice_kind === 'credit' && canEditFinancieel && (
        <CreditSepaExport key={invoice.id} invoice={invoice} />
      )}

      {invoice.status === 'draft' && isEditingDraft && (
        <InvoiceDraftForm
          invoiceType={invoice.invoice_type || 'manual'}
          formKey={`draft-${invoice.id}`}
          initialValues={mapInvoiceToInitialValues(invoice)}
          onSubmit={handleUpdateDraft}
          submitLabel="Wijzigingen opslaan"
          isSubmitting={updateDraftInvoice.isPending}
          error={errorMessage}
          onCancel={() => {
            setIsEditingDraft(false);
            setErrorMessage('');
          }}
          cancelLabel="Sluiten"
          heading="Conceptfactuur bewerken"
          description="Alle ingevulde velden van deze conceptfactuur kunnen hier worden aangepast."
        />
      )}

      {invoice.credit_calculation && <div className="card p-5 text-sm space-y-2">
        <h2 className="font-semibold">Onderbouwing creditnota</h2>
        {invoice.credit_source_invoice_id > 0 && <p>Oorspronkelijke factuur: <Link className="underline text-cyan-800 dark:text-cyan-200" to={`/financien/facturen/${invoice.credit_source_invoice_id}`}>{invoice.credit_calculation.source_invoice_number}</Link></p>}
        <p>{invoice.credit_calculation.reason}</p>
        {invoice.credit_calculation.mode === 'injury' && <>
          <p>Uitval: {invoice.credit_calculation.injury_start} t/m {invoice.credit_calculation.injury_end} ({invoice.credit_calculation.injury_days} dagen).</p>
          <p>{formatCurrency(invoice.credit_calculation.paid_contribution, 2)} × {invoice.credit_calculation.percentage}% − {formatCurrency(invoice.credit_calculation.costs, 2)} kosten = {formatCurrency(invoice.credit_calculation.amount, 2)} credit.</p>
        </>}
        <p>Een eventuele terugbetaling voer je apart uit.</p>
        {invoice.status === 'draft' && <p className="text-gray-600 dark:text-gray-300">Berekening wijzigen? Verwijder dit concept en maak een nieuwe creditnota.</p>}
      </div>}
      {invoice.linked_credits?.length > 0 && <div className="card p-5 text-sm space-y-3">
        <h2 className="font-semibold">Gekoppelde creditnota’s</h2>
        {invoice.linked_credits.map(credit => <Link key={credit.id} className="flex flex-wrap justify-between gap-2 text-cyan-800 dark:text-cyan-200 underline" to={`/financien/facturen/${credit.id}`}><span>{credit.invoice_number} · {statusLabels[credit.status]}</span><span>{formatCurrency(credit.total_amount, 2)}</span></Link>)}
      </div>}

      {/* Info cards - two column layout */}
      <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
        {/* Left card: Factuurgegevens */}
        <div className="card p-6">
          <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4 flex items-center gap-2">
            <Receipt className="w-5 h-5" />
            Factuurgegevens
          </h2>
          <div className="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
            <div className="space-y-3 sm:flex-1">
              <div>
                <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Factuurnummer</h3>
                <p className="text-gray-700 dark:text-gray-300">{invoice.invoice_number}</p>
              </div>
              <div>
                <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Status</h3>
                <div className="mt-1">
                  <StatusBadge status={invoice.status} reminderCount={invoice.reminder_count || 0} scheduledSendDate={invoice.scheduled_send_date} />
                </div>
              </div>
              <div>
                <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Aangemaakt</h3>
                <p className="text-gray-700 dark:text-gray-300">
                  {format(new Date(invoice.created), 'd MMM yyyy')}
                </p>
              </div>
              {invoice.sent_date && (
                <div>
                  <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Verstuurd</h3>
                  <p className="text-gray-700 dark:text-gray-300">
                    {format(parseYmd(invoice.sent_date), 'd MMM yyyy')}
                  </p>
                </div>
              )}
              {invoice.sent_by?.name && (
                <div>
                  <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Verstuurd door</h3>
                  <p className="text-gray-700 dark:text-gray-300">{invoice.sent_by.name}</p>
                </div>
              )}
              {invoice.due_date && (
                <div>
                  <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Vervaldatum</h3>
                  <p className="text-gray-700 dark:text-gray-300">
                    {format(parseYmd(invoice.due_date), 'd MMM yyyy')}
                  </p>
                </div>
              )}
              {invoice.paid_at && (
                <div>
                  <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Betaald op</h3>
                  <p className="text-gray-700 dark:text-gray-300">
                    {formatStoredDateTime(invoice.paid_at, 'd MMM yyyy HH:mm', '-')}
                  </p>
                </div>
              )}
              {displayCustomFields.map((field, index) => (
                <div key={`${field.label}-${index}`}>
                  <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">{field.label || `Extra veld ${index + 1}`}</h3>
                  <p className="text-gray-700 dark:text-gray-300 whitespace-pre-line">{field.text || '-'}</p>
                </div>
              ))}
              {invoice.installment_plan && (
                <div>
                  <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Betaalplan</h3>
                  <p className="text-gray-700 dark:text-gray-300">
                    {getPlanLabel(invoice.installment_plan, invoice.installment_count)}
                  </p>
                </div>
              )}
              {invoice.payment_account?.iban && (
                <div>
                  <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Bankrekening</h3>
                  <p className="text-gray-700 dark:text-gray-300">{invoice.payment_account.iban}</p>
                  {invoice.payment_account.internal_name && (
                    <p className="text-sm text-gray-500 dark:text-gray-400">{invoice.payment_account.internal_name}</p>
                  )}
                  {invoice.payment_account.account_holder && (
                    <p className="text-sm text-gray-500 dark:text-gray-400">t.n.v. {invoice.payment_account.account_holder}</p>
                  )}
                </div>
              )}
              {invoice.status !== 'paid' && invoice.payment_link && (
                <div>
                  <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400 mb-1">Betaallink</h3>
                  <a
                    href={invoice.payment_link}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="text-electric-cyan dark:text-electric-cyan hover:underline text-sm inline-flex items-center gap-1"
                  >
                    <ExternalLink className="w-3 h-3" />
                    Open betaallink
                  </a>
                </div>
              )}
            </div>
            {invoice.qr_code_path && (
              <div className="sm:shrink-0">
                <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400 mb-1 flex items-center gap-1">
                  <QrCode className="w-3.5 h-3.5" />
                  QR Code
                </h3>
                <img
                  src={prmApi.getInvoiceQrUrl(id)}
                  alt="Betaal QR code"
                  className="w-40 h-40 rounded border border-gray-200 dark:border-gray-700"
                />
              </div>
            )}
          </div>
        </div>

        {/* Right card: Lid */}
        <div className="card p-6">
          <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4 flex items-center gap-2">
            <User className="w-5 h-5" />
            Klant
          </h2>
          <div className="space-y-3">
            <div>
              <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Naam</h3>
              {invoice.person?.id ? (
                <Link
                  to={`/people/${invoice.person.id}${invoice.season ? `?financeSeason=${invoice.season}` : ''}`}
                  className="text-electric-cyan dark:text-electric-cyan hover:underline"
                >
                  {invoice.person.name}
                </Link>
              ) : (
                <p className="text-gray-700 dark:text-gray-300">{invoice.person?.name || invoice.customer_name || '-'}</p>
              )}
            </div>
            {invoice.person?.contact_name && (
              <div>
                <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Contactpersoon</h3>
                <p className="text-gray-700 dark:text-gray-300">{invoice.person.contact_name}</p>
              </div>
            )}
            {customerAttention && (
              <div>
                <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Ter attentie van</h3>
                <p className="text-gray-700 dark:text-gray-300">{customerAttention}</p>
              </div>
            )}
            {invoice.customer_email && (
              <div>
                <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Factuur e-mail</h3>
                <p className="text-gray-700 dark:text-gray-300">{invoice.customer_email}</p>
              </div>
            )}
            {invoice.customer_cc_email && (
              <div>
                <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">CC</h3>
                <p className="text-gray-700 dark:text-gray-300">{invoice.customer_cc_email}</p>
              </div>
            )}
            {invoice.person?.email && (
              <div>
                <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Email</h3>
                <p className="text-gray-700 dark:text-gray-300">{invoice.person.email}</p>
              </div>
            )}
            {invoice.customer_address && (
              <div>
                <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Adres</h3>
                <p className="text-gray-700 dark:text-gray-300 whitespace-pre-line">{invoice.customer_address}</p>
              </div>
            )}
            <div className="pt-3 mt-3 border-t border-gray-100 dark:border-gray-700">
              <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400 mb-1">Totaalbedrag</h3>
              <p className="text-2xl font-bold text-gray-900 dark:text-gray-100">
                {formatCurrency(invoice.total_amount, 2)}
              </p>
            </div>
          </div>
        </div>
      </div>

      {/* Line items table */}
      <div className="card p-6">
        <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Regels</h2>
        <div
          className="overflow-x-auto"
          data-horizontal-scroll="true"
        >
          <table className="w-full">
            <thead className="border-b border-gray-200 dark:border-gray-700">
              <tr>
                <th className="px-4 py-3 text-left text-sm font-medium text-gray-500 dark:text-gray-400">
                  Omschrijving
                </th>
                <th className="px-4 py-3 text-right text-sm font-medium text-gray-500 dark:text-gray-400">
                  Bedrag
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
              {invoice.line_items?.map((item, index) => (
                <tr key={index}>
                  <td className="px-4 py-3">
                    <div className="text-gray-900 dark:text-gray-100">{item.description}</div>
                    {item.discipline_case && (
                      <div className="text-sm text-gray-500 dark:text-gray-400 mt-1">
                        Dossier: {item.discipline_case.dossier_id}
                        {item.discipline_case.match_description && (
                          <> • {item.discipline_case.match_description}</>
                        )}
                        {item.discipline_case.sanction && (
                          <> • {item.discipline_case.sanction}</>
                        )}
                      </div>
                    )}
                  </td>
                  <td className="px-4 py-3 text-right text-gray-900 dark:text-gray-100">
                    {formatCurrency(item.amount, 2)}
                  </td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t-2 border-gray-300 dark:border-gray-600">
              <tr>
                <td className="px-4 py-3 text-right font-bold text-gray-900 dark:text-gray-100">
                  Totaal
                </td>
                <td className="px-4 py-3 text-right font-bold text-gray-900 dark:text-gray-100">
                  {formatCurrency(invoice.total_amount, 2)}
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
        {invoice.status === 'draft' && !invoice.credit_calculation && !isEditingDraft && canEditFinancieel && (
          <div className="mt-5 pt-4 border-t border-gray-100 dark:border-gray-700">
            <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100 mb-3">Extra regel toevoegen</h3>
            <div className="grid grid-cols-1 md:grid-cols-12 gap-3">
              <input
                type="text"
                className="input md:col-span-8"
                placeholder="Omschrijving (bijv. Correctie of Korting)"
                value={draftAdjustmentDescription}
                onChange={(e) => setDraftAdjustmentDescription(e.target.value)}
                disabled={addDraftLineItem.isPending}
              />
              <input
                type="number"
                step="0.01"
                className="input md:col-span-2"
                placeholder="+/- bedrag"
                value={draftAdjustmentAmount}
                onChange={(e) => setDraftAdjustmentAmount(e.target.value)}
                disabled={addDraftLineItem.isPending}
              />
              <button
                type="button"
                onClick={handleAddDraftLineItem}
                className="btn-tertiary md:col-span-2"
                disabled={addDraftLineItem.isPending}
              >
                {addDraftLineItem.isPending ? 'Toevoegen...' : 'Voeg regel toe'}
              </button>
            </div>
            <p className="text-xs text-gray-500 dark:text-gray-400 mt-2">
              Gebruik een positief bedrag voor opslag en een negatief bedrag voor korting.
            </p>
          </div>
        )}
      </div>

      {/* Installment timeline */}
      {invoice.installments && invoice.installments.length > 0 && (
        <div className="card p-6">
          <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">
            Termijnen ({getPlanLabel(invoice.installment_plan, invoice.installment_count)})
          </h2>
          <div
            className="overflow-x-auto"
            data-horizontal-scroll="true"
          >
            <table className="w-full">
              <thead className="border-b border-gray-200 dark:border-gray-700">
                <tr>
                  <th className="px-4 py-3 text-left text-sm font-medium text-gray-500 dark:text-gray-400">Termijn</th>
                  <th className="px-4 py-3 text-left text-sm font-medium text-gray-500 dark:text-gray-400">Vervaldatum</th>
                  <th className="px-4 py-3 text-right text-sm font-medium text-gray-500 dark:text-gray-400">Bedrag</th>
                  <th className="px-4 py-3 text-left text-sm font-medium text-gray-500 dark:text-gray-400">Status</th>
                  <th className="px-4 py-3 text-left text-sm font-medium text-gray-500 dark:text-gray-400">Betaald op</th>
                  <th className="px-4 py-3 text-left text-sm font-medium text-gray-500 dark:text-gray-400">Methode</th>
                  <th className="px-4 py-3 text-left text-sm font-medium text-gray-500 dark:text-gray-400"></th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                {invoice.installments.map((inst) => (
                  <tr key={inst.number}>
                    <td className="px-4 py-3 text-gray-900 dark:text-gray-100">{inst.number}</td>
                    <td className="px-4 py-3 text-gray-700 dark:text-gray-300">
                      {inst.due_date ? format(parseYmd(inst.due_date), 'd MMM yyyy') : '-'}
                    </td>
                    <td className="px-4 py-3 text-right text-gray-900 dark:text-gray-100">
                      {formatCurrency(inst.amount, 2)}
                    </td>
                    <td className="px-4 py-3">
                      <InstallmentStatusBadge status={inst.status} />
                    </td>
                    <td className="px-4 py-3 text-gray-700 dark:text-gray-300">
                      {formatStoredDateTime(inst.paid_at, 'd MMM yyyy HH:mm', '-')}
                    </td>
                    <td className="px-4 py-3 text-gray-700 dark:text-gray-300">
                      {inst.mollie_method ? getMollieMethodLabel(inst.mollie_method) : '-'}
                    </td>
                    <td className="px-4 py-3">
                      {inst.mollie_dashboard_url ? (
                        <a
                          href={inst.mollie_dashboard_url}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="text-electric-cyan dark:text-electric-cyan hover:text-cyan-600 dark:hover:text-cyan-300"
                          title="Bekijk in Mollie"
                        >
                          <ExternalLink className="w-4 h-4" />
                        </a>
                      ) : '-'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Betaalgegevens (payment details) - for Mollie-paid or manually-paid invoices */}
      {(invoice.mollie_payment_method || invoice.manually_marked_paid_at) && (
        <div className="card p-6">
          <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4 flex items-center gap-2">
            <CreditCard className="w-5 h-5" />
            Betaalgegevens
          </h2>
          <div className="space-y-3">
            {invoice.mollie_payment_method && (
              <>
                <div>
                  <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Betaalmethode</h3>
                  <p className="text-gray-700 dark:text-gray-300">{getMollieMethodLabel(invoice.mollie_payment_method)}</p>
                </div>
                {invoice.mollie_consumer_name && (
                  <div>
                    <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Naam betaler</h3>
                    <p className="text-gray-700 dark:text-gray-300">{invoice.mollie_consumer_name}</p>
                  </div>
                )}
                {invoice.mollie_consumer_account && (
                  <div>
                    <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">IBAN betaler</h3>
                    <p className="text-gray-700 dark:text-gray-300">{invoice.mollie_consumer_account}</p>
                  </div>
                )}
                {invoice.mollie_dashboard_url && (
                  <div>
                    <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Mollie</h3>
                    <a
                      href={invoice.mollie_dashboard_url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="text-electric-cyan dark:text-electric-cyan hover:underline text-sm inline-flex items-center gap-1"
                    >
                      <ExternalLink className="w-3 h-3" />
                      Bekijk in Mollie
                    </a>
                  </div>
                )}
              </>
            )}
            {!invoice.mollie_payment_method && invoice.manually_marked_paid_at && (
              <>
                <div>
                  <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Status</h3>
                  <p className="text-gray-700 dark:text-gray-300 flex items-center gap-1.5">
                    <UserCheck className="w-4 h-4 text-green-600 dark:text-green-400" />
                    Handmatig gemarkeerd als betaald
                  </p>
                </div>
                <div>
                  <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Gemarkeerd door</h3>
                  <p className="text-gray-700 dark:text-gray-300">
                    {invoice.manually_marked_paid_by?.name || 'Onbekend'}
                  </p>
                </div>
              </>
            )}
          </div>
        </div>
      )}

      {/* Vervallen (cancelled) info */}
      {invoice.status === 'cancelled' && invoice.cancelled_at && (
        <div className="card p-6">
          <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4 flex items-center gap-2">
            <Ban className="w-5 h-5" />
            Vervallen
          </h2>
          <div className="space-y-3">
            <p className="text-sm text-gray-600 dark:text-gray-400">
              Deze factuur is vervallen en hoeft niet meer betaald te worden. Betaallinks zijn gedeactiveerd.
            </p>
            <div>
              <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Vervallen op</h3>
              <p className="text-gray-700 dark:text-gray-300">
                {format(new Date(invoice.cancelled_at), 'd MMM yyyy HH:mm')}
              </p>
            </div>
            <div>
              <h3 className="text-sm font-medium text-gray-500 dark:text-gray-400">Vervallen door</h3>
              <p className="text-gray-700 dark:text-gray-300">
                {invoice.cancelled_by?.name || 'Onbekend'}
              </p>
            </div>
          </div>
        </div>
      )}

      {/* Read-only finance users get the PDF and nothing else. */}
      {!canEditFinancieel && invoice.pdf_path && (
        <div className="card p-6">
          <button onClick={handleDownloadPdf} className="btn-tertiary gap-2">
            <Download className="w-4 h-4" />
            Download PDF
          </button>
        </div>
      )}

      {/* Action buttons */}
      {canEditFinancieel && (
      <div className="card p-6">
        <div className="flex flex-wrap gap-3">
          {/* Draft status actions */}
          {invoice.status === 'draft' && (
            <>
              {invoice.invoice_type === 'membership' && (
                <div className="w-full mb-2">
                  <label className="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400 cursor-pointer select-none">
                    <input
                      type="checkbox"
                      checked={!!invoice.disable_installments}
                      disabled={toggleInstallments.isPending}
                      onChange={(e) => toggleInstallments.mutate({ id: invoice.id, disabled: e.target.checked })}
                      className="rounded border-gray-300 text-cyan-600 focus:ring-cyan-500"
                    />
                    Termijnbetaling uitschakelen
                  </label>
                </div>
              )}
              <button
                onClick={handleSend}
                disabled={isPending || invoice.scheduled_send_pending}
                className="btn-primary gap-2"
              >
                {sendInvoice.isPending ? (
                  <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-white"></div>
                ) : (
                  <Send className="w-4 h-4" />
                )}
                {isTestMode ? 'Verstuur factuur (test)' : 'Verstuur factuur'}
              </button>
              <div className="w-full basis-full rounded-lg border border-gray-200 dark:border-gray-700 p-3">
                <div className="flex flex-wrap items-end gap-3">
                  <label className="text-sm text-gray-700 dark:text-gray-300">
                    <span className="flex items-center gap-1.5">
                      <CalendarClock className="w-4 h-4" />
                      Automatisch verzenden op
                    </span>
                    <input
                      type="date"
                      value={scheduleDateInput}
                      min={todayInputValue}
                      onChange={(e) => setScheduleDateInput(e.target.value)}
                      className="input mt-1"
                    />
                  </label>
                  <button
                    onClick={handleSchedule}
                    disabled={isPending || !scheduleDateInput}
                    className="btn-tertiary gap-2"
                  >
                    {scheduleInvoice.isPending ? (
                      <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
                    ) : (
                      <CalendarClock className="w-4 h-4" />
                    )}
                    {invoice.scheduled_send_date ? 'Inplanning bijwerken' : 'Inplannen'}
                  </button>
                  {invoice.scheduled_send_date && (
                    <button
                      onClick={handleClearSchedule}
                      disabled={isPending}
                      className="text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
                    >
                      Inplanning annuleren
                    </button>
                  )}
                </div>
                <p className="mt-2 text-xs text-gray-500 dark:text-gray-400">
                  {invoice.scheduled_send_date
                    ? `Deze factuur wordt automatisch verstuurd op ${format(parseYmd(invoice.scheduled_send_date), 'd MMMM yyyy')}.${invoice.scheduled_send_pending ? ' Annuleer eerst de inplanning als je hem nu wilt versturen.' : ''}`
                    : 'De factuur blijft een concept en wordt op de gekozen dag automatisch verstuurd.'}
                </p>
              </div>
              <button
                onClick={() => handleMarkPaid({ fromDraft: true })}
                disabled={isPending}
                className="btn-secondary gap-2"
              >
                {updateInvoiceStatus.isPending ? (
                  <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
                ) : (
                  <CheckCircle className="w-4 h-4" />
                )}
                Markeer als betaald (zonder versturen)
              </button>
              {invoice.pdf_path ? (
                <button
                  onClick={handleDownloadPdf}
                  disabled={isPending}
                  className="btn-tertiary gap-2"
                >
                  <Download className="w-4 h-4" />
                  Download PDF
                </button>
              ) : (
                <button
                  onClick={handleGeneratePdf}
                  disabled={isPending}
                  className="btn-tertiary gap-2"
                >
                  {generatePdf.isPending ? (
                    <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
                  ) : (
                    <FileText className="w-4 h-4" />
                  )}
                  Genereer PDF
                </button>
              )}
              {invoice.pdf_path && (
                <button
                  onClick={handleRegeneratePdf}
                  disabled={isPending}
                  className="btn-tertiary gap-2"
                >
                  {generatePdf.isPending ? (
                    <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
                  ) : (
                    <RefreshCw className="w-4 h-4" />
                  )}
                  PDF opnieuw genereren
                </button>
              )}
              <button
                onClick={handleDelete}
                disabled={isPending}
                className="btn-danger gap-2"
              >
                {deleteInvoice.isPending ? (
                  <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
                ) : (
                  <Trash2 className="w-4 h-4" />
                )}
                Verwijder factuur
              </button>
            </>
          )}

          {/* Sent/Overdue status actions */}
          {(invoice.status === 'sent' || invoice.status === 'overdue') && (
            <>
              {invoice.invoice_type === 'membership' && (
                <div className="w-full mb-2 rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-900/20 p-3">
                  <div className="flex flex-col sm:flex-row sm:items-end gap-2">
                    <div>
                      <label className="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">
                        Gezinskorting (%)
                      </label>
                      <input
                        type="number"
                        min="0"
                        max="100"
                        step="0.01"
                        value={familyDiscountPercentInput}
                        onChange={(e) => setFamilyDiscountPercentInput(e.target.value)}
                        className="input w-40"
                        disabled={isPending || !!membershipDiscountBlockReason}
                      />
                    </div>
                    <div>
                      <label className="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">
                        Instapkorting (%)
                      </label>
                      <input
                        type="number"
                        min="0"
                        max="100"
                        step="0.01"
                        value={entryDiscountPercentInput}
                        onChange={(e) => setEntryDiscountPercentInput(e.target.value)}
                        className="input w-40"
                        disabled={isPending || !!membershipDiscountBlockReason}
                      />
                    </div>
                    <button
                      onClick={handleUpdateMembershipDiscount}
                      disabled={isPending || !!membershipDiscountBlockReason}
                      className="btn-tertiary gap-2"
                    >
                      {updateMembershipDiscount.isPending ? (
                        <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
                      ) : (
                        <RefreshCw className="w-4 h-4" />
                      )}
                      Kortingen aanpassen
                    </button>
                  </div>
                  <p className="text-xs text-gray-600 dark:text-gray-400 mt-2">
                    {membershipDiscountBlockReason || 'Alleen beschikbaar zolang geen termijn is betaald en geen termijnbetaalverzoek is verstuurd.'}
                  </p>
                </div>
              )}
              <button
                onClick={handleMarkPaid}
                disabled={isPending}
                className="btn-secondary gap-2"
              >
                {updateInvoiceStatus.isPending ? (
                  <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
                ) : (
                  <CheckCircle className="w-4 h-4" />
                )}
                Markeer als betaald
              </button>
              <button
                onClick={handleMarkCancelled}
                disabled={isPending}
                className="btn-tertiary gap-2"
              >
                {updateInvoiceStatus.isPending ? (
                  <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
                ) : (
                  <Ban className="w-4 h-4" />
                )}
                Laat vervallen
              </button>
              <button
                onClick={handleResend}
                disabled={isPending}
                className="btn-tertiary gap-2"
              >
                {resendInvoice.isPending ? (
                  <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
                ) : (
                  <RefreshCw className="w-4 h-4" />
                )}
                {isTestMode ? 'Opnieuw versturen (test)' : 'Opnieuw versturen'}
              </button>
              <button
                onClick={handleDownloadPdf}
                disabled={!invoice.pdf_path || isPending}
                className="btn-tertiary gap-2"
              >
                <Download className="w-4 h-4" />
                Download PDF
              </button>
              {invoice.pdf_path && (
                <button
                  onClick={handleRegeneratePdf}
                  disabled={isPending}
                  className="btn-tertiary gap-2"
                >
                  {generatePdf.isPending ? (
                    <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
                  ) : (
                    <RefreshCw className="w-4 h-4" />
                  )}
                  PDF opnieuw genereren
                </button>
              )}
            </>
          )}

          {/* Payment link button (for any unpaid invoice without a link) */}
          {invoice.invoice_kind !== 'credit' && invoice.status !== 'paid' && invoice.status !== 'cancelled' && !invoice.payment_link && (
            <button
              onClick={handleCreatePaymentLink}
              disabled={isPending}
              className="btn-tertiary gap-2"
            >
              {createPaymentLink.isPending ? (
                <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
              ) : (
                <CreditCard className="w-4 h-4" />
              )}
              Betaallink aanmaken
            </button>
          )}

          {/* Regenerate payment link button (for any unpaid invoice WITH an existing link) */}
          {invoice.invoice_kind !== 'credit' && invoice.status !== 'paid' && invoice.status !== 'cancelled' && invoice.payment_link && (
            <button
              onClick={handleRegeneratePaymentLink}
              disabled={isPending}
              className="btn-tertiary gap-2"
            >
              {regeneratePaymentLink.isPending ? (
                <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
              ) : (
                <RefreshCw className="w-4 h-4" />
              )}
              Betaallink opnieuw aanmaken
            </button>
          )}

          {/* Cancelled status actions */}
          {invoice.status === 'cancelled' && !invoice.credit_calculation && (
            <>
              <button
                onClick={handleReactivate}
                disabled={isPending}
                className="btn-secondary gap-2"
              >
                {updateInvoiceStatus.isPending ? (
                  <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
                ) : (
                  <RefreshCw className="w-4 h-4" />
                )}
                Heractiveer factuur
              </button>
              {invoice.pdf_path && (
                <button
                  onClick={handleDownloadPdf}
                  disabled={isPending}
                  className="btn-tertiary gap-2"
                >
                  <Download className="w-4 h-4" />
                  Download PDF
                </button>
              )}
            </>
          )}

          {/* Paid status actions */}
          {invoice.status === 'paid' && (
            <>
              <button
                onClick={handleMarkUnpaid}
                disabled={isPending}
                className="btn-secondary gap-2"
              >
                {updateInvoiceStatus.isPending ? (
                  <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
                ) : (
                  <XCircle className="w-4 h-4" />
                )}
                Markeer als onbetaald
              </button>
              {invoice.pdf_path ? (
                <>
                  <button
                    onClick={handleDownloadPdf}
                    disabled={isPending}
                    className="btn-tertiary gap-2"
                  >
                    <Download className="w-4 h-4" />
                    Download PDF
                  </button>
                  <button
                    onClick={handleRegeneratePdf}
                    disabled={isPending}
                    className="btn-tertiary gap-2"
                  >
                    {generatePdf.isPending ? (
                      <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
                    ) : (
                      <RefreshCw className="w-4 h-4" />
                    )}
                    PDF opnieuw genereren
                  </button>
                </>
              ) : (
                <button
                  onClick={handleGeneratePdf}
                  disabled={isPending}
                  className="btn-tertiary gap-2"
                >
                  {generatePdf.isPending ? (
                    <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
                  ) : (
                    <RefreshCw className="w-4 h-4" />
                  )}
                  Genereer PDF
                </button>
              )}
            </>
          )}

          {/* Reset payment state button (test mode only) */}
          {isTestMode && (invoice.payment_link || invoice.qr_code_path || invoice.status === 'paid') && (
            <button
              onClick={handleResetPaymentState}
              disabled={isPending}
              className="btn-danger gap-2"
            >
              {resetPaymentState.isPending ? (
                <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-current"></div>
              ) : (
                <RefreshCw className="w-4 h-4" />
              )}
              Reset factuur (test)
            </button>
          )}
        </div>
      </div>
      )}
    </div>
  );
}
