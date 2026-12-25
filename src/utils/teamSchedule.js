/**
 * Pick what the team tab shows from the normal request and the one for the stored schedule.
 * The normal answer always wins, also when the stored one arrives later. Until there is a new
 * normal answer, also when another visitor's request is fetching it, the schedule is `refreshing`
 * or `outdated`, and the page must say so.
 */
export function currentSchedule(fresh, stored) {
  // Do not keep showing a team this user may no longer open.
  const denied = [401, 403, 404].includes(fresh.error?.response?.status);
  const last = stored.data?.stored ? stored.data : undefined;
  const data = denied ? undefined : fresh.data ?? last;
  const refreshing = fresh.fetchStatus === 'fetching' || (!fresh.isError && Boolean(fresh.data?.refreshing));
  return {
    data,
    isLoading: !data && !denied && (fresh.isPending || stored.isLoading),
    refreshing,
    outdated: Boolean(data) && !refreshing && (fresh.isError || !fresh.data),
  };
}
