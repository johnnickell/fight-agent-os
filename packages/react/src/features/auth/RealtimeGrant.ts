export type RealtimeGrant = Readonly<{ credential: string }>;

export type GrantBinding = Readonly<{
  issuedAt: number;
  expiresAt: number;
  session: string;
  principal: string;
  audience: string;
  topics: string;
}>;

function record(value: unknown): Record<string, unknown> | null {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
    ? (value as Record<string, unknown>)
    : null;
}

const timestamp = (value: unknown): value is number =>
  typeof value === 'number' && Number.isSafeInteger(value) && value > 0;
const bindingId = (value: unknown): value is string =>
  typeof value === 'string' && value.length > 0 && value.trim() === value;

// Only project claims from credentials admitted by the existing session. The hub authorizes access.
export function readRealtimeGrant(token: string | null): {
  credential: string;
  binding: GrantBinding | null;
} | null {
  const payload = token?.split('.')[1];
  if (!payload) return null;
  try {
    const bytes = Uint8Array.from(atob(payload.replaceAll('-', '+').replaceAll('_', '/')), (c) =>
      c.charCodeAt(0)
    );
    const claims = record(JSON.parse(new TextDecoder('utf-8', { fatal: true }).decode(bytes)));
    const credential = claims?.rtt;
    if (typeof credential !== 'string' || credential.length === 0) return null;
    const metadata = record(claims?.rtt_binding);
    const { issued_at, expires_at, session, principal, audience, topics } = metadata ?? {};
    const binding =
      timestamp(issued_at) &&
      timestamp(expires_at) &&
      issued_at < expires_at &&
      bindingId(session) &&
      bindingId(principal) &&
      bindingId(audience) &&
      bindingId(topics)
        ? { issuedAt: issued_at, expiresAt: expires_at, session, principal, audience, topics }
        : null;
    return { credential, binding };
  } catch {
    // Optional claim decoding cannot affect the established access-token contract.
    return null;
  }
}

export function sameGrantScope(first: GrantBinding, second: GrantBinding): boolean {
  return (
    first.session === second.session &&
    first.principal === second.principal &&
    first.audience === second.audience &&
    first.topics === second.topics
  );
}

export function grantValidAt(binding: GrantBinding, now: number): boolean {
  return binding.issuedAt <= now && now < binding.expiresAt;
}

export function grantRenewAt(binding: GrantBinding, lead: number): number {
  // Do not schedule immediately on issuance when the grant lifetime is shorter than the lead.
  return binding.expiresAt - Math.min(lead, (binding.expiresAt - binding.issuedAt) / 2);
}
