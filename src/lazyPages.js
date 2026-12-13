import { lazy } from 'react';

// Lazy-loaded page components
export const PeopleList = lazy(() => import('@/pages/People/PeopleList'));
export const PeopleAnniversaries = lazy(() => import('@/pages/People/PeopleAnniversaries'));
export const PeopleOnboarding = lazy(() => import('@/pages/People/PeopleOnboarding'));
export const ProfileChangeLog = lazy(() => import('@/pages/People/ProfileChangeLog'));
export const PersonDetail = lazy(() => import('@/pages/People/PersonDetail'));
export const SponsorList = lazy(() => import('@/pages/Sponsors/SponsorList'));
export const SponsorDetail = lazy(() => import('@/pages/Sponsors/SponsorDetail'));
export const TeamsList = lazy(() => import('@/pages/Teams/TeamsList'));
export const TeamDetail = lazy(() => import('@/pages/Teams/TeamDetail'));
export const MyCommittees = lazy(() => import('@/pages/Commissies/MyCommittees'));
export const MyTeam = lazy(() => import('@/pages/Teams/MyTeam'));
export const Kaderlijst = lazy(() => import('@/pages/Teams/Kaderlijst'));
export const CommissiesList = lazy(() => import('@/pages/Commissies/CommissiesList'));
export const CommissieDetail = lazy(() => import('@/pages/Commissies/CommissieDetail'));
export const TodosList = lazy(() => import('@/pages/Todos/TodosList'));
export const FeedbackList = lazy(() => import('@/pages/Feedback/FeedbackList'));
export const FeedbackDetail = lazy(() => import('@/pages/Feedback/FeedbackDetail'));
export const Newsletter = lazy(() => import('@/pages/Communication/Newsletter'));
export const NewsletterSettings = lazy(() => import('@/pages/Communication/NewsletterSettings'));
export const Planning = lazy(() => import('@/pages/Communication/Planning'));
export const Communication = lazy(() => import('@/pages/Communication/Communication'));
export const AppAccess = lazy(() => import('@/pages/AppAccess'));
export const Settings = lazy(() => import('@/pages/Settings/Settings'));
export const VOG = lazy(() => import('@/pages/VOG/VOG'));
export const Contributie = lazy(() => import('@/pages/Contributie/Contributie'));
export const DisciplineCasesList = lazy(() => import('@/pages/DisciplineCases/DisciplineCasesList'));
export const FinanceSettings = lazy(() => import('@/pages/Finance/FinanceSettings'));
export const FinanceDashboard = lazy(() => import('@/pages/Finance/FinanceDashboard'));
export const Betaalstatistieken = lazy(() => import('@/pages/Finance/Betaalstatistieken'));
export const Facturen = lazy(() => import('@/pages/Finance/Facturen'));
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
export const VrijwilligersDashboard = lazy(() => import('@/pages/Vrijwilligers/VrijwilligersDashboard'));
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
export const Vrijwillig = lazy(() => import('@/pages/Vrijwillig/Vrijwillig'));
export const Household = lazy(() => import('@/pages/Household/Household'));
export const MembershipPass = lazy(() => import('@/pages/Household/MembershipPass'));
export const TaakuitlegList = lazy(() => import('@/pages/Taakuitleg/TaakuitlegList'));
export const TaakuitlegForm = lazy(() => import('@/pages/Taakuitleg/TaakuitlegForm'));
export const Narrowcasting = lazy(() => import('@/pages/Narrowcasting/Narrowcasting'));
export const NarrowcastingDisplay = lazy(() => import('@/pages/Narrowcasting/NarrowcastingDisplay'));
export const PresentationSender = lazy(() => import('@/pages/Narrowcasting/PresentationSender'));
export const Rooms = lazy(() => import('@/pages/Rooms/Rooms'));
export const TournamentsList = lazy(() => import('@/pages/Tournaments/TournamentsList'));
export const TournamentDetail = lazy(() => import('@/pages/Tournaments/TournamentDetail'));
export const MyTournaments = lazy(() => import('@/pages/Tournaments/MyTournaments'));
export const TournamentEntry = lazy(() => import('@/pages/Tournaments/TournamentEntry'));

export const AccessStatistics = lazy(() => import('@/pages/AccessStatistics'));

export const Training = lazy(() => import('@/pages/Training/Training'));

export const Football = lazy(() => import('@/pages/Football'));

export const TournamentPayments = lazy(() => import('@/pages/Tournaments/TournamentPayments'));
export const SportparkCalendar = lazy(() => import('@/pages/Bestuur/SportparkCalendar'));

export const Kassaomzet = lazy(() => import('@/pages/Finance/Kassaomzet'));

export const MatchCompensation = lazy(() => import('@/pages/Finance/MatchCompensation'));

export const AccountSwitcher = lazy(() => import('@/pages/AccountSwitcher'));

export const ClubDirectory = lazy(() => import('./pages/ClubDirectory'));

export const Surveys = lazy(() => import('@/pages/Surveys/Surveys'));

export const Alv = lazy(() => import('@/pages/Alv/Alv'));
