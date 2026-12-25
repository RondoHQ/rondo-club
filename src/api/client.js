import { matchesAccount } from './accountSnapshot';
import axios from 'axios';
import { reportError } from '../utils/error-monitoring';
import { installNonceRecovery } from './nonce-recovery';
import { recoverStalledReads } from './stalled-reads';

// Get config from WordPress
const config = window.rondoConfig || {};

// Create axios instance
const api = axios.create({
  baseURL: config.apiUrl || '/wp-json',
  headers: {
    'Content-Type': 'application/json',
    'X-WP-Nonce': config.nonce || '',
  },
});

api.defaults.adapter = recoverStalledReads(axios.getAdapter(api.defaults.adapter));

// Request interceptor to ensure nonce is current
api.interceptors.request.use((config) => {
  // Update nonce from window in case it was refreshed
  if (window.rondoConfig?.nonce) {
    config.headers['X-WP-Nonce'] = window.rondoConfig.nonce;
  }
  return config;
});

installNonceRecovery(api, config);

// Response interceptor for error handling
api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status >= 500) reportError(error);

    // Handle 401 - redirect to login
    // An invalid or expired pass also returns 401. Keep the scanner's own session open.
    const rejectedPass = String(error.response?.data?.code || '').startsWith('membership_pass_');
    if (error.response?.status === 401 && !rejectedPass) {
      window.location.href = config.loginUrl || '/wp-login.php';
    }
    
    // Handle 403 - forbidden (silently handled)
    
    return Promise.reject(error);
  }
);

export default api;

// A lost profile read would otherwise keep React Query pending indefinitely.
// Its existing single retry can reissue these GETs after the transport times out.
const profileReadTimeout = 4000;

