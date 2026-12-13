import { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, CalendarClock, Save, Trash2, ExternalLink, UserX, UserPlus, Link2, Unlink } from 'lucide-react';
import { prmApi, wpApi } from '@/api/client';
import { useDocumentTitle } from '@/hooks/useDocumentTitle';
import { ContentLoadingSpinner } from '@/components/LoadingSpinner';
import { format } from '@/utils/dateFormat';
import { refreshShiftCalendars } from '@/utils/shiftQueryCache';
import { decodeHtml } from '@/utils/formatters';

const EMPTY = {
  dienst_type_id: 0,
  date: '',
  start_time: '',
  end_time: '',
  capacity: 1,
  status: 'open',
  iva_waived: false,
  notes: '',
};

const STATUSES = [
  { value: 'open', label: 'Open' },
  { value: 'vol', label: 'Vol' },
  { value: 'voltooid', label: 'Voltooid' },
];

const INPUT_CLS = 'block w-full rounded-md border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 px-3 py-2 text-sm';

function splitDateTime(value) {
  if (!value) return { date: '', time: '' };
  const localValue = value.replace(' ', 'T');
  return {
    date: localValue.slice(0, 10),
    time: localValue.slice(11, 16),
  };
}

function toStoredDateTime(date, time) {
  if (!date || !time) return '';
  const local = new Date(`${date}T${time}:00`);
  const offsetMinutes = -local.getTimezoneOffset();
  const sign = offsetMinutes >= 0 ? '+' : '-';
  const hours = String(Math.floor(Math.abs(offsetMinutes) / 60)).padStart(2, '0');
  const minutes = String(Math.abs(offsetMinutes) % 60).padStart(2, '0');
  return `${date}T${time}:00${sign}${hours}:${minutes}`;
}

