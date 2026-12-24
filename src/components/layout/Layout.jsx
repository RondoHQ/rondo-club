import { useState, useRef, useEffect, useMemo } from 'react';
import { Link, NavLink, useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { readDashboardResponse, retryDashboardRequest } from '@/api/dashboard-response';
import { reportError } from '@/utils/error-monitoring';
import {
  Users,
  Award,
  Building2,
  Shield,
  Settings,
  Menu,
  X,
  Home,
  IdCard,
  LogOut,
  ArrowRightLeft,
  Search,
  CheckSquare,
  Command,
  UsersRound,
  MessageSquare,
  MessageSquarePlus,
  User,
  FileCheck,
  Ticket,
  QrCode,
  Coins,
  Wallet,
  Receipt,
  Shirt,
  UserPlus,
  HeartHandshake,
  Wine,
  CalendarClock,
  ClipboardList,
  BookOpen,
  ChevronRight,
  ChartPie,
  History,
  CalendarDays,
  Trophy,
  TrendingUp,
  Goal,
  Megaphone
} from 'lucide-react';

// Wordmark URLs from theme directory.
const getLightLogoUrl = () => `${window.rondoConfig?.themeUrl || ''}/rondo-logo-wordmark.svg`;
const getDarkLogoUrl = () => `${window.rondoConfig?.themeUrl || ''}/rondo_logo_white.svg`;
import { useAuth } from '@/hooks/useAuth';
import { useRouteTitle } from '@/hooks/useDocumentTitle';
import { useSearch } from '@/hooks/useDashboard';
import { useCurrentUser, useMarkFeedbackIntroSeen } from '@/hooks/useCurrentUser';
import FeedbackModal from '@/components/FeedbackModal';
import FeedbackIntroPopover from '@/components/FeedbackIntroPopover';
import VogUploadBanner from '@/components/VogUploadBanner';
import { InstallAppButton } from '@/components/InstallAppButton';
import { useCreateFeedback } from '@/hooks/useFeedback';

import { preloadPage } from '@/lazyPages';
import { financeFees, financeInvoices, preloadPageData } from '@/api/pageQueries';
import { prmApi } from '@/api/client';
import { canAccessFeature } from '@/utils/featureToggles';
import { canAccessCommunication, canAccessCommunicationItem, communicationNavigation } from '@/utils/communicationNavigation';
import { canAccessFootball } from '@/utils/footballAccess';
import { canAccessFootballItem, footballNavigation } from '@/utils/footballNavigation';
import brandIcon from '@/assets/brand/logo-icon.svg';
import brandWordmark from '@/assets/brand/logo-wordmark.svg';
import '@/styles/app-shell-brand.css';

const navigation = [
  { name: 'Mijn inschrijftaken', href: '/vrijwillig?tab=mine', icon: HeartHandshake, personal: true },
  { name: 'ALV', href: '/alv', icon: CalendarDays, personal: true },
  { name: 'Mijn gegevens', href: '/mijn-gegevens', icon: IdCard, requiresLinkedPerson: true, personal: true },
  { name: 'Mijn commissies', href: '/mijn-commissies', icon: Users, requiresMyCommittees: true, personal: true },
  { name: 'Mijn team', href: '/mijn-team', icon: Shield, requiresMyTeams: true, personal: true },
  { name: 'Ruimtes', href: '/rooms', icon: CalendarDays, personal: true, requiresFeature: 'rooms' },
  { name: 'Mijn tickets', href: '/mijn-tickets', icon: Ticket, personal: true },
  { name: 'Toernooien', href: '/mijn-toernooien', icon: Trophy, personal: true },
  { name: 'Dashboard', href: '/', icon: Home, sectionCapability: 'can_access_dashboard' },
  { name: 'Relaties', href: '/people', icon: Users, requiresKader: true },
  { name: 'Onboarding', href: '/people/onboarding', icon: UserPlus, indent: true, requiresLedenadministratie: true },
  { name: 'Wijzigingslog', href: '/people/wijzigingslog', icon: History, indent: true, requiresLedenadministratie: true },
  { name: 'Commissies', href: '/commissies', icon: UsersRound, sectionCapability: 'can_access_commissies' },
  { name: 'Sponsoren', href: '/sponsors', icon: Building2, requiresSponsors: true },
  { name: 'Voetbal', href: '/voetbal', icon: Goal, requiresFootball: true },
  ...footballNavigation.map((item) => ({ ...item, indent: true })),
  { name: 'Kleding', href: '/kleding', icon: Shirt, requiresClothing: true, requiresFeature: 'clothing' },
  { name: 'Vrijwilligers', href: '/vrijwilligers', icon: HeartHandshake, requiresVrijwilligers: true },
  { name: 'Jubilarissen', href: '/people/jubilarissen', icon: Award, indent: true, sectionCapability: 'can_access_jubilarissen' },
  { name: 'VOG', href: '/vrijwilligers/vog', icon: FileCheck, indent: true, requiresVOG: true },
  { name: 'IVA', href: '/vrijwilligers/iva', icon: Wine, indent: true, requiresVrijwilligers: true },
  { name: 'Beheer inschrijftaken', href: '/vrijwilligers/diensten', icon: CalendarClock, indent: true, requiresVrijwilligers: true },
  { name: 'Indelingsvoorstellen', href: '/vrijwilligers/voorstellen', icon: CalendarClock, indent: true, requiresVrijwilligers: true },
  { name: 'Nog in te delen', href: '/vrijwilligers/indelen', icon: UsersRound, indent: true, requiresVrijwilligers: true, requiresShiftProgress: true },
  { name: 'Aanmeldingen', href: '/vrijwilligers/aanmeldingen', icon: ClipboardList, indent: true, requiresVrijwilligers: true },
  { name: 'Taakuitleg', href: '/vrijwilligers/taakuitleg', icon: BookOpen, indent: true, requiresVrijwilligers: true },
  { name: 'Vrijstellingen', href: '/vrijwilligers/vrijstellingen', icon: UsersRound, indent: true, requiresVrijwilligers: true },
  { name: 'Uitsluitlijst', href: '/vrijwilligers/uitsluitlijst', icon: UsersRound, indent: true, requiresVrijwilligers: true },
  { name: 'No-shows', href: '/vrijwilligers/no-shows', icon: UsersRound, indent: true, requiresVrijwilligers: true },
  { name: 'Statistieken', href: '/vrijwilligers/statistieken', icon: ChartPie, indent: true, requiresVrijwilligers: true },
  { name: 'Bestuur', href: '/bestuur', icon: UsersRound, requiresBestuur: true },
  { name: 'Sportparkkalender', href: '/bestuur/sportparkkalender', icon: CalendarDays, indent: true, sectionCapability: 'can_access_sportpark_calendar' },
  { name: 'Financiën', href: '/financien', icon: Wallet, requiresFinancieel: true },
  { name: 'Contributie', href: '/financien/contributie', icon: Coins, indent: true, requiresFinancieel: true },
  { name: 'Kassaomzet', href: '/financien/kassaomzet', icon: Wallet, indent: true, requiresKassaomzet: true },
  { name: 'Wedstrijdvergoedingen', href: '/financien/wedstrijdvergoedingen', icon: Coins, indent: true, sectionCapability: 'can_access_match_compensation' },
  { name: 'Facturen', href: '/financien/facturen', icon: Receipt, indent: true, requiresFinancieel: true },
  { name: 'Toernooibetalingen', href: '/toernooien/betalingen', icon: Trophy, indent: true, requiresFinancieel: true },
  { name: 'Betaalstatistieken', href: '/financien/betaalstatistieken', icon: TrendingUp, indent: true, requiresFinancieel: true },
  { name: 'Communicatie', href: '/communicatie', icon: Megaphone, requiresCommunication: true },
  ...communicationNavigation.map((item) => ({ ...item, indent: true, communicationItem: true })),
  { name: 'Evenementen', href: '/evenementen', icon: Ticket, sectionCapability: 'can_manage_ticket_events' },
  { name: 'Evenementenkassa', href: '/evenementen/kassa', icon: Ticket, sectionCapability: 'can_sell_tickets' },
  { name: 'Rondo Scanner', href: '/lidpas-scanner', icon: QrCode, requiresToegangscontrole: true },
  { name: 'Taken', href: '/todos', icon: CheckSquare, requiresKader: true },
  { name: 'Feedback', href: '/feedback', icon: MessageSquare, sectionCapability: 'can_access_feedback' },
  { name: 'Instellingen', href: '/settings', icon: Settings, requiresKader: true },
];

// Mount badge queries only for links rendered in an expanded section.
function MenuCount({ count }) {
  if (count == null) return null;
  return <span className="ml-auto text-xs text-gray-400 dark:text-gray-500">{typeof count === 'number' ? count.toLocaleString('nl-NL') : count}</span>;
}

function useFinanceCount(kind, fetchCount, enabled) {
  const { pathname } = useLocation();
  const onDashboard = pathname === '/financien' || pathname === '/financien/';
  // On the dashboard observe its existing queries, including manual refreshes.
  const dashboard = kind === 'invoices'
    ? { ...financeInvoices, select: data => ({ count: data.byStatus.sent + data.byStatus.overdue }) }
    : { ...financeFees, select: data => ({ count: data.paying_count }) };
  return useQuery(onDashboard ? { ...dashboard, enabled } : {
    enabled,
    queryKey: ['sidebar', kind, 'count'],
    queryFn: async () => readDashboardResponse(await fetchCount(), kind, reportError),
    retry: retryDashboardRequest,
    staleTime: 30000,
  });
}

function Sidebar({ mobile = false, onClose }) {
  const { logoutUrl } = useAuth();
  const { data: currentUser } = useCurrentUser();
  const client = useQueryClient();
  const prepare = (path) => {
    if (navigator.connection?.saveData || path === window.location.pathname) return;
    preloadPage(path);
    preloadPageData(client, path, currentUser);
  };

  const canAccessVOG = currentUser?.can_access_vog ?? false;
  const canAccessFinancieel = currentUser?.can_access_financieel ?? false;
  const canAccessToegangscontrole = currentUser?.can_access_toegangscontrole ?? false;
  const canAccessClothing = currentUser?.can_access_clothing ?? false;
  const canAccessLedenadministratie = currentUser?.can_access_ledenadministratie ?? false;
  const canAccessVrijwilligers = currentUser?.can_access_vrijwilligers ?? false;
  const canManageSponsors = currentUser?.can_manage_sponsors ?? false;
  const isAdmin = currentUser?.is_admin ?? false;
  const sidebarUserName = currentUser?.linked_person_name || currentUser?.name || '';

  // `isKader` = iedereen met een staf-rol. Plain leden (account zonder
  // expliciete rechten) zien alleen hun eigen items in de zijbalk. Server-side
  // bepaald, net als in router.jsx — leid het hier niet opnieuw af.
  const isKader = currentUser?.is_kader ?? false;

  // Collapsible sections — persist collapsed state across visits.
  const COLLAPSE_STORAGE_KEY = 'rondo:sidebar:collapsed';
  const [collapsedSections, setCollapsedSections] = useState(() => {
    try {
      const stored = localStorage.getItem(COLLAPSE_STORAGE_KEY);
      return stored ? JSON.parse(stored) : {};
    } catch {
      return {};
    }
  });

  useEffect(() => {
    try {
      localStorage.setItem(COLLAPSE_STORAGE_KEY, JSON.stringify(collapsedSections));
    } catch {
      // Ignore storage failures (private mode, quota).
    }
  }, [collapsedSections]);

  const toggleSection = (name) => {
    setCollapsedSections((prev) => ({ ...prev, [name]: !prev[name] }));
  };

  // Filter to the items this user may see.
  const visibleNav = navigation.filter((item) => {
    // Enforce mobile-only items regardless of role.
    if (item.mobileOnly && !mobile) return false;
    if (item.requiresFeature && !canAccessFeature(item.requiresFeature, isAdmin)) return false;
    if (item.requiresLinkedPerson && !currentUser?.linked_person_id) return false;
    if (item.requiresMyCommittees && !currentUser?.has_my_committees) return false;
    if (item.requiresMyTeams && !currentUser?.has_my_teams) return false;
    if (item.communicationItem) return canAccessCommunicationItem(item, currentUser);
    if (item.requiresCommunication) return canAccessCommunication(currentUser);
    if (item.sectionCapability && !currentUser?.[item.sectionCapability] && !(item.href === '/evenementen' && currentUser?.can_edit_financieel)) return false;
    if (item.capabilities) return canAccessFootballItem(item, currentUser);
    if (item.requiresBestuur && !currentUser?.can_access_bestuur) return false;
    if (isAdmin) return true;
    if (item.adminOnly && !isAdmin) return false;
    if (item.requiresFootball && !canAccessFootball(currentUser)) return false;
    if (item.requiresVOG && !canAccessVOG) return false;
    if (item.requiresKassaomzet && !currentUser?.can_access_kassaomzet) return false;
    if (item.requiresFinancieel && !canAccessFinancieel) return false;
    if (item.requiresToegangscontrole && !canAccessToegangscontrole) return false;
    if (item.requiresClothing && !canAccessClothing) return false;
    if (item.requiresLedenadministratie && !canAccessLedenadministratie) return false;
    if (item.requiresShiftProgress && !currentUser?.can_view_people_shift_progress) return false;
    if (item.requiresVrijwilligers && !canAccessVrijwilligers) return false;
    if (item.requiresSponsors && !canManageSponsors) return false;
    if (item.requiresKader && !isKader) return false;
    return true;
  });

  const personalNav = visibleNav.filter((item) => item.personal);
  // Group before filtering so a hidden parent cannot attach its children to
  // an unrelated section. Accessible children without a parent stay standalone.
  const visibleItems = new Set(visibleNav);
  const clubGroups = [];
  for (const item of navigation.filter((item) => !item.personal)) {
    if (item.indent && clubGroups.length > 0) {
      clubGroups[clubGroups.length - 1].children.push(item);
    } else {
      clubGroups.push({ parent: item, children: [] });
    }
  }
  const navGroups = clubGroups.flatMap(({ parent, children }) => {
    const visibleChildren = children.filter((item) => visibleItems.has(item));
    if (visibleItems.has(parent)) return [{ parent, children: visibleChildren }];
    return visibleChildren.map((item) => ({ parent: { ...item, indent: false }, children: [] }));
  });

  const canCollapsePersonal = navGroups.length > 0;
  const personalExpanded = !canCollapsePersonal || !collapsedSections.Persoonlijk;

  const renderSectionToggle = (name, expanded, showLabel = false) => (
    <button
      type="button"
      onClick={() => toggleSection(name)}
      aria-expanded={expanded}
      aria-label={`${expanded ? 'Inklappen' : 'Uitklappen'}: ${name}`}
      className={`rounded-lg text-gray-400 transition-colors hover:bg-gray-50 hover:text-gray-600 dark:text-gray-500 dark:hover:bg-gray-700 dark:hover:text-gray-300 ${
        showLabel
          ? 'flex w-full items-center justify-between pl-3 pr-1.5 py-1.5 text-xs font-semibold tracking-wider uppercase'
          : 'flex-shrink-0 p-1.5 ml-1'
      }`}
    >
      {showLabel && name}
      <ChevronRight className={`w-4 h-4 transition-transform ${expanded ? 'rotate-90' : ''}`} />
    </button>
  );

  const shown = navGroups.flatMap(({ parent, children }) =>
    collapsedSections[parent.name] ? [parent] : [parent, ...children]);
  const vog = Number(shown.some(item => item.name === 'VOG'));
  const discipline = Number(shown.some(item => item.name === 'Tuchtzaken'));
  const { data: stats } = useQuery({
    queryKey: ['dashboard', 'navigation', currentUser?.id, vog, discipline],
    queryFn: async () => (await prmApi.getNavigationCounts({ vog, discipline })).data,
    enabled: Boolean(currentUser?.id),
  });
  const pending = stats?.vog_counts?.not_submitted_to_justis || 0;
  const total = pending + (stats?.vog_counts?.submitted_to_justis || 0);
  const showFinanceCounts = canAccessFinancieel && !collapsedSections['Financiën'];
  const invoiceQuery = useFinanceCount('invoices', prmApi.getOpenInvoiceCount, showFinanceCounts);
  const feeQuery = useFinanceCount('fees', prmApi.getPayingMemberCount, showFinanceCounts);

  const renderCount = (name) => {
    switch (name) {
      case 'Relaties': return <MenuCount count={stats?.total_people || null} />;
      case 'Teams': return <MenuCount count={stats?.total_teams || null} />;
      case 'Commissies': return <MenuCount count={stats?.total_commissies || null} />;
      case 'Taken': return <MenuCount count={stats?.open_todos_count || null} />;
      case 'Feedback': return <MenuCount count={stats?.open_feedback_count || null} />;
      case 'Contributie': return canAccessFinancieel && !feeQuery.isError && <MenuCount count={feeQuery.data?.count} />;
      case 'Facturen': return canAccessFinancieel && !invoiceQuery.isError && <MenuCount count={invoiceQuery.data?.count} />;
      case 'VOG': return <MenuCount count={total ? pending + ' | ' + total : null} />;
      case 'Tuchtzaken': return <MenuCount count={stats?.discipline_case_count || null} />;
      default: return null;
    }
  };

  // Renders a single nav entry (section header, disabled item, or link).
  const renderItem = (item) => {
    if (item.type === 'section') {
      return (
        <div className="flex items-center px-3 pt-4 pb-1 text-xs font-semibold text-gray-400 uppercase tracking-wider dark:text-gray-500">
          <item.icon className="w-4 h-4 mr-2" />
          {item.name}
        </div>
      );
    }

    if (item.disabled) {
      return (
        <div
          className={`flex items-center py-2 text-sm font-medium rounded-lg opacity-50 cursor-default pointer-events-none ${
            item.indent ? 'pl-8 pr-3' : 'px-3'
          } text-gray-700 dark:text-gray-200`}
        >
          <item.icon className="w-5 h-5 mr-3" />
          {item.name}
        </div>
      );
    }

    return (
      <NavLink
        to={item.href}
        onMouseEnter={() => prepare(item.href)}
        onFocus={() => prepare(item.href)}
        onTouchStart={() => prepare(item.href)}
        onClick={mobile ? onClose : undefined}
        className={({ isActive }) =>
          `flex items-center py-2 text-sm font-medium rounded-lg transition-colors ${
            item.indent ? 'pl-8 pr-3' : 'px-3'
          } ${
            isActive
              ? 'bg-cyan-50 text-bright-cobalt dark:bg-gray-700 dark:text-electric-cyan dark:border-l-2 dark:border-electric-cyan'
              : 'text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700'
          }`
        }
      >
        <item.icon className="w-5 h-5 mr-3" />
        {item.name}
        {renderCount(item.name)}
      </NavLink>
    );
  };

  return (
    <div className="rondo-sidebar flex flex-col h-full bg-white border-r border-gray-200 dark:bg-gray-800 dark:border-gray-700">
      {/* Logo */}
      <div className="rondo-sidebar-brand flex items-center justify-between h-16 px-4 border-b border-gray-200 dark:border-gray-700">
        <Link to="/" className="flex items-center">
          <span className="rondo-brand-logo"><img src={brandIcon} alt="" /><img src={brandWordmark} alt="Rondo Club" /></span>
          <img src={getLightLogoUrl()} alt="Rondo Club" className="rondo-legacy-logo h-10 w-auto object-contain shrink-0 dark:hidden" />
          <img src={getDarkLogoUrl()} alt="Rondo Club" className="rondo-legacy-logo hidden h-10 w-auto object-contain shrink-0 dark:block" />
        </Link>
        {mobile && (
          <button onClick={onClose} aria-label="Menu sluiten" className="p-2 -mr-2 dark:text-gray-300">
            <X className="w-5 h-5" />
          </button>
        )}
      </div>

      {/* Navigation */}
      <nav className="flex-1 px-2 py-4 space-y-1 overflow-y-auto">
        {showFinanceCounts && (invoiceQuery.isError || feeQuery.isError) && (
          <p role="alert" className="px-2 py-2 text-sm text-red-700 dark:text-red-300">
            Financiële aantallen konden niet worden geladen.{' '}
            <button type="button" className="underline disabled:opacity-50"
              disabled={invoiceQuery.isFetching || feeQuery.isFetching}
              onClick={() => {
                if (invoiceQuery.isError) void invoiceQuery.refetch();
                if (feeQuery.isError) void feeQuery.refetch();
              }}>
              Opnieuw proberen
            </button>
          </p>
        )}
        {personalNav.length > 0 && (
          <div className="pb-4 mb-3 space-y-1 border-b border-gray-200 dark:border-gray-700">
            {canCollapsePersonal ? (
              renderSectionToggle('Persoonlijk', personalExpanded, true)
            ) : (
              <div className="px-3 pb-1 text-xs font-semibold tracking-wider text-gray-400 uppercase dark:text-gray-500">
                Persoonlijk
              </div>
            )}
            {personalExpanded && personalNav.map((item) => (
              <div key={item.href || item.name}>{renderItem(item)}</div>
            ))}
          </div>
        )}
        {navGroups.map(({ parent, children }) => {
          // Top-level item with no sub-items: render as-is.
          if (children.length === 0) {
            return <div key={parent.href || parent.name}>{renderItem(parent)}</div>;
          }

          // Respect the saved choice, including when this section is active.
          const expanded = !collapsedSections[parent.name];

          return (
            <div key={parent.href || parent.name} className="space-y-1">
              <div className="flex items-center">
                <div className="flex-1 min-w-0">{renderItem(parent)}</div>
                {renderSectionToggle(parent.name, expanded)}
              </div>
              {expanded && children.map((child) => (
                <div key={child.href || child.name}>{renderItem(child)}</div>
              ))}
            </div>
          );
        })}
      </nav>

      {/* User identity + Logout */}
      <div className="p-4 border-t border-gray-200 dark:border-gray-700">
        {/* User identity row */}
        {window.rondoConfig?.isDemoUser ? (
          <div className="flex items-center gap-3 px-1 mb-3">
            {currentUser?.linked_person_photo ? (
              <img
                src={currentUser.linked_person_photo}
                alt={sidebarUserName}
                className="w-8 h-8 rounded-full object-cover flex-shrink-0"
              />
            ) : (
              <div className="w-8 h-8 rounded-full bg-cyan-100 dark:bg-obsidian flex items-center justify-center flex-shrink-0">
                <User className="w-4 h-4 text-bright-cobalt dark:text-electric-cyan-light" />
              </div>
            )}
            {sidebarUserName && (
              <span className="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">
                {sidebarUserName}
              </span>
            )}
          </div>
        ) : (
          <Link
            to="/profile"
            onClick={mobile ? onClose : undefined}
            className="flex items-center gap-3 px-1 py-1 mb-2 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
          >
            {currentUser?.linked_person_photo ? (
              <img
                src={currentUser.linked_person_photo}
                alt={sidebarUserName}
                className="w-8 h-8 rounded-full object-cover flex-shrink-0"
              />
            ) : (
              <div className="w-8 h-8 rounded-full bg-cyan-100 dark:bg-obsidian flex items-center justify-center flex-shrink-0">
                <User className="w-4 h-4 text-bright-cobalt dark:text-electric-cyan-light" />
              </div>
            )}
            {sidebarUserName && (
              <span className="min-w-0">
                <span className="block text-sm font-medium text-gray-900 dark:text-gray-100 truncate">
                  {sidebarUserName}
                </span>
                <span className="block text-xs text-gray-500 dark:text-gray-400">Profiel</span>
              </span>
            )}
          </Link>
        )}
        {currentUser?.can_switch_accounts && !window.rondoConfig?.isDemoUser && (
          <Link to="/wissel-account" onClick={mobile ? onClose : undefined} className="flex items-center px-3 py-2 text-sm font-medium text-gray-700 rounded-lg hover:bg-gray-50 transition-colors dark:text-gray-200 dark:hover:bg-gray-700">
            <ArrowRightLeft className="w-5 h-5 mr-3" aria-hidden="true" />
            Wissel van account
          </Link>
        )}
        {/* Keep the install affordance in the mobile menu, but omit it from the desktop sidebar. */}
        {mobile ? <InstallAppButton /> : null}
        {/* Logout link — unchanged styling */}
        <a href={logoutUrl} className="flex items-center px-3 py-2 text-sm font-medium text-gray-700 rounded-lg hover:bg-gray-50 transition-colors dark:text-gray-200 dark:hover:bg-gray-700">
          <LogOut className="w-5 h-5 mr-3" />
          Uitloggen
        </a>
      </div>
    </div>
  );
}

function SearchModal({ isOpen, onClose }) {
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedIndex, setSelectedIndex] = useState(0);
  const navigate = useNavigate();
  const inputRef = useRef(null);
  
  // Use search hook
  const trimmedQuery = searchQuery.trim();
  const { data: searchResults, isLoading: isSearchLoading } = useSearch(trimmedQuery);
  
  // Safe results
  const safeResults = searchResults || { people: [], teams: [], invoices: [] };
  const allResults = [
    ...(safeResults.people || []).map(p => ({ ...p, type: 'person' })),
    ...(safeResults.teams || []).map(c => ({ ...c, type: 'team' })),
    ...(safeResults.invoices || []).map(i => ({ ...i, type: 'invoice' })),
  ];
  const hasResults = allResults.length > 0;
  const showResults = searchQuery.trim().length >= 2;
  
  // Reset state when modal opens/closes
  useEffect(() => {
    if (isOpen) {
      setSearchQuery('');
      setSelectedIndex(0);
      // Focus input after a short delay to ensure modal is rendered
      setTimeout(() => inputRef.current?.focus(), 50);
    }
  }, [isOpen]);

  // Escape should close the modal regardless of which element currently has focus.
  useEffect(() => {
    if (!isOpen) return undefined;

    const handleEscape = (event) => {
      if (event.key === 'Escape') {
        onClose();
      }
    };

    document.addEventListener('keydown', handleEscape);
    return () => document.removeEventListener('keydown', handleEscape);
  }, [isOpen, onClose]);
  
  // Reset selection when results change
  useEffect(() => {
    setSelectedIndex(0);
  }, [searchResults]);
  
  // Handle keyboard navigation
  const handleKeyDown = (e) => {
    if (!showResults || !hasResults) return;
    
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      setSelectedIndex(prev => Math.min(prev + 1, allResults.length - 1));
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      setSelectedIndex(prev => Math.max(prev - 1, 0));
    } else if (e.key === 'Enter') {
      e.preventDefault();
      const selected = allResults[selectedIndex];
      if (selected) {
        handleResultClick(selected.type, selected.id);
      }
    }
  };
  
  // Handle result click
  const handleResultClick = (type, id) => {
    onClose();
    if (type === 'person') {
      navigate(`/people/${id}`);
    } else if (type === 'team') {
      navigate(`/teams/${id}`);
    } else if (type === 'invoice') {
      navigate(`/financien/facturen/${id}`);
    }
  };
  
  if (!isOpen) return null;
  
  return (
    <div className="fixed inset-0 z-50 overflow-y-auto">
      {/* Backdrop */}
      <div 
        className="fixed inset-0 bg-black/50 backdrop-blur-sm"
        onClick={onClose}
      />
      
      {/* Modal */}
      <div className="relative min-h-screen flex items-start justify-center pt-[15vh] px-4">
        <div
          role="dialog"
          aria-modal="true"
          aria-label="Zoeken"
          className="relative w-full max-w-xl bg-white rounded-xl shadow-2xl overflow-hidden dark:bg-gray-800"
        >
          {/* Search input */}
          <div className="flex items-center px-4 border-b border-gray-200 dark:border-gray-700">
            <Search className="w-5 h-5 text-gray-400 flex-shrink-0" />
            <input
              ref={inputRef}
              type="text"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              onKeyDown={handleKeyDown}
              placeholder="Zoek relaties en teams..."
              className="min-w-0 flex-1 px-4 py-4 text-lg outline-none placeholder:text-gray-400 bg-transparent dark:text-gray-100"
              autoComplete="off"
            />
            <button
              type="button"
              onClick={onClose}
              aria-label="Zoeken sluiten"
              aria-keyshortcuts="Escape"
              className="ml-2 inline-flex min-h-11 min-w-11 flex-shrink-0 items-center justify-center rounded-lg text-gray-500 transition-colors hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-electric-cyan dark:text-gray-300 dark:hover:bg-gray-700"
            >
              <X className="h-5 w-5 sm:hidden" aria-hidden="true" />
              <kbd className="hidden rounded bg-gray-100 px-1.5 py-0.5 font-mono text-xs dark:bg-gray-700 sm:inline">esc</kbd>
            </button>
          </div>
          
          {/* Results */}
          <div className="max-h-96 overflow-y-auto">
            {!showResults ? (
              <div className="px-4 py-8 text-center text-gray-500 dark:text-gray-400">
                <Search className="w-12 h-12 mx-auto mb-3 text-gray-300 dark:text-gray-600" />
                <p className="text-sm">Typ minimaal 2 tekens om te zoeken</p>
              </div>
            ) : isSearchLoading ? (
              <div className="px-4 py-8 text-center">
                <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-electric-cyan mx-auto"></div>
                <p className="mt-3 text-sm text-gray-500 dark:text-gray-400">Zoeken...</p>
              </div>
            ) : hasResults ? (
              <div className="py-2">
                {/* People results */}
                {safeResults.people && safeResults.people.length > 0 && (
                  <div className="px-2">
                    <div className="px-3 py-2 text-xs font-semibold text-gray-500 uppercase tracking-wide dark:text-gray-400">
                      Relaties
                    </div>
                    {safeResults.people.map((person, index) => {
                      const globalIndex = index;
                      const isSelected = selectedIndex === globalIndex;
                      return (
                        <button
                          key={person.id}
                          onClick={() => handleResultClick('person', person.id)}
                          className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors text-left ${
                            isSelected ? 'bg-cyan-50 text-obsidian dark:bg-gray-700 dark:text-electric-cyan dark:ring-1 dark:ring-electric-cyan' : 'hover:bg-gray-50 dark:hover:bg-gray-700 dark:text-gray-200'
                          }`}
                        >
                          {person.thumbnail ? (
                            <img
                              src={person.thumbnail}
                              alt={person.name}
                              className="w-8 h-8 rounded-full object-cover"
                            />
                          ) : (
                            <div className="w-8 h-8 bg-gray-200 rounded-full flex items-center justify-center dark:bg-gray-700">
                              <User className="w-4 h-4 text-gray-500 dark:text-gray-400" />
                            </div>
                          )}
                          <span className="text-sm font-medium flex-1 truncate">
                            {person.name}
                          </span>
                          {person.former_member && (
                            <span className="ml-2 inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-gray-200 text-gray-600 dark:bg-gray-600 dark:text-gray-300 flex-shrink-0">
                              Oud-lid
                            </span>
                          )}
                          {isSelected && (
                            <kbd className="px-1.5 py-0.5 bg-gray-100 rounded text-xs text-gray-500 font-mono dark:bg-gray-700 dark:text-gray-400">Enter</kbd>
                          )}
                        </button>
                      );
                    })}
                  </div>
                )}

                {/* Organizations results */}
                {safeResults.teams && safeResults.teams.length > 0 && (
                  <div className="px-2 mt-2">
                    <div className="px-3 py-2 text-xs font-semibold text-gray-500 uppercase tracking-wide dark:text-gray-400">
                      Teams
                    </div>
                    {safeResults.teams.map((team, index) => {
                      const globalIndex = (safeResults.people?.length || 0) + index;
                      const isSelected = selectedIndex === globalIndex;
                      return (
                        <button
                          key={team.id}
                          onClick={() => handleResultClick('team', team.id)}
                          className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors text-left ${
                            isSelected ? 'bg-cyan-50 text-obsidian dark:bg-gray-700 dark:text-electric-cyan dark:ring-1 dark:ring-electric-cyan' : 'hover:bg-gray-50 dark:hover:bg-gray-700 dark:text-gray-200'
                          }`}
                        >
                          {team.thumbnail ? (
                            <img
                              src={team.thumbnail}
                              alt={team.name}
                              className="w-8 h-8 rounded object-contain dark:bg-gray-700"
                            />
                          ) : (
                            <div className="w-8 h-8 bg-gray-200 rounded flex items-center justify-center dark:bg-gray-700">
                              <Building2 className="w-4 h-4 text-gray-500 dark:text-gray-400" />
                            </div>
                          )}
                          <span className="text-sm font-medium flex-1 truncate">
                            {team.name}
                          </span>
                          {isSelected && (
                            <kbd className="px-1.5 py-0.5 bg-gray-100 rounded text-xs text-gray-500 font-mono dark:bg-gray-700 dark:text-gray-400">Enter</kbd>
                          )}
                        </button>
                      );
                    })}
                  </div>
                )}

                {/* Invoice results */}
                {safeResults.invoices && safeResults.invoices.length > 0 && (
                  <div className="px-2 mt-2">
                    <div className="px-3 py-2 text-xs font-semibold text-gray-500 uppercase tracking-wide dark:text-gray-400">
                      Facturen
                    </div>
                    {safeResults.invoices.map((invoice, index) => {
                      const globalIndex = (safeResults.people?.length || 0) + (safeResults.teams?.length || 0) + index;
                      const isSelected = selectedIndex === globalIndex;
                      const statusMap = {
                        draft: { label: 'Concept', color: 'bg-gray-100 text-gray-600 dark:bg-gray-600 dark:text-gray-300' },
                        sent: { label: 'Verzonden', color: 'bg-blue-100 text-blue-700 dark:bg-blue-900 dark:text-blue-300' },
                        paid: { label: 'Betaald', color: 'bg-green-100 text-green-700 dark:bg-green-900 dark:text-green-300' },
                        overdue: { label: 'Te laat', color: 'bg-red-100 text-red-700 dark:bg-red-900 dark:text-red-300' },
                      };
                      const statusInfo = statusMap[invoice.status] || {
                        label: invoice.status ? invoice.status.charAt(0).toUpperCase() + invoice.status.slice(1) : '',
                        color: 'bg-gray-100 text-gray-600 dark:bg-gray-600 dark:text-gray-300',
                      };
                      return (
                        <button
                          key={invoice.id}
                          onClick={() => handleResultClick('invoice', invoice.id)}
                          className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors text-left ${
                            isSelected ? 'bg-cyan-50 text-obsidian dark:bg-gray-700 dark:text-electric-cyan dark:ring-1 dark:ring-electric-cyan' : 'hover:bg-gray-50 dark:hover:bg-gray-700 dark:text-gray-200'
                          }`}
                        >
                          <div className="w-8 h-8 bg-gray-200 rounded flex items-center justify-center dark:bg-gray-700 flex-shrink-0">
                            <Receipt className="w-4 h-4 text-gray-500 dark:text-gray-400" />
                          </div>
                          <div className="flex-1 min-w-0">
                            <span className="text-sm font-medium truncate block">
                              {invoice.invoice_number}
                            </span>
                            {invoice.person_name && (
                              <span className="text-xs text-gray-500 dark:text-gray-400 truncate block">
                                {invoice.person_name}
                              </span>
                            )}
                          </div>
                          <span className={`inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium flex-shrink-0 ${statusInfo.color}`}>
                            {statusInfo.label}
                          </span>
                          {isSelected && (
                            <kbd className="px-1.5 py-0.5 bg-gray-100 rounded text-xs text-gray-500 font-mono dark:bg-gray-700 dark:text-gray-400">Enter</kbd>
                          )}
                        </button>
                      );
                    })}
                  </div>
                )}
              </div>
            ) : (
              <div className="px-4 py-8 text-center text-gray-500 dark:text-gray-400">
                <p className="text-sm">Geen resultaten gevonden voor &quot;{searchQuery}&quot;</p>
              </div>
            )}
          </div>
          
          {/* Footer */}
          <div className="px-4 py-3 bg-gray-50 border-t border-gray-200 flex items-center justify-between text-xs text-gray-500 dark:bg-gray-900 dark:border-gray-700 dark:text-gray-400">
            <div className="flex items-center gap-4">
              <span className="flex items-center gap-1">
                <kbd className="px-1.5 py-0.5 bg-white border border-gray-200 rounded font-mono dark:bg-gray-800 dark:border-gray-600">up</kbd>
                <kbd className="px-1.5 py-0.5 bg-white border border-gray-200 rounded font-mono dark:bg-gray-800 dark:border-gray-600">down</kbd>
                <span>to navigate</span>
              </span>
              <span className="flex items-center gap-1">
                <kbd className="px-1.5 py-0.5 bg-white border border-gray-200 rounded font-mono dark:bg-gray-800 dark:border-gray-600">enter</kbd>
                <span>to select</span>
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}

function Header({ onMenuClick, onOpenSearch, onOpenFeedback, showFeedbackIntro, onAcknowledgeFeedbackIntro }) {
  const { data: currentUser } = useCurrentUser();
  const location = useLocation();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const filteredCount = searchParams.get('filteredCount');

  // Detect platform for keyboard shortcut display
  const isMac = useMemo(() => {
    if (typeof navigator === 'undefined') {
      return false;
    }

    const platform =
      navigator.userAgentData?.platform ||
      navigator.platform ||
      navigator.userAgent ||
      '';

    return typeof platform === 'string' && platform.toLowerCase().includes('mac');
  }, []);

  // Get page title from location
  const getPageTitle = () => {
    const path = location.pathname;
    if (path === '/') return 'Dashboard';
    if (path === '/mijn-commissies') return 'Mijn commissies';
    if (path.startsWith('/people/jubilarissen')) return 'Jubilarissen';
    if (path.startsWith('/people/onboarding')) return 'Onboarding';
    if (path.startsWith('/people/wijzigingslog')) return 'Wijzigingslog';
    if (path.startsWith('/people')) return 'Relaties';
    if (path.startsWith('/sponsors')) return 'Sponsoren';
    if (path.startsWith('/evenementen/kassa')) return 'Evenementenkassa';
    if (path.startsWith('/evenementen')) return 'Evenementen';
    if (path === '/toernooien/betalingen') return 'Toernooibetalingen';
    if (path.startsWith('/bestuur/sportparkkalender')) return 'Sportparkkalender';
    if (path === '/bestuur') return 'Bestuur';
    if (path === '/financien' || path === '/financien/') return 'Financiën';
    if (path.startsWith('/financien/kassaomzet')) return 'Kassaomzet';
    if (path.startsWith('/financien/contributie')) return 'Contributie';
    if (path.startsWith('/financien/facturen')) return 'Facturen';
    if (path.startsWith('/financien/betaalstatistieken')) return 'Betaalstatistieken';
    if (path.startsWith('/contributie')) return 'Contributie';
    if (path.startsWith('/vog')) return 'VOG';
    if (path.startsWith('/tuchtzaken')) return 'Tuchtzaken';
    if (path.startsWith('/voetbal/verenigingen')) return 'Verenigingen';
    if (path === '/voetbal' || path === '/voetbal/') return 'Voetbal';
    if (path.startsWith('/teams')) return 'Teams';
    if (path.startsWith('/trainingsschema')) return 'Trainingsschema';
    if (path.startsWith('/commissies')) return 'Commissies';
    if (path.startsWith('/todos')) return 'Taken';
    if (path.startsWith('/toegangsstatistieken')) return 'Toegangsstatistieken';
    if (path.startsWith('/lidpas-scanner')) return 'Rondo Scanner';
    if (path.startsWith('/feedback')) return 'Feedback';
    if (path.startsWith('/communicatie/nieuwsbrief-instellingen')) return 'Nieuwsbriefinstellingen';
    if (/^\/communicatie\/planning\/\d+\/nieuwsbrief/.test(path)) return 'Nieuwsbrief';
    if (path === '/alv' || path.startsWith('/alv/')) return 'ALV';
    if (path.startsWith('/communicatie/enquetes')) return 'Enquêtes';
    if (path.startsWith('/communicatie/planning')) return 'Planning';
    if (path.startsWith('/communicatie')) return 'Communicatie';
    if (path.startsWith('/settings')) return 'Instellingen';
    if (path.startsWith('/profile')) return 'Profiel';
    return '';
  };

  const isDashboard = location.pathname === '/';

  const handleCustomizeClick = () => {
    const next = new URLSearchParams(searchParams);
    next.set('customize', 'true');
    navigate(`/?${next}`);
  };

  return (
    <header className="rondo-app-header sticky top-0 z-30 flex items-center h-16 px-4 bg-white border-b border-gray-200 lg:px-6 dark:bg-gray-800 dark:border-gray-700">
      {/* Mobile menu button */}
      <button
        onClick={onMenuClick}
        aria-label="Menu openen"
        className="p-2 -ml-2 lg:hidden dark:text-gray-300"
      >
        <Menu className="w-5 h-5" />
      </button>

      {/* Page title */}
      <h1 className="ml-2 text-lg font-semibold lg:ml-0 dark:text-gray-100">
        {getPageTitle()}
        {filteredCount && (
          <span className="ml-2 text-sm font-normal text-gray-500 dark:text-gray-400">
            ({filteredCount})
          </span>
        )}
      </h1>

      {/* Dashboard customize button */}
      {isDashboard && (!currentUser?.dashboard_context?.enabled || searchParams.get('overzicht') === 'club') && (
        <button
          onClick={handleCustomizeClick}
          className="ml-3 flex items-center gap-1.5 px-2 py-1 text-sm text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 rounded transition-colors"
        >
          <Settings className="w-4 h-4" />
          <span className="hidden sm:inline">Aanpassen</span>
        </button>
      )}

      {/* Spacer */}
      <div className="flex-1" />

      {/* Feedback button and one-time introduction */}
      <div className="relative">
        <button
          onClick={onOpenFeedback}
          className={`p-2 rounded-lg text-gray-500 hover:bg-gray-50 transition-colors dark:text-gray-400 dark:hover:bg-gray-700 ${showFeedbackIntro ? 'bg-cyan-50 text-cyan-700 ring-2 ring-cyan-400 dark:bg-cyan-950 dark:text-cyan-300' : ''}`}
          aria-label="Feedback verzenden"
          title="Feedback verzenden"
          aria-describedby={showFeedbackIntro ? 'feedback-intro-description' : undefined}
        >
          <MessageSquarePlus className="w-5 h-5" />
        </button>
        {showFeedbackIntro ? (
          <FeedbackIntroPopover
            onAcknowledge={onAcknowledgeFeedbackIntro}
            onOpenFeedback={onOpenFeedback}
          />
        ) : null}
      </div>

      {/* Search button */}
      <button
        onClick={onOpenSearch}
        className="flex items-center gap-2 px-3 py-1.5 rounded-lg border border-gray-200 hover:bg-gray-50 text-gray-500 transition-colors dark:border-gray-600 dark:hover:bg-gray-700 dark:text-gray-400"
        aria-label="Zoeken"
        title={`Zoeken (${isMac ? 'Cmd' : 'Ctrl'}+K)`}
      >
        <Search className="w-4 h-4" />
        <span className="hidden sm:inline text-sm">Zoek...</span>
        <kbd className="hidden sm:flex items-center gap-0.5 px-1.5 py-0.5 bg-gray-100 rounded text-xs text-gray-500 font-mono dark:bg-gray-700 dark:text-gray-400">
          {isMac ? (
            <>
              <Command className="w-3 h-3" />K
            </>
          ) : (
            'Ctrl+K'
          )}
        </kbd>
      </button>
    </header>
  );
}

function DemoBanner() {
  const isDemo = window.rondoConfig?.isDemo;
  if (!isDemo) return null;

  return (
    <div className="h-7 bg-amber-400 text-amber-900 text-xs font-semibold flex items-center justify-center shrink-0">
      DEMO OMGEVING — Dit is geen echte data
    </div>
  );
}

export default function Layout({ children }) {
  const location = useLocation();
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const [showSearchModal, setShowSearchModal] = useState(false);
  const [showFeedbackModal, setShowFeedbackModal] = useState(false);
  const [feedbackIntroDismissed, setFeedbackIntroDismissed] = useState(false);
  const isDemo = window.rondoConfig?.isDemo;
  const createFeedback = useCreateFeedback();
  const { data: currentUser } = useCurrentUser();
  const brandDashboard = location.pathname === '/' && currentUser?.dashboard_context?.enabled && new URLSearchParams(location.search).get('overzicht') !== 'club';
  const markFeedbackIntroSeen = useMarkFeedbackIntroSeen();
  const showFeedbackIntro = Boolean(currentUser && !currentUser.feedback_intro_seen && !feedbackIntroDismissed);

  const acknowledgeFeedbackIntro = () => {
    setFeedbackIntroDismissed(true);
    markFeedbackIntroSeen.mutate();
  };

  const openFeedback = () => {
    if (showFeedbackIntro) {
      acknowledgeFeedbackIntro();
    }
    setShowFeedbackModal(true);
  };

  const client = useQueryClient();
  const invoiceStatus = location.pathname === '/financien/facturen' ? new URLSearchParams(location.search).get('status') : null;
  useEffect(() => {
    preloadPageData(client, location.pathname, currentUser, invoiceStatus);
  }, [client, location.pathname, invoiceStatus, currentUser]);

  // Update document title based on route
  useRouteTitle();

  // Handle Cmd+K keyboard shortcut
  useEffect(() => {
    const handleKeyDown = (e) => {
      // Cmd+K (Mac) or Ctrl+K (Windows/Linux)
      if ((e.metaKey || e.ctrlKey) && e.key === 'k') {
        e.preventDefault();
        setShowSearchModal(true);
      }
    };
    
    document.addEventListener('keydown', handleKeyDown);
    return () => document.removeEventListener('keydown', handleKeyDown);
  }, []);

  const appMinHeight = isDemo
    ? 'calc(100vh - 28px - var(--rondo-admin-bar-offset, 0px))'
    : 'calc(100vh - var(--rondo-admin-bar-offset, 0px))';
  const appHeight = isDemo
    ? 'calc(100dvh - 28px - var(--rondo-admin-bar-offset, 0px))'
    : 'calc(100dvh - var(--rondo-admin-bar-offset, 0px))';
  
  return (
    <>
      <DemoBanner />
      <div
        className={`${brandDashboard ? 'rondo-brand-shell ' : ''}flex min-h-[var(--app-min-height)] lg:h-[var(--app-height)] bg-gray-50 dark:bg-gray-900`}
        style={{ '--app-min-height': appMinHeight, '--app-height': appHeight }}
      >
        {/* Desktop sidebar */}
        <div className="hidden lg:flex lg:w-64 lg:flex-col">
          <Sidebar />
        </div>

      {/* Mobile sidebar */}
      {sidebarOpen && (
        <div className="fixed inset-0 z-40 lg:hidden">
          {/* Backdrop */}
          <div
            className="fixed inset-0 bg-gray-600/75 dark:bg-black/50"
            onClick={() => setSidebarOpen(false)}
          />

          {/* Sidebar */}
          <div className="fixed inset-y-0 left-0 flex flex-col w-64 bg-white dark:bg-gray-800">
            <Sidebar mobile onClose={() => setSidebarOpen(false)} />
          </div>
        </div>
      )}

      {/* Main content */}
      <div className="flex flex-col flex-1 min-w-0 lg:min-h-0">
        <Header
          onMenuClick={() => setSidebarOpen(true)}
          onOpenSearch={() => setShowSearchModal(true)}
          onOpenFeedback={openFeedback}
          showFeedbackIntro={showFeedbackIntro}
          onAcknowledgeFeedbackIntro={acknowledgeFeedbackIntro}
        />

        {currentUser?.needs_vog_upload && <VogUploadBanner />}

        <main className="flex-1 px-4 pt-4 pb-[calc(6rem+env(safe-area-inset-bottom))] overflow-visible lg:min-h-0 lg:overflow-y-auto lg:p-6 [overscroll-behavior-y:none]">
          {children}
        </main>
      </div>

      {/* Search Modal */}
      <SearchModal
        isOpen={showSearchModal}
        onClose={() => setShowSearchModal(false)}
      />

      {/* Feedback Modal */}
      <FeedbackModal
        isOpen={showFeedbackModal}
        onClose={() => setShowFeedbackModal(false)}
        onSubmit={async (data) => {
          await createFeedback.mutateAsync(data);
          setShowFeedbackModal(false);
        }}
        isLoading={createFeedback.isPending}
        urlContext={location.pathname}
      />
      </div>
    </>
  );
}