// Helper for WordPress REST API
export const wpApi = {
  // People
  getPeople: (params) => api.get('/wp/v2/people', { params }),
  getPerson: (id, params = {}) => api.get(`/wp/v2/people/${id}`, { params, timeout: params.profile_references ? profileReadTimeout : 0 }),
  createPerson: (data) => api.post('/wp/v2/people', data),
  updatePerson: (id, data) => api.put(`/wp/v2/people/${id}`, data),
  deletePerson: (id, params = {}) => api.delete(`/wp/v2/people/${id}`, { params }),
  
  // Teams
  getTeams: (params) => api.get('/wp/v2/teams', { params }),
  getTeam: (id, params = {}) => api.get(`/wp/v2/teams/${id}`, { params }),
  createTeam: (data) => api.post('/wp/v2/teams', data),
  updateTeam: (id, data) => api.put(`/wp/v2/teams/${id}`, data),
  deleteTeam: (id, params = {}) => api.delete(`/wp/v2/teams/${id}`, { params }),

  // Commissies
  getCommissies: (params) => api.get('/wp/v2/commissies', { params }),
  getCommissieMemberCounts: () => api.get('/rondo/v1/commissies/member-counts'),
  getCommissie: (id, params = {}) => api.get(`/wp/v2/commissies/${id}`, { params }),
  createCommissie: (data) => api.post('/wp/v2/commissies', data),
  updateCommissie: (id, data) => api.put(`/wp/v2/commissies/${id}`, data),
  deleteCommissie: (id, params = {}) => api.delete(`/wp/v2/commissies/${id}`, { params }),

  // Entity lookup (team or commissie by ID - avoids 404 fallback)
  getEntity: (id) => api.get(`/rondo/v1/entity/${id}`),

  // Taxonomies
  getRelationshipTypes: () => api.get('/wp/v2/relationship_type', { params: { per_page: 100, _fields: 'id,name,slug,fields' } }),
  createRelationshipType: (data) => api.post('/wp/v2/relationship_type', data),
  updateRelationshipType: (id, data) => api.post(`/wp/v2/relationship_type/${id}`, data),
  deleteRelationshipType: (id) => api.delete(`/wp/v2/relationship_type/${id}?force=true`),
  restoreRelationshipTypeDefaults: () => api.post('/rondo/v1/relationship-types/restore-defaults'),
  // Discipline Cases
  getDisciplineCases: (params) => api.get('/wp/v2/discipline-cases', { params }),
  getDisciplineCase: (id, params = {}) => api.get(`/wp/v2/discipline-cases/${id}`, { params }),

  // Seizoen taxonomy (for season filter)
  getSeasons: (params) => api.get('/wp/v2/seizoen', { params: { per_page: 100, orderby: 'name', order: 'desc', ...params } }),

  // Media
  getMedia: (params) => api.get('/wp/v2/media', { params }),
  uploadMedia: (file) => {
    const formData = new FormData();
    formData.append('file', file);
    return api.post('/wp/v2/media', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
  },
};

// PHP parses multipart uploads on POST, which both feedback write routes accept.
function saveFeedback(url, data) {
  const { screenshot, ...fields } = data;
  if (!screenshot) return api.post(url, fields);
  const formData = new FormData();
  Object.entries(fields).forEach(([key, value]) => formData.append(key, value));
  formData.append('screenshot', screenshot);
  return api.post(url, formData, {
    headers: { 'Content-Type': 'multipart/form-data' },
  });
}

// Helper for custom PRM API
export const prmApi = {
  searchExternalClubs: (params) => api.get('/rondo/v1/external-clubs', { params, timeout: 190000 }),
  getExternalClub: (id) => api.get(`/rondo/v1/external-clubs/${id}`, { timeout: 190000 }),
  updateRoleEngagement: (id, data) => api.patch(`/rondo/v1/people/${id}/role-engagements`, data),
  getAccountSwitcher: () => api.get('/rondo/v1/user/account-switcher'),
  verifyAccountSwitcher: (email) => api.post('/rondo/v1/user/account-switcher/verify', { email }),
  switchAccount: (personId) => api.post('/rondo/v1/user/account-switcher/switch', { person_id: personId }),
  activateSwitchAccount: (personId) => api.post('/rondo/v1/user/account-switcher/activate', { person_id: personId }),
  getAppAccess: () => api.get('/rondo/v1/app-access/laposta'),
  saveAppAccess: (uri) => api.put('/rondo/v1/app-access/laposta', { uri }),
  removeAppAccess: () => api.delete('/rondo/v1/app-access/laposta'),
  revealAppAccess: (signal) => api.post('/rondo/v1/app-access/laposta/reveal', {}, { signal }),

	// Communication planning
	getCommunications: () => api.get('/rondo/v1/communications'),
	getCommunication: (id) => api.get(`/rondo/v1/communications/${id}`),
	createCommunication: (data) => api.post('/rondo/v1/communications', data),
	updateCommunication: (id, data) => api.put(`/rondo/v1/communications/${id}`, data),
	actionCommunication: (id, data) => api.post(`/rondo/v1/communications/${id}/action`, data),
	getCommunicationComments: (id) => api.get(`/rondo/v1/communications/${id}/comments`),
	addCommunicationComment: (id, content) => api.post(`/rondo/v1/communications/${id}/comments`, { content }),
	uploadCommunicationAttachment: (id, file) => {
		const data = new FormData();
		data.append('file', file);
		return api.post(`/rondo/v1/communications/${id}/attachments`, data, { headers: { 'Content-Type': 'multipart/form-data' } });
	},
	actionCommunicationSeries: (id, data) => api.post(`/rondo/v1/communication-series/${id}/action`, data),

  // Newsletter preparation; export only creates or updates a Laposta draft.
  getNewsletterMetadata: () => api.get('/rondo/v1/newsletter'),
  getNewsletterSettings: () => api.get('/rondo/v1/newsletter/settings'),
  saveNewsletterSettings: (data) => api.put('/rondo/v1/newsletter/settings', data),
  saveNewsletterProfile: (id, data) => api.put(`/rondo/v1/newsletter/profiles/${id}`, data),
  getNewsletterLists: () => api.get('/rondo/v1/newsletter/lists'),
  getNewsletterSegments: (id) => api.get(`/rondo/v1/newsletter/lists/${id}/segments`),
  getNewsletter: (id) => api.get(`/rondo/v1/communications/${id}/newsletter`),
  saveNewsletter: (id, data) => api.put(`/rondo/v1/communications/${id}/newsletter`, data),
  previewNewsletter: (id, fields, signal) => api.post(`/rondo/v1/communications/${id}/newsletter/preview`, { fields }, { signal }),
  reviewNewsletter: (id, revision) => api.post(`/rondo/v1/communications/${id}/newsletter/review`, { revision }),
  exportNewsletter: (id, token, force = false) => api.post(`/rondo/v1/communications/${id}/newsletter/export`, { token, force }),
  sendNewsletterTestmail: (id, email, revision) => api.post(`/rondo/v1/communications/${id}/newsletter/testmail`, { email, revision }),

  // Version check (for cache invalidation)
  // A unique URL also bypasses API responses cached by older service workers.
  getVersion: () => api.get('/rondo/v1/version', { params: { _t: Date.now() } }),

  ticketStations: () => api.get('/rondo/v1/ticket-stations', { timeout: 8000 }),
  ticketCounts: (params) => api.get('/rondo/v1/ticket-stations/counts', { params, timeout: 8000 }),
  recoverTicketScan: (body) => api.post('/rondo/v1/ticket-stations/recover', body, { timeout: 8000 }),
  scanTicket: (body) => api.post('/rondo/v1/ticket-stations/scan', body, { timeout: 8000 }),
  ticketDesks: () => api.get('/rondo/v1/ticket-desk'),
  sellTickets: (event, data) => api.post('/rondo/v1/ticket-desk/' + event, data),
  ticketSale: (id, action, amount) => api.post('/rondo/v1/ticket-desk/order/' + id, { action, amount }),
  guestTickets: (event, data) => api.post('/rondo/v1/ticket-events/' + event + '/guests', data),
  cancelEvening: (event, data) => api.post('/rondo/v1/ticket-events/' + event + '/cancel', data),
  revokeTickets: (order, data) => api.post('/rondo/v1/ticket-orders/' + order + '/revoke', data),
  refundStatus: (order, key, confirmed) => api.post('/rondo/v1/ticket-orders/' + order + '/refund', { key, confirmed }),
  getMyTickets: () => api.get('/rondo/v1/my-tickets'),
  getTicketEvents: () => api.get('/rondo/v1/ticket-events'),
  saveTicketEvent: (data) => api.post('/rondo/v1/ticket-events', data),
  getTicketOrders: (id) => api.get('/rondo/v1/ticket-events/' + id + '/orders'),
  resendTickets: (id, email) => api.post('/rondo/v1/ticket-orders/' + id + '/resend', { email }),
  holdTicketOrder: (id, hold) => api.post('/rondo/v1/ticket-orders/' + id + '/hold', { hold }),
  checkTicketPayment: (id) => api.post('/rondo/v1/ticket-orders/' + id + '/check'),

  // Tournaments
  getTournamentPayments: () => api.get('/rondo/v1/tournaments/payments'),
  previewTournamentRegistrationReminder: (id, data) => api.post(`/rondo/v1/tournaments/${id}/registration-reminder/preview`, data),
  sendTournamentRegistrationReminder: (id, data) => api.post(`/rondo/v1/tournaments/${id}/registration-reminder/send`, data),
  getTournaments: () => api.get('/rondo/v1/tournaments'),
  getTournament: (id) => api.get(`/rondo/v1/tournaments/${id}`),
  createTournament: (data) => api.post('/rondo/v1/tournaments', data),
  updateTournament: (id, data) => api.patch(`/rondo/v1/tournaments/${id}`, data),
  sendTournamentChangeNotification: (id, data) => api.post(`/rondo/v1/tournaments/${id}/change-notification`, data),
  deleteTournament: (id) => api.delete(`/rondo/v1/tournaments/${id}`),
  getTournamentAssignmentOptions: () => api.get('/rondo/v1/tournaments/assignment-options'),
  inviteTournamentTeams: (id, assignments) => api.post(`/rondo/v1/tournaments/${id}/invite`, { assignments }),
  publishTournament: (id, assignments) => api.post(`/rondo/v1/tournaments/${id}/publish`, { assignments }),
  extendTournamentDeadline: (id, internalDeadline) => api.patch(`/rondo/v1/tournaments/${id}/deadline`, { internal_deadline: internalDeadline }),
  getTournamentEntries: (id) => api.get(`/rondo/v1/tournaments/${id}/entries`),
  getTournamentCoordinators: () => api.get('/rondo/v1/tournaments/coordinators'),
  getMyTournamentEntries: () => api.get('/rondo/v1/tournament-entries/mine'),
  getMyCommittees: () => api.get('/rondo/v1/my-committees'),
  getMyTeams: () => api.get('/rondo/v1/my-teams'),
  getTournamentEntry: (id) => api.get(`/rondo/v1/tournament-entries/${id}`),
  saveTournamentEntryDraft: (id, data) => api.patch(`/rondo/v1/tournament-entries/${id}/draft`, data),
  addTournamentTeams: (id, data) => api.post(`/rondo/v1/tournament-entries/${id}/additions`, data),
  submitTournamentEntry: (id, data) => api.post(`/rondo/v1/tournament-entries/${id}/submit`, data),
  updateTournamentEntryAssignees: (id, data) => api.patch(`/rondo/v1/tournament-entries/${id}/assignees`, data),
  sendTournamentPaymentReminder: (id) => api.post(`/rondo/v1/tournament-entries/${id}/payment-reminder`),
  reopenTournamentEntry: (id) => api.post(`/rondo/v1/tournament-entries/${id}/reopen`),
  updateTournamentPlannerNote: (id, plannerNote) => api.patch(`/rondo/v1/tournament-entries/${id}/planner-note`, { planner_note: plannerNote }),
  updateTournamentExternalStatus: (id, externalStatus) => api.patch(`/rondo/v1/tournaments/${id}/external-status`, { external_status: externalStatus }),
  updateTournamentLifecycleStatus: (id, lifecycleStatus) => api.patch(`/rondo/v1/tournaments/${id}/status`, { lifecycle_status: lifecycleStatus }),
  saveTournamentProgram: (id, data) => api.post(`/rondo/v1/tournaments/${id}/program`, data, {
    headers: { 'Content-Type': 'multipart/form-data' },
  }),
  downloadTournamentExport: (id, format) => api.get(`/rondo/v1/tournaments/${id}/export.${format}`, { responseType: 'blob' }),

  // Current season helper
  getDisciplineList: (params) => api.get('/rondo/v1/discipline-cases', { params }),
  getUninvoicedDisciplineCount: () => api.get('/rondo/v1/discipline-cases/uninvoiced-count'),
  getCurrentSeason: () => api.get('/rondo/v1/current-season'),

  // Sponsor companies
  getSponsors: (params = {}) => api.get('/rondo/v1/sponsors', { params }),
  getSponsor: (id) => api.get(`/rondo/v1/sponsors/${id}`),
  createSponsor: (data) => api.post('/rondo/v1/sponsors', data),
  updateSponsor: (id, data) => api.patch(`/rondo/v1/sponsors/${id}`, data),
  uploadSponsorLogo: (id, file) => {
    const formData = new FormData();
    formData.append('logo', file);
    return api.post(`/rondo/v1/sponsors/${id}/logo/upload`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
  },
  updateSponsorNarrowcastingPreference: (id, optOut) => api.patch(`/rondo/v1/sponsors/${id}/narrowcasting-preference`, { opt_out: optOut }),
  archiveSponsor: (id) => api.delete(`/rondo/v1/sponsors/${id}`),
  createSponsorContact: (id, data) => api.post(`/rondo/v1/sponsors/${id}/contacts`, data),
  searchSponsorPeople: (search) => api.get('/rondo/v1/sponsor-person-options', { params: { search } }),
  
  getDashboard: () => api.get('/rondo/v1/dashboard'),
  getNavigationCounts: (params) => api.get('/rondo/v1/dashboard/navigation', { params }),

  // Kaderlijst — scoped kader people, visibility enforced server-side.
  getKaderlijstPeople: (params = {}) => api.get('/rondo/v1/kaderlijst/people', { params }),
  getHousehold: () => api.get('/rondo/v1/people/household'),
  addHouseholdParent: (personId, data) => api.post(`/rondo/v1/people/${personId}/household-parent`, data),
  addParentRelationship: (personId, data) => api.post(`/rondo/v1/people/${personId}/parents`, data),
  
  // Bulk operations
  bulkUpdatePeople: (ids, updates) => api.post('/rondo/v1/people/bulk-update', { ids, updates }),
  sendOnboardingEmail: (personIds, type) => api.post('/rondo/v1/people/onboarding-email', { person_ids: personIds, type }),
  bulkUpdateTeams: (ids, updates) => api.post('/rondo/v1/teams/bulk-update', { ids, updates }),
  bulkUpdateCommissies: (ids, updates) => api.post('/rondo/v1/commissies/bulk-update', { ids, updates }),

  // Filtered people with server-side pagination/filtering/sorting
  getFilteredPeople: (params = {}) => api.get('/rondo/v1/people/filtered', { params }),

  // Guided person merge (administrator only)
  getPersonMergePreview: (primaryId, duplicateId) =>
    api.get(`/rondo/v1/people/${primaryId}/merge-preview`, { params: { duplicate_id: duplicateId } }),
  mergePeople: (primaryId, data) => api.post(`/rondo/v1/people/${primaryId}/merge`, data),

  // Filter options for dynamic dropdowns
  getFilterOptions: () => api.get('/rondo/v1/people/filter-options'),

  // Current user
  getCurrentUser: async () => {
    const data = window.__rondoAccount;
    delete window.__rondoAccount;
    if (matchesAccount(data, config.userId)) return { data };
    return api.get('/rondo/v1/user/me');
  },
  markFeedbackIntroSeen: () => api.post('/rondo/v1/user/feedback-intro-seen'),
  changePassword: (data) => api.post('/rondo/v1/user/password', data),
  requestPasswordReset: () => api.post('/rondo/v1/user/password-reset'),
  getPendingProfileEmail: (personId) => api.get('/rondo/v1/user/profile-email/pending', { params: { person_id: personId } }),
  requestProfileEmailChange: (data) => api.post('/rondo/v1/user/profile-email/request', data),
  cancelProfileEmailChange: (personId) => api.delete('/rondo/v1/user/profile-email/pending', { params: { person_id: personId } }),
  removeSecondaryProfileEmail: (personId) => api.delete('/rondo/v1/user/profile-email/secondary', { params: { person_id: personId } }),
  updateProfilePhones: (data) => api.patch('/rondo/v1/user/profile-phones', data),
  updateHouseholdAddress: (data) => api.patch('/rondo/v1/user/household-address', data),
  getProfileChangeLog: (params = {}) => api.get('/rondo/v1/profile-change-log', { params }),
  
  // User management (admin only)
  getUsers: () => api.get('/rondo/v1/users'),
  getLoginStatistics: () => api.get('/rondo/v1/users/login-statistics'),
  getActivationErrors: () => api.get('/rondo/v1/users/activation-errors'),
  deleteUser: (userId) => api.delete(`/rondo/v1/users/${userId}`),
  searchLinkablePeople: (query) => api.get('/rondo/v1/users/linkable-people', { params: { search: query } }),
  relinkUser: (userId, personId) => api.post(`/rondo/v1/users/${userId}/linked-person`, { person_id: personId }),
  searchUsers: (query) => api.get('/rondo/v1/users/search', { params: { q: query } }),
  
  // Search
  search: (query) => api.get('/rondo/v1/search', { params: { q: query } }),
  
  // Reminders
  getReminders: (daysAhead = 30) => 
    api.get('/rondo/v1/reminders', { params: { days_ahead: daysAhead } }),
  triggerReminders: () => api.post('/rondo/v1/reminders/trigger'),
  rescheduleCronJobs: () => api.post('/rondo/v1/reminders/reschedule-cron'),

  // Anniversaries
  getAnniversaries: (daysAhead = 365, limit = 100, daysBack = 0) =>
    api.get('/rondo/v1/anniversaries', {
      params: { days_ahead: daysAhead, days_back: daysBack, limit },
      timeout: 30000,
    }),
  getAnniversarySettings: () => api.get('/rondo/v1/anniversaries/settings'),
  updateAnniversarySettings: (milestones) => api.post('/rondo/v1/anniversaries/settings', { milestones }),
  
  // Notification channels
  getNotificationChannels: () => api.get('/rondo/v1/user/notification-channels'),
  updateNotificationChannels: (channels) => api.post('/rondo/v1/user/notification-channels', { channels }),
  updateNotificationTime: (time) => api.post('/rondo/v1/user/notification-time', { time }),
  updateMentionNotifications: (preference) => api.post('/rondo/v1/user/mention-notifications', { preference }),
  
  // Person-specific
  getPersonTimeline: (personId, params = {}) => api.get(`/rondo/v1/people/${personId}/timeline`, { params }),
  getPersonNotes: (personId) => api.get(`/rondo/v1/people/${personId}/notes`),
  issueMembershipPassQrToken: (personId, params = {}) =>
    api.get(`/rondo/v1/membership-passes/people/${personId}/qr-token`, { params }),
  verifyMembershipPassQrToken: (token) =>
    api.post('/rondo/v1/membership-passes/verify', { token }, { timeout: 8000 }),
  getAccessEvents: (params) => api.get('/rondo/v1/access-events', { params }),
  getAccessEventMatches: () => api.get('/rondo/v1/access-events/matches', { timeout: 12000 }),
  selectAccessEvent: (sourceId) => api.post('/rondo/v1/access-events/select', { source_id: sourceId }),
  scanAccessEvent: (eventId, token, request) =>
    api.post(`/rondo/v1/access-events/${eventId}/scan`, { token, request }, { timeout: 8000 }),
  scannerSession: () => api.get('/rondo/v1/user/me', { timeout: 8000 }),
  getAccessEventStats: (eventId) => api.get(`/rondo/v1/access-events/${eventId}/stats`),

  // Reusable guest-pass slots for the configured team
  getMyGuestPasses: () => api.get('/rondo/v1/guest-passes/me'),
  createGuestPassSlot: (slot, sponsorId = 0) => api.post(`/rondo/v1/guest-passes/slots/${slot}`, { sponsor_id: sponsorId }),
  replaceGuestPassSlot: (slot, sponsorId = 0) => api.post(`/rondo/v1/guest-passes/slots/${slot}/replace`, { sponsor_id: sponsorId }),
  createNote: (personId, content, visibility = 'private') =>
    api.post(`/rondo/v1/people/${personId}/notes`, { content, visibility }),
  updateNote: (noteId, content, visibility = null) =>
    api.put(`/rondo/v1/notes/${noteId}`, { content, ...(visibility && { visibility }) }),
  deleteNote: (noteId) => api.delete(`/rondo/v1/notes/${noteId}`),
  
  // Activities
  getPersonActivities: (personId) => api.get(`/rondo/v1/people/${personId}/activities`),
  createActivity: (personId, data) => 
    api.post(`/rondo/v1/people/${personId}/activities`, data),
  updateActivity: (activityId, data) => 
    api.put(`/rondo/v1/activities/${activityId}`, data),
  deleteActivity: (activityId) => api.delete(`/rondo/v1/activities/${activityId}`),
  
  // Todos
  getAllTodos: (status = 'open') =>
    api.get('/rondo/v1/todos', { params: { status } }),
  
  getPersonTodos: (personId) => api.get(`/rondo/v1/people/${personId}/todos`),
  createTodo: (personId, data) => 
    api.post(`/rondo/v1/people/${personId}/todos`, data),
  updateTodo: (todoId, data) => 
    api.put(`/rondo/v1/todos/${todoId}`, data),
  deleteTodo: (todoId) => api.delete(`/rondo/v1/todos/${todoId}`),

  // Clothing
  getClothingItems: () => api.get('/rondo/v1/clothing/items'),
  createClothingItem: (data) => api.post('/rondo/v1/clothing/items', data),
  updateClothingItem: (id, data) => api.put(`/rondo/v1/clothing/items/${id}`, data),
  deleteClothingItem: (id) => api.delete(`/rondo/v1/clothing/items/${id}`),
  getClothingAssignments: (params = {}) => api.get('/rondo/v1/clothing/assignments', { params }),
  createClothingAssignment: (data) => api.post('/rondo/v1/clothing/assignments', data),
  getClothingPersonProfile: (personId) => api.get(`/rondo/v1/clothing/person/${personId}/profile`),
  getClothingOverview: () => api.get('/rondo/v1/clothing/overview'),
  exportClothingCsv: () => api.get('/rondo/v1/clothing/export', { responseType: 'blob' }),
  getClothingSettings: () => api.get('/rondo/v1/clothing/settings'),
  updateClothingSettings: (data) => api.post('/rondo/v1/clothing/settings', data),
  
  // Team-specific
  getTeamMatches: (teamId) => api.get(`/rondo/v1/teams/${teamId}/matches`),
  getStoredTeamMatches: (teamId) => api.get(`/rondo/v1/teams/${teamId}/matches`, { params: { stored: 1 } }),
  getTeamPeople: (teamId) => api.get(`/rondo/v1/teams/${teamId}/people`),
  setTeamLogo: (teamId, mediaId) => api.post(`/rondo/v1/teams/${teamId}/logo`, { media_id: mediaId }),

  // Commissie-specific
  getCommissiePeople: (commissieId) => api.get(`/rondo/v1/commissies/${commissieId}/people`),
  updateCommissieInfo: (commissieId, fields) => api.post(`/rondo/v1/commissies/${commissieId}/info`, { fields }),
  setCommissieLogo: (commissieId, mediaId) => api.post(`/rondo/v1/commissies/${commissieId}/logo`, { media_id: mediaId }),

  // Photo uploads with proper naming
  uploadHouseholdPhoto: (personId, file) => {
    const formData = new FormData();
    formData.append('file', file);
    return api.post(`/rondo/v1/people/${personId}/household-photo`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
  },
  uploadPersonPhoto: (personId, file) => {
    const formData = new FormData();
    formData.append('source', 'manual');
    formData.append('file', file);
    return api.post(`/rondo/v1/people/${personId}/photo`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
  },
  uploadTeamLogo: (teamId, file) => {
    const formData = new FormData();
    formData.append('file', file);
    return api.post(`/rondo/v1/teams/${teamId}/logo/upload`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
  },
  
  // Application Passwords
  getAppPasswords: (userId) => api.get(`/wp/v2/users/${userId}/application-passwords`),
  createAppPassword: (userId, name) => api.post(`/wp/v2/users/${userId}/application-passwords`, { name }),
  deleteAppPassword: (userId, uuid) => api.delete(`/wp/v2/users/${userId}/application-passwords/${uuid}`),

  // Dashboard settings
  getDashboardSettings: () => api.get('/rondo/v1/user/dashboard-settings'),
  updateDashboardSettings: (settings) => api.patch('/rondo/v1/user/dashboard-settings', settings),

  // List preferences (column visibility, order, widths)
  getListPreferences: () => api.get('/rondo/v1/user/list-preferences'),
  updateListPreferences: (prefs) => api.patch('/rondo/v1/user/list-preferences', prefs),

  // Linked person (for filtering current user from attendee lists)
  getLinkedPerson: () => api.get('/rondo/v1/user/linked-person'),
  updateLinkedPerson: (personId) => api.post('/rondo/v1/user/linked-person', { person_id: personId }),
  claimGuardianAccount: (name) => api.post('/rondo/v1/user/guardian-claim', { name }),

  // Person meetings
  getPersonMeetings: (personId, params = {}) => api.get(`/rondo/v1/people/${personId}/meetings`, { params }),
  logMeetingAsActivity: (eventId) => api.post(`/rondo/v1/calendar/events/${eventId}/log`),

  // Meeting notes
  getMeetingNotes: (eventId) => api.get(`/rondo/v1/calendar/events/${eventId}/notes`),
  updateMeetingNotes: (eventId, notes) => api.put(`/rondo/v1/calendar/events/${eventId}/notes`, { notes }),

  // Custom Fields management (admin only)
  getCustomFields: (postType) => api.get(`/rondo/v1/custom-fields/${postType}`),
  createCustomField: (postType, data) => api.post(`/rondo/v1/custom-fields/${postType}`, data),
  updateCustomField: (postType, fieldKey, data) => api.put(`/rondo/v1/custom-fields/${postType}/${fieldKey}`, data),
  deleteCustomField: (postType, fieldKey) => api.delete(`/rondo/v1/custom-fields/${postType}/${fieldKey}`),
  reorderCustomFields: (postType, order) => api.put(`/rondo/v1/custom-fields/${postType}/order`, { order }),

  // Custom Fields metadata (read-only, for display)
  getCustomFieldsMetadata: (postType) => api.get(`/rondo/v1/custom-fields/${postType}/metadata`),

  // Feedback
  getFeedbackList: (params) => api.get('/rondo/v1/feedback', { params }),
  getFeedback: (id) => api.get(`/rondo/v1/feedback/${id}`),
  createFeedback: (data) => saveFeedback('/rondo/v1/feedback', data),
  getFeedbackScreenshot: (id) => api.get(`/rondo/v1/feedback/${id}/screenshot`, { responseType: 'blob' }),
  updateFeedback: (id, data) => saveFeedback(`/rondo/v1/feedback/${id}`, data),
  deleteFeedback: (id) => api.delete(`/rondo/v1/feedback/${id}`),
  getFeedbackComments: (id) => api.get(`/rondo/v1/feedback/${id}/comments`),
  createFeedbackComment: (id, data) => api.post(`/rondo/v1/feedback/${id}/comments`, data),

  // VOG Settings (admin only)
  getVOGSettings: () => api.get('/rondo/v1/vog/settings'),
  updateVOGSettings: (settings) => api.post('/rondo/v1/vog/settings', settings),

  // Volunteer Role Classification (admin only)
  getAvailableRoles: () => api.get('/rondo/v1/volunteer-roles/available'),
  getVolunteerRoleSettings: () => api.get('/rondo/v1/volunteer-roles/settings'),
  updateVolunteerRoleSettings: (settings) => api.post('/rondo/v1/volunteer-roles/settings', settings),

  // Membership Fee Settings (admin only)
  getMembershipFeeSettings: () => api.get('/rondo/v1/membership-fees/settings'),
  updateMembershipFeeSettings: (settings, season) => api.post('/rondo/v1/membership-fees/settings', { ...settings, season }),
  copySeasonCategories: (fromSeason, toSeason) => api.post('/rondo/v1/membership-fees/copy-season', { from_season: fromSeason, to_season: toSeason }),
  getAvailableWerkfuncties: () => api.get('/rondo/v1/werkfuncties/available'),

  // Functie-to-capability mapping (admin only)
  getFunctieCapabilityMap: () => api.get('/rondo/v1/functie-capability-map'),
  updateFunctieCapabilityMap: (data) => api.post('/rondo/v1/functie-capability-map', data),
  getCommissieCapabilityMap: () => api.get('/rondo/v1/commissie-capability-map'),
  updateCommissieCapabilityMap: (data) => api.post('/rondo/v1/commissie-capability-map', data),
  getCapabilityMatrix: () => api.get('/rondo/v1/settings/capability-matrix'),
  updateCapabilityMatrix: (data) => api.post('/rondo/v1/settings/capability-matrix', data),
  getAgeGroupAccess: () => api.get('/rondo/v1/settings/age-group-access'),
  updateAgeGroupAccess: (data) => api.post('/rondo/v1/settings/age-group-access', data),
  createCustomRole: (data) => api.post('/rondo/v1/settings/roles', data),
  deleteCustomRole: (slug) => api.delete(`/rondo/v1/settings/roles/${slug}`),
  syncAllCapabilities: () => api.post('/rondo/v1/capability-sync/all'),
  syncPersonCapabilities: (personId) => api.post(`/rondo/v1/people/${personId}/capability-sync`),

  // User provisioning (admin only)
  searchProvisionableUsers: (search) => api.get('/rondo/v1/users/provisionable', { params: { search } }),
  provisionUser: (personId) => api.post(`/rondo/v1/people/${personId}/provision`),
  getProvisioningSettings: () => api.get('/rondo/v1/provisioning/settings'),
  updateProvisioningSettings: (data) => api.post('/rondo/v1/provisioning/settings', data),
  getOnboardingEmailSettings: (type) => api.get(`/rondo/v1/onboarding/email-settings/${type}`),
  getOnboardingSimulation: (params) => api.get('/rondo/v1/onboarding/simulation', { params }),
  getOnboardingTemplates: () => api.get('/rondo/v1/onboarding/templates'),
  updateOnboardingTemplates: (data) => api.post('/rondo/v1/onboarding/templates', data),
  previewOnboardingTemplates: (data) => api.post('/rondo/v1/onboarding/templates/preview', data),
  updateOnboardingEmailSettings: (type, data) => api.post(`/rondo/v1/onboarding/email-settings/${type}`, data),

  // Club configuration (admin only)
  getClubConfig: () => api.get('/rondo/v1/config'),
  updateClubConfig: (data) => api.post('/rondo/v1/config', data),
  getFeatureToggles: () => api.get('/rondo/v1/settings/feature-toggles'),
  updateFeatureToggles: (states) => api.put('/rondo/v1/settings/feature-toggles', { states }),
  getLettermintProjects: () => api.get('/rondo/v1/lettermint/projects'),
  createLettermintWebhook: (data = {}) => api.post('/rondo/v1/lettermint/webhook/create', data),
  sendLettermintTestEmail: (recipient) => api.post('/rondo/v1/lettermint/test-email', { recipient }),
  sendLettermintVerificationEmail: (todoId, recipient = '') => api.post('/rondo/v1/lettermint/verify-email', { todo_id: todoId, recipient }),

  // Club TV content and player management
  getNarrowcastingItems: () => api.get('/rondo/v1/narrowcasting/items'),
  createNarrowcastingItem: (data) => api.post('/rondo/v1/narrowcasting/items', data),
  updateNarrowcastingItem: (id, data) => api.post(`/rondo/v1/narrowcasting/items/${id}`, data),
  deleteNarrowcastingItem: (id) => api.delete(`/rondo/v1/narrowcasting/items/${id}`),
  getNarrowcastingPlaylists: () => api.get('/rondo/v1/narrowcasting/playlists'),
  createNarrowcastingPlaylist: (data) => api.post('/rondo/v1/narrowcasting/playlists', data),
  updateNarrowcastingPlaylist: (id, data) => api.post(`/rondo/v1/narrowcasting/playlists/${id}`, data),
  deleteNarrowcastingPlaylist: (id) => api.delete(`/rondo/v1/narrowcasting/playlists/${id}`),
  setDefaultNarrowcastingPlaylist: (id) => api.post(`/rondo/v1/narrowcasting/playlists/${id}/default`),
  previewNarrowcastingPlaylist: (params = {}) => api.get('/rondo/v1/narrowcasting/preview/playlist', { params }),
  getNarrowcastingSponsors: () => api.get('/rondo/v1/narrowcasting/content/sponsors'),
  getNarrowcastingDisplayChoices: () => api.get('/rondo/v1/narrowcasting/content/displays'),
  assignNarrowcastingPlaylist: (displayId, playlistId) => api.post(`/rondo/v1/narrowcasting/displays/${displayId}/playlist`, { playlist_id: playlistId }),
  getNarrowcastingDisplays: () => api.get('/rondo/v1/narrowcasting/displays'),
  updateNarrowcastingDisplay: (displayId, data) => api.post(`/rondo/v1/narrowcasting/displays/${displayId}`, data),
  getNarrowcastingSettings: () => api.get('/rondo/v1/narrowcasting/settings'),
  updateNarrowcastingSettings: (data) => api.post('/rondo/v1/narrowcasting/settings', data),
  refreshNarrowcastingMatchday: () => api.post('/rondo/v1/narrowcasting/refresh'),
  claimNarrowcastingDisplay: (data) => api.post('/rondo/v1/narrowcasting/displays/claim', data),
  queueNarrowcastingCommand: (displayId, command) => api.post(`/rondo/v1/narrowcasting/displays/${displayId}/commands`, { command }),
  revokeNarrowcastingDisplay: (displayId) => api.post(`/rondo/v1/narrowcasting/displays/${displayId}/revoke`),

  // Rooms and reservations
  getRooms: (params = {}) => api.get('/rondo/v1/rooms', { params }),
  getRoomAvailability: (params) => api.get('/rondo/v1/rooms/availability', { params }),
  getRoomBookingContexts: () => api.get('/rondo/v1/rooms/booking-contexts'),
  getMyRoomBookings: () => api.get('/rondo/v1/rooms/bookings/mine'),
  getRoomBooking: (id) => api.get(`/rondo/v1/rooms/bookings/${id}`),
  createRoomBooking: (data) => api.post('/rondo/v1/rooms/bookings', data),
  updateRoomBooking: (id, data) => api.post(`/rondo/v1/rooms/bookings/${id}`, data),
  cancelRoomBooking: (id, reason = '') => api.post(`/rondo/v1/rooms/bookings/${id}/cancel`, { reason }),
  extendRoomBooking: (id) => api.post(`/rondo/v1/rooms/bookings/${id}/extend`),
  downloadRoomBookingCalendar: (id) => api.get(`/rondo/v1/rooms/bookings/${id}/calendar`, { responseType: 'blob' }),
  getManagedRoomBookings: (params) => api.get('/rondo/v1/rooms/manage/bookings', { params }),
  createManagedRoomBooking: (data) => api.post('/rondo/v1/rooms/manage/bookings', data),
  getManagedRoomBookingContexts: (holderUserId) => api.get('/rondo/v1/rooms/manage/booking-contexts', { params: { holder_user_id: holderUserId } }),
  getRoomBookingActivity: (id) => api.get(`/rondo/v1/rooms/bookings/${id}/activity`),
  setRoomPresentationOverride: (id, action) => api.post(`/rondo/v1/rooms/manage/bookings/${id}/presentation`, { action }),
  getRoomManagementConfig: () => api.get('/rondo/v1/rooms/manage/config'),
  createRoom: (data) => api.post('/rondo/v1/rooms/manage/rooms', data),
  updateRoom: (id, data) => api.post(`/rondo/v1/rooms/manage/rooms/${id}`, data),

  // Finance settings (admin only)
  getFinanceSettings: () => api.get('/rondo/v1/finance/settings'),
  updateFinanceSettings: (data) => api.post('/rondo/v1/finance/settings', data),
  getFinanceBranding: () => api.get('/rondo/v1/finance/branding'),
  updateFinanceBranding: (data) => api.post('/rondo/v1/finance/branding', data),

  // Rabobank OAuth
  getRabobankStatus: () => api.get('/rondo/v1/rabobank/status'),
  getRabobankAuthorizeUrl: () => api.get('/rondo/v1/rabobank/authorize'),
  disconnectRabobank: () => api.post('/rondo/v1/rabobank/disconnect'),

  // Payment
  createPaymentLink: (invoiceId) => api.post(`/rondo/v1/invoices/${invoiceId}/regenerate-payment-link`),
  regeneratePaymentLink: (invoiceId) => api.post(`/rondo/v1/invoices/${invoiceId}/regenerate-payment-link`),
  closePaymentReviews: (invoiceId) => api.post(`/rondo/v1/invoices/${invoiceId}/close-payment-reviews`),
  resetPaymentState: (invoiceId) => api.post(`/rondo/v1/invoices/${invoiceId}/reset-payment-state`),
  toggleInstallments: (invoiceId, disabled) => api.post(`/rondo/v1/invoices/${invoiceId}/toggle-installments`, { disabled }),
  getRabobankCertificate: () => api.get('/rondo/v1/rabobank/certificate'),

  // Invoice endpoints
  getNextInvoiceNumber: () => api.get('/rondo/v1/invoices/next-number'),
  getOpenInvoiceCount: () => api.get('/rondo/v1/invoices/open-count'),
  getInvoices: (params = {}) => api.get('/rondo/v1/invoices', { params }),
  getInvoiceStatistics: (params = {}) => api.get('/rondo/v1/invoices/statistics', { params }),
  getInvoice: (id) => api.get(`/rondo/v1/invoices/${id}`),
  getCreditSepaExport: (id) => api.get(`/rondo/v1/invoices/${id}/sepa-export`),
  createCreditSepaExport: (id, data) => api.post(`/rondo/v1/invoices/${id}/sepa-export`, data),
  getPersonFinanceHistory: (personId, params = {}) => api.get(`/rondo/v1/fees/person/${personId}/history`, { params, timeout: profileReadTimeout }),
  previewCredit: (data) => api.post('/rondo/v1/invoices/credits/preview', data),
  createCredit: (data) => api.post('/rondo/v1/invoices/credits', data),
  createInvoice: (data) => api.post('/rondo/v1/invoices', data),
  updateDraftInvoice: (id, data) => api.post(`/rondo/v1/invoices/${id}/draft-details`, data),
  updateInvoiceStatus: (id, status) => api.post(`/rondo/v1/invoices/${id}/status`, { status }),
  addDraftInvoiceLineItem: (id, description, amount) => api.post(`/rondo/v1/invoices/${id}/draft-line-items`, {
    description,
    amount,
  }),
  updateMembershipInvoiceDiscount: (id, familyDiscountPercent, entryDiscountPercent) => api.post(`/rondo/v1/invoices/${id}/membership-discount`, {
    family_discount_percent: familyDiscountPercent,
    entry_discount_percent: entryDiscountPercent,
  }),
  getInvoicedCaseIds: (personId) => api.get('/rondo/v1/invoices/invoiced-cases', { params: { person_id: personId } }),
  getAllInvoicedCaseIds: () => api.get('/rondo/v1/invoices/all-invoiced-cases'),
  bulkCreateInvoices: (caseIds) => api.post('/rondo/v1/invoices/bulk', { case_ids: caseIds }),
  generateInvoicePdf: (id) => api.post(`/rondo/v1/invoices/${id}/generate-pdf`),
  getTwelve: (view, params = {}) => api.get(`/rondo/v1/twelve/${view}`, { params }),
  saveKantineProduct: (data) => api.post('/rondo/v1/twelve/margins/product', data),
  saveKantinePurchase: (data) => api.post('/rondo/v1/twelve/margins/purchase', data),
  previewKantinePurchase: (file) => {
    const data = new FormData();
    data.append('file', file);
    return api.post('/rondo/v1/twelve/margins/preview', data, { headers: { 'Content-Type': undefined } });
  },
  getKantinePurchasePdfUrl: (id) => `${(window.rondoConfig?.apiUrl || '/wp-json/').replace(/\/?$/, '/')}rondo/v1/twelve/margins/invoice/${id}/pdf?_wpnonce=${window.rondoConfig?.nonce || ''}`,
  syncTwelve: () => api.post('/rondo/v1/twelve/sync'),
  setTwelveSchedule: (data) => api.post('/rondo/v1/twelve/schedule', data),
  setTwelveProductGroup: (data) => api.post('/rondo/v1/twelve/product-groups', data),
  createTwelveInvoice: (data) => api.post('/rondo/v1/twelve/billing', data),
  sendInvoice: (id, data = {}) => api.post(`/rondo/v1/invoices/${id}/send`, data),
  scheduleInvoice: (id, data = {}) => api.post(`/rondo/v1/invoices/${id}/schedule`, data),
  resendInvoice: (id, data = {}) => api.post(`/rondo/v1/invoices/${id}/resend`, data),
  deleteInvoice: (id) => api.delete(`/rondo/v1/invoices/${id}`),
  getInvoicePdfUrl: (id) => `${window.rondoConfig?.apiUrl || '/wp-json'}rondo/v1/invoices/${id}/pdf?_wpnonce=${window.rondoConfig?.nonce || ''}`,
  getInvoiceQrUrl: (id) => `${window.rondoConfig?.apiUrl || '/wp-json'}rondo/v1/invoices/${id}/qr?_wpnonce=${window.rondoConfig?.nonce || ''}`,

  // Membership fees
  getPayingMemberCount: () => api.get('/rondo/v1/fees/paying-count'),
  getFeeList: (params = {}) => api.get('/rondo/v1/fees', { params }),
  getFeeSummary: (params = {}) => api.get('/rondo/v1/fees/summary', { params }),
  getPersonFee: (personId, params = {}) => api.get(`/rondo/v1/fees/person/${personId}`, { params, timeout: profileReadTimeout }),
  recalculateAllFees: (params = {}) => api.post('/rondo/v1/fees/recalculate', params),

  // Bulk invoice creation
  startBulkInvoiceJob: (data) => api.post('/rondo/v1/fees/bulk-create-invoices', data),
  getBulkInvoiceJobStatus: () => api.get('/rondo/v1/fees/bulk-invoice-job'),
  processBulkInvoiceJob: () => api.post('/rondo/v1/fees/bulk-invoice-job/process'),
  createMembershipInvoice: (data) => api.post('/rondo/v1/fees/create-membership-invoice', data),

  // Billing settings
  getBillingSettings: (params = {}) => api.get('/rondo/v1/fees/billing-settings', { params }),
  updateBillingSettings: (data) => api.post('/rondo/v1/fees/billing-settings', data),

  // VOG Bulk Operations
  bulkSendVOGEmails: (ids) => api.post('/rondo/v1/vog/bulk-send', { ids }),
  bulkMarkVOGJustis: (ids) => api.post('/rondo/v1/vog/bulk-mark-justis', { ids }),
  bulkSendVOGReminders: (ids) => api.post('/rondo/v1/vog/bulk-send-reminder', { ids }),

  // Volunteer Policy
  getVolunteerEligibility: (params = {}) => api.get('/rondo/v1/volunteer-eligibility', { params }),
  getVolunteerPlans: () => api.get('/rondo/v1/volunteer-plans'),
  createVolunteerPlan: () => api.post('/rondo/v1/volunteer-plans'),
  getVolunteerPlan: (id) => api.get(`/rondo/v1/volunteer-plans/${id}`),
  getVolunteerPlanCandidates: (id, index) => api.get(`/rondo/v1/volunteer-plans/${id}/rows/${index}/candidates`),
  editVolunteerPlan: (id, index, data) => api.put(`/rondo/v1/volunteer-plans/${id}/rows/${index}`, data),
  publishVolunteerPlan: (id, data) => api.post(`/rondo/v1/volunteer-plans/${id}/publish`, data),
  closeVolunteerPlan: (id, data) => api.post(`/rondo/v1/volunteer-plans/${id}/close`, data),
  getVolunteerMailing: () => api.get('/rondo/v1/volunteer-mailing'),
  updateVolunteerMailing: (data) => api.put('/rondo/v1/volunteer-mailing', data),
  getVolunteerAssignmentOverview: (params = {}) => api.get('/rondo/v1/volunteer-assignments', { params }),
  getVolunteerAssignmentShifts: (params) => api.get('/rondo/v1/volunteer-assignments/shifts', { params }),
  assignVolunteerDuty: (data) => api.post('/rondo/v1/volunteer-assignments', data),
  getVolunteerStatistics: (params = {}) => api.get('/rondo/v1/volunteer-statistics', { params }),
  getVolunteerExclusions: () => api.get('/rondo/v1/volunteer-exclusions'),
  updateVolunteerExclusion: (personId, data) => api.put(`/rondo/v1/volunteer-exclusions/${personId}`, data),
  getVolunteerExemption: (personId, params = {}) => api.get(`/rondo/v1/volunteer-exemption/${personId}`, { params }),
  updateVolunteerExemption: (personId, data) => api.put(`/rondo/v1/volunteer-exemption/${personId}`, data),
  getVolunteerDataQuality: (category, params = {}) => api.get(`/rondo/v1/volunteer-data-quality/${category}`, { params }),
  getRelationshipQuality: () => api.get('/rondo/v1/relationship-quality'),
  refreshVolunteerCache: () => api.post('/rondo/v1/volunteer-cache/refresh'),
  getManagedCommissies: () => api.get('/rondo/v1/managed-commissies'),

  // IVA
  approveIva: (personId, approve = true) => api.post(`/rondo/v1/iva/${personId}/approve`, { approve }),
  getIvaStatus: (personId) => api.get(`/rondo/v1/iva/${personId}/status`),
  getIvaPeople: () => api.get('/rondo/v1/iva/people'),
  getMyIva: () => api.get('/rondo/v1/iva/me'),
  getIvaCertificate: (personId) => api.get(`/rondo/v1/iva/${personId}/certificate`, { responseType: 'blob' }),
  getMyVog: () => api.get('/rondo/v1/vog/me'),
  uploadVog: (files, source) => {
    const data = new FormData();
    files.forEach(file => data.append('files[]', file));
    data.append('source', source);
    return api.post('/rondo/v1/vog/upload', data, { timeout: 60000, headers: { 'Content-Type': 'multipart/form-data' } });
  },
  getVogSubmissions: (page = 1) => api.get('/rondo/v1/vog/submissions', { params: { page } }),
  reviewVog: (id, data) => api.post(`/rondo/v1/vog/submissions/${id}/review`, data),
  retryVog: (id) => api.post(`/rondo/v1/vog/submissions/${id}/retry`, {}, { timeout: 60000 }),
  getVogFile: (id, fileId) => api.get(`/rondo/v1/vog/submissions/${id}/files/${fileId}`, { responseType: 'blob' }),
  getVogRules: () => api.get('/rondo/v1/vog/approval-rules'),
  saveVogRules: (rules) => api.post('/rondo/v1/vog/approval-rules', { rules }),
  uploadMyIva: (file, datumIva) => {
    const fd = new FormData();
    fd.append('certificaat', file);
    if (datumIva) fd.append('datum_iva', datumIva);
    return api.post('/rondo/v1/iva/upload', fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
  },

  // Member-facing shift signup (/vrijwillig)
  getMyShifts: (params = {}) => api.get('/rondo/v1/my-shifts', { params }),
  getMyShiftsCalendarUrl: () => `${window.rondoConfig?.apiUrl || '/wp-json/'}rondo/v1/my-shifts/calendar?_wpnonce=${encodeURIComponent(window.rondoConfig?.nonce || '')}`,
  getShiftTransferOptions: (personId, search = '') => api.get(`/rondo/v1/people/${personId}/shift-transfer`, { params: { search } }),
  previewShiftTransfer: (personId, data) => api.post(`/rondo/v1/people/${personId}/shift-transfer/preview`, data),
  transferShifts: (personId, data) => api.post(`/rondo/v1/people/${personId}/shift-transfer`, data),
  getPersonShifts: (personId) => api.get(`/rondo/v1/people/${personId}/shifts`, { timeout: profileReadTimeout }),
  getAvailableShifts: () => api.get('/rondo/v1/shifts/available'),
  getRecentShiftSignups: () => api.get('/rondo/v1/shifts/recent-signups'),
  getShiftSignups: (params = {}) => api.get('/rondo/v1/shifts/signups', { params }),
  getShiftCalendar: (params = {}) => api.get('/rondo/v1/shifts/calendar', { params }),
  signupForShift: (shiftId, opts = {}) => api.post(`/rondo/v1/shifts/${shiftId}/signup`, opts),
  cancelShift: (shiftId) => api.post(`/rondo/v1/shifts/${shiftId}/cancel`),
  cancelDienstShift: (shiftId, data = {}) => api.post(`/rondo/v1/shifts/${shiftId}/cancellation`, data),
  removeShiftAssignee: (shiftId, personId) => api.delete(`/rondo/v1/shifts/${shiftId}/assignees/${personId}`),
  addShiftAssignee: (shiftId, data) => api.post(`/rondo/v1/shifts/${shiftId}/assignees`, data),
  getAssignablePeople: (shiftId, search) =>
    api.get(`/rondo/v1/shifts/${shiftId}/assignable-people`, { params: { search } }),
  copyShiftDay: (sourceDate, targetDate) => api.post('/rondo/v1/shifts/copy-day', {
    source_date: sourceDate,
    target_date: targetDate,
  }),

  // Attendance for volunteer coordinators
  getShiftNoShows: () => api.get('/rondo/v1/shifts/no-shows'),
  markShiftNoShow: (shiftId, personId, opts = {}) => api.post(`/rondo/v1/shifts/${shiftId}/no-show`, { person_id: personId, ...opts }),

  // Volunteer obligations (admin dashboard)
  getVolunteerObligations: (params = {}) => api.get('/rondo/v1/volunteer-obligations', { params }),

  // Dienst types & shifts & templates — admin CRUD via wp/v2 onder de motorkap.
  getDienstTypes: (params = { per_page: 100 }) => api.get('/wp/v2/dienst-types', { params }),
  getDienstType: (id) => api.get(`/wp/v2/dienst-types/${id}`, { params: { context: 'edit' } }),
  createDienstType: (data) => api.post('/wp/v2/dienst-types', data),
  updateDienstType: (id, data) => api.post(`/wp/v2/dienst-types/${id}`, data),
  deleteDienstType: (id) => api.delete(`/wp/v2/dienst-types/${id}`, { params: { force: true } }),
  getShiftTemplates: (params = { per_page: 100 }) => api.get('/wp/v2/shift-templates', { params }),
  getShiftTemplate: (id) => api.get(`/wp/v2/shift-templates/${id}`),
  createShiftTemplate: (data) => api.post('/wp/v2/shift-templates', data),
  updateShiftTemplate: (id, data) => api.post(`/wp/v2/shift-templates/${id}`, data),
  deleteShiftTemplate: (id) => api.delete(`/wp/v2/shift-templates/${id}`, { params: { force: true } }),
  getDienstShifts: (params = { per_page: 100, orderby: 'date', order: 'desc' }) => api.get('/wp/v2/dienst-shifts', { params }),
  getDienstShift: (id) => api.get(`/wp/v2/dienst-shifts/${id}`),
  createDienstShift: (data) => api.post('/wp/v2/dienst-shifts', data),
  updateDienstShift: (id, data) => api.post(`/wp/v2/dienst-shifts/${id}`, data),
  deleteDienstShift: (id) => api.delete(`/wp/v2/dienst-shifts/${id}`, { params: { force: true } }),
  expandShiftTemplates: (until) => api.post('/rondo/v1/shift-templates/expand', { until }),
  rerunShiftTemplate: (id) => api.post(`/rondo/v1/shift-templates/${id}/rerun`),

  // Taakuitleg — volunteer task instructions (rich text + inline images),
  // linked to dienst_types. The QR codes point at the public /uitleg/{slug} page.
  getTaakuitleg: (params = { per_page: 100, orderby: 'title', order: 'asc' }) => api.get('/wp/v2/taakuitleg', { params }),
  getTaakuitlegItem: (id) => api.get(`/wp/v2/taakuitleg/${id}`, { params: { context: 'edit' } }),
  createTaakuitleg: (data) => api.post('/wp/v2/taakuitleg', data),
  updateTaakuitleg: (id, data) => api.post(`/wp/v2/taakuitleg/${id}`, data),
  deleteTaakuitleg: (id) => api.delete(`/wp/v2/taakuitleg/${id}`, { params: { force: true } }),

  // Sportlink sync
  syncFromSportlink: (knvbId) => api.post(
    '/rondo/v1/sportlink/sync-individual',
    { knvb_id: knvbId },
    { timeout: 180000 }
  ),
};