export default function VrijwilligersDienstForm() {
  const { id } = useParams();
  const isEdit = !!id;
  useDocumentTitle(isEdit ? 'Inschrijftaak bewerken' : 'Nieuwe inschrijftaak');
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  const [form, setForm] = useState(EMPTY);
  const [feedback, setFeedback] = useState(null);
  const [cancellationOpen, setCancellationOpen] = useState(false);
  const [correctionCredit, setCorrectionCredit] = useState('');
  const [cancellationReason, setCancellationReason] = useState('');
  const [canRetryNotifications, setCanRetryNotifications] = useState(false);
  const [addPersonOpen, setAddPersonOpen] = useState(false);
  const [absenceFor, setAbsenceFor] = useState(null);
  const [absenceNote, setAbsenceNote] = useState('');
  const [personSearch, setPersonSearch] = useState('');
  const [assignmentMode, setAssignmentMode] = useState('signup');
  const [overlapPrompt, setOverlapPrompt] = useState(null);

  const { data: types = [], isLoading: typesLoading } = useQuery({
    queryKey: ['volunteer', 'dienst-types'],
    queryFn: async () => (await prmApi.getDienstTypes()).data || [],
    staleTime: 5 * 60 * 1000,
  });

  const { data: existing, isLoading: existingLoading } = useQuery({
    queryKey: ['volunteer', 'dienst-shift', id],
    queryFn: async () => (await prmApi.getDienstShift(id)).data,
    refetchOnMount: 'always',
    enabled: isEdit,
  });

  useEffect(() => {
    if (!existing) return;
    const fields = existing.fields || {};
    const start = splitDateTime(fields.start_datetime || '');
    const end = splitDateTime(fields.end_datetime || '');
    setForm({
      dienst_type_id: Number(fields.dienst_type_id) || 0,
      date: start.date || end.date,
      start_time: start.time,
      end_time: end.time,
      capacity: fields.capacity ? Number(fields.capacity) : 1,
      status: fields.status || 'open',
      iva_waived: Boolean(fields.iva_waived),
      notes: fields.notes || '',
    });
  }, [existing]);

  const selectedType = useMemo(
    () => types.find((t) => t.id === Number(form.dienst_type_id)),
    [types, form.dienst_type_id]
  );
  const typeRequiresIva = Boolean(selectedType?.fields?.iva_required);

  const shiftTitle = useMemo(() => {
    const type = types.find((t) => t.id === Number(form.dienst_type_id));
    if (type && form.date && form.start_time) {
      const typeName = decodeHtml(type.title?.rendered || type.title);
      try {
        return `${typeName} — ${format(`${form.date}T${form.start_time}`, 'dd-MM-yyyy HH:mm')}`;
      } catch {
        return `${typeName} — ${form.date} ${form.start_time}`;
      }
    }
    return '';
  }, [form, types]);

  const assignedIds = useMemo(() => {
    const fields = existing?.fields || {};
    const raw = fields.assigned_persons;
    if (Array.isArray(raw)) return raw.map(Number).filter(Boolean);
    return [];
  }, [existing]);

  const { data: assignedPeople = [], isLoading: assignedPeopleLoading } = useQuery({
    queryKey: ['volunteer', 'shift-assignees', assignedIds.join(',')],
    queryFn: async () => {
      const response = await wpApi.getPeople({
        include: assignedIds.join(','),
        per_page: Math.min(assignedIds.length, 100),
        _fields: 'id,title',
      });
      return response.data || [];
    },
    enabled: assignedIds.length > 0,
    staleTime: 5 * 60 * 1000,
  });

  const assignedPeopleById = useMemo(
    () => new Map(assignedPeople.map((person) => [
      Number(person.id),
      existing?.assigned_person_names?.[person.id]
        || person.title?.rendered
        || person.title
        || `Persoon ${person.id}`,
    ])),
    [assignedPeople, existing]
  );

  const trimmedSearch = personSearch.trim();
  const { data: assignableData, isFetching: assignableLoading, isError: assignableError, refetch: retryAssignableSearch } = useQuery({
    queryKey: ['volunteer', 'assignable-people', id, trimmedSearch],
    queryFn: async () => (await prmApi.getAssignablePeople(id, trimmedSearch)).data,
    enabled: addPersonOpen && trimmedSearch.length >= 2,
    staleTime: 30 * 1000,
  });
  const assignablePeople = assignableData?.people || [];

  const isCancelled = form.status === 'geannuleerd';
  const canRecordAttendance = Boolean(existing?.can_record_attendance);
  const retroactiveIds = existing?.retroactive_person_ids || [];
  const cancellation = existing?.cancellation || null;
  const templateLink = existing?.template_link || null;
  const millisecondsUntilStart = new Date(existing?.fields?.start_datetime).getTime() - Date.now();
  const isCorrection = existing?.fields?.status === 'voltooid' || millisecondsUntilStart <= 0;
  const cancellationIsLastMinute = millisecondsUntilStart > 0 && millisecondsUntilStart < 48 * 60 * 60 * 1000;

  const saveMutation = useMutation({
    mutationFn: (payload) =>
      isEdit ? prmApi.updateDienstShift(id, payload) : prmApi.createDienstShift(payload),
    onSuccess: async () => {
      queryClient.invalidateQueries({ queryKey: ['volunteer', 'dienst-shift', id] });
      await refreshShiftCalendars(queryClient);
      navigate('/vrijwilligers/diensten');
    },
    onError: (err) => {
      setFeedback({ kind: 'error', message: err?.response?.data?.message || err?.message || 'Opslaan mislukt.' });
    },
  });

  const deleteMutation = useMutation({
    mutationFn: () => prmApi.deleteDienstShift(id),
    onSuccess: async () => {
      await refreshShiftCalendars(queryClient);
      navigate('/vrijwilligers/diensten');
    },
    onError: (err) => {
      setFeedback({ kind: 'error', message: err?.response?.data?.message || err?.message || 'Verwijderen mislukt.' });
    },
  });

  const cancellationMutation = useMutation({
    mutationFn: () => prmApi.cancelDienstShift(id, {
      reason: cancellationReason.trim(),
      ...(isCorrection ? { correction_credit: correctionCredit === 'yes' } : {}),
    }),
    onSuccess: async (response) => {
      const data = response?.data || {};
      const notifications = data.notifications || {};
      const issues = Number(notifications.failed || 0) + Number(notifications.no_email || 0);
      const delivered = Number(notifications.sent || 0) + Number(notifications.already_sent || 0);
      const creditText = data.credit_awarded
        ? 'De inschrijftaak telt mee voor de vrijwilligersplicht.'
        : 'De inschrijftaak telt niet mee; vrijwilligers moeten een nieuwe inschrijftaak kiezen.';
      const mailText = data.variant === 'correction' ? ' Er is geen annuleringsmail verstuurd.' : issues > 0
        ? ` ${delivered} bericht(en) zijn verzonden; ${notifications.failed || 0} verzending(en) mislukten en ${notifications.no_email || 0} vrijwilliger(s) hebben geen geldig e-mailadres.`
        : ` ${delivered} bericht(en) zijn verzonden.`;

      setFeedback({ kind: issues > 0 ? 'warning' : 'success', message: `Inschrijftaak geannuleerd. ${creditText}${mailText}` });
      setCanRetryNotifications(Number(notifications.failed || 0) > 0);
      setCancellationOpen(false);
      await Promise.all([refreshAttendanceQueries(), refreshShiftCalendars(queryClient)]);
    },
    onError: (err) => {
      setFeedback({ kind: 'error', message: err?.response?.data?.message || err?.message || 'Annuleren mislukt.' });
    },
  });

  const absence = useMutation({
    mutationFn: ({ personId, revert }) => prmApi.markShiftNoShow(id, personId, { revert, note: revert ? '' : absenceNote }),
    onSuccess: async () => {
      await refreshAttendanceQueries();
      setAbsenceFor(null);
      setAbsenceNote('');
    },
  });

  const removeAssigneeMutation = useMutation({
    mutationFn: (personId) => prmApi.removeShiftAssignee(id, personId),
    onSuccess: async (response) => {
      const notification = response?.data?.notification;
      setFeedback(response?.data?.retroactive
        ? { kind: 'success', message: 'Registratie verwijderd. Er is geen mail verstuurd.' }
        : notification?.sent
        ? { kind: 'success', message: 'Aanmelding verwijderd. De afmeldmail is verzonden.' }
        : {
          kind: 'warning',
          message: notification?.reason === 'no_email'
            ? 'Aanmelding verwijderd, maar er is geen bereikbaar e-mailadres. Informeer deze persoon zelf.'
            : 'Aanmelding verwijderd, maar de afmeldmail kon niet worden verzonden. Informeer deze persoon zelf.',
        });
      queryClient.invalidateQueries({ queryKey: ['volunteer', 'dienst-shift', id] });
      await refreshShiftCalendars(queryClient);
      await refreshAttendanceQueries();
    },
    onError: (err) => {
      setFeedback({ kind: 'error', message: err?.response?.data?.message || err?.message || 'Verwijderen mislukt.' });
    },
  });

  const addAssigneeMutation = useMutation({
    mutationFn: ({ personId, forceOverlap = false, mode }) =>
      prmApi.addShiftAssignee(id, { person_id: personId, force_overlap: forceOverlap, assignment_mode: mode, retroactive: canRecordAttendance }),
    onSuccess: async (response) => {
      const data = response?.data || {};
      setAddPersonOpen(false);
      setOverlapPrompt(null);
      if (data.retroactive) {
        setFeedback({ kind: 'success', message: data.already_assigned
          ? 'Deze persoon stond al geregistreerd. De bestaande registratie is behouden.'
          : 'Achteraf geregistreerd. Deze dienst telt mee als uitgevoerd en in de bezetting. Er is geen mail verstuurd.' });
      } else if (data.notification && data.notification.queued === false) {
        setFeedback({
          kind: 'warning',
          message: data.assignment_mode === 'assigned'
            ? 'Dienst toegewezen. Deze persoon kan zich tot drie weken vooraf afmelden en heeft geen e-mailadres. Geef de toewijzing zelf door.'
            : 'Toegevoegd, maar deze persoon heeft geen e-mailadres. Laat het diegene zelf even weten.',
        });
      } else {
        setFeedback({ kind: 'success', message: data.already_assigned
          ? 'Deze persoon was al ingedeeld. De bestaande indeling is behouden.'
          : data.assignment_mode === 'assigned'
            ? 'Dienst toegewezen. De persoon krijgt een toewijzingsmail en kan zich tot drie weken vooraf afmelden.'
            : 'Persoon toegevoegd. Die krijgt een bevestigingsmail.' });
      }
      queryClient.invalidateQueries({ queryKey: ['volunteer', 'dienst-shift', id] });
      await refreshShiftCalendars(queryClient);
      await refreshAttendanceQueries();
    },
    onError: (err, variables) => {
      const data = err?.response?.data;
      if (data?.code === 'overlap_warning' && data?.data?.can_force) {
        setOverlapPrompt({ ...variables, message: data.message });
        return;
      }
      setFeedback({ kind: 'error', message: data?.message || err?.message || 'Toevoegen mislukt.' });
    },
  });

  async function refreshAttendanceQueries() {
    await Promise.all([
      ...['volunteer', 'my-shifts'].map((key) => queryClient.refetchQueries({ queryKey: [key], type: 'all' })),
      queryClient.refetchQueries({ queryKey: ['twelve', 'activity'], type: 'all' }),
      queryClient.refetchQueries({ predicate: (query) => query.queryKey[0] === 'people' && query.queryKey[2] === 'shifts', type: 'all' }),
    ]);
  }

  if ((isEdit && existingLoading) || typesLoading) {
    return <ContentLoadingSpinner />;
  }

  return (
    <div className="max-w-3xl mx-auto p-4 sm:p-6 space-y-6">
      <header className="space-y-2">
        <Link
          to="/vrijwilligers/diensten"
          className="inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-900 dark:text-gray-400 dark:hover:text-gray-100"
        >
          <ArrowLeft className="w-3.5 h-3.5" /> Terug naar inschrijftaken
        </Link>
        <div className="flex items-center gap-3">
          <div className="p-2 bg-cyan-50 dark:bg-gray-700 rounded-lg">
            <CalendarClock className="w-6 h-6 text-bright-cobalt dark:text-electric-cyan" />
          </div>
          <div>
            <h1 className="text-xl font-semibold text-gray-900 dark:text-gray-100">
              {isEdit ? 'Inschrijftaak bewerken' : 'Nieuwe inschrijftaak'}
            </h1>
            <p className="text-sm text-gray-500 dark:text-gray-400">
              Losse inschrijftaak (bv. avondwedstrijd). Wekelijks terugkerend? Gebruik een{' '}
              <Link to="/vrijwilligers/sjablonen" className="text-bright-cobalt dark:text-electric-cyan hover:underline">
                sjabloon
              </Link>{' '}
              in plaats hiervan.
            </p>
          </div>
        </div>
      </header>

      <form
        className="card p-5 space-y-4"
        onSubmit={(e) => {
          e.preventDefault();
          setFeedback(null);
          if (isCancelled) {
            setFeedback({ kind: 'error', message: 'Een geannuleerde inschrijftaak kan niet meer worden bewerkt.' });
            return;
          }
          if (!form.dienst_type_id) {
            setFeedback({ kind: 'error', message: 'Kies een inschrijftaak.' });
            return;
          }
          if (!form.date || !form.start_time || !form.end_time) {
            setFeedback({ kind: 'error', message: 'Vul de datum, begintijd en eindtijd in.' });
            return;
          }
          if (form.end_time <= form.start_time) {
            setFeedback({ kind: 'error', message: 'De eindtijd moet na de begintijd liggen.' });
            return;
          }
          saveMutation.mutate({
            title: shiftTitle,
            status: 'publish',
            fields: {
              dienst_type_id: Number(form.dienst_type_id),
              start_datetime: toStoredDateTime(form.date, form.start_time),
              end_datetime: toStoredDateTime(form.date, form.end_time),
              capacity: Number(form.capacity) || 1,
              status: form.status,
              iva_waived: typeRequiresIva ? Boolean(form.iva_waived) : false,
              notes: form.notes,
            },
          });
        }}
      >
        {isEdit && assignedIds.length > 0 && !isCancelled && !canRecordAttendance && (
          <p className="text-sm text-gray-600 dark:text-gray-400">
            Bij een wijziging van de datum, tijden, soort taak of toelichting krijgen ingeschreven vrijwilligers automatisch een mail met de oude en nieuwe gegevens.
          </p>
        )}
        {isEdit && templateLink && (
          templateLink.customized ? (
            <div className="flex items-start gap-2 rounded-md border border-gray-200 bg-gray-50 p-3 text-sm text-gray-700 dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-300">
              <Unlink className="mt-0.5 h-4 w-4 shrink-0 text-gray-400" />
              <span>
                Losgekoppeld van het sjabloon{' '}
                <Link to={`/vrijwilligers/sjablonen/${templateLink.id}`} className="text-bright-cobalt dark:text-electric-cyan hover:underline">
                  {decodeHtml(templateLink.title)}
                </Link>{' '}
                omdat deze inschrijftaak handmatig is aangepast. Opnieuw uitrollen van het sjabloon laat deze taak ongemoeid.
              </span>
            </div>
          ) : (
            <div className="flex items-start gap-2 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200">
              <Link2 className="mt-0.5 h-4 w-4 shrink-0 text-amber-500" />
              <span>
                Uitgerold vanuit het sjabloon{' '}
                <Link to={`/vrijwilligers/sjablonen/${templateLink.id}`} className="text-bright-cobalt dark:text-electric-cyan hover:underline">
                  {decodeHtml(templateLink.title)}
                </Link>. Zodra je hier iets wijzigt en opslaat, wordt deze inschrijftaak losgekoppeld en niet meer overschreven bij opnieuw uitrollen.
              </span>
            </div>
          )
        )}

        <Field label="Inschrijftaak">
          <select
            value={form.dienst_type_id}
            onChange={(e) => setForm({ ...form, dienst_type_id: e.target.value })}
            required
            className={INPUT_CLS}
          >
            <option value={0}>— kies —</option>
            {types.map((t) => (
              <option key={t.id} value={t.id}>
                {decodeHtml(t.title?.rendered || t.title)}
              </option>
            ))}
          </select>
        </Field>

        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <Field label="Datum">
            <input
              type="date"
              max="9999-12-31"
              required
              value={form.date}
              onChange={(e) => setForm((current) => ({ ...current, date: e.target.value }))}
              className={INPUT_CLS}
            />
          </Field>
          <Field label="Begintijd">
            <input
              type="time"
              required
              value={form.start_time}
              onChange={(e) => setForm((current) => ({ ...current, start_time: e.target.value }))}
              className={INPUT_CLS}
            />
          </Field>
          <Field label="Eindtijd">
            <input
              type="time"
              required
              value={form.end_time}
              onChange={(e) => setForm((current) => ({ ...current, end_time: e.target.value }))}
              className={INPUT_CLS}
            />
          </Field>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <Field label="Capaciteit">
            <input
              type="number"
              min={1}
              required
              value={form.capacity}
              onChange={(e) => setForm({ ...form, capacity: e.target.value })}
              className={INPUT_CLS}
            />
          </Field>
          <Field label="Status">
            {isCancelled ? (
              <div className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm font-medium text-red-800 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-300">
                Geannuleerd
              </div>
            ) : (
              <select
                value={form.status}
                onChange={(e) => setForm({ ...form, status: e.target.value })}
                className={INPUT_CLS}
              >
                {STATUSES.map((s) => (
                  <option key={s.value} value={s.value}>{s.label}</option>
                ))}
              </select>
            )}
          </Field>
        </div>

        {isCancelled && cancellation && (
          <div className="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-900 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-200">
            <div className="font-semibold">
              {cancellation.credit_awarded ? 'Deze inschrijftaak telt mee' : 'Deze inschrijftaak telt niet mee'} voor de vrijwilligersplicht.
            </div>
            <p className="mt-1">
              {cancellation.variant === 'correction' ? 'Achteraf gecorrigeerd zonder annuleringsmail. No-shows tellen niet mee.' : cancellation.credit_awarded
                ? 'De annulering was minder dan 48 uur voor aanvang. Vrijwilligers hoeven geen vervangende inschrijftaak te kiezen.'
                : 'De annulering was minimaal 48 uur voor aanvang. Vrijwilligers moeten een nieuwe inschrijftaak kiezen.'}
            </p>
            {cancellation.reason && <p className="mt-2"><strong>Reden:</strong> {cancellation.reason}</p>}
          </div>
        )}

        {typeRequiresIva && (
          <label className="flex items-start gap-2 text-sm">
            <input
              type="checkbox"
              checked={form.iva_waived}
              onChange={(e) => setForm({ ...form, iva_waived: e.target.checked })}
              className="mt-0.5 rounded border-gray-300 dark:border-gray-600"
            />
            <span>
              <span className="font-medium text-gray-700 dark:text-gray-200">IVA niet vereist voor deze inschrijftaak</span>
              <span className="block text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                Aanvinken als er bij deze inschrijftaak geen alcohol geschonken wordt (bv. zaterdag voor 15:00). Geldt alleen voor deze specifieke planning — de inschrijftaak blijft IVA-vereist.
              </span>
            </span>
          </label>
        )}

        <Field label="Notities">
          <textarea
            rows={2}
            value={form.notes}
            onChange={(e) => setForm({ ...form, notes: e.target.value })}
            className={INPUT_CLS}
            placeholder="bv. avondwedstrijd JO15-1 vs SVA"
          />
        </Field>

        {feedback && (
          <div
            className={`text-sm ${
              feedback.kind === 'success'
                ? 'text-emerald-700 dark:text-emerald-300'
                : feedback.kind === 'warning'
                  ? 'text-amber-700 dark:text-amber-300'
                  : 'text-red-700 dark:text-red-300'
            }`}
          >
            {feedback.message}
          </div>
        )}

        <div className="flex flex-wrap items-center gap-2 pt-2">
          {!isCancelled && (
            <button type="submit" disabled={saveMutation.isLoading} className="btn-primary inline-flex items-center gap-2">
              <Save className="w-4 h-4" />
              {saveMutation.isLoading ? 'Opslaan…' : 'Opslaan'}
            </button>
          )}
          {isEdit && !isCancelled && !isCorrection && assignedIds.length === 0 && (
            <button
              type="button"
              onClick={() => {
                if (window.confirm('Inschrijftaak definitief verwijderen? Dit kan niet ongedaan worden gemaakt.')) {
                  deleteMutation.mutate();
                }
              }}
              disabled={deleteMutation.isLoading}
              className="inline-flex items-center gap-2 px-3 py-2 rounded text-sm bg-red-100 text-red-800 hover:bg-red-200 dark:bg-red-900/30 dark:text-red-300"
            >
              <Trash2 className="w-4 h-4" />
              Verwijderen
            </button>
          )}
          {isEdit && !isCancelled && (isCorrection || assignedIds.length > 0) && (
            <button
              type="button"
              onClick={() => {
                setFeedback(null);
                setCorrectionCredit('');
                setCancellationOpen(true);
              }}
              disabled={cancellationMutation.isPending}
              className="inline-flex items-center gap-2 px-3 py-2 rounded text-sm bg-red-100 text-red-800 hover:bg-red-200 dark:bg-red-900/30 dark:text-red-300"
            >
              <Trash2 className="w-4 h-4" />
              Inschrijftaak annuleren
            </button>
          )}
          {isCancelled && canRetryNotifications && (
            <button
              type="button"
              onClick={() => cancellationMutation.mutate()}
              disabled={cancellationMutation.isPending}
              className="btn-tertiary inline-flex items-center gap-2"
            >
              Niet-verzonden mails opnieuw proberen
            </button>
          )}
        </div>
      </form>

      {cancellationOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="cancel-shift-title">
          <div className="w-full max-w-lg rounded-lg bg-white p-5 shadow-xl dark:bg-gray-800">
            <h2 id="cancel-shift-title" className="text-lg font-semibold text-gray-900 dark:text-gray-100">Inschrijftaak annuleren</h2>
            {isCorrection ? <div className="mt-3 space-y-3 text-sm">
              <p>Deze dienst is al begonnen of afgelopen. De aanmeldingen blijven bewaard en er wordt geen annuleringsmail verstuurd. No-shows tellen nooit mee.</p>
              <Field label="Telt de dienst mee voor de vrijwilligersplicht?">
                <select className={INPUT_CLS} value={correctionCredit} onChange={(event) => setCorrectionCredit(event.target.value)}>
                  <option value="">Maak een keuze</option>
                  <option value="yes">Ja, tellen als gewerkt</option>
                  <option value="no">Nee, geen punten toekennen</option>
                </select>
              </Field>
            </div> : (
            <div className={`mt-3 rounded-md border p-4 text-sm ${cancellationIsLastMinute ? 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-200' : 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200'}`}>
              <div className="font-semibold">
                {cancellationIsLastMinute ? 'Minder dan 48 uur: inschrijftaak telt mee' : 'Minimaal 48 uur: inschrijftaak telt niet mee'}
              </div>
              <p className="mt-1">
                {cancellationIsLastMinute
                  ? 'Alle aangemelde vrijwilligers krijgen bericht en hoeven geen nieuwe inschrijftaak te kiezen.'
                  : 'Alle aangemelde vrijwilligers krijgen bericht en moeten een nieuwe inschrijftaak kiezen.'}
              </p>
            </div>
            )}
            <label className="mt-4 block">
              <span className="block text-sm font-medium text-gray-700 dark:text-gray-200">{isCorrection ? 'Reden van de correctie (verplicht, zichtbaar voor vrijwilligers)' : 'Reden of toelichting (optioneel)'}</span>
              <textarea
                rows={3}
                value={cancellationReason}
                onChange={(event) => setCancellationReason(event.target.value)}
                className={`${INPUT_CLS} mt-1`}
                placeholder="Bijvoorbeeld: de velden zijn afgekeurd."
              />
            </label>
            <p className="mt-3 text-xs text-gray-500 dark:text-gray-400">
              {isCorrection ? 'Controleer je keuze. Deze correctie kan niet worden teruggedraaid.' : 'Bij bevestiging controleert Rondo opnieuw de 48-uursregel. De inschrijftaak en aanmeldingen blijven bewaard.'}
            </p>
            {cancellationMutation.isError && <p role="alert" className="text-sm text-red-700 dark:text-red-300">{cancellationMutation.error?.response?.data?.message || 'Annuleren mislukt.'}</p>}
            <div className="mt-5 flex justify-end gap-2">
              <button type="button" className="btn-tertiary" onClick={() => setCancellationOpen(false)} disabled={cancellationMutation.isPending}>
                Terug
              </button>
              <button type="button" className="inline-flex items-center gap-2 rounded bg-red-700 px-3 py-2 text-sm font-medium text-white hover:bg-red-800 disabled:opacity-50" onClick={() => cancellationMutation.mutate()} disabled={cancellationMutation.isPending || (isCorrection && (!correctionCredit || !cancellationReason.trim()))}>
                {cancellationMutation.isPending ? 'Annuleren…' : 'Bevestig annulering'}
              </button>
            </div>
          </div>
        </div>
      )}

      {isEdit && !isCancelled && (
        <section className="card p-5">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 className="font-semibold text-gray-900 dark:text-gray-100">{canRecordAttendance ? 'Achteraf registreren' : 'Iemand indelen'}</h2>
              <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                {canRecordAttendance
                  ? 'Leg vast wie deze dienst heeft geholpen, ook boven de geplande bezetting. Dit telt mee als uitgevoerd; er wordt geen mail verstuurd.'
                  : 'Voor leden zonder account of e-mail, of als iemand het je persoonlijk laat weten. Bij indelen gelden de normale afmeldregels. Bij toewijzen geldt de termijn van drie weken, zonder de bedenktijd van een eigen aanmelding.'}
              </p>
              {canRecordAttendance && (
                <p className="mt-2 text-sm text-gray-700 dark:text-gray-200">
                  {assignedIds.length} geregistreerd · {existing?.fields?.capacity || 1} {Number(existing?.fields?.capacity || 1) === 1 ? 'plek' : 'plekken'} gepland
                </p>
              )}
            </div>
            {!addPersonOpen && (
              <div className="flex flex-wrap gap-2">
                {(canRecordAttendance ? ['signup'] : ['signup', 'assigned']).map((mode) => (
                  <button
                    key={mode}
                    type="button"
                    onClick={() => {
                      setFeedback(null);
                      setAssignmentMode(mode);
                      setAddPersonOpen(true);
                    }}
                    className="btn-tertiary inline-flex items-center gap-1.5 text-sm"
                  >
                    <UserPlus className="h-4 w-4" /> {canRecordAttendance ? 'Helper registreren' : mode === 'assigned' ? 'Dienst toewijzen' : 'Indelen'}
                  </button>
                ))}
              </div>
            )}
          </div>

          {addPersonOpen && (
            <div className="mt-4 space-y-3">
              {!canRecordAttendance && <fieldset disabled={addAssigneeMutation.isPending}>
                <legend className="mb-2 text-sm font-medium text-gray-700 dark:text-gray-200">Manier van indelen</legend>
                <div className="flex flex-wrap gap-4">
                  {['signup', 'assigned'].map((mode) => (
                    <label key={mode} className="inline-flex items-center gap-2 text-sm text-gray-900 dark:text-gray-100">
                      <input type="radio" name="assignment-mode" value={mode} checked={assignmentMode === mode} onChange={() => setAssignmentMode(mode)} />
                      {mode === 'assigned' ? 'Dienst toewijzen' : 'Indelen'}
                    </label>
                  ))}
                </div>
              </fieldset>}
              {!canRecordAttendance && assignmentMode === 'assigned' && (
                <p className="text-sm text-gray-700 dark:text-gray-300">
                  De persoon krijgt een toewijzingsmail, blijft verantwoordelijk en kan zich tot drie weken vooraf afmelden.
                  Vervanging of ruilen moet via de accommodatiemanager.{' '}
                  <Link to={`/vrijwilligers/diensttypes/${existing?.fields?.dienst_type_id}`} className="text-bright-cobalt underline dark:text-electric-cyan">Toewijzingsmail aanpassen</Link>
                </p>
              )}
              <label className="block">
                <span className="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-200">{canRecordAttendance ? 'Zoek een helper' : 'Zoek een lid'}</span>
                <input
                  type="search"
                  autoFocus
                  value={personSearch}
                  onChange={(event) => setPersonSearch(event.target.value)}
                  placeholder="Naam, minimaal 2 letters"
                  className={INPUT_CLS}
                />
              </label>

              {trimmedSearch.length >= 2 && (
                assignableLoading ? (
                  <p className="text-sm text-gray-500 dark:text-gray-400">Zoeken…</p>
                ) : assignableError ? (
                  <div role="alert" className="text-sm text-red-600 dark:text-red-400">
                    <p>Leden zoeken is niet gelukt. Probeer het opnieuw.</p>
                    <button type="button" className="btn-tertiary mt-2" onClick={() => retryAssignableSearch()}>Opnieuw proberen</button>
                  </div>
                ) : assignablePeople.length === 0 ? (
                  <p className="text-sm text-gray-500 dark:text-gray-400">Geen leden gevonden.</p>
                ) : (
                  <ul className="divide-y divide-gray-100 rounded-md border border-gray-200 dark:divide-gray-700 dark:border-gray-700">
                    {assignablePeople.map((person) => (
                      <li key={person.id} className="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                        <div className="min-w-0">
                          <span className="font-medium text-gray-900 dark:text-gray-100">{person.name}</span>
                          {person.leeftijdsgroep && (
                            <span className="ml-2 text-xs text-gray-500 dark:text-gray-400">{person.leeftijdsgroep}</span>
                          )}
                          {person.blocked && (
                            <span className="block text-xs text-amber-700 dark:text-amber-300">{person.block_reason}</span>
                          )}
                        </div>
                        {person.already_assigned ? (
                          <span className="shrink-0 text-xs text-gray-400">Al ingedeeld</span>
                        ) : (
                          <button
                            type="button"
                            disabled={person.blocked || addAssigneeMutation.isPending}
                            onClick={() => {
                              setFeedback(null);
                              addAssigneeMutation.mutate({ personId: person.id, mode: assignmentMode });
                            }}
                            className="btn-tertiary shrink-0 text-xs disabled:cursor-not-allowed disabled:opacity-40"
                          >
                            {canRecordAttendance ? 'Registreren' : assignmentMode === 'assigned' ? 'Toewijzen' : 'Indelen'}
                          </button>
                        )}
                      </li>
                    ))}
                  </ul>
                )
              )}

              <button
                type="button"
                onClick={() => {
                  setAddPersonOpen(false);
                  setPersonSearch('');
                }}
                className="text-xs text-gray-500 hover:underline dark:text-gray-400"
              >
                Annuleren
              </button>
            </div>
          )}
        </section>
      )}

      {overlapPrompt && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="overlap-title">
          <div className="w-full max-w-lg rounded-lg bg-white p-5 shadow-xl dark:bg-gray-800">
            <h2 id="overlap-title" className="text-lg font-semibold text-gray-900 dark:text-gray-100">Overlappende inschrijftaak</h2>
            <p className="mt-2 text-sm text-gray-700 dark:text-gray-300">{overlapPrompt.message}</p>
            {cancellationMutation.isError && <p role="alert" className="text-sm text-red-700 dark:text-red-300">{cancellationMutation.error?.response?.data?.message || 'Annuleren mislukt.'}</p>}
            <div className="mt-5 flex justify-end gap-2">
              <button type="button" className="btn-tertiary" onClick={() => setOverlapPrompt(null)}>
                Annuleren
              </button>
              <button
                type="button"
                className="btn-primary"
                disabled={addAssigneeMutation.isPending}
                onClick={() => addAssigneeMutation.mutate({ ...overlapPrompt, forceOverlap: true })}
              >
                {overlapPrompt.mode === 'assigned' ? 'Toch toewijzen' : 'Toch indelen'}
              </button>
            </div>
          </div>
        </div>
      )}

      {isEdit && assignedIds.length > 0 && (
        <section className="card p-5">
          <h2 className="font-semibold text-gray-900 dark:text-gray-100 mb-2">{canRecordAttendance ? 'Geregistreerde helpers' : 'Aanmeldingen'} ({assignedIds.length})</h2>
          <p className="text-xs text-gray-500 dark:text-gray-400 mb-3">
            {isCancelled
              ? 'Deze aanmeldingen blijven bewaard voor de historie en de puntentoekenning.'
              : canRecordAttendance ? 'Achteraf toegevoegde registraties kun je bij een vergissing weer verwijderen.'
                : <>Leden melden zich aan via <code>/vrijwillig</code>. Hier kun je iemand handmatig verwijderen — bv. bij vergissingen.</>}
          </p>
          {!isCancelled && <p className="mb-3 text-sm text-gray-600 dark:text-gray-300">
            Registreer een no-show vanaf de start tot 72 uur na afloop. De dienst telt dan niet als gewerkt. <Link className="underline" to="/vrijwilligers/no-shows">Bekijk alle no-shows</Link>
          </p>}
          {absence.isError && <p role="alert" className="text-sm text-red-700 dark:text-red-300">{absence.error?.response?.data?.message || 'Opslaan mislukt. Probeer opnieuw.'}</p>}
          <ul className="divide-y divide-gray-100 dark:divide-gray-700">
            {assignedIds.map((pid) => {
              const absent = Object.hasOwn(existing?.no_shows || {}, pid);
              return (
                <li key={pid} className="py-3 flex flex-wrap items-center justify-between gap-3 text-sm">
                  <Link to={`/people/${pid}`} className="min-w-0 flex-wrap text-bright-cobalt dark:text-electric-cyan hover:underline inline-flex items-center gap-1">
                    {assignedPeopleLoading ? 'Naam laden…' : (assignedPeopleById.get(pid) || `Persoon ${pid}`)}
                    {existing?.duty_assigned_person_ids?.includes(pid) && <span className="text-xs text-gray-600 dark:text-gray-300">(toegewezen)</span>} <ExternalLink className="w-3 h-3" />
                    {retroactiveIds.includes(pid) && <span className="text-xs text-gray-600 dark:text-gray-300">Achteraf geregistreerd</span>}
                  </Link>
                  {absent ? (
                    <div className="flex items-center gap-3">
                      <span className="font-semibold text-red-700 dark:text-red-300">No-show</span>
                      <button type="button" className="btn-secondary text-xs" disabled={absence.isPending} onClick={() => {
                        if (window.confirm('No-show ongedaan maken? De notitie wordt verwijderd en de normale puntentelling geldt weer.')) absence.mutate({ personId: pid, revert: true });
                      }}>Ongedaan maken</button>
                    </div>
                  ) : !isCancelled && existing?.can_mark_no_show && absenceFor !== pid && (
                    <button type="button" className="btn-secondary text-xs" disabled={absence.isPending || absenceFor !== null} onClick={() => { absence.reset(); setAbsenceFor(pid); }}>No-show</button>
                  )}
                  {!isCancelled && !absent && absenceFor !== pid && (retroactiveIds.includes(pid) || existing?.fields?.status !== 'voltooid') && <button
                    type="button"
                    onClick={() => {
                      if (retroactiveIds.includes(pid) || window.confirm('Aanmelding verwijderen? Deze persoon ontvangt een afmeldmail.')) {
                        removeAssigneeMutation.mutate(pid);
                      }
                    }}
                    disabled={removeAssigneeMutation.isPending}
                    className="text-xs text-red-700 dark:text-red-300 inline-flex items-center gap-1 hover:underline"
                  >
                    <UserX className="w-3 h-3" /> Verwijder
                  </button>}
                  {absent && existing.no_shows[pid] && <p className="w-full whitespace-pre-wrap break-words text-gray-600 dark:text-gray-300">{existing.no_shows[pid]}</p>}
                  {absenceFor === pid && !absent && !isCancelled && (
                    <div className="w-full space-y-3 rounded-lg bg-gray-50 p-3 dark:bg-gray-800">
                      <Field label="Interne notitie (optioneel)" hint="Alleen zichtbaar voor vrijwilligerscoördinatoren en beheerders.">
                        <textarea rows={2} className={INPUT_CLS} placeholder="Bijvoorbeeld: gebeld, geen gehoor" maxLength={1000} value={absenceNote} onChange={(event) => setAbsenceNote(event.target.value)} />
                      </Field>
                      <div className="flex flex-wrap gap-2">
                        <button type="button" className="btn-primary" disabled={absence.isPending} onClick={() => absence.mutate({ personId: pid, revert: false })}>No-show registreren</button>
                        <button type="button" className="btn-tertiary" disabled={absence.isPending} onClick={() => { absence.reset(); setAbsenceFor(null); setAbsenceNote(''); }}>Annuleren</button>
                      </div>
                    </div>
                  )}
                </li>
              );
            })}
          </ul>
        </section>
      )}
    </div>
  );
}

function Field({ label, hint, children }) {
  return (
    <label className="block">
      <span className="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">{label}</span>
      {children}
      {hint && <span className="block text-xs text-gray-500 dark:text-gray-400 mt-1">{hint}</span>}
    </label>
  );
}
