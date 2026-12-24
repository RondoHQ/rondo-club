import { BookUser, CalendarDays, ChartPie, Gavel, Shield, Trophy, Users } from 'lucide-react';

export const footballNavigation = [
  { name: 'Verenigingen', href: '/voetbal/verenigingen', icon: BookUser, description: 'Zoek verenigingen en contactpersonen in Sportlink.', capabilities: ['can_access_teams', 'can_access_wedstrijdzaken'] },
  { name: 'Teams', href: '/teams', icon: Shield, description: 'Bekijk teams en hun spelers en staf.', capabilities: ['can_access_teams'] },
  { name: 'Kaderlijst', href: '/kaderlijst', icon: Users, description: 'Vind trainers, leiders en andere kaderleden.', capabilities: ['can_access_kaderlijst'] },
  { name: 'Trainingsschema', href: '/trainingsschema', icon: CalendarDays, description: 'Bekijk de veldbezetting en afmeldingen van alle teams.', capabilities: ['is_kader', 'can_manage_training', 'can_access_wedstrijdzaken', 'can_approve_iva', 'is_team_staff'] },
  { name: 'Toernooien', href: '/toernooien', icon: Trophy, description: 'Bekijk en beheer de toernooien van de club.', capabilities: ['can_manage_tournaments'] },
  { name: 'Toegangsstatistieken', href: '/toegangsstatistieken', icon: ChartPie, description: 'Bekijk de geregistreerde bezoeken aan de club.', capabilities: ['can_access_toegangscontrole'] },
  { name: 'Tuchtzaken', href: '/tuchtzaken', icon: Gavel, description: 'Bekijk en behandel tuchtzaken.', capabilities: ['can_access_fairplay'] },
];

export function canAccessFootballItem(item, user) {
  return Boolean(user?.is_admin || item.capabilities.some((capability) => user?.[capability]));
}

export function canAccessClubDirectory(user) {
  return canAccessFootballItem(footballNavigation.find((item) => item.href === '/voetbal/verenigingen'), user);
}
