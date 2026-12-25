import { createElement, lazy as reactLazy, useEffect, useState } from 'react';
import { ContentLoadingSpinner } from '@/components/LoadingSpinner';

// A stalled chunk stays pending under its URL, so importing it again cannot
// help. While a page waits for its chunk, functions.php watches for a stall and
// reloads once.
const watchLoad = () => window.rondoWatchLoad?.();

function lazy(load) {
  return reactLazy(() => {
    const loaded = watchLoad();
    return load().finally(loaded);
  });
}

// Render preloaded modules synchronously. Passing an already resolved import
// through React.lazy can still suspend and throttle the first page commit.
const loaders = new Map();
function page(path, load) {
  let loaded;
  let pending;
  function start() {
    pending ??= load().then(module => {
      loaded = module;
      return module;
    }).catch(error => {
      pending = undefined;
      throw error;
    });
    return pending;
  }
  loaders.set(path, start);

  return function Page(props) {
    const [module, setModule] = useState(() => loaded);
    const [error, setError] = useState(null);
    useEffect(() => {
      if (module) return;
      let active = true;
      const stopWatching = watchLoad();
      start().then(
        result => { if (active) setModule(result); },
        reason => { if (active) setError(reason); },
      );
      return () => { active = false; stopWatching?.(); };
    }, [module]);

    if (error) throw error;
    return module ? createElement(module.default, props) : createElement(ContentLoadingSpinner);
  };
}

export function preloadPage(path) {
  const load = loaders.get(/^\/people\/\d+\/?$/.test(path) ? '/people/:id' : path);
  // A speculative failure should not prevent a normal navigation attempt.
  if (load) void load().catch(() => {});
}

