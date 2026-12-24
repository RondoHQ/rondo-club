import { User } from 'lucide-react';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';
import { useTodoPersonOptions } from '@/hooks/usePeople';

export default function TodoPersonOptions({ query, selectedIds, onSelect }) {
  const search = useDebouncedValue(query.trim(), 200);
  const { data, isLoading, isError, refetch, hasNextPage, fetchNextPage, isFetchingNextPage } = useTodoPersonOptions(search);
  const people = data?.pages.flatMap(page => page.people).filter(person => !selectedIds.includes(person.id)) || [];

  if (isLoading || query.trim() !== search) return <div className="p-3 text-center text-sm">Laden...</div>;

  return (
    <div className="overflow-y-auto max-h-48">
      {people.map(person => (
        <button
          key={person.id}
          type="button"
          onClick={() => onSelect(person.id)}
          className="w-full flex items-center gap-2 px-3 py-2 text-left hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
        >
          {person.thumbnail ? (
            <img src={person.thumbnail} alt="" className="w-6 h-6 rounded-full object-cover" />
          ) : (
            <div className="w-6 h-6 bg-gray-200 dark:bg-gray-600 rounded-full flex items-center justify-center">
              <User className="w-4 h-4 text-gray-500 dark:text-gray-400" />
            </div>
          )}
          <span className="text-sm text-gray-900 dark:text-gray-50 truncate">{person.name}</span>
        </button>
      ))}
      {isError ? (
        <button type="button" className="p-3 text-sm" onClick={() => data ? fetchNextPage() : refetch()}>
          Laden mislukt. Opnieuw proberen
        </button>
      ) : hasNextPage ? (
        <button type="button" className="p-3 text-sm" disabled={isFetchingNextPage} onClick={() => fetchNextPage()}>
          {isFetchingNextPage ? 'Laden...' : 'Meer leden laden'}
        </button>
      ) : !people.length && <div className="p-3 text-center text-sm">Geen leden gevonden</div>}
    </div>
  );
}
