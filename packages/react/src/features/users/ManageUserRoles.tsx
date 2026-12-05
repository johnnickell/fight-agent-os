import { useCallback, useEffect, useId, useRef, useState } from 'react';
import BootstrapButton from 'react-bootstrap/Button';
import Modal from 'react-bootstrap/Modal';

import { Button } from '../../components/Button.js';
import { AdminRecords } from './UserAdministration.js';
import { actionAllowed, canManageRoles } from './UserAdministrationService.js';

import type { AuthorityCache, AuthorityScope } from '../authority/AuthorityCache.js';
import type {
  RoleApplyResult,
  RoleChange,
  UserAdministrationService
} from './UserAdministrationService.js';
import type { DirectoryRole, DirectoryUser, UserDirectoryService } from './UserDirectoryService.js';

export function ManageUserRoles({
  target,
  directory,
  administration,
  cache,
  scope,
  busy,
  close,
  apply
}: {
  target: DirectoryUser;
  directory: Pick<UserDirectoryService, 'detail'>;
  administration: Pick<UserAdministrationService, 'roles' | 'retryRead'>;
  cache: AuthorityCache;
  scope: AuthorityScope;
  busy: boolean;
  close: () => void;
  apply: (user: DirectoryUser, changes: readonly RoleChange[], elevated: boolean) => void;
}) {
  const title = useId();
  const description = useId();
  const cancel = useRef<HTMLButtonElement>(null);
  const elevationCancel = useRef<HTMLButtonElement>(null);
  const applyButton = useRef<HTMLButtonElement>(null);
  const returnToApply = useRef(false);
  const [user, setUser] = useState<DirectoryUser | null>();
  const [draft, setDraft] = useState<readonly RoleChange[]>([]);
  const [elevation, setElevation] = useState(false);
  const roles = useCallback(
    (page: number, signal: AbortSignal) => administration.roles(page, signal),
    [administration]
  );
  useEffect(() => {
    if (!scope.isCurrent()) return;
    const controller = new AbortController();
    const signal = AbortSignal.any([controller.signal, scope.signal]);
    const publish = (current: DirectoryUser | null) => {
      if (!signal.aborted) setUser(current);
    };
    void directory.detail(target.userId, signal).then(
      (result) => publish(result.ok ? result.value : null),
      () => publish(null)
    );
    return () => controller.abort();
  }, [directory, scope, target.userId]);
  useEffect(() => {
    if (elevation) elevationCancel.current?.focus();
    else if (returnToApply.current) {
      returnToApply.current = false;
      applyButton.current?.focus();
    }
  }, [elevation]);

  const canEdit = user && canManageRoles(cache.getSnapshot(), user);
  const stage = (change: RoleChange) => {
    if (!user || busy || !scope.isCurrent() || !actionAllowed(cache.getSnapshot(), user, change))
      return;
    setDraft((current) =>
      current.some(({ role }) => role.name === change.role.name)
        ? current.filter(({ role }) => role.name !== change.role.name)
        : [...current, change]
    );
  };
  const isStaged = (role: DirectoryRole) => draft.some((entry) => entry.role.name === role.name);
  const action = (change: RoleChange) => {
    if (!user || !actionAllowed(cache.getSnapshot(), user, change)) return null;
    const staged = isStaged(change.role);
    const adding = change.kind === 'assign';
    return (
      <>
        {staged && <span>{adding ? 'Addition staged' : 'Removal staged'}</span>}
        <Button
          aria-label={`${staged ? (adding ? 'Undo addition of' : 'Undo removal of') : adding ? 'Add' : 'Remove'} ${change.role.name}`}
          disabled={busy}
          onClick={() => stage(change)}
        >
          {staged ? 'Undo' : adding ? 'Add' : 'Remove'}
        </Button>
      </>
    );
  };
  const elevate = draft.some(
    ({ kind, role }) => kind === 'assign' && role.name === 'ROLE_SUPER_ADMIN'
  );
  const submit = (confirmed: boolean) => {
    if (!user || busy || !scope.isCurrent() || !canEdit || !draft.length) return;
    if (elevate && !confirmed) setElevation(true);
    else apply(user, draft, confirmed);
  };
  const backFromElevation = () => {
    returnToApply.current = true;
    setElevation(false);
  };

  return (
    <Modal
      show
      size="lg"
      scrollable
      animation={false}
      onShow={() => cancel.current?.focus()}
      onHide={() => {
        if (!busy) close();
      }}
      onEscapeKeyDown={(event: Event) => event.stopPropagation()}
      keyboard={!busy}
      backdrop={busy ? 'static' : true}
      aria-labelledby={title}
      aria-describedby={description}
    >
      <Modal.Header closeButton={!busy}>
        <Modal.Title as="h2" id={title} className="h4 text-break">
          Manage roles: {target.email}
        </Modal.Title>
      </Modal.Header>
      <Modal.Body>
        <p id={description}>
          Stage role changes, then choose Apply. Changes are sent separately; if a change fails, the
          rest are not sent.
        </p>
        {busy && <p role="status">Waiting for the server to finish applying role changes.</p>}
        {user === undefined ? (
          <p role="status">Loading current assignments.</p>
        ) : !canEdit || !user ? (
          <p role="alert">
            Current assignments cannot be managed. Close and check the user and your access.
          </p>
        ) : (
          <div hidden={elevation && !busy} className="row g-3">
            <div className="col-md-6">
              <AdminRecords
                title="Available roles"
                load={roles}
                retry={() => administration.retryRead()}
                allowed={!busy}
                scope={scope}
              >
                {(rows) => {
                  const available = rows.filter(
                    (role) => !user.roles.some(({ name }) => name === role.name)
                  );
                  return available.length ? (
                    <RoleList
                      rows={available}
                      action={(role) => action({ kind: 'assign', role })}
                    />
                  ) : (
                    <p>No unassigned roles on this page.</p>
                  );
                }}
              </AdminRecords>
            </div>
            <section className="col-md-6" aria-label="Assigned roles">
              <h3 className="h5">Assigned roles</h3>
              {user.roles.length ? (
                <RoleList rows={user.roles} action={(role) => action({ kind: 'remove', role })} />
              ) : (
                <p>No roles assigned.</p>
              )}
            </section>
          </div>
        )}
        {!elevation && draft.length > 0 && (
          <section aria-label="Staged role changes">
            <h3 className="h5">Staged changes</h3>
            <ul className="text-break">
              {draft.map((change) => (
                <li key={change.role.name} className="mb-2">
                  {change.kind === 'assign' ? 'Add' : 'Remove'} {change.role.name}{' '}
                  <Button
                    disabled={busy}
                    aria-label={`Discard staged ${change.kind === 'assign' ? 'addition' : 'removal'} of ${change.role.name}`}
                    onClick={() => {
                      cancel.current?.focus();
                      stage(change);
                    }}
                  >
                    Undo
                  </Button>
                </li>
              ))}
            </ul>
          </section>
        )}
        {elevation && !busy && (
          <p className="text-break">
            Confirm assigning ROLE_SUPER_ADMIN to {user?.email}. This grants Super Admin authority
            across the entire installation.
            {draft.length > 1 && ' The other staged changes will also be sent.'}
          </p>
        )}
      </Modal.Body>
      <Modal.Footer>
        <BootstrapButton
          ref={cancel}
          variant="secondary"
          type="button"
          disabled={busy}
          onClick={close}
        >
          Cancel
        </BootstrapButton>
        {elevation ? (
          <>
            <BootstrapButton
              ref={elevationCancel}
              variant="secondary"
              type="button"
              disabled={busy}
              onClick={backFromElevation}
            >
              Back to draft
            </BootstrapButton>
            <Button disabled={busy} onClick={() => submit(true)}>
              Confirm Super Admin and apply
            </Button>
          </>
        ) : (
          <BootstrapButton
            ref={applyButton}
            variant=""
            className="catalog-button"
            type="button"
            disabled={busy || !canEdit || !draft.length}
            onClick={() => submit(false)}
          >
            Apply
          </BootstrapButton>
        )}
      </Modal.Footer>
    </Modal>
  );
}

function RoleList<T extends DirectoryRole>({
  rows,
  action
}: {
  rows: readonly T[];
  action: (role: T) => React.ReactNode;
}) {
  return (
    <ul className="list-group">
      {rows.map((role) => (
        <li
          key={role.name}
          className="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2 text-break"
        >
          <span>
            {role.name} ({role.managed ? 'Managed' : 'Custom'})
          </span>
          {action(role)}
        </li>
      ))}
    </ul>
  );
}

export function roleApplyNotice({ confirmed, stop }: RoleApplyResult) {
  const count = `${confirmed} role ${confirmed === 1 ? 'change' : 'changes'} confirmed.`;
  const outcome =
    stop &&
    {
      denied: 'The server declined a change. Remaining changes were not sent.',
      unconfirmed: 'The next change could not be confirmed. Remaining changes were not sent.',
      interrupted: 'Apply stopped because current access or target state could not be verified.',
      unavailable: 'Current role IDs could not be verified. No changes were sent.'
    }[stop];
  return {
    message: outcome ? `${count} ${outcome} Check current assignments before trying again.` : count,
    error: !!stop
  };
}
