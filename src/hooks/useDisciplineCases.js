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

export function disciplineCasesQuery(seizoen = null) {
  return {
    queryKey: disciplineCaseKeys.list({ seizoen }),
    queryFn: async () => {
      const params = {
        per_page: 100,
        _fields: 'id,fields',
        orderby: 'date',
        order: 'desc',
      };

      // Filter by season if specified
      if (seizoen) {
        params.seizoen = seizoen;
      }

      const response = await wpApi.getDisciplineCases(params);
      return response.data;
    },
  };
}

export function disciplineNamesQuery(userId, cases = []) {
  const personIds = [...new Set(cases.map(dc => dc.fields?.person).filter(Boolean))];
  return {
    queryKey: ['people', 'discipline-names', userId, personIds.join(',')],
    queryFn: async () => {
      if (personIds.length === 0) return [];
      const response = await wpApi.getPeople({
        per_page: 100,
        include: personIds.join(','),
        _fields: 'id,title.rendered,person_summary',
      });
      return response.data;
    },
    enabled: personIds.length > 0,
  };
}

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
 * @param {boolean} options.enabled - Whether to enable the query
 */
export function useDisciplineCases({ seizoen = null, enabled = true } = {}) {
  return useQuery({
    ...disciplineCasesQuery(seizoen),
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
  return useQuery({
    queryKey: disciplineCaseKeys.byPerson(personId),
    queryFn: async () => {
      const params = {
        per_page: 100,
        _fields: 'id,fields',
        orderby: 'date',
        order: 'desc',
      };

      // Fetch all and filter by person (native field meta queries can be unreliable)
      const response = await wpApi.getDisciplineCases(params);

      // Client-side filter (native field post_object returns integer)
      return response.data.filter(dc => dc.fields?.person === parseInt(personId, 10));
    },
    enabled: !!personId && enabled,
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