// Lazy-loaded page components
export const PeopleList = page('/people', () => import('@/pages/People/PeopleList'));
export const PeopleAnniversaries = page('/people/jubilarissen', () => import('@/pages/People/PeopleAnniversaries'));
export const PeopleOnboarding = lazy(() => import('@/pages/People/PeopleOnboarding'));
export const ProfileChangeLog = lazy(() => import('@/pages/People/ProfileChangeLog'));
export const PersonDetail = page('/people/:id', () => import('@/pages/People/PersonDetail'));
export const SponsorList = page('/sponsors', () => import('@/pages/Sponsors/SponsorList'));
export const SponsorDetail = lazy(() => import('@/pages/Sponsors/SponsorDetail'));
export const TeamsList = page('/teams', () => import('@/pages/Teams/TeamsList'));
export const TeamDetail = lazy(() => import('@/pages/Teams/TeamDetail'));
export const MyCommittees = page('/mijn-commissies', () => import('@/pages/Commissies/MyCommittees'));
export const MyTeam = page('/mijn-team', () => import('@/pages/Teams/MyTeam'));
export const Kaderlijst = page('/kaderlijst', () => import('@/pages/Teams/Kaderlijst'));
export const CommissiesList = page('/commissies', () => import('@/pages/Commissies/CommissiesList'));
export const CommissieDetail = lazy(() => import('@/pages/Commissies/CommissieDetail'));
export const TodosList = page('/todos', () => import('@/pages/Todos/TodosList'));
export const FeedbackList = page('/feedback', () => import('@/pages/Feedback/FeedbackList'));
export const FeedbackDetail = lazy(() => import('@/pages/Feedback/FeedbackDetail'));
export const Newsletter = lazy(() => import('@/pages/Communication/Newsletter'));
export const NewsletterSettings = lazy(() => import('@/pages/Communication/NewsletterSettings'));
export const Planning = lazy(() => import('@/pages/Communication/Planning'));
export const Communication = lazy(() => import('@/pages/Communication/Communication'));
export const AppAccess = lazy(() => import('@/pages/AppAccess'));
export const Settings = lazy(() => import('@/pages/Settings/Settings'));
export const VOG = page('/vrijwilligers/vog', () => import('@/pages/VOG/VOG'));
export const Contributie = page('/financien/contributie', () => import('@/pages/Contributie/Contributie'));
export const DisciplineCasesList = page('/tuchtzaken', () => import('@/pages/DisciplineCases/DisciplineCasesList'));
export const FinanceSettings = lazy(() => import('@/pages/Finance/FinanceSettings'));
export const FinanceDashboard = page('/financien', () => import('@/pages/Finance/FinanceDashboard'));
export const Betaalstatistieken = lazy(() => import('@/pages/Finance/Betaalstatistieken'));
export const Facturen = page('/financien/facturen', () => import('@/pages/Finance/Facturen'));
export const FactuurDetail = lazy(() => import('@/pages/Finance/FactuurDetail'));
export const FactuurNieuw = lazy(() => import('@/pages/Finance/FactuurNieuw'));
export const RelationshipTypes = lazy(() => import('@/pages/Settings/RelationshipTypes'));
export const CustomFields = lazy(() => import('@/pages/Settings/CustomFields'));
export const FeedbackManagement = lazy(() => import('@/pages/Settings/FeedbackManagement'));
export const Login = lazy(() => import('@/pages/Login'));
export const Profile = lazy(() => import('@/pages/Profile/Profile'));
export const ProfileIva = lazy(() => import('@/pages/Profile/ProfileIva'));
export const ProfileVog = lazy(() => import('@/pages/Profile/ProfileVog'));
export const MembershipPassScanner = lazy(() => import('@/pages/MembershipPassScanner'));
export const ClothingPage = lazy(() => import('@/pages/Clothing/ClothingPage'));
export const VrijwilligersVoorstellen = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersVoorstellen'));
export const VrijwilligersDashboard = page('/vrijwilligers', () => import('@/pages/Vrijwilligers/VrijwilligersDashboard'));
export const VrijwilligersStatistieken = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersStatistieken'));
export const VrijwilligersExclusions = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersExclusions'));
export const VrijwilligersNoShows = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersNoShows'));
export const VrijwilligersExemptions = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersExemptions'));
export const VrijwilligersIva = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersIva'));
export const VrijwilligersDiensten = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersDiensten'));
export const VrijwilligersIndelen = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersIndelen'));
export const VrijwilligersAanmeldingen = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersAanmeldingen'));
export const VrijwilligersDienstForm = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersDienstForm'));
export const VrijwilligersDienstTypeForm = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersDienstTypeForm'));
export const VrijwilligersSjablonen = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersSjablonen'));
export const VrijwilligersSjabloonForm = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersSjabloonForm'));
export const VrijwilligersDataQuality = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersDataQuality'));
export const VrijwilligersRelationshipQuality = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersRelationshipQuality'));
export const Vrijwillig = page('/vrijwillig', () => import('@/pages/Vrijwillig/Vrijwillig'));
export const Household = page('/mijn-gegevens', () => import('@/pages/Household/Household'));
export const MembershipPass = lazy(() => import('@/pages/Household/MembershipPass'));
export const TaakuitlegList = lazy(() => import('@/pages/Taakuitleg/TaakuitlegList'));
export const TaakuitlegForm = lazy(() => import('@/pages/Taakuitleg/TaakuitlegForm'));
export const Narrowcasting = lazy(() => import('@/pages/Narrowcasting/Narrowcasting'));
export const NarrowcastingDisplay = lazy(() => import('@/pages/Narrowcasting/NarrowcastingDisplay'));
export const PresentationSender = lazy(() => import('@/pages/Narrowcasting/PresentationSender'));
export const Rooms = lazy(() => import('@/pages/Rooms/Rooms'));
export const TicketDesk = lazy(() => import('@/pages/TicketDesk'));
export const TicketEvents = lazy(() => import('@/pages/TicketEvents'));
export const TournamentsList = lazy(() => import('@/pages/Tournaments/TournamentsList'));
export const TournamentDetail = lazy(() => import('@/pages/Tournaments/TournamentDetail'));
export const MyTickets = lazy(() => import('@/pages/MyTickets'));
export const MyTournaments = lazy(() => import('@/pages/Tournaments/MyTournaments'));
export const TournamentEntry = lazy(() => import('@/pages/Tournaments/TournamentEntry'));

export const AccessStatistics = lazy(() => import('@/pages/AccessStatistics'));

export const Training = page('/trainingsschema', () => import('@/pages/Training/Training'));

export const Football = page('/voetbal', () => import('@/pages/Football'));

export const TournamentPayments = lazy(() => import('@/pages/Tournaments/TournamentPayments'));
export const SportparkCalendar = lazy(() => import('@/pages/Bestuur/SportparkCalendar'));

export const Kassaomzet = lazy(() => import('@/pages/Finance/Kassaomzet'));

export const MatchCompensation = lazy(() => import('@/pages/Finance/MatchCompensation'));

export const AccountSwitcher = lazy(() => import('@/pages/AccountSwitcher'));

export const ClubDirectory = lazy(() => import('./pages/ClubDirectory'));

export const Surveys = lazy(() => import('@/pages/Surveys/Surveys'));

export const Alv = lazy(() => import('@/pages/Alv/Alv'));
