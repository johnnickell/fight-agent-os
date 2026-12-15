import { useEffect, useRef, useState } from 'react';

import { useBrand, usePageTitle } from '../components/Brand.js';
import { Button } from '../components/Button.js';
import { ContentState } from '../components/ContentState.js';
import { TextField } from '../components/forms/TextField.js';
import { Notice } from '../components/Notice.js';
import { AccountLink, useAccountLinks } from '../features/auth/AccountLinks.js';
import { evaluateAccess } from '../features/authority/evaluateAccess.js';
import { usePublicForm } from '../features/validation/usePublicForm.js';

import type { ApiFailure } from '../api/ApiResult.js';
import type { ActivationService } from '../features/auth/ActivationService.js';
import type { PublicSchema } from '../features/validation/PublicSchema.js';
import type { PublicSchemaService } from '../features/validation/PublicSchemaService.js';

function failureMessage(failure: ApiFailure): string | null {
  if (failure.error.kind === 'rate-limited')
    return 'Too many attempts. Wait 15 minutes before trying again.';
  if (failure.error.kind === 'authorization')
    return 'The secure request could not be verified. Try again to renew request protection.';
  return null;
}

function LinkRecovery() {
  return (
    <ContentState
      kind="error"
      title="This link cannot be used"
      message="It may be expired, replaced or already used. Ask your administrator for a new invitation. For your security, reload and browser history do not restore an invitation."
    />
  );
}

function UnconfirmedActivation({ signInHref }: { signInHref: string }) {
  const heading = useRef<HTMLHeadingElement>(null);
  useEffect(() => heading.current?.focus(), []);
  return (
    <>
      <h2 ref={heading} tabIndex={-1}>
        Activation outcome unconfirmed
      </h2>
      <p>Activation may already have completed.</p>
      <p>Try signing in to check your access. If that fails, contact your administrator.</p>
      <a href={signInHref}>Go to sign-in</a>
    </>
  );
}

export function ActivationPage({
  service,
  schemas
}: {
  service: ActivationService;
  schemas: PublicSchemaService;
}) {
  const [schema, setSchema] = useState<PublicSchema | null>(null);
  const [state, setState] = useState<'loading' | 'unavailable' | 'ready'>('loading');
  const [attempt, setAttempt] = useState(0);
  const [outcome, setOutcome] = useState<
    { kind: 'complete' } | { kind: 'unconfirmed'; signInHref: string } | null
  >(null);
  const { name } = useBrand();
  const signIn = useAccountLinks()('signIn');
  const signInHref =
    signIn && evaluateAccess({ status: 'unknown' }, signIn.requirements) === 'allowed'
      ? signIn.href
      : null;
  const canRecover = signInHref !== null;
  usePageTitle('Activate invitation');
  useEffect(() => {
    const controller = new AbortController();
    if (canRecover && service.usable()) {
      void schemas.load('invitation_activation', controller.signal).then((result) => {
        if (controller.signal.aborted) return;
        if (result.ok) {
          setSchema(result.schema);
          setState('ready');
        } else setState('unavailable');
      });
    }
    return () => controller.abort();
  }, [service, schemas, attempt, canRecover]);
  return (
    <section className="activation-page" aria-labelledby="activation-heading">
      <p className="activation-eyebrow">{name}</p>
      <h1 id="activation-heading">Make it yours.</h1>
      <p className="activation-introduction">One invitation. Your own secure account.</p>
      <div className="activation-panel">
        {outcome?.kind === 'unconfirmed' ? (
          <UnconfirmedActivation signInHref={outcome.signInHref} />
        ) : outcome?.kind === 'complete' ? (
          <>
            <div className="catalog-state">
              <div
                className="alert catalog-notice catalog-notice-success"
                role="status"
                aria-atomic="true"
              >
                <h2 className="fs-6 fw-semibold mb-1">Account activated</h2>
                <div>Your password and invitation have been cleared from this page.</div>
              </div>
            </div>
            <AccountLink to="home">Continue</AccountLink>
          </>
        ) : !service.usable() ? (
          <LinkRecovery />
        ) : !canRecover ? (
          <ContentState
            kind="error"
            title="Activation is unavailable"
            message="Contact your administrator to activate your account."
          />
        ) : state === 'loading' ? (
          <ContentState
            kind="loading"
            title="Preparing secure activation"
            message="Loading the public password validation schema."
          />
        ) : state === 'unavailable' || !schema ? (
          <ContentState
            kind="error"
            title="Validation is unavailable"
            message="No password can be submitted until validation is available."
            onRetry={() => {
              setState('loading');
              setAttempt((value) => value + 1);
            }}
          />
        ) : (
          <ActivationForm
            schema={schema}
            service={service}
            onSuccess={() => setOutcome({ kind: 'complete' })}
            onUnconfirmed={() => setOutcome({ kind: 'unconfirmed', signInHref })}
          />
        )}
      </div>
      <p className="activation-footnote">Invite-only access. No public registration.</p>
    </section>
  );
}

function ActivationForm({
  schema,
  service,
  onSuccess,
  onUnconfirmed
}: {
  schema: PublicSchema;
  service: ActivationService;
  onSuccess: () => void;
  onUnconfirmed: () => void;
}) {
  const form = usePublicForm({
    schema,
    initialValues: { password: '', passwordConfirmation: '' },
    submit: (values) => service.submit(values, onUnconfirmed),
    onSuccess,
    failureMessage
  });
  if (!service.usable()) return <LinkRecovery />;
  const rules = schema.fields.password?.rules;
  const guidance = rules?.find((rule) => rule.type === 'MinLength')?.message;
  return (
    <form noValidate onSubmit={form.handleSubmit} aria-busy={form.busy}>
      <h2>Activate your invitation</h2>
      <p>Choose a password only you know. Your administrator never chooses it for you.</p>
      <TextField
        label="New password"
        type="password"
        autoComplete="new-password"
        required
        description={`${guidance ?? 'Password guidance is unavailable.'} Spaces and Unicode are welcome.`}
        {...form.field('password')}
      />
      <TextField
        label="Confirm new password"
        type="password"
        autoComplete="new-password"
        required
        description="Enter the same password again. You can paste or use a password manager."
        {...form.field('passwordConfirmation')}
      />
      <div aria-live="polite" aria-atomic="true">
        {Object.keys(form.errors).length > 0 && <p>Check the highlighted password fields.</p>}
        {form.formError && (
          <Notice tone="danger" title="Activation not completed" announce="assertive">
            {form.formError}
          </Notice>
        )}
      </div>
      <Button type="submit" busy={form.busy} busyLabel="Activating account…">
        Activate account
      </Button>
      <p className="activation-session-note">
        Creates an ordinary session on this browser. We won’t keep you signed in after the session
        ends.
      </p>
    </form>
  );
}
