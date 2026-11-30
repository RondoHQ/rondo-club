import { cloneElement, useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Link, Navigate, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import api from '@/api/client';

const votingButtonClass = 'btn bg-linear-to-br from-cyan-800 to-blue-700 text-white hover:from-cyan-900 hover:to-blue-800 focus:ring-cyan-700';

const endpoint = '/rondo/v1/alv';

function localTime(timestamp, timezone) {
  const date = new Date(timestamp * 1000);
  try {
    return date.toLocaleString('nl-NL', { timeZone: timezone, dateStyle: 'long', timeStyle: 'short' });
  } catch {
    // WordPress also supports fixed UTC offsets.
    const [, sign, hour, minute] = /^([+-])(\d\d):(\d\d)$/.exec(timezone) ?? [];
    const offset = (sign === '-' ? -1 : 1) * (Number(hour) * 60 + Number(minute));
    return new Date(date.getTime() + offset * 60000).toLocaleString('nl-NL', { timeZone: 'UTC', dateStyle: 'long', timeStyle: 'short' });
  }
}

function fields(event) {
  event.preventDefault();
  return Object.fromEntries(new FormData(event.currentTarget));
}

function Result({ result, title = result.title }) {
  return (
    <div className="space-y-2">
      <h3 className="font-semibold">{title}</h3>
      <dl>
        {result.options.map((option, index) => (
          <div key={option} className="flex justify-between gap-4 border-b py-1">
            <dt>{option}</dt><dd>{result.totals[index]}</dd>
          </div>
        ))}
      </dl>
    </div>
  );
}

function Question({ question, manage, act, pending, embedded = false, preview = false, order }) {
  const [choice, setChoice] = useState('');
  const status = { draft: 'Concept', open: 'Open', closed: 'Gesloten' };
  return (
    <article className={embedded ? 'space-y-3 rounded-lg border border-slate-200 bg-white p-4 text-slate-900' : 'card space-y-3 p-5'}>
      <div className="flex flex-wrap items-start justify-between gap-2">
        <h3 className={embedded ? 'text-lg font-semibold leading-snug text-slate-900' : 'font-semibold'}>{question.title}</h3>
        {order && (
          <div className="flex gap-2" role="group" aria-label={`Volgorde van ${question.title}`}>
            <button type="button" className="btn-secondary" aria-label={`Verplaats omhoog: ${question.title}`} disabled={pending || order.first} onClick={() => act('move_question', { question: question.id, direction: 'up' })}>↑ Omhoog</button>
            <button type="button" className="btn-secondary" aria-label={`Verplaats omlaag: ${question.title}`} disabled={pending || order.last} onClick={() => act('move_question', { question: question.id, direction: 'down' })}>↓ Omlaag</button>
          </div>
        )}
      </div>
      <p className={embedded ? 'text-sm text-slate-600' : 'text-sm text-gray-500'}>
        {question.secret ? 'Geheime stemming' : 'Open stemming'} · {status[question.state]}
      </p>
      {manage && <p>Uitgebrachte stemmen {question.turnout}</p>}
      {manage && question.totals && <Result result={question} title={question.state === 'open' ? 'Tussenstand' : 'Uitslag'} />}
      {!preview && question.voted && <p role="status">Je stem is ontvangen.</p>}
      {preview && question.state === 'open' && <ul className="list-inside list-disc">{question.options.map((option) => <li key={option}>{option}</li>)}</ul>}
      {!preview && question.state === 'open' && question.can_vote && !question.voted && (
        <form className="space-y-3" onSubmit={(event) => {
          event.preventDefault();
          if (choice !== '' && !pending) {
            act('vote', { question: question.id, choice: Number(choice), version: question.revision });
          }
        }}>
          <fieldset>
            <legend>Kies één antwoord</legend>
            {question.options.map((option, index) => (
              <label className="flex items-center gap-2 py-1" key={option}>
                <input type="radio" name={question.id} checked={choice === String(index)} onChange={() => setChoice(String(index))} />
                {option}
              </label>
            ))}
          </fieldset>
          <button className={votingButtonClass} disabled={pending || choice === ''}>Stem uitbrengen</button>
        </form>
      )}
      {manage && question.state === 'draft' && (
        <div className="flex flex-wrap gap-3">
          <button type="button" className="btn-secondary" disabled={pending} onClick={() => {
            if (window.confirm(`Wil je de conceptvraag “${question.title}” verwijderen?`)) {
              act('delete_question', { question: question.id });
            }
          }}>Conceptvraag verwijderen</button>
        </div>
      )}
      {manage && question.state === 'open' && question.can_edit && (
        <button type="button" className="btn-secondary" disabled={pending} onClick={() => act('draft_question', { question: question.id })}>Terug naar concept</button>
      )}
      {manage && question.can_edit && (
        <details>
          <summary className="cursor-pointer font-medium">Stemvraag bewerken</summary>
          <form className="mt-3 space-y-3" onSubmit={(event) => act('edit_question', { ...fields(event), question: question.id, version: question.revision })}>
            <label className="block">Vraag<input className="input block w-full" name="title" defaultValue={question.title} required /></label>
            <label className="block">Eén antwoordoptie per regel<textarea className="input block w-full" name="options" rows={4} defaultValue={question.options.join('\n')} required /></label>
            <label className="flex items-center gap-2"><input type="checkbox" name="secret" value="1" defaultChecked={question.secret} />Geheime stemming</label>
            <button className="btn-primary" disabled={pending}>Wijzigingen opslaan</button>
          </form>
        </details>
      )}
      {manage && question.open_votes?.length > 0 && (
        <details>
          <summary>Individuele stemmen</summary>
          <ul>{question.open_votes.map((vote) => <li key={vote.id}>{vote.name} · {question.options[vote.choice]}</li>)}</ul>
        </details>
      )}
    </article>
  );
}

function VotingDialog({ questions, act, pending, error, onClose, preview = false }) {
  const dialog = useRef(null);
  const [selectedId, setSelectedId] = useState(null);
  const remaining = questions.filter((question) => preview || !question.voted);
  const selected = remaining.findIndex((question) => question.id === selectedId);
  const index = Math.max(0, selected);
  const question = remaining[index];

  useEffect(() => {
    const element = dialog.current;
    if (element && !element.open) element.showModal();
  }, []);

  return (
    <dialog ref={dialog} aria-labelledby="alv-voting-title" onClose={onClose}
      className="fixed inset-0 m-auto max-h-[85dvh] w-11/12 max-w-xl overflow-y-auto rounded-xl border border-slate-200 bg-white p-5 text-slate-900 shadow-xl backdrop:bg-slate-950/60 sm:p-6">
      <div className="mb-4 flex items-center justify-between gap-4">
        <h2 id="alv-voting-title" className="text-xl font-semibold">Stemmen</h2>
        <button type="button" className="btn-secondary" onClick={() => dialog.current?.close()}>Sluiten</button>
      </div>
      {error && <p role="alert" className="mb-3 text-red-700">{error}</p>}
      {question ? (
        <div className="space-y-4">
          <p role="status" className="text-sm text-slate-600">{preview ? `Vraag ${index + 1} van ${questions.length} · Voorbeeld` : `${questions.length - remaining.length} van ${questions.length} stemmen ontvangen`}</p>
          <Question key={`${question.id}:${question.revision ?? ''}`} question={question} embedded preview={preview} act={act} pending={pending} />
          {remaining.length > 1 && (
            <div className="flex justify-between gap-3">
              <button type="button" className="btn-secondary" disabled={pending || index === 0} onClick={() => setSelectedId(remaining[index - 1].id)}>Vorige vraag</button>
              <button type="button" className="btn-secondary" disabled={pending || index === remaining.length - 1} onClick={() => setSelectedId(remaining[index + 1].id)}>Volgende vraag</button>
            </div>
          )}
        </div>
      ) : (
        <p role="status">{questions.length ? 'Al je stemmen zijn ontvangen.' : 'Er zijn geen open stemvragen meer.'}</p>
      )}
    </dialog>
  );
}

function PageForm({ page, closedQuestions, pending, act }) {
  return (
    <form className="space-y-3" onSubmit={(event) => act('save_page', {
      ...fields(event), page: page?.id, version: page?.version,
    })}>
      <label className="block">Titel<input className="input block w-full" name="title" defaultValue={page?.title} required /></label>
      <label className="block">HTML<textarea className="input block w-full font-mono" name="html" rows={6} defaultValue={page?.html} /></label>
      {closedQuestions.length > 0 && (
        <label className="block">Uitslag opnemen
          <select className="input block" name="result_question">
            <option value="">{page?.result ? 'Bestaande uitslag behouden' : 'Geen uitslag'}</option>
            {closedQuestions.map((question) => <option key={question.id} value={question.id}>{question.title}</option>)}
          </select>
        </label>
      )}
      <button className="btn-primary" disabled={pending}>Concept opslaan</button>
    </form>
  );
}

function Page({ page, rights, closedQuestions, act, pending }) {
  const editable = rights.edit || rights.approve || rights.publish;
  const statuses = { draft: 'Concept', review: 'Ter goedkeuring', approved: 'Goedgekeurd', published: 'Gepubliceerd' };
  const actions = [
    ['submit', 'Ter goedkeuring indienen', 'draft', rights.edit],
    ['approve', 'Goedkeuren', 'review', rights.approve],
    ['return', 'Terug naar concept', 'review', rights.approve],
    ['publish', 'Publiceren voor leden', 'approved', rights.publish],
  ];
  return (
    <article className="card space-y-3 p-5">
      <h3 className="font-semibold">{page.title}</h3>
      {editable && <p className="text-sm text-gray-500">{statuses[page.state]}</p>}
      <div className="prose dark:prose-invert" dangerouslySetInnerHTML={{ __html: page.html }} />
      {page.result && <Result result={page.result} />}
      <div className="flex flex-wrap gap-2">
        {actions.filter(([, , state, allowed]) => allowed && page.state === state).map(([action, label]) => (
          <button key={action} className="btn-secondary" disabled={pending} onClick={() => act(action, { page: page.id, version: page.version })}>
            {label}
          </button>
        ))}
      </div>
      {rights.edit && page.state !== 'review' && (
        <details>
          <summary>Pagina bewerken</summary>
          <PageForm key={page.version} page={page} closedQuestions={closedQuestions} act={act} pending={pending} />
        </details>
      )}
    </article>
  );
}

const votingShortcodes = /<p(?:\s[^>]*)?>\s*\[(alv_stemmingen|alv_stemknop)([^\]]*)\]\s*<\/p>|<[^>]*>|\[(alv_stemmingen|alv_stemknop)([^\]]*)\]/gi;

