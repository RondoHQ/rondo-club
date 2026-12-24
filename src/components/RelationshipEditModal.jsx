import { useEffect, useState, useRef } from 'react';
import { useForm, Controller } from 'react-hook-form';
import { X, Plus } from 'lucide-react';
import { useQuery } from '@tanstack/react-query';
import { wpApi } from '@/api/client';
import { getPersonName } from '@/utils/formatters';
import { useOnlineStatus } from '@/hooks/useOnlineStatus';
import { usePersonSearch } from '@/hooks/usePeople';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';

export function SearchablePersonSelector({ value, onChange, excludePersonId, initialPerson = null }) {
  const [searchTerm, setSearchTerm] = useState('');
  const [isOpen, setIsOpen] = useState(false);
  const [selectedPerson, setSelectedPerson] = useState(initialPerson);
  const inputRef = useRef(null);
  const dropdownRef = useRef(null);
  const trimmedSearchTerm = searchTerm.trim();
  const debouncedSearchTerm = useDebouncedValue(trimmedSearchTerm);
  const searchQuery = usePersonSearch(debouncedSearchTerm);
  const isSearching = trimmedSearchTerm !== debouncedSearchTerm || searchQuery.isFetching;

  const people = trimmedSearchTerm === debouncedSearchTerm
    ? (searchQuery.data || []).filter(person => Number(person.id) !== Number(excludePersonId))
    : [];

  useEffect(() => {
    if (!value) {
      setSelectedPerson(null);
    } else if (initialPerson && Number(initialPerson.id) === Number(value)) {
      setSelectedPerson(initialPerson);
    }
  }, [initialPerson, value]);

  useEffect(() => {
    const handleClickOutside = (event) => {
      if (
        dropdownRef.current &&
        !dropdownRef.current.contains(event.target) &&
        inputRef.current &&
        !inputRef.current.contains(event.target)
      ) {
        setIsOpen(false);
      }
    };

    document.addEventListener('mousedown', handleClickOutside);
    return () => document.removeEventListener('mousedown', handleClickOutside);
  }, []);

  const handleSelect = (person) => {
    setSelectedPerson(person);
    onChange(person.id);
    setSearchTerm('');
    setIsOpen(false);
  };

  const handleClear = () => {
    setSelectedPerson(null);
    onChange(null);
    setSearchTerm('');
    setIsOpen(false);
  };

  const displayValue = selectedPerson ? getPersonName(selectedPerson) : '';

  return (
    <div className="relative">
      <div className="relative">
        {selectedPerson && !isOpen ? (
          <div
            className="flex items-center justify-between input pr-8 cursor-text"
            onClick={() => setIsOpen(true)}
          >
            <span>{displayValue}</span>
            <button
              type="button"
              onClick={(e) => {
                e.stopPropagation();
                handleClear();
              }}
              className="absolute right-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300"
            >
              <X className="w-4 h-4" />
            </button>
          </div>
        ) : (
          <input
            ref={inputRef}
            type="text"
            value={searchTerm}
            onChange={(e) => {
              setSearchTerm(e.target.value);
              setIsOpen(true);
            }}
            onFocus={() => setIsOpen(true)}
            placeholder="Zoek naar een persoon..."
            className="input"
            autoFocus
            aria-busy={isSearching}
          />
        )}
      </div>

      {isOpen && (
        <div
          ref={dropdownRef}
          className="absolute z-10 w-full mt-1 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-lg max-h-48 overflow-y-auto"
        >
          {trimmedSearchTerm.length < 2 ? (
            <p className="px-4 py-2 text-gray-500 dark:text-gray-400 text-sm">Typ minimaal 2 tekens</p>
          ) : isSearching ? (
            <p className="px-4 py-2 text-gray-500 dark:text-gray-400 text-sm">Zoeken…</p>
          ) : searchQuery.isError ? (
            <p className="px-4 py-2 text-red-600 dark:text-red-400 text-sm">Zoeken is niet gelukt</p>
          ) : people.length > 0 ? (
            people.map(person => (
              <button
                key={person.id}
                type="button"
                onClick={() => handleSelect(person)}
                className={`w-full text-left px-4 py-2 hover:bg-gray-50 dark:hover:bg-gray-700 text-gray-900 dark:text-gray-50 ${
                  Number(value) === Number(person.id) ? 'bg-cyan-50 dark:bg-deep-midnight' : ''
                }`}
              >
                {getPersonName(person)}
              </button>
            ))
          ) : (
            <p className="px-4 py-2 text-gray-500 dark:text-gray-400 text-sm">Geen personen gevonden</p>
          )}
        </div>
      )}
    </div>
  );
}

