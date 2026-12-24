import { wrapCreateBrowserRouter } from '@sentry/react';
/* eslint-disable react-refresh/only-export-components */
import { Suspense } from 'react';
import { useQuery } from '@tanstack/react-query';
import { prmApi } from '@/api/client';
import { createBrowserRouter, Navigate, Outlet, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { useCurrentUser } from '@/hooks/useCurrentUser';
import Layout from '@/components/layout/Layout';
import { PageLoadingSpinner, ContentLoadingSpinner } from '@/components/LoadingSpinner';
import { Shield } from 'lucide-react';
import App from './App';
import { canAccessFeature } from '@/utils/featureToggles';
import { canAccessCommunication } from '@/utils/communicationNavigation';
import { canAccessFootball } from '@/utils/footballAccess';
import { canAccessClubDirectory } from '@/utils/footballNavigation';

// Direct import for Dashboard (no lazy loading)
import Dashboard from '@/pages/Dashboard';

// Lazy-loaded page components (separate file for fast refresh compatibility)
import {
  PeopleList, PeopleAnniversaries, PeopleOnboarding, ProfileChangeLog, PersonDetail, SponsorList, SponsorDetail, TeamsList, TeamDetail,
  Kaderlijst, MyTeam, MyCommittees, Football, ClubDirectory,
  CommissiesList, CommissieDetail, TodosList,
  FeedbackList, FeedbackDetail, Communication, Planning, Surveys, Alv, Newsletter, NewsletterSettings, Settings, AppAccess, VOG,
  Contributie, DisciplineCasesList,
  MatchCompensation, FinanceDashboard, Kassaomzet, Betaalstatistieken, Facturen, FactuurDetail, FactuurNieuw, RelationshipTypes,
  CustomFields, Login, AccountSwitcher, Profile, ProfileIva, ProfileVog,
  MembershipPassScanner, AccessStatistics,
  ClothingPage,
  VrijwilligersVoorstellen, VrijwilligersDashboard, VrijwilligersIndelen, VrijwilligersStatistieken, VrijwilligersExemptions, VrijwilligersExclusions, VrijwilligersNoShows, VrijwilligersIva, VrijwilligersDiensten, VrijwilligersAanmeldingen,
  VrijwilligersDienstForm, VrijwilligersDienstTypeForm, VrijwilligersSjablonen, VrijwilligersSjabloonForm,
  VrijwilligersDataQuality, VrijwilligersRelationshipQuality, Vrijwillig, Household, MembershipPass,
  TaakuitlegList, TaakuitlegForm,
  Narrowcasting, NarrowcastingDisplay, PresentationSender,
  Rooms, Training, SportparkCalendar,
  TicketDesk, TicketEvents, MyTickets, TournamentsList, TournamentDetail, MyTournaments, TournamentEntry, TournamentPayments,
} from './lazyPages';

// Page loader for Suspense fallback
function PageLoader() {
  return <ContentLoadingSpinner />;
}

function AccessDenied() {
  const navigate = useNavigate();

  return (
    <div className="flex items-center justify-center min-h-screen bg-gray-50 dark:bg-gray-900">
      <div className="max-w-md w-full mx-4">
        <div className="card p-8 text-center">
          <div className="flex justify-center mb-4">
            <div className="p-3 bg-red-100 rounded-full dark:bg-red-900">
              <Shield className="w-8 h-8 text-red-600 dark:text-red-400" />
            </div>
          </div>
          <h2 className="text-2xl font-semibold text-gray-900 mb-2 dark:text-gray-100">
            Geen toegang
          </h2>
          <p className="text-gray-600 mb-6 dark:text-gray-400">
            Je hebt geen toestemming om deze pagina te bekijken.
          </p>
          <button
            onClick={() => navigate(-1)}
            className="btn-tertiary"
          >
            Ga terug
          </button>
        </div>
      </div>
    </div>
  );
}

/**
 * Generic capability-based route guard.
 * @param {Object} props
 * @param {Function} props.checkAccess - Function that receives user object and returns boolean
 * @param {React.ReactNode} props.children - Child components to render if access is granted
 */
function CapabilityRoute({ checkAccess, children }) {
  const { data: user, isLoading } = useCurrentUser();

  if (isLoading) {
    return <PageLoadingSpinner />;
  }

  if (!checkAccess(user)) {
    return <AccessDenied />;
  }

  return children;
}

// Specific capability routes using the generic guard
function FairplayRoute({ children }) {
  return (
    <CapabilityRoute checkAccess={(user) => user?.can_access_fairplay}>
      {children}
    </CapabilityRoute>
  );
}

function VOGRoute({ children }) {
  return (
    <CapabilityRoute checkAccess={(user) => user?.can_access_vog}>
      {children}
    </CapabilityRoute>
  );
}

function KaderlijstRoute({ children }) {
  return (
    <CapabilityRoute checkAccess={(user) => user?.can_access_kaderlijst}>
      {children}
    </CapabilityRoute>
  );
}

function NarrowcastingRoute({ children }) {
  return (
    <CapabilityRoute checkAccess={(user) => user?.can_access_narrowcasting}>
      {children}
    </CapabilityRoute>
  );
}

function FeatureRoute({ feature, children }) {
  const { data: user, isLoading } = useCurrentUser();

  if (isLoading) {
    return <PageLoadingSpinner />;
  }

  if (!canAccessFeature(feature, user?.is_admin)) {
    return <Navigate to="/" replace />;
  }

  return children;
}

function SponsorRoute({ children }) {
  return (
    <CapabilityRoute checkAccess={(user) => user?.can_manage_sponsors}>
      {children}
    </CapabilityRoute>
  );
}

function TournamentManagerRoute({ children }) {
  return (
    <CapabilityRoute checkAccess={(user) => user?.can_manage_tournaments}>
      {children}
    </CapabilityRoute>
  );
}

function TournamentAssignmentRoute({ children }) {
  return (
    <CapabilityRoute checkAccess={(user) => user?.has_tournament_assignments || user?.can_manage_tournaments}>
      {children}
    </CapabilityRoute>
  );
}

// Viewing finance screens: satisfied by financieel_read or financieel.
function FinancieelRoute({ children }) {
  return (
    <CapabilityRoute checkAccess={(user) => user?.can_access_financieel}>
      {children}
    </CapabilityRoute>
  );
}

// Screens that only exist to write: creating an invoice, editing finance settings.
function FinancieelSchrijfRoute({ children }) {
  return (
    <CapabilityRoute checkAccess={(user) => user?.can_edit_financieel}>
      {children}
    </CapabilityRoute>
  );
}

function ToegangscontroleRoute({ children }) {
  return (
    <CapabilityRoute checkAccess={(user) => user?.can_access_toegangscontrole}>
      {children}
    </CapabilityRoute>
  );
}

function ClothingRoute({ children }) {
  return (
    <CapabilityRoute checkAccess={(user) => user?.can_access_clothing}>
      {children}
    </CapabilityRoute>
  );
}

function LedenadministratieRoute({ children }) {
  return (
    <CapabilityRoute checkAccess={(user) => user?.can_access_ledenadministratie}>
      {children}
    </CapabilityRoute>
  );
}

function VrijwilligersRoute({ children }) {
  return (
    <CapabilityRoute checkAccess={(user) => user?.can_access_vrijwilligers}>
      {children}
    </CapabilityRoute>
  );
}

/**
 * Kader = iedereen met een staf-rol. Accounts zonder expliciete rechten krijgen
 * geen "Geen toegang"-scherm: sponsoren zonder ouderrol gaan naar hun gegevens;
 * ouders en andere leden gaan naar hun eigen vrijwillig-aanmelding.
 *
 * `is_kader` wordt server-side bepaald. Leid het hier niet opnieuw af: de
 * zijbalk gebruikt hetzelfde veld, en twee definities lopen uiteen — dan landt
 * iemand op een dashboard waar geen menu-item naartoe wijst.
 */
function isKaderUser(user) {
  return Boolean(user?.is_kader);
}

function KaderOrVrijwilligRedirect({ children }) {
  const { data: user, isLoading } = useCurrentUser();
  if (isLoading) return <PageLoadingSpinner />;
  if (!isKaderUser(user)) {
    return <Navigate to={user?.is_sponsor && !user?.is_parent ? '/mijn-gegevens' : '/vrijwillig'} replace />;
  }
  return children;
}

// Request private contacts only after the access check, in parallel with the page module.
function MyTeamRoute() {
  const { data: user } = useCurrentUser();
  const roster = useQuery({
    queryKey: ['my-teams', user?.id],
    queryFn: async () => (await prmApi.getMyTeams()).data,
    enabled: Boolean(user?.has_my_teams),
    staleTime: 0,
    gcTime: 0,
    refetchOnMount: 'always',
    refetchOnWindowFocus: true,
    refetchOnReconnect: true,
    networkMode: 'always',
  });
  return <Suspense fallback={<PageLoader />}><MyTeam roster={roster} /></Suspense>;
}

function DashboardRoute() {
  const { data: user, isLoading } = useCurrentUser();
  if (isLoading) return <PageLoadingSpinner />;
  return user?.can_access_dashboard ? <Dashboard /> : <Navigate to={user?.is_kader ? '/people' : user?.is_sponsor && !user?.is_parent ? '/mijn-gegevens' : '/vrijwillig'} replace />;
}

function ProtectedRoute({ children }) {
  const { isLoggedIn, isLoading } = useAuth();

  if (isLoading) {
    return <PageLoadingSpinner />;
  }

  if (!isLoggedIn) {
    return <Navigate to="/login" replace />;
  }

  return children;
}

// Layout route component using Outlet for nested routes
function ProtectedLayout() {
  return (
    <ProtectedRoute>
      <AccountLayout />
    </ProtectedRoute>
  );
}

function AccountLayout() {
  const { data: user, isLoading, isError } = useCurrentUser();
  const { pathname } = useLocation();
  const { logoutUrl } = useAuth();

  if (isLoading) return <PageLoadingSpinner />;
  if (isError || !user) return <AccessDenied />;

  if (user.is_entree) {
    if (pathname !== '/lidpas-scanner') return <Navigate to="/lidpas-scanner" replace />;

    return (
      <div className="min-h-screen bg-gray-50 dark:bg-gray-900">
        <header className="flex items-center justify-between gap-4 border-b border-gray-200 px-4 py-3 dark:border-gray-700">
          <span className="font-semibold text-gray-900 dark:text-gray-100">{user.name}</span>
          <a href={logoutUrl} className="btn-tertiary">Uitloggen</a>
        </header>
        <main className="mx-auto max-w-3xl p-4 sm:p-6">
          <Suspense fallback={<PageLoader />}>
            <Outlet />
          </Suspense>
        </main>
      </div>
    );
  }

  return (
    <Layout>
      <Suspense fallback={<PageLoader />}>
        <Outlet />
      </Suspense>
    </Layout>
  );
}

// Router configuration at MODULE SCOPE - critical for preventing remounts
const router = wrapCreateBrowserRouter(createBrowserRouter)([
  {
    path: '/display',
    element: (
      <Suspense fallback={<PageLoadingSpinner />}>
        <NarrowcastingDisplay />
      </Suspense>
    ),
  },
  {
    path: '/',
    element: <App />,
    children: [
      // Public route: Login
      {
        path: 'login',
        element: (
          <Suspense fallback={<PageLoader />}>
            <Login />
          </Suspense>
        ),
      },
      // Protected routes with layout
      {
        element: <ProtectedLayout />,
        children: [
          // Persoonlijke landing voor accounts zonder kaderrol; kader ziet het dashboard.
          { index: true, element: <DashboardRoute /> },

          // People routes — kader only (plain leden zien hun eigen gegevens via /profile of /vrijwillig)
          { path: 'people', element: <KaderOrVrijwilligRedirect><PeopleList /></KaderOrVrijwilligRedirect> },
          { path: 'people/jubilarissen', element: <CapabilityRoute checkAccess={(user) => user?.can_access_jubilarissen}><PeopleAnniversaries /></CapabilityRoute> },
          {
            path: 'people/onboarding',
            element: (
              <LedenadministratieRoute>
                <PeopleOnboarding />
              </LedenadministratieRoute>
            ),
          },
          {
            path: 'people/wijzigingslog',
            element: (
              <LedenadministratieRoute>
                <ProfileChangeLog />
              </LedenadministratieRoute>
            ),
          },
          { path: 'people/:id', element: <KaderOrVrijwilligRedirect><PersonDetail /></KaderOrVrijwilligRedirect> },
          { path: 'voetbal', element: <CapabilityRoute checkAccess={canAccessFootball}><Football /></CapabilityRoute> },
          { path: 'voetbal/verenigingen', element: <CapabilityRoute checkAccess={canAccessClubDirectory}><ClubDirectory /></CapabilityRoute> },
          { path: 'voetbal/verenigingen/:id', element: <CapabilityRoute checkAccess={canAccessClubDirectory}><ClubDirectory /></CapabilityRoute> },
          { path: 'sponsors', element: <SponsorRoute><SponsorList /></SponsorRoute> },
          { path: 'sponsors/new', element: <SponsorRoute><SponsorDetail /></SponsorRoute> },
          { path: 'sponsors/:id', element: <SponsorRoute><SponsorDetail /></SponsorRoute> },

          { path: 'bestuur', element: <CapabilityRoute checkAccess={(user) => user?.can_access_bestuur}><Navigate to="/bestuur/sportparkkalender" replace /></CapabilityRoute> },
          { path: 'bestuur/sportparkkalender', element: <CapabilityRoute checkAccess={(user) => user?.can_access_sportpark_calendar}><SportparkCalendar /></CapabilityRoute> },
          // VOG routes - requires VOG capability
          // Canonical lives under /vrijwilligers/vog; legacy /vog kept for back-compat.
          {
            path: 'vog',
            element: (
              <VOGRoute>
                <VOG />
              </VOGRoute>
            ),
          },
          {
            path: 'vog/:tab',
            element: (
              <VOGRoute>
                <VOG />
              </VOGRoute>
            ),
          },
          {
            path: 'vog/instellingen',
            element: <Navigate to="/settings/vog" replace />,
          },

          // Vrijwilligers section - requires vrijwilligers capability
          {
            path: 'vrijwilligers',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersDashboard />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/statistieken',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersStatistieken />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/vog',
            element: (
              <VOGRoute>
                <VOG />
              </VOGRoute>
            ),
          },
          {
            path: 'vrijwilligers/vog/:tab',
            element: (
              <VOGRoute>
                <VOG />
              </VOGRoute>
            ),
          },
          {
            path: 'vrijwilligers/iva',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersIva />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/diensten',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersDiensten />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/voorstellen',
            element: <VrijwilligersRoute><VrijwilligersVoorstellen /></VrijwilligersRoute>,
          },
          {
            path: 'vrijwilligers/indelen',
            element: (
              <CapabilityRoute checkAccess={(user) => user?.can_access_vrijwilligers && user?.can_view_people_shift_progress}>
                <VrijwilligersIndelen />
              </CapabilityRoute>
            ),
          },
          {
            path: 'vrijwilligers/aanmeldingen',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersAanmeldingen />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/diensten/nieuw',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersDienstForm />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/diensten/:id',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersDienstForm />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/diensttypes/nieuw',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersDienstTypeForm />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/diensttypes/:id',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersDienstTypeForm />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/sjablonen',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersSjablonen />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/sjablonen/nieuw',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersSjabloonForm />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/sjablonen/:id',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersSjabloonForm />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/uitsluitlijst',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersExclusions />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/no-shows',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersNoShows />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/vrijstellingen',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersExemptions />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/taakuitleg',
            element: (
              <VrijwilligersRoute>
                <TaakuitlegList />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/taakuitleg/nieuw',
            element: (
              <VrijwilligersRoute>
                <TaakuitlegForm />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/taakuitleg/:id',
            element: (
              <VrijwilligersRoute>
                <TaakuitlegForm />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/datakwaliteit/:category',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersDataQuality />
              </VrijwilligersRoute>
            ),
          },
          {
            path: 'vrijwilligers/relatie-check',
            element: (
              <VrijwilligersRoute>
                <VrijwilligersRelationshipQuality />
              </VrijwilligersRoute>
            ),
          },

          // Member-facing surface (#4) — any logged-in member can use this,
          // capability gating happens server-side based on linked-person eligibility.
          { path: 'vrijwillig', element: <Vrijwillig /> },
          // Mijn gegevens — eigen record + kinderen. Server-side gescoped.
          { path: 'mijn-gegevens', element: <Household /> },
          { path: 'mijn-commissies', element: <CapabilityRoute checkAccess={(user) => user?.has_my_committees}><MyCommittees /></CapabilityRoute> },
          { path: 'mijn-team', element: <CapabilityRoute checkAccess={(user) => user?.has_my_teams}><MyTeamRoute /></CapabilityRoute> },
          { path: 'mijn-gegevens/pas/:personId', element: <MembershipPass /> },
          { path: 'mijn-tickets', element: <MyTickets /> },
          { path: 'mijn-toernooien', element: <MyTournaments /> },
          { path: 'mijn-toernooien/:id', element: <TournamentAssignmentRoute><TournamentEntry /></TournamentAssignmentRoute> },
          // Legacy: /vrijwillig/profiel is verplaatst naar /profile/iva.
          { path: 'vrijwillig/profiel', element: <Navigate to="/profile/iva" replace /> },

          { path: 'teams/:id/registratie', element: <MatchCompensation /> },
          { path: 'financien/wedstrijdvergoedingen', element: <CapabilityRoute checkAccess={(user) => user?.can_access_match_compensation}><MatchCompensation /></CapabilityRoute> },
          { path: 'financien/kassaomzet', element: <CapabilityRoute checkAccess={(user) => user?.can_access_kassaomzet}><Kassaomzet /></CapabilityRoute> },
          // Finance routes - requires financieel capability
          {
            path: 'financien',
            element: (
              <FinancieelRoute>
                <FinanceDashboard />
              </FinancieelRoute>
            ),
          },
          {
            path: 'financien/contributie',
            element: (
              <FinancieelRoute>
                <Contributie />
              </FinancieelRoute>
            ),
          },
          {
            path: 'financien/betaalstatistieken',
            element: (
              <FinancieelRoute>
                <Betaalstatistieken />
              </FinancieelRoute>
            ),
          },
          {
            path: 'financien/contributie/overzicht',
            element: <Navigate to="/financien" replace />,
          },
          {
            path: 'financien/contributie/:tab',
            element: (
              <FinancieelRoute>
                <Contributie />
              </FinancieelRoute>
            ),
          },
          { path: 'financien/instellingen', element: <Navigate to="/settings/financieel" replace /> },
          {
            path: 'financien/facturen/nieuw',
            element: (
              <FinancieelSchrijfRoute>
                <FactuurNieuw />
              </FinancieelSchrijfRoute>
            ),
          },
          {
            path: 'financien/facturen',
            element: (
              <FinancieelRoute>
                <Facturen />
              </FinancieelRoute>
            ),
          },
          {
            path: 'financien/facturen/:id',
            element: (
              <FinancieelRoute>
                <FactuurDetail />
              </FinancieelRoute>
            ),
          },

          // Old contributie routes - redirect to new location
          { path: 'contributie', element: <Navigate to="/financien/contributie" replace /> },
          { path: 'contributie/:tab', element: <Navigate to="/financien/contributie" replace /> },

          // Discipline Cases route - requires fairplay capability
          {
            path: 'tuchtzaken',
            element: (
              <FairplayRoute>
                <DisciplineCasesList />
              </FairplayRoute>
            ),
          },

          // Teams routes — kader only
          { path: 'teams', element: <CapabilityRoute checkAccess={(user) => user?.can_access_teams}><TeamsList /></CapabilityRoute> },
          { path: 'teams/:id', element: <CapabilityRoute checkAccess={(user) => user?.can_access_teams || user?.has_my_teams}><TeamDetail /></CapabilityRoute> },
          { path: 'kaderlijst', element: <KaderlijstRoute><Kaderlijst /></KaderlijstRoute> },
          { path: 'evenementen/kassa', element: <CapabilityRoute checkAccess={(user) => user?.can_sell_tickets}><TicketDesk /></CapabilityRoute> },
          { path: 'evenementen/:id?', element: <CapabilityRoute checkAccess={(user) => user?.can_manage_ticket_events || user?.can_edit_financieel}><TicketEvents /></CapabilityRoute> },
          { path: 'toernooien/betalingen', element: <CapabilityRoute checkAccess={(user) => user?.can_manage_tournaments || user?.can_access_financieel}><TournamentPayments /></CapabilityRoute> },
          { path: 'toernooien', element: <TournamentManagerRoute><TournamentsList /></TournamentManagerRoute> },
          { path: 'toernooien/nieuw', element: <TournamentManagerRoute><TournamentDetail /></TournamentManagerRoute> },
          { path: 'toernooien/:id', element: <TournamentManagerRoute><TournamentDetail /></TournamentManagerRoute> },
          {
            path: 'kleding/:tab',
            element: (
              <FeatureRoute feature="clothing">
                <ClothingRoute>
                  <ClothingPage />
                </ClothingRoute>
              </FeatureRoute>
            ),
          },
          {
            path: 'kleding',
            element: (
              <FeatureRoute feature="clothing">
                <ClothingRoute>
                  <ClothingPage />
                </ClothingRoute>
              </FeatureRoute>
            ),
          },

          // Committee routes require the dedicated section capability.
          { path: 'commissies', element: <CapabilityRoute checkAccess={(user) => user?.can_access_commissies}><CommissiesList /></CapabilityRoute> },
          { path: 'commissies/:id', element: <CapabilityRoute checkAccess={(user) => user?.can_access_commissies}><CommissieDetail /></CapabilityRoute> },

          // Todos routes — kader only
          { path: 'todos', element: <KaderOrVrijwilligRedirect><TodosList /></KaderOrVrijwilligRedirect> },

          // The overview requires a capability; submitters may open their own thread.
          { path: 'feedback', element: <CapabilityRoute checkAccess={(user) => user?.can_access_feedback}><FeedbackList /></CapabilityRoute> },
          { path: 'feedback/:id', element: <FeedbackDetail /> },

          { path: 'communicatie', element: <CapabilityRoute checkAccess={canAccessCommunication}><Communication /></CapabilityRoute> },
          { path: 'alv/:id?', element: <Alv /> },
          { path: 'alv/:id/pagina/:pageId', element: <Alv /> },
          { path: 'alv/:id/secretaris', element: <Alv secretary /> },
          { path: 'communicatie/enquetes', element: <CapabilityRoute checkAccess={(user) => user?.can_access_enquetes || user?.can_access_enquete_resultaten}><Surveys /></CapabilityRoute> },
          { path: 'communicatie/enquetes/:id', element: <CapabilityRoute checkAccess={(user) => user?.can_access_enquetes || user?.can_access_enquete_resultaten}><Surveys /></CapabilityRoute> },
          { path: 'communicatie/planning', element: <CapabilityRoute checkAccess={(user) => user?.can_access_communicatie}><Planning /></CapabilityRoute> },
          { path: 'communicatie/planning/:id/nieuwsbrief', element: <CapabilityRoute checkAccess={(user) => user?.can_access_communicatie}><Newsletter /></CapabilityRoute> },
          { path: 'communicatie/nieuwsbrief-instellingen', element: <CapabilityRoute checkAccess={(user) => user?.is_admin && user?.can_access_communicatie}><NewsletterSettings /></CapabilityRoute> },

          // Club TV content is available to narrowcasting and sponsor managers.
          {
            path: 'narrowcasting',
            element: (
              <FeatureRoute feature="narrowcasting">
                <NarrowcastingRoute>
                  <Narrowcasting />
                </NarrowcastingRoute>
              </FeatureRoute>
            ),
          },
          { path: 'presenteren', element: <FeatureRoute feature="narrowcasting"><PresentationSender /></FeatureRoute> },
          { path: 'trainingsschema', element: <Training /> },
          { path: 'rooms', element: <FeatureRoute feature="rooms"><Rooms /></FeatureRoute> },

          // Training management also supports accounts without general kader access.
          { path: 'settings/training', element: <CapabilityRoute checkAccess={(user) => user?.can_manage_training}><Settings tab="training" /></CapabilityRoute> },

          // Shared external app enrollment is limited to the board and administrators.
          { path: 'app-toegang', element: <CapabilityRoute checkAccess={(user) => user?.can_access_app_access}><AppAccess /></CapabilityRoute> },

          // Settings routes — kader only
          { path: 'settings/notifications', element: <Navigate to="/profile" replace /> },
          { path: 'settings', element: <KaderOrVrijwilligRedirect><Settings /></KaderOrVrijwilligRedirect> },
          { path: 'settings/:tab', element: <KaderOrVrijwilligRedirect><Settings /></KaderOrVrijwilligRedirect> },
          { path: 'settings/:tab/:subtab', element: <KaderOrVrijwilligRedirect><Settings /></KaderOrVrijwilligRedirect> },
          { path: 'settings/relationship-types', element: <KaderOrVrijwilligRedirect><RelationshipTypes /></KaderOrVrijwilligRedirect> },
          { path: 'settings/custom-fields', element: <KaderOrVrijwilligRedirect><CustomFields /></KaderOrVrijwilligRedirect> },
          { path: 'settings/feedback', element: <Navigate to="/feedback" replace /> },

          // Profile routes — Profile zelf is voor iedereen, subpagina's voor certificaten
          { path: 'profile', element: <Profile /> },
          { path: 'wissel-account', element: <AccountSwitcher /> },
          { path: 'profile/vog', element: <ProfileVog /> },
          { path: 'profile/iva', element: <ProfileIva /> },

          { path: 'toegangsstatistieken', element: <ToegangscontroleRoute><AccessStatistics /></ToegangscontroleRoute> },

          // Membership pass scanner
          {
            path: 'lidpas-scanner',
            element: (
              <ToegangscontroleRoute>
                <MembershipPassScanner />
              </ToegangscontroleRoute>
            ),
          },

          // Fallback to dashboard
          { path: '*', element: <Navigate to="/" replace /> },
        ],
      },
    ],
  },
]);

export default router;
