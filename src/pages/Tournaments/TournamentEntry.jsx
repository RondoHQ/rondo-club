import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, CheckCircle2, CreditCard, ExternalLink, FileText, Loader2, Plus, Trash2, UserRound } from 'lucide-react';
import { ContentLoadingSpinner } from '@/components/LoadingSpinner';
import { useDocumentTitle } from '@/hooks/useDocumentTitle';
import {
  useAddTournamentTeams,
  useSaveTournamentEntryDraft,
  useSubmitTournamentEntry,
  useTournamentEntry,
} from '@/hooks/useTournaments';
import { formatTournamentCurrency, formatTournamentDate } from './tournamentFormatters';

function errorMessage(error) {
  return error?.response?.data?.message || error?.message || 'Er ging iets mis.';
}

function EntryEditor({ entry, additional = false, onDone }) {
  const addTeams = useAddTournamentTeams();
  const [requestId] = useState(() => crypto.randomUUID());
  const [version] = useState(entry.version);
  const saveDraft = useSaveTournamentEntryDraft();
  const submitEntry = useSubmitTournamentEntry();
  const initialRows = !additional && entry.draft_team_entries?.length ? entry.draft_team_entries : [{ sequence: 1, player_count: '' }];
  const [form, setForm] = useState({
    contact_person_id: entry.contact_person_id || 0,
    team_entries: initialRows.map((row) => ({ ...row })),
  });
  const [message, setMessage] = useState('');

  const payload = () => ({ ...form, version });
  const save = async () => {
    setMessage('');
    try {
      await saveDraft.mutateAsync({ id: entry.id, data: payload() });
    } catch { return; }
    setMessage('Concept opgeslagen. Andere kaderleden zien deze versie direct.');
  };
  const submit = async (event) => {
    event.preventDefault();
    setMessage('');
    try {
      if (additional) {
        await addTeams.mutateAsync({ id: entry.id, data: { ...payload(), request_id: requestId } });
        onDone();
      } else {
        await submitEntry.mutateAsync({ id: entry.id, data: payload() });
      }
    } catch { /* The mutation error is displayed below; retain the request ID for a safe retry. */ }
  };
  const updatePlayers = (index, value) => setForm((current) => ({
    ...current,
    team_entries: current.team_entries.map((row, rowIndex) => (rowIndex === index ? { ...row, player_count: value } : row)),
  }));
  const addTeam = () => setForm((current) => ({
    ...current,
    team_entries: [...current.team_entries, { sequence: current.team_entries.length + 1, player_count: '' }],
  }));
  const removeTeam = (index) => setForm((current) => ({
    ...current,
    team_entries: current.team_entries.filter((_, rowIndex) => rowIndex !== index).map((row, rowIndex) => ({ ...row, sequence: rowIndex + 1 })),
  }));
  const contactCandidates = [...(entry.contact_candidates || [])].sort((left, right) => Number(right.is_current_user) - Number(left.is_current_user));
  const selectedContact = contactCandidates.find((candidate) => candidate.person_id === Number(form.contact_person_id));

  const mutationError = saveDraft.error || submitEntry.error || addTeams.error;
  const pending = saveDraft.isPending || submitEntry.isPending || addTeams.isPending;
  const price = entry.tournament.pricing_rules.find((rule) => entry.age_number >= rule.min_age && entry.age_number <= rule.max_age)?.amount;
  return (
    <form onSubmit={submit}>
      <fieldset disabled={pending} className="min-w-0 space-y-6">
      <section className="card space-y-4 p-5">
        <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
          <div><h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">{additional ? 'Extra teams aanmelden' : 'Teams inschrijven'}</h2><p className="mt-1 text-sm text-gray-600 dark:text-gray-400">{additional ? 'Vul alleen de extra teams in. Deze aanvulling krijgt een eigen betaling.' : 'Vul per toernooiteam het aantal spelers in. De contactpersoon geldt voor alle teams hieronder.'}</p></div>
          <button type="button" className="btn-tertiary inline-flex items-center justify-center" onClick={addTeam}><Plus className="mr-2 h-4 w-4" />Team toevoegen</button>
        </div>
        <div className="space-y-3">{form.team_entries.map((team, index) => (
          <div key={team.sequence} className="flex items-end gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
            <label className="flex-1 text-sm font-medium text-gray-700 dark:text-gray-300">{entry.team_name} · {additional ? 'extra team' : 'team'} {index + 1}
              <input className="input mt-1" type="number" min="1" required placeholder="Aantal spelers" value={team.player_count} onChange={(event) => updatePlayers(index, event.target.value)} />
            </label>
            <button type="button" className="btn-tertiary p-2" aria-label={`Team ${index + 1} verwijderen`} disabled={form.team_entries.length === 1} onClick={() => removeTeam(index)}><Trash2 className="h-4 w-4" /></button>
          </div>
        ))}</div>
      </section>

      <section className="card space-y-4 p-5">
        <div><h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">Contactpersoon</h2><p className="mt-1 text-sm text-gray-600 dark:text-gray-400">Kies jezelf of een ander toegewezen kaderlid. Rondo gebruikt de gegevens uit het persoonsprofiel.</p></div>
        <div className="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="Contactpersoon">
          {contactCandidates.map((candidate) => {
            const checked = Number(form.contact_person_id) === candidate.person_id;
            return (
              <label key={candidate.person_id} className={`cursor-pointer rounded-lg border p-4 ${checked ? 'border-electric-cyan bg-cyan-50/60 dark:bg-cyan-950/20' : 'border-gray-200 dark:border-gray-700'}`}>
                <input className="sr-only" type="radio" name="contact_person_id" required checked={checked} value={candidate.person_id} onChange={() => setForm((current) => ({ ...current, contact_person_id: candidate.person_id }))} />
                <span className="flex items-start gap-3"><UserRound className="mt-0.5 h-5 w-5 text-bright-cobalt dark:text-electric-cyan" /><span><span className="font-medium text-gray-900 dark:text-gray-100">{candidate.is_current_user ? 'Ikzelf' : candidate.name}</span>{candidate.is_current_user ? <span className="block text-sm text-gray-600 dark:text-gray-300">{candidate.name}</span> : null}<span className="block text-xs text-gray-500">{candidate.role}</span>{!candidate.complete ? <span className="mt-1 block text-xs text-amber-700 dark:text-amber-300">E-mailadres of mobiel nummer ontbreekt</span> : null}</span></span>
              </label>
            );
          })}
        </div>
        {selectedContact ? <div className="rounded-lg bg-gray-50 p-3 text-sm text-gray-700 dark:bg-gray-800 dark:text-gray-300"><strong className="text-gray-900 dark:text-gray-100">{selectedContact.name}</strong><span className="mt-1 block">{selectedContact.email || 'Geen e-mailadres'} · {selectedContact.mobile || 'Geen mobiel nummer'}</span>{!selectedContact.complete ? <span className="mt-2 block text-amber-700 dark:text-amber-300">Vul de ontbrekende gegevens eerst aan in Rondo voordat je de inschrijving bevestigt.</span> : null}</div> : null}
      </section>

      {additional && price != null ? <p className="text-sm font-medium text-gray-900 dark:text-gray-100">Bij te betalen: {formatTournamentCurrency(Number(price) * form.team_entries.length)}</p> : null}
      {mutationError ? <div role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200">{errorMessage(mutationError)}</div> : null}
      {message ? <p className="text-sm text-green-700 dark:text-green-300">{message}</p> : null}
      <div className="flex flex-col-reverse justify-end gap-3 sm:flex-row">
        <button type="button" className="btn-tertiary" disabled={pending} onClick={additional ? onDone : save}>{additional ? 'Annuleren' : saveDraft.isPending ? 'Opslaan…' : 'Concept opslaan'}</button>
        <button className="btn-primary" disabled={pending}>{pending ? 'Bevestigen…' : additional ? 'Extra teams bevestigen' : 'Inschrijving bevestigen'}</button>
      </div>
      </fieldset>
    </form>
  );
}

function SubmittedEntry({ entry }) {
  return (
    <div className="space-y-6">
      {entry.payment_state === 'paid' ? (
        <div className="rounded-lg border border-green-200 bg-green-50 p-4 text-green-800 dark:border-green-900 dark:bg-green-950 dark:text-green-200">
          <div className="flex items-center font-semibold"><CheckCircle2 className="mr-2 h-5 w-5" />Ingeschreven en betaald</div>
          {entry.paid_at ? <p className="mt-1 text-sm">Ontvangen op {formatTournamentDate(entry.paid_at, true)}.</p> : null}
        </div>
      ) : null}
      {entry.payment_state === 'open' ? (
        <div className="rounded-lg border border-blue-200 bg-blue-50 p-4 text-blue-800 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-200">
          <div className="flex items-center font-semibold"><CreditCard className="mr-2 h-5 w-5" />Ingeschreven, betaling open</div>
          <p className="mt-1 text-sm">Betaal het volledige bedrag via de blijvende Mollie-betaallink.</p>
          <a className="btn-primary mt-4 inline-flex items-center" href={entry.payment_url}>
            Betaal nu <ExternalLink className="ml-2 h-4 w-4" />
          </a>
        </div>
      ) : null}
      {entry.payment_state === 'creating' ? (
        <div className="rounded-lg border border-blue-200 bg-blue-50 p-4 text-blue-800 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-200">
          <div className="flex items-center font-semibold"><Loader2 className="mr-2 h-5 w-5 animate-spin" />Betaallink wordt aangemaakt</div>
          <p className="mt-1 text-sm">Laad de pagina zo opnieuw om de actuele status te zien.</p>
        </div>
      ) : null}
      {entry.payment_state === 'error' || entry.payment_state === 'expired' ? (
        <div className="rounded-lg border border-blue-200 bg-blue-50 p-4 text-blue-800 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-200">
          <div className="flex items-center font-semibold"><Loader2 className="mr-2 h-5 w-5 animate-spin" />Betaallink wordt opnieuw aangemaakt</div>
          <p className="mt-1 text-sm">Rondo probeert dit automatisch opnieuw en mailt de betaallink zodra die klaarstaat.</p>
        </div>
      ) : null}
      {entry.payment_state === 'not_applicable' ? (
        <div className="rounded-lg border border-green-200 bg-green-50 p-4 text-green-800 dark:border-green-900 dark:bg-green-950 dark:text-green-200">
          <div className="flex items-center font-semibold"><CheckCircle2 className="mr-2 h-5 w-5" />Inschrijving bevestigd</div>
          <p className="mt-1 text-sm">Voor deze inschrijving is geen betaling nodig.</p>
        </div>
      ) : null}
      <section className="card p-5">
        <dl className="grid gap-4 md:grid-cols-3">
          <div><dt className="text-xs uppercase text-gray-500">Toernooiteams</dt><dd className="mt-1 font-semibold text-gray-900 dark:text-gray-100">{entry.registered_team_count}</dd></div>
          <div><dt className="text-xs uppercase text-gray-500">Spelers</dt><dd className="mt-1 font-semibold text-gray-900 dark:text-gray-100">{entry.player_count}</dd></div>
          <div><dt className="text-xs uppercase text-gray-500">Totaal</dt><dd className="mt-1 font-semibold text-gray-900 dark:text-gray-100">{formatTournamentCurrency(entry.total_amount)}</dd></div>
        </dl>
        <div className="mt-5 border-t border-gray-200 pt-5 dark:border-gray-700"><h2 className="font-semibold text-gray-900 dark:text-gray-100">Contactpersoon</h2><p className="mt-2 text-sm text-gray-600 dark:text-gray-300">{entry.contact_name}<br />{entry.contact_email}<br />{entry.contact_mobile}</p></div>
      </section>
    </div>
  );
}

export default function TournamentEntry() {
  const { id } = useParams();
  const [adding, setAdding] = useState(false);
  const { data: entry, isLoading, error } = useTournamentEntry(id);
  useDocumentTitle(entry ? `${entry.tournament.name} · ${entry.team_name}` : 'Toernooi-inschrijving');
  if (isLoading) return <ContentLoadingSpinner />;
  if (error) return <div className="card p-5 text-sm text-red-700 dark:text-red-300">{errorMessage(error)}</div>;

  return (
    <div className="space-y-6">
      <div>
        <Link to="/mijn-toernooien" className="mb-3 inline-flex items-center text-sm text-bright-cobalt dark:text-electric-cyan"><ArrowLeft className="mr-1 h-4 w-4" />Toernooien</Link>
        <h1 className="text-2xl font-semibold text-gray-900 dark:text-gray-100">{entry.tournament.name}</h1>
        <p className="mt-1 text-gray-600 dark:text-gray-400">{entry.team_name} · deadline {formatTournamentDate(entry.tournament.internal_deadline)}</p>
      </div>
      <section className="card space-y-4 p-5">
        {entry.tournament.description ? <div className="whitespace-pre-line text-sm text-gray-700 dark:text-gray-300">{entry.tournament.description}</div> : null}
        <div className="grid gap-3 md:grid-cols-2">{entry.tournament.schedule.map((row, index) => <div key={index} className="rounded-lg bg-gray-50 p-3 text-sm dark:bg-gray-800"><strong className="text-gray-900 dark:text-gray-100">{row.age_group}</strong><span className="mt-1 block text-gray-600 dark:text-gray-300">{formatTournamentDate(row.start_datetime, true)}{row.location ? ` · ${row.location}` : ''}</span></div>)}</div>
        <div className="grid gap-3 md:grid-cols-2">{entry.tournament.pricing_rules.map((row, index) => <div key={index} className="text-sm text-gray-600 dark:text-gray-300">O{row.min_age} t/m O{row.max_age}: <strong>{formatTournamentCurrency(row.amount)} per team</strong>{row.game_format ? ` · ${row.game_format}` : ''}</div>)}</div>
      </section>
      {entry.tournament.program_message || entry.tournament.program_url || entry.tournament.program_attachment_url ? (
        <section className="card space-y-4 p-5">
          <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">Toernooiprogramma</h2>
          {entry.tournament.program_message ? <div className="whitespace-pre-line text-sm text-gray-700 dark:text-gray-300">{entry.tournament.program_message}</div> : null}
          <div className="flex flex-wrap gap-3">
            {entry.tournament.program_attachment_url ? <a className="btn-secondary inline-flex items-center" href={entry.tournament.program_attachment_url} target="_blank" rel="noreferrer"><FileText className="mr-2 h-4 w-4" />Programmaboekje (PDF)<ExternalLink className="ml-2 h-4 w-4" /></a> : null}
            {entry.tournament.program_url ? <a className="btn-secondary inline-flex items-center" href={entry.tournament.program_url} target="_blank" rel="noreferrer">Open programma<ExternalLink className="ml-2 h-4 w-4" /></a> : null}
          </div>
        </section>
      ) : null}
      {entry.parent_entry_id ? <Link className="inline-flex min-h-11 items-center text-bright-cobalt underline dark:text-electric-cyan" to={`/mijn-toernooien/${entry.parent_entry_id}`}>Alle inschrijvingen van dit team</Link> : null}
      {entry.additional_entries?.length ? <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">Oorspronkelijke inschrijving</h2> : null}
      {entry.registration_status === 'submitted' ? <SubmittedEntry entry={entry} /> : entry.can_edit ? <EntryEditor key={`${entry.id}:${entry.version}`} entry={entry} /> : <div className="card p-5 text-sm text-amber-700 dark:text-amber-300">De interne deadline is verstreken. De toernooicoördinator kan de deadline verlengen.</div>}
      {(entry.additional_entries || []).map((addition, index) => (
        <section key={addition.id} className="space-y-4 border-t border-gray-200 pt-6 dark:border-gray-700">
          <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">Aanvulling {index + 1}</h2>
          {addition.registration_status === 'submitted' ? <SubmittedEntry entry={addition} /> : <Link className="btn-secondary inline-flex" to={`/mijn-toernooien/${addition.id}`}>Aanvulling afronden</Link>}
        </section>
      ))}
      {entry.can_add_teams ? (
        adding ? <EntryEditor key={`addition:${entry.id}`} entry={entry} additional onDone={() => setAdding(false)} /> :
          <button type="button" className="btn-primary inline-flex items-center" onClick={() => setAdding(true)}><Plus aria-hidden="true" className="mr-2 h-4 w-4" />Extra team aanmelden</button>
      ) : null}
    </div>
  );
}
