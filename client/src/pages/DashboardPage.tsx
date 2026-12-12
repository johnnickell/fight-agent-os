import { evaluateAccess } from '@fight-systems/react-foundation/account';
import { useAuthority, useAuthorityPresentation } from '@fight-systems/react-foundation/account';
import { ContentPanel } from '@fight-systems/react-foundation/controls';
import { PageHeading } from '@fight-systems/react-foundation/controls';

import { applicationRoutes } from '@/routes/applicationRoutes';

import type { ApplicationRoute } from '@/routes/applicationRoutes';
import type { AuthorityCache } from '@fight-systems/react-foundation/account';

function DestinationLinks({
  routes,
  label,
  cache
}: {
  routes: readonly ApplicationRoute[];
  label: string;
  cache: AuthorityCache;
}) {
  const state = useAuthority(cache);
  return (
    <nav aria-label={label}>
      <ul className="dashboard-destinations">
        {routes.map((route) => (
          <li key={route.pathname}>
            <a
              href={route.pathname}
              aria-disabled={state.status !== 'authenticated' || undefined}
              onClick={(event) => {
                if (cache.getSnapshot().status !== 'authenticated') event.preventDefault();
              }}
            >
              {route.title}
            </a>
            <p>{route.availability}</p>
          </li>
        ))}
      </ul>
    </nav>
  );
}

/** Presents only safe current authority and honest registered destinations, never product data */
export default function DashboardPage({ cache }: { cache: AuthorityCache }) {
  const state = useAuthorityPresentation(cache);
  const dashboard = applicationRoutes.find((route) => route.destination === 'dashboard');
  if (
    state.status !== 'authenticated' ||
    evaluateAccess(state, dashboard?.requirements) !== 'allowed'
  )
    return null;
  const allowed = applicationRoutes.filter(
    (route) => evaluateAccess(state, route.requirements) === 'allowed'
  );
  const installation = allowed.filter((route) => route.destination === 'installation-guide');
  const security = allowed.filter(
    (route) => route.pathname === '/account' || route.pathname === '/account/sessions'
  );
  const administration = allowed.filter(
    (route) =>
      route.pathname === '/admin/users' ||
      route.pathname === '/admin/invite' ||
      route.pathname === '/admin/invitations'
  );
  return (
    <div className="dashboard-page">
      <header>
        <PageHeading>Dashboard</PageHeading>
        <p className="dashboard-introduction">Your secure starting point.</p>
        <p>
          Signed in as <strong>{state.principal.email}</strong>
        </p>
      </header>
      <ContentPanel title="Available today">
        <p>
          Sign in, session restoration, current-access checks, appearance preferences and
          current-session sign out are available. Account destinations provide password change and
          owned-session visibility. The Users directory is available with current read access;
          ordinary invitation and pending-invitation status are available with their separate
          permissions.
        </p>
      </ContentPanel>
      <div className="dashboard-grid">
        <ContentPanel title="Account and security">
          <p>Your account destinations, based on your current access.</p>
          <DestinationLinks
            cache={cache}
            routes={security}
            label="Dashboard account and security"
          />
        </ContentPanel>
        {administration.length > 0 && (
          <ContentPanel title="Administration">
            <p>
              Each shortcut is shown only for its own permission. Users opens the read-only
              directory; Invite User issues an ordinary invitation. Invitation Admin explains how to
              open a pending user's status. Elevated invitations are issued separately and require
              both invitation and Super Admin assignment permissions and explicit confirmation.
            </p>
            <DestinationLinks
              cache={cache}
              routes={administration}
              label="Dashboard administration"
            />
          </ContentPanel>
        )}
      </div>
      {installation.length > 0 && (
        <ContentPanel title="Operate this installation">
          <DestinationLinks cache={cache} routes={installation} label="Dashboard installation" />
        </ContentPanel>
      )}
      <ContentPanel title="Not installed yet">
        <p>
          Planning, observability and agent sessions are not installed in this Dashboard. Charts,
          metrics and workspace switching are not installed either.
        </p>
        <p>
          There are no activity feeds, planning records, agents, session lists or workspace data to
          show here. This is an availability explanation, not an empty result from a product-data
          service.
        </p>
      </ContentPanel>
    </div>
  );
}
