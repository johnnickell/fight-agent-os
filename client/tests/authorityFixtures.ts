import { AuthorityCache } from '@fight-systems/react-foundation/account';

import type { RegisteredRoute } from '@/routes/GuardedRoute';
import type { CurrentPrincipal } from '@fight-systems/react-foundation/account';

export const principal: CurrentPrincipal = {
  userId: crypto.randomUUID(),
  email: 'reader@example.test',
  roles: ['ROLE_SUPER_ADMIN'],
  permissions: ['VIEW_REPORTS', 'EDIT_REPORTS']
};
export const reportRoute: RegisteredRoute = {
  pathname: '/reports',
  requirements: [{ kind: 'authenticated' }, { kind: 'permissions', all: ['VIEW_REPORTS'] }],
  intendedRoute: { page: ['1', '2'], sort: ['recent', 'name'] }
};
export function matchReportRoute(pathname: string): RegisteredRoute | undefined {
  return pathname === reportRoute.pathname ? reportRoute : undefined;
}
export function authenticatedCache(value: CurrentPrincipal = principal) {
  return new AuthorityCache(() => Promise.resolve({ status: 'principal', principal: value }));
}