function PublicationContent({ html, voting, votingButton, previewPath }) {
  const content = useRef(null);
  const [targets, setTargets] = useState([]);
  const markup = useMemo(() => ({
    __html: html.replace(votingShortcodes, (match, paragraph, paragraphAttrs, inline, inlineAttrs) => {
      const name = (paragraph ?? inline)?.toLowerCase();
      if (!name) return match;

      const attributes = paragraphAttrs ?? inlineAttrs;
      const label = attributes.match(/^\s+tekst\s*=\s*(?:"([^"]*)"|'([^']*)'|“([^”]*)”)\s*$/i);
      const text = (label?.[1] ?? label?.[2] ?? label?.[3] ?? '').replaceAll('"', '&quot;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
      return '<span class="not-prose block" data-alv-shortcode="' + name + '" data-alv-label="' + text + '"></span>';
    }),
  }), [html]);
  useEffect(() => {
    setTargets(Array.from(content.current.querySelectorAll('[data-alv-shortcode]')));
    if (previewPath) {
      for (const link of content.current.querySelectorAll('a[href]')) {
        const url = new URL(link.href, window.location.href);
        if (url.origin === window.location.origin && (url.pathname === previewPath || url.pathname.startsWith(previewPath + '/pagina/'))) {
          url.searchParams.set('weergave', 'leden');
          link.href = url.href;
        }
      }
    }
  }, [markup, previewPath]);
  return (
    <>
      <div ref={content} className="prose max-w-none overflow-x-auto" dangerouslySetInnerHTML={markup} />
      {targets.map((target, index) => createPortal(
        target.dataset.alvShortcode === 'alv_stemknop'
          ? votingButton && cloneElement(votingButton, null, target.dataset.alvLabel.trim() || votingButton.props.children)
          : voting,
        target,
        index,
      ))}
    </>
  );
}

function EmbeddedVoting({ meeting, act, pending, preview }) {
  const questions = (preview || meeting.eligible) ? meeting.questions.filter((question) => question.state !== 'draft') : [];
  return (
    <section className="not-prose my-6 space-y-3" aria-label="Stemmingen">
      <h3 className="text-lg font-semibold">Stemmingen</h3>
      {questions.some((question) => question.state === 'open') && <p>Online stemmen sluit bij de start van de ALV.</p>}
      {questions.length === 0 && <p>Er zijn geen stemvragen beschikbaar.</p>}
      {questions.map((question) => (
        <Question key={`${question.id}:${question.revision ?? ''}`} question={question} embedded preview={preview} act={act} pending={pending} />
      ))}
    </section>
  );
}

function Publication({ pages, meetingId, selectedId, frontId, voting, votingButton, publishedPreview = false }) {
  const visiblePages = pages.filter((page) => !page.hidden);
  const current = visiblePages.find((page) => String(page.id) === selectedId)
    ?? visiblePages.find((page) => page.id === frontId) ?? visiblePages[0];
  if (!current) return null;
  return (
    <article className="space-y-5 rounded-md border border-slate-200 bg-white p-6 text-slate-900 shadow-sm sm:p-10">
      <h2 className="text-2xl font-semibold tracking-tight">{current.title}</h2>
      {!/\[alv_stemknop(?:\s[^\]]*)?\]/i.test(current.html) && votingButton}
      <PublicationContent key={current.id} html={current.html} voting={voting} votingButton={votingButton} previewPath={publishedPreview ? `/alv/${meetingId}` : null} />
      {current.files.length > 0 && (
        <ul className="space-y-1">
          {current.files.map((file) => <li key={file.id}><a className="underline" href={file.url}>{file.title}</a></li>)}
        </ul>
      )}
    </article>
  );
}

