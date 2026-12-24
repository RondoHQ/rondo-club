import { useState } from 'react';
import { TRAINING_DAYS, fieldPart, trainingDateLabel, trainingListBlocks, toMinutes, toTime } from '@/utils/training';

export default function TrainingList({ blocks, pitches, day }) {
  const [cancellationsOnly, setCancellationsOnly] = useState(false);
  const visible = trainingListBlocks(blocks, day, cancellationsOnly);
  return (
    <div className="space-y-4">
      <label className="inline-flex items-center gap-2 text-sm font-medium">
        <input type="checkbox" checked={cancellationsOnly} onChange={event => setCancellationsOnly(event.target.checked)} />
        Alleen trainingen met afmeldingen
      </label>
      {!visible.length && <p role="status">{cancellationsOnly ? 'Geen afmeldingen' : 'Geen trainingen'} {day ? 'op deze dag' : 'in deze week'}.</p>}
      {TRAINING_DAYS.map((name, index) => {
        const daily = visible.filter(block => block.day === index + 1);
        if (!daily.length) return null;
        return (
          <section key={name} className="card overflow-hidden">
            <h2 className="bg-gray-50 px-4 py-3 font-semibold dark:bg-gray-900">{name} {trainingDateLabel(daily[0].date)}</h2>
            <ul className="divide-y divide-gray-200 dark:divide-gray-700">
              {daily.map(block => (
                <li key={block.block_id} className="grid gap-2 px-4 py-3 text-sm sm:grid-cols-[8rem_1fr_2fr]">
                  <span className="font-semibold tabular-nums">{block.start}–{toTime(toMinutes(block.start) + block.duration)}</span>
                  <span>{pitches.find(pitch => pitch.id === block.pitch_id)?.name} · {fieldPart(block)}</span>
                  <div className="space-y-1">
                    {block.label && <p className="font-medium">{block.label}</p>}
                    {block.attendance.map(team => (
                      <div key={team.team_id} className="flex flex-wrap items-center justify-between gap-2">
                        <span>{team.name}</span>
                        {team.cancelled
                          ? <span className="rounded bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-800 dark:bg-red-950 dark:text-red-200">Afgemeld</span>
                          : <span className="text-xs text-gray-600 dark:text-gray-300">Gaat door</span>}
                      </div>
                    ))}
                  </div>
                </li>
              ))}
            </ul>
          </section>
        );
      })}
    </div>
  );
}
