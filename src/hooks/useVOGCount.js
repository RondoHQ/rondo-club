import { useFilteredPeople } from '@/hooks/usePeople';

function useJustisCount(status) {
  return useFilteredPeople(
    {
      page: 1,
      perPage: 1,
      huidigeVrijwilliger: '1',
      vogRequired: '1',
      vogMissing: '1',
      vogOlderThanYears: 3,
      vogJustisStatus: status,
    },
    { staleTime: 5 * 60 * 1000 }
  );
}

/** Only the two Justis totals are displayed in the sidebar. */
export function useVOGCount() {
  const pending = useJustisCount('not_submitted');
  const submitted = useJustisCount('submitted');
  return {
    notSubmittedToJustis: pending.data?.total || 0,
    submittedToJustis: submitted.data?.total || 0,
    isLoading: pending.isLoading || submitted.isLoading,
  };
}