function SecretaryResults({ results }) {
  return (
    <section className="space-y-3" aria-labelledby="alv-secretary-results">
      <h2 id="alv-secretary-results" className="text-xl font-semibold">Tussenstand</h2>
      {results.length === 0 ? <p>Er zijn nog geen stemmingen.</p> : (
        <div className="overflow-x-auto">
          <table className="w-full text-left" aria-labelledby="alv-secretary-results">
            <thead>
              <tr>
                <th scope="col" className="py-2 pr-4">Stemvraag</th>
                <th scope="col" className="py-2 pr-4">Stemmen per antwoord</th>
                <th scope="col" className="py-2 text-right">Totaal</th>
              </tr>
            </thead>
            <tbody>
              {results.map(({ id, title, options, totals }) => (
                <tr key={id} className="border-b align-top">
                  <th scope="row" className="py-2 pr-4 font-normal">{title}</th>
                  {totals ? (
                    <>
                      <td className="py-2 pr-4">{options.map((option, index) => `${option} (${totals[index]})`).join(' · ')}</td>
                      <td className="py-2 text-right tabular-nums">{totals.reduce((sum, count) => sum + count, 0)}</td>
                    </>
                  ) : <td className="py-2" colSpan={2}>Tussenstand niet beschikbaar</td>}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  );
}

function Secretary({ meeting, act, pending }) {
  const [search, setSearch] = useState('');
  const [presentOnly, setPresentOnly] = useState(false);
  const [question, setQuestion] = useState('');
  const { people, guests, questions } = meeting.secretary;
  const visible = people.filter((person) => (!presentOnly || person.present)
    && person.name.toLocaleLowerCase('nl-NL').includes(search.trim().toLocaleLowerCase('nl-NL')));
  return (
    <section className="space-y-4">
      <p>{people.filter((person) => person.present).length + guests.length} aanwezig</p>
      <div className="flex flex-wrap items-end gap-4">
        <label>Zoek op naam<input className="input block" value={search} onChange={(event) => setSearch(event.target.value)} /></label>
        <label>Stemvraag
          <select className="input block" value={question} onChange={(event) => setQuestion(event.target.value)}>
            <option value="">Alle stemvragen</option>
            {Object.entries(questions).map(([id, title]) => <option value={id} key={id}>{title}</option>)}
          </select>
        </label>
        <label className="flex items-center gap-2"><input type="checkbox" checked={presentOnly} onChange={(event) => setPresentOnly(event.target.checked)} />Alleen aanwezigen</label>
      </div>
      <div className="overflow-x-auto">
        <table className="w-full text-left">
          <thead><tr><th>Naam</th><th>Aanwezig</th><th>Stemdeelname</th></tr></thead>
          <tbody>
            {visible.map((person) => (
              <tr key={person.id} className="border-b">
                <th scope="row" className="py-2 font-normal">{person.name}</th>
                <td><input type="checkbox" aria-label={`Aanwezig: ${person.name}`} checked={person.present} disabled={pending} onChange={(event) => act('attendance', { person: person.id, present: event.target.checked })} /></td>
                <td>{question
                  ? (person.voted.includes(question) ? 'Gestemd' : person.eligible ? 'Nog niet gestemd' : 'Geen stemrecht')
                  : (person.eligible || person.voted.length > 0) ? `${person.voted.length} van ${Object.keys(questions).length}` : 'Geen stemrecht'}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <div className="card space-y-3 p-4">
        <h2 className="font-semibold">Overige aanwezigen</h2>
        <form className="flex flex-wrap items-end gap-2" onSubmit={(event) => act('guest_add', fields(event))}>
          <label>Naam<input className="input block" name="title" required /></label>
          <button className="btn-secondary" disabled={pending}>Aanwezige toevoegen</button>
        </form>
        <ul>{guests.map((guest) => <li key={guest.id} className="flex items-center justify-between gap-2 py-2">{guest.name}<button type="button" className="btn-secondary" disabled={pending} onClick={() => act('guest_remove', { person: guest.id })}>Verwijderen</button></li>)}</ul>
      </div>
    </section>
  );
}

export default function Alv({ secretary = false }) {
  const { id, pageId } = useParams();
  const [searchParams] = useSearchParams();
  const [votingOpen, setVotingOpen] = useState(false);
  const navigate = useNavigate();
  const client = useQueryClient();
  const url = id ? `${endpoint}/${id}` : endpoint;
  const query = useQuery({
    queryKey: ['alv', id],
    gcTime: 0,
    queryFn: async () => (await api.get(url)).data,
    refetchInterval: id ? 10000 : false,
  });
  const mutation = useMutation({
    mutationFn: async ({ action, ...data }) => (await api.post(url, { action, ...data })).data,
    onError: async (error) => {
      if (error.response?.status === 409) await client.invalidateQueries({ queryKey: ['alv', id] });
    },
    onSuccess: async (data) => {
      if (!id && data.id) navigate(`/alv/${data.id}`);
      await client.invalidateQueries({ queryKey: ['alv'] });
    },
  });
  const act = (action, data) => mutation.mutate({ action, ...data });
  const { isPending: pending } = mutation;
  if (query.isPending) return <p>ALV laden…</p>;
  if (query.isError || !query.data) return <p role="alert">{query.error?.response?.data?.message ?? 'De ALV kon niet worden geladen.'}</p>;
  const { meetings, rights, timezone } = query.data;
  if (!id && searchParams.get('weergave') !== 'overzicht') {
    const upcoming = meetings.filter((item) => item.starts * 1000 > Date.now());
    if (upcoming.length === 1) return <Navigate to={`/alv/${upcoming[0].id}`} replace />;
  }
  const meeting = id ? meetings[0] : null;
  const hasDraft = Array.isArray(meeting?.draft_tree);
  const publishedPreview = hasDraft && searchParams.get('weergave') === 'leden';
  const showingDraft = hasDraft && !publishedPreview;
  const meetingPath = `/alv/${id}`;
  const pagePath = pageId ? `${meetingPath}/pagina/${pageId}` : meetingPath;
  const documentTree = showingDraft ? meeting.draft_tree : meeting?.tree;
  const frontId = showingDraft ? meeting.draft_front : meeting?.published_front;
  const votingEmbedded = documentTree?.some((page) => !page.hidden && /\[alv_stemmingen\]/i.test(page.html));
  const votingQuestions = meeting?.questions.filter((question) => question.state === 'open' && (publishedPreview || question.can_vote)) ?? [];
  const closedQuestions = meeting?.questions.filter((question) => question.state === 'closed') ?? [];

  if (secretary) {
    return (
      <div className="space-y-5">
        <Link className="underline" to={`/alv/${id}`}>Terug naar de ALV</Link>
        <h1 className="text-2xl font-semibold">{meeting ? `Secretaris · ${meeting.title}` : 'Secretaris'}</h1>
        {meeting?.secretary && <SecretaryResults results={meeting.secretary.results ?? []} />}
        <h2 className="text-xl font-semibold">Presentielijst en stemdeelname</h2>
        {mutation.isError && <p role="alert">{mutation.error?.response?.data?.message ?? 'De wijziging kon niet worden opgeslagen.'}</p>}
        {meeting?.secretary ? <Secretary meeting={meeting} act={act} pending={pending} /> : <p>Je hebt geen toegang tot de presentielijst.</p>}
      </div>
    );
  }

  const votingButton = votingQuestions.length > 0 && (
    <button type="button" className={votingButtonClass} aria-haspopup="dialog" onClick={() => {
      mutation.reset();
      setVotingOpen(true);
    }}>Stemmen</button>
  );
  const votingDialog = votingOpen && (
    <VotingDialog preview={publishedPreview} questions={votingQuestions} act={act} pending={pending}
      error={!publishedPreview && mutation.isError ? (mutation.error?.response?.data?.message ?? 'Je stem kon niet worden opgeslagen.') : null}
      onClose={() => setVotingOpen(false)} />
  );

  if (publishedPreview) {
    return (
      <div className="space-y-5">
        <Link className="underline" to={pagePath}>Terug naar concept</Link>
        {pageId && <Link to={`${meetingPath}?weergave=leden`} className="underline">Terug naar de agenda</Link>}
        {votingDialog}
        {meeting.tree?.length > 0 ? (
          <Publication pages={meeting.tree} meetingId={id} selectedId={pageId} frontId={frontId} votingButton={votingButton} voting={<EmbeddedVoting meeting={meeting} preview />} publishedPreview />
        ) : <p>Er zijn geen ALV-pagina’s gepubliceerd.</p>}
      </div>
    );
  }

  return (
    <div className="space-y-5">
      {meeting && <Link to="/alv?weergave=overzicht" className="underline">Alle ALV’s</Link>}
      {!meeting && <h1 className="text-2xl font-semibold">ALV</h1>}
      {meeting && pageId && <Link className="underline" to={meetingPath}>Terug naar de agenda</Link>}
      {mutation.isError && <p role="alert" className="text-red-700">{mutation.error?.response?.data?.message ?? 'De wijziging kon niet worden opgeslagen.'}</p>}
      {!meeting ? (
        <>
          {meetings.length === 0 && <p>Er zijn geen ALV’s beschikbaar.</p>}
          {meetings.map((item) => (
            <Link key={item.id} to={`/alv/${item.id}`} className="card block p-4">
              <span className="font-semibold">{item.title}</span>
              <span className="block">{localTime(item.starts, timezone)}</span>
            </Link>
          ))}
          {rights.manage && (
            <form className="card space-y-3 p-5" onSubmit={(event) => act('create', fields(event))}>
              <h2 className="font-semibold">Nieuwe ALV</h2>
              <label className="block">Titel<input className="input block w-full" name="title" required /></label>
              <label className="block">ALV-start ({timezone})<input className="input block" name="starts" type="datetime-local" required /></label>
              <button className="btn-primary" disabled={pending}>ALV aanmaken</button>
            </form>
          )}
        </>
      ) : (
        <>
          {votingDialog}
          {!documentTree?.length && votingButton}
          <section className="space-y-3">
            {(meeting.admin_pages_url || meeting.pages.length > 0) && <h2 className="text-lg font-semibold">ALV-pagina’s</h2>}
            {meeting.admin_pages_url && <a className="underline" href={meeting.admin_pages_url}>ALV-pagina’s beheren in WordPress</a>}
            {showingDraft && (
              <div className="flex flex-wrap items-center gap-3">
                <p>Conceptweergave · alleen voor beheerders</p>
                <Link className="btn-secondary" to={`${pagePath}?weergave=leden`}>Bekijk gepubliceerde versie</Link>
              </div>
            )}
            {documentTree?.length > 0 && <Publication pages={documentTree} meetingId={id} selectedId={pageId} frontId={frontId} votingButton={votingButton} voting={<EmbeddedVoting meeting={meeting} act={act} pending={pending} preview={showingDraft} />} />}
            {meeting.pages.length === 0 && !documentTree?.length && <p>Er zijn geen pagina’s beschikbaar.</p>}
            {meeting.pages.map((page) => (
              <Page key={page.id} page={page} rights={meeting.wordpress_pages ? {} : rights} closedQuestions={closedQuestions} act={act} pending={pending} />
            ))}
            {rights.edit && !meeting.wordpress_pages && (
              <details className="card p-5">
                <summary>Nieuwe ALV-pagina</summary>
                <PageForm closedQuestions={closedQuestions} act={act} pending={pending} />
              </details>
            )}
          </section>
          {meeting.secretary && <Link className="btn-secondary inline-flex" to={`/alv/${id}/secretaris`}>Presentielijst en stemdeelname</Link>}
          {rights.manage && (
            <section className="card space-y-3 p-5">
              <h2 className="font-semibold">Stemlijst</h2>
              <p>{meeting.frozen ? 'Definitief' : 'Voorlopig'} · {meeting.roster.length} stemgerechtigden</p>
              {!meeting.frozen && (
                <form className="flex flex-wrap items-end gap-3" onSubmit={(event) => act('reschedule', fields(event))}>
                  <label>Nieuwe ALV-start ({timezone})<input className="input block" name="starts" type="datetime-local" required /></label>
                  <button className="btn-secondary" disabled={pending}>Starttijd wijzigen</button>
                </form>
              )}
              <details>
                <summary>Stemgerechtigden bekijken</summary>
                <p>{meeting.roster.filter((person) => !person.linked).length} zonder gekoppeld account</p>
                <ul className="mt-2 max-h-72 overflow-auto">
                  {meeting.roster.map((person) => <li key={person.id}>{person.name}{!person.linked && ' · Geen gekoppeld account'}</li>)}
                </ul>
              </details>
            </section>
          )}
          {(rights.manage || (meeting.eligible && !votingEmbedded)) && (
            <section className="space-y-3">
              <h2 className="text-lg font-semibold">Stemmingen</h2>
              {(rights.manage || meeting.questions.some((question) => question.state === 'open')) && <p className="text-sm text-gray-500">Alle stemvragen sluiten bij de start van de ALV.</p>}
              {rights.manage && meeting.questions.some((question) => question.state === 'draft') && (
                <p className="text-sm text-gray-500">Conceptvragen openen tegelijk zodra de hele ALV voor leden wordt gepubliceerd.</p>
              )}
              {meeting.questions.length === 0 && <p>Er zijn nog geen stemvragen.</p>}
              {meeting.questions.map((question, index) => (
                <Question key={`${question.id}:${question.revision ?? ''}`} question={question} manage={rights.manage} act={act} pending={pending} order={rights.manage && meeting.questions.length > 1 ? { first: index === 0, last: index === meeting.questions.length - 1 } : null} />
              ))}
              {rights.manage && (
                <form className="card space-y-3 p-5" onSubmit={(event) => act('question', fields(event))}>
                  <h3 className="font-semibold">Nieuwe stemvraag</h3>
                  <label className="block">Vraag<input className="input block w-full" name="title" required /></label>
                  <label className="block">Eén antwoordoptie per regel<textarea className="input block w-full" name="options" rows={3} required /></label>
                  <label className="flex items-center gap-2"><input type="checkbox" name="secret" value="1" defaultChecked />Geheime stemming</label>
                  <button className="btn-primary" disabled={pending}>Stemvraag toevoegen</button>
                </form>
              )}
            </section>
          )}

        </>
      )}
    </div>
  );
}
