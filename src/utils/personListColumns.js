/**
 * Columns requested through the `listColumns` filter of useFilteredPeople().
 *
 * List every field a page uses, also for hidden columns, filters and exports:
 * a field that is missing here silently shows up as "-". Names, infix and
 * thumbnail are always part of the response. `email` and `phone` cover all
 * email and phone fields.
 */
export const VOG_LIST_COLUMNS = [
  'email',
  'phone',
  'knvb_id',
  'datum_vog',
  'vog_email_sent_date',
  'vog_justis_submitted_date',
  'vog_reminder_sent_date',
].join(',');

export const VOG_UPCOMING_COLUMNS = 'email,datum_vog';

export const ONBOARDING_COLUMNS = 'email,lid_sinds,vrijwilliger_sinds';