export default function RelationshipEditModal({
  isOpen,
  onClose,
  onSubmit,
  isLoading,
  relationship = null,
  personId,
  onCreatePerson
}) {
  const isEditing = !!relationship;
  const isOnline = useOnlineStatus();

  // Fetch relationship types
  const { data: relationshipTypes = [], isLoading: isRelationshipTypesLoading } = useQuery({
    queryKey: ['relationship-types'],
    enabled: isOpen,
    queryFn: async () => {
      const response = await wpApi.getRelationshipTypes();
      return response.data;
    },
  });

  const { register, handleSubmit, reset, control, formState: { errors } } = useForm({
    defaultValues: {
      related_person_id: null,
      relationship_type_id: '',
      relationship_label: '',
    },
  });

  // Reset form when modal opens
  useEffect(() => {
    if (isOpen) {
      if (relationship) {
        reset({
          related_person_id: relationship.related_person_id || null,
          relationship_type_id: relationship.relationship_type_id ? String(relationship.relationship_type_id) : '',
          relationship_label: relationship.relationship_label || '',
        });
      } else {
        reset({
          related_person_id: null,
          relationship_type_id: '',
          relationship_label: '',
        });
      }
    }
  }, [isOpen, relationship, reset]);

  if (!isOpen) return null;

  const handleFormSubmit = (data) => {
    onSubmit({
      related_person_id: data.related_person_id || null,
      relationship_type_id: data.relationship_type_id ? parseInt(data.relationship_type_id, 10) : null,
      relationship_label: data.relationship_label || '',
    });
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
      <div className="bg-white dark:bg-gray-800 rounded-lg shadow-xl w-full max-w-lg mx-4 max-h-[90vh] overflow-hidden flex flex-col">
        <div className="flex items-center justify-between p-4 border-b border-gray-200 dark:border-gray-700">
          <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-50">{isEditing ? 'Relatie bewerken' : 'Relatie toevoegen'}</h2>
          <button
            onClick={onClose}
            className="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300"
            disabled={isLoading}
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        <form onSubmit={handleSubmit(handleFormSubmit)} className="flex flex-col flex-1 overflow-hidden">
          <div className="flex-1 overflow-y-auto p-4 space-y-4">
            {/* Related Person */}
            <div>
              <label className="label">Gerelateerde persoon *</label>
              <Controller
                name="related_person_id"
                control={control}
                rules={{ required: 'Selecteer een persoon' }}
                render={({ field }) => (
                  <SearchablePersonSelector
                    value={field.value}
                    onChange={field.onChange}
                    excludePersonId={parseInt(personId, 10)}
                    initialPerson={relationship?.related_person_id ? {
                      id: relationship.related_person_id,
                      name: relationship.person_name || '',
                    } : null}
                  />
                )}
              />
              {errors.related_person_id && (
                <p className="text-sm text-red-600 dark:text-red-400 mt-1">{errors.related_person_id.message}</p>
              )}
              {!isEditing && onCreatePerson && (
                <div className="mt-2">
                  <button
                    type="button"
                    onClick={onCreatePerson}
                    className="inline-flex items-center gap-1 text-sm text-electric-cyan dark:text-electric-cyan hover:text-bright-cobalt dark:hover:text-electric-cyan-light"
                  >
                    <Plus className="w-4 h-4" />
                    Nieuwe persoon toevoegen
                  </button>
                </div>
              )}
            </div>

            {/* Relationship Type */}
            <div>
              <label className="label">Type relatie</label>
              <select
                {...register('relationship_type_id')}
                className="input"
                disabled={isRelationshipTypesLoading || isLoading}
              >
                <option value="">Selecteer een type...</option>
                {relationshipTypes.map(type => (
                  <option key={type.id} value={type.id}>
                    {type.name}
                  </option>
                ))}
              </select>
            </div>

            {/* Custom Label */}
            <div>
              <label className="label">Aangepast label</label>
              <input
                {...register('relationship_label')}
                className="input"
                placeholder="bijv. Zwager"
                disabled={isLoading}
              />
              <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                Optioneel: Vervang het relatietype met een aangepast label
              </p>
            </div>
          </div>

          <div className="flex justify-end gap-2 p-4 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
            <button
              type="button"
              onClick={onClose}
              className="btn-secondary"
              disabled={isLoading}
            >
              Annuleren
            </button>
            <button
              type="submit"
              className={`btn-primary ${!isOnline ? 'opacity-50 cursor-not-allowed' : ''}`}
              disabled={!isOnline || isLoading}
            >
              {isLoading ? 'Opslaan...' : (isEditing ? 'Wijzigingen opslaan' : 'Relatie toevoegen')}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
