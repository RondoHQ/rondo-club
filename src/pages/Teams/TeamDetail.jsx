import { Link, useParams, useNavigate } from 'react-router-dom';
import { useEffect, useState } from 'react';
import { ArrowLeft, Building2, Globe, Users, GitBranch, Share2 } from 'lucide-react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { wpApi, prmApi } from '@/api/client';
import { useDocumentTitle } from '@/hooks/useDocumentTitle';
import { useVolunteerRoleSettings } from '@/hooks/useVolunteerRoleSettings';
import { getTeamName, sanitizeTeamFields } from '@/utils/formatters';
import { getGenderLabel } from '@/utils/teamDisplay';
import ShareModal from '@/components/ShareModal';
import CustomFieldsSection from '@/components/CustomFieldsSection';
import PullToRefreshWrapper from '@/components/PullToRefreshWrapper';
import PersonAvatar from '@/components/PersonAvatar';
import TeamMatches from './TeamMatches';
import TeamTraining from '@/components/TeamTraining';

export default function TeamDetail() {
  const { id } = useParams();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [showShareModal, setShowShareModal] = useState(false);
  const [activeTab, setActiveTab] = useState('overview');
  
  const { data: team, isLoading, error } = useQuery({
    queryKey: ['team', id],
    queryFn: async () => {
      const response = await wpApi.getTeam(id, { _fields: 'id,title,status,parent,fields' });
      return response.data;
    },
  });
  
  const { data: employees } = useQuery({
    queryKey: ['team-people', id],
    queryFn: async () => {
      const response = await prmApi.getTeamPeople(id);
      return response.data;
    },
  });

  // Fetch role settings for player/staff split
  const { data: roleSettings } = useVolunteerRoleSettings();

  // Fetch parent team if exists
  const { data: parentTeam } = useQuery({
    queryKey: ['team', team?.parent, 'summary'],
    queryFn: async () => {
      const response = await wpApi.getTeam(team.parent, { _fields: 'id,title' });
      return response.data;
    },
    enabled: !!team?.parent,
  });
  
  // Fetch child teams (subsidiaries)
  const { data: childTeams = [] } = useQuery({
    queryKey: ['team-children', id],
    queryFn: async () => {
      const response = await wpApi.getTeams({ parent: id, per_page: 100, _embed: 'wp:featuredmedia', _fields: 'id,title,featured_media,_links,_embedded' });
      return response.data;
    },
  });
  
  const updateTeam = useMutation({
    mutationFn: (data) => wpApi.updateTeam(id, data),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['team', id] });
      queryClient.invalidateQueries({ queryKey: ['teams'] });
      queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    },
  });

  const handleRefresh = async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['team', id] }),
      queryClient.invalidateQueries({ queryKey: ['team-matches', id] }),
    ]);
  };

  // Update document title with team's name - MUST be called before early returns
  // to ensure consistent hook calls on every render
  useDocumentTitle(getTeamName(team) || 'Team');

  // Redirect if team is trashed
  useEffect(() => {
    if (team?.status === 'trash') {
      navigate('/teams', { replace: true });
    }
  }, [team, navigate]);

  if (isLoading) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-electric-cyan dark:border-electric-cyan"></div>
      </div>
    );
  }
  
  if (error || !team) {
    return (
      <div className="card p-6 text-center">
        <p className="text-red-600 dark:text-red-400">{error?.response?.status === 403 ? 'Je hebt geen toegang tot dit team.' : 'Team kon niet worden geladen.'}</p>
        <Link to="/teams" className="btn-tertiary mt-4">Terug naar teams</Link>
      </div>
    );
  }
  
  // Don't render if team is trashed (redirect will happen)
  if (team.status === 'trash') {
    return null;
  }
  
  const fields = team.fields || {};

  return (
    <PullToRefreshWrapper onRefresh={handleRefresh}>
      <div className="space-y-6">
        {/* Header */}
        <div className="flex items-center justify-between">
        <Link to="/teams" className="flex items-center text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200">
          <ArrowLeft className="w-4 h-4 md:mr-2" />
          <span className="hidden md:inline">Terug naar teams</span>
        </Link>
        <div className="flex gap-2">
          <button onClick={() => setShowShareModal(true)} className="btn-tertiary" title="Delen">
            <Share2 className="w-4 h-4 mr-2" />
            Delen
          </button>
        </div>
      </div>
      
      {/* Team header */}
      <div className="card p-6">
        <div>
          <div>
            {/* Parent team link */}
            {parentTeam && (
              <Link
                to={`/teams/${parentTeam.id}`}
                className="text-sm text-electric-cyan dark:text-electric-cyan hover:underline flex items-center mb-1"
              >
                <GitBranch className="w-3 h-3 mr-1" />
                Onderdeel van {getTeamName(parentTeam)}
              </Link>
            )}
            <h1 className="text-2xl font-bold text-brand-gradient">{getTeamName(team)}</h1>
            {/* Subtitle: Activiteit - Gender */}
            {(fields.activiteit || fields.gender) && (
              <p className="text-gray-500 dark:text-gray-400">
                {[fields.activiteit, getGenderLabel(fields.gender)].filter(Boolean).join(' - ')}
              </p>
            )}
            {fields.website && (
              <a 
                href={fields.website}
                target="_blank" 
                rel="noopener noreferrer"
                className="text-electric-cyan dark:text-electric-cyan hover:underline flex items-center mt-1"
              >
                <Globe className="w-4 h-4 mr-1" />
                {fields.website}
              </a>
            )}
          </div>
        </div>
      </div>
      
      <div className="flex gap-1 border-b border-gray-200 dark:border-gray-700" role="tablist" aria-label="Teamoverzicht">
        {[['overview', 'Overzicht'], ['matches', 'Wedstrijden']].map(([value, label]) => (
          <button key={value} id={`team-tab-${value}`} role="tab" aria-selected={activeTab === value} aria-controls={`team-panel-${value}`} onClick={() => setActiveTab(value)} className={`px-4 py-3 text-sm font-medium border-b-2 ${activeTab === value ? 'border-electric-cyan text-electric-cyan' : 'border-transparent text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100'}`}>
            {label}
          </button>
        ))}
      </div>
      {activeTab === 'matches' ? (
        <div id="team-panel-matches" role="tabpanel" aria-labelledby="team-tab-matches"><TeamMatches teamId={id} /></div>
      ) : (
      <div id="team-panel-overview" role="tabpanel" aria-labelledby="team-tab-overview" className="space-y-6">
      <TeamTraining teamId={id} />
      {/* Subsidiaries */}
      {childTeams.length > 0 && (
        <div className="card p-6">
          <h2 className="font-semibold text-brand-gradient mb-4 flex items-center">
            <GitBranch className="w-5 h-5 mr-2" />
            Subteams
          </h2>
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            {childTeams.map((child) => (
              <Link
                key={child.id}
                to={`/teams/${child.id}`}
                className="flex items-center p-3 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 border border-gray-200 dark:border-gray-700"
              >
                {child._embedded?.['wp:featuredmedia']?.[0]?.source_url ? (
                  <img
                    src={child._embedded['wp:featuredmedia'][0].source_url}
                    alt={getTeamName(child)}
                    className="w-10 h-10 rounded object-contain "
                  />
                ) : (
                  <div className="w-10 h-10 bg-gray-100 rounded flex items-center justify-center">
                    <Building2 className="w-5 h-5 text-gray-400" />
                  </div>
                )}
                <div className="ml-3">
                  <p className="text-sm font-medium">{getTeamName(child)}</p>
                </div>
              </Link>
            ))}
          </div>
        </div>
      )}
      
      {/* Members section - 3 columns: Staf, Spelers, Custom Fields */}
      {(() => {
        // Player roles that identify someone as a player vs staff
        const playerRoles = roleSettings?.player_roles || [];
        const isPlayerRole = (jobTitle) => playerRoles.includes(jobTitle);

        // Split current members into players and staff
        const players = employees?.current?.filter(p => isPlayerRole(p.job_title)) || [];
        const staff = employees?.current?.filter(p => !isPlayerRole(p.job_title)) || [];

        // Only show the section if there are any members
        const hasAnyMembers = players.length > 0 || staff.length > 0;

        if (!hasAnyMembers) return null;

        return (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            {/* Staf */}
            <div className="card p-6">
              <h2 className="font-semibold text-brand-gradient mb-4 flex items-center">
                <Users className="w-5 h-5 mr-2" />
                Staf
              </h2>

              {staff.length > 0 ? (
                <div className="space-y-2">
                  {staff.map((person) => (
                    <Link
                      key={person.id}
                      to={`/people/${person.id}`}
                      className="flex items-center p-2 rounded hover:bg-gray-50 dark:hover:bg-gray-700"
                    >
                      <PersonAvatar
                        thumbnail={person.thumbnail}
                        name={person.name}
                        size="md"
                      />
                      <div className="ml-2">
                        <p className="text-sm font-medium">{person.name}</p>
                        {person.job_title && (
                          <p className="text-xs text-gray-500 dark:text-gray-400">{person.job_title}</p>
                        )}
                      </div>
                    </Link>
                  ))}
                </div>
              ) : (
                <p className="text-sm text-gray-500 dark:text-gray-400">Geen staf.</p>
              )}
            </div>

            {/* Spelers */}
            <div className="card p-6">
              <h2 className="font-semibold text-brand-gradient mb-4 flex items-center">
                <Users className="w-5 h-5 mr-2" />
                Spelers
              </h2>

              {players.length > 0 ? (
                <div className="space-y-2">
                  {players.map((person) => (
                    <Link
                      key={person.id}
                      to={`/people/${person.id}`}
                      className="flex items-center p-2 rounded hover:bg-gray-50 dark:hover:bg-gray-700"
                    >
                      <PersonAvatar
                        thumbnail={person.thumbnail}
                        name={person.name}
                        size="md"
                      />
                      <div className="ml-2">
                        <p className="text-sm font-medium">{person.name}</p>
                        {person.job_title && (
                          <p className="text-xs text-gray-500 dark:text-gray-400">{person.job_title}</p>
                        )}
                      </div>
                    </Link>
                  ))}
                </div>
              ) : (
                <p className="text-sm text-gray-500 dark:text-gray-400">Geen spelers.</p>
              )}
            </div>

            {/* Custom Fields */}
            <CustomFieldsSection
              postType="team"
              postId={parseInt(id)}
              fieldData={team?.fields}
              onUpdate={(newFieldValues) => {
                const fieldData = sanitizeTeamFields(team?.fields, newFieldValues);
                updateTeam.mutateAsync({ fields: fieldData });
              }}
              isUpdating={updateTeam.isPending}
            />
          </div>
        );
      })()}
      
      {/* Contact info */}
      {fields.contact_info?.length > 0 && (
        <div className="card p-6">
          <h2 className="font-semibold text-brand-gradient mb-4">Contactgegevens</h2>
          <div className="space-y-3">
            {fields.contact_info.map((contact, index) => (
              <div key={index}>
                <span className="text-sm text-gray-500 dark:text-gray-400">
                  {contact.contact_label || contact.contact_type}:
                </span>
                <span className="ml-2">{contact.contact_value}</span>
              </div>
            ))}
          </div>
        </div>
      )}

      </div>
      )}

      <ShareModal
        isOpen={showShareModal}
        onClose={() => setShowShareModal(false)}
        postType="teams"
        postId={team.id}
        postTitle={getTeamName(team)}
      />
      </div>
    </PullToRefreshWrapper>
  );
}
