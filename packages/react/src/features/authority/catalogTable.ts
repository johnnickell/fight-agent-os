import { useEffect, useState } from 'react';

import { apiFailure } from '../../api/ApiResult.js';

import type { CatalogOrdering } from '../../api/ApiClient.js';
import type { ApiResult } from '../../api/ApiResult.js';
import type { TablePolicy } from '../../components/tableQuery.js';
import type { AuthorityScope } from './AuthorityCache.js';
import type { CatalogPage, CatalogPagination } from './CatalogService.js';
import type { CurrentPrincipal } from './CurrentPrincipal.js';

export const authorityCatalogTablePolicy: TablePolicy<
  CatalogOrdering['sort'],
  Record<string, never>
> = {
  sorts: ['ID', 'Created'],
  defaultSort: 'Created',
  emptyFilters: {}
};

export const permissionTablePolicy: typeof authorityCatalogTablePolicy = {
  ...authorityCatalogTablePolicy,
  sorts: ['Name', 'ID', 'Created'],
  defaultSort: 'Name'
};

export type CatalogReader<Row> = (
  page: CatalogPagination,
  signal: AbortSignal
) => Promise<ApiResult<CatalogPage<Row>>>;

export function useCatalogRead<Row, Query>(
  load: CatalogReader<Row>,
  scope: AuthorityScope,
  allowed: boolean,
  query: CatalogPagination,
  currentQuery: { current: Query },
  expectedQuery: Query,
  attempt = 0,
  display?: CurrentPrincipal
) {
  // Dispatch is always scoped to fresh authority; a completed result can outlive a routine read-only check.
  const owner = display ?? scope;
  const [snapshot, setSnapshot] = useState<{
    owner: typeof owner;
    load: CatalogReader<Row>;
    query: CatalogPagination;
    attempt: number;
    result: ApiResult<CatalogPage<Row>>;
  }>();
  const current =
    (allowed || display !== undefined) &&
    snapshot?.owner === owner &&
    snapshot.load === load &&
    snapshot.query === query &&
    snapshot.attempt === attempt;
  if (snapshot && snapshot.owner !== owner) setSnapshot(undefined);
  useEffect(() => {
    if (current || !allowed || !scope.isCurrent()) return;
    const controller = new AbortController();
    const retire = () => controller.abort();
    scope.signal.addEventListener('abort', retire, { once: true });
    const publish = (result: ApiResult<CatalogPage<Row>>) => {
      if (!controller.signal.aborted && scope.isCurrent() && currentQuery.current === expectedQuery)
        setSnapshot({ owner, load, query, attempt, result });
    };
    void load(query, controller.signal).then(publish, () => publish(apiFailure('system')));
    return () => {
      scope.signal.removeEventListener('abort', retire);
      controller.abort();
    };
  }, [load, scope, allowed, query, currentQuery, expectedQuery, attempt, owner, current]);
  return current ? snapshot.result : undefined;
}
