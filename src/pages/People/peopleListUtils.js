/**
 * Resolve the team shown in the people list.
 *
 * Historical positions stay visible in the person detail, but must not be
 * presented as a current team in the list.
 */
export function getCurrentTeamId(person) {
  if (person?.team_id) return person.team_id;

  const workHistory = person?.fields?.work_history || [];
  const currentJob = workHistory.find(job => job.is_current && job.team_id);

  return currentJob?.team_id || null;
}

/**
 * Team IDs that still need a lookup after requesting the first 100 team names.
 *
 * Fewer than 100 names is everything this user may see, so asking again would
 * not help. The order is stable for use as a query key.
 */
export function missingTeamIds(teamIds, teams) {
  if (teams && teams.length < 100) return [];
  const known = new Set(teams?.map(team => team.id));
  return teamIds.filter(id => !known.has(id)).sort((a, b) => a - b);
}
