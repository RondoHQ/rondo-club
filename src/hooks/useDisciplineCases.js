import { useQuery } from '@tanstack/react-query';
import { wpApi, prmApi } from '@/api/client';
import { useCurrentUser } from './useCurrentUser';

// Query keys for cache management
export const disciplineCaseKeys = {
  all: ['discipline-cases'],
  lists: () => [...disciplineCaseKeys.all, 'list'],
  list: (filters) => [...disciplineCaseKeys.lists(), filters],
  byPerson: (personId) => [...disciplineCaseKeys.all, 'person', personId],
  seasons: ['seasons'],
  currentSeason: ['current-season'],
};

export function disciplineCasesQuery(seizoen = null, viewerId = null) {
  return {
    queryKey: disciplineCaseKeys.list({ seizoen, viewerId }),
    queryFn: async () => (await prmApi.getDisciplineList(seizoen ? { seizoen } : {})).data,
  };
}

export const uninvoicedDisciplineCountQuery = {
  queryKey: ['invoiced-case-ids', 'uninvoiced-count'],
  queryFn: async () => (await prmApi.getUninvoicedDisciplineCount()).data.count,
  staleTime: 30000,
};

export function disciplineTeamsQuery(userId) {
  return {
    queryKey: ['teams', 'discipline-activities', userId],
    queryFn: async () => {
      const response = await wpApi.getTeams({ per_page: 100, _fields: 'id,fields.activiteit' });
      return response.data;
    },
  };
}

/**
 * Hook to fetch discipline cases with optional season filter
 * @param {Object} options
 * @param {number|null} options.seizoen - Season term ID to filter by (null for all seasons)
 * @param {number|null} options.viewerId - Scope embedded names to the Fairplay viewer
 * @param {boolean} options.enabled - Whether to enable the query
 */
export function useDisciplineCases({ seizoen = null, viewerId = null, enabled = true } = {}) {
  return useQuery({
    ...disciplineCasesQuery(seizoen, viewerId),
    enabled,
  });
}

/**
 * Hook to fetch discipline cases for a specific person
 * @param {number} personId - Person post ID
 * @param {Object} options
 * @param {boolean} options.enabled - Whether to enable the query
 */
export function usePersonDisciplineCases(personId, { enabled = true } = {}) {
  const id = Number(personId);
  const { data: user } = useCurrentUser();
  return useQuery({
    queryKey: [...disciplineCaseKeys.byPerson(id), user?.id],
    queryFn: async () => (await prmApi.getDisciplineList({ person_id: id })).data,
    enabled: Number.isSafeInteger(id) && id > 0 && enabled,
  });
}

/**
 * Hook to fetch all seasons (seizoen taxonomy terms)
 */
export function useSeasons() {
  return useQuery({
    queryKey: disciplineCaseKeys.seasons,
    queryFn: async () => {
      const response = await wpApi.getSeasons();
      return response.data;
    },
  });
}

export function useCurrentSeasonId() {
  const { data: user } = useCurrentUser();
  const id = user?.current_discipline_season_id;
  // Older servers omit this field. A present null means all seasons.
  const fallback = useQuery({
    queryKey: disciplineCaseKeys.currentSeason,
    queryFn: async () => (await prmApi.getCurrentSeason()).data?.id ?? null,
    enabled: !!user && id === undefined,
  });
  return id === undefined ? fallback : { data: id, isLoading: false };
}
