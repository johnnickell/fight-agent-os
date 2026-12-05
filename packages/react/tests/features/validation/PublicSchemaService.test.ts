import { PublicSchemaService } from '@fight-systems/react-foundation/account';
import { configuration, deferred, jsonResponse } from '@fixtures/apiFixtures';
import { fixture } from '@fixtures/features/validation/fixtures';
import { ApiClient, type ApiTransport } from '@fixtures/transport';
import { describe, expect, it, vi } from 'vitest';

const response = (value: unknown) => jsonResponse({ status: 'success', data: value });

describe('schema read boundary', () => {
  it('loads a public form once, caches only metadata and clears on demand', async () => {
    const fetch = vi.fn<ApiTransport>().mockResolvedValue(response(fixture));
    const service = new PublicSchemaService(new ApiClient(configuration, { fetch }));
    expect((await service.load('example_form')).ok).toBe(true);
    expect((await service.load('example_form')).ok).toBe(true);
    expect(fetch).toHaveBeenCalledOnce();
    expect(fetch.mock.calls[0]?.[0]).toBe('/api/v1/validations/example_form');
    service.clear();
    await service.load('example_form');
    expect(fetch).toHaveBeenCalledTimes(2);
    expect(JSON.stringify(service)).toBe('{}');
  });

  it('fails explicitly for absent, inconsistent, malformed and cancelled reads', async () => {
    const fetch = vi
      .fn<ApiTransport>()
      .mockResolvedValueOnce(
        jsonResponse({ status: 'fail', data: { message: 'Resource not found.' } }, 404)
      )
      .mockResolvedValueOnce(response({ ...fixture, form_name: 'other_form' }))
      .mockResolvedValueOnce(response({ ...fixture, schema_version: 99 }));
    const service = new PublicSchemaService(new ApiClient(configuration, { fetch }));
    expect(await service.load('@fixtures/features/example')).toEqual({
      ok: false,
      reason: 'unsupported'
    });
    expect(await service.load('example_form')).toEqual({ ok: false, reason: 'not-found' });
    expect(await service.load('example_form')).toEqual({ ok: false, reason: 'unsupported' });
    expect(await service.load('example_form')).toEqual({ ok: false, reason: 'protocol' });
    expect(fetch).toHaveBeenCalledTimes(3);
  });

  it('does not let a late older read replace a newer revision or refill after clear', async () => {
    const older = deferred<Response>();
    const newer = deferred<Response>();
    const fetch = vi
      .fn<ApiTransport>()
      .mockReturnValueOnce(older.promise)
      .mockReturnValueOnce(newer.promise)
      .mockResolvedValue(response(fixture));
    const service = new PublicSchemaService(new ApiClient(configuration, { fetch }));
    const first = service.load('example_form');
    const second = service.load('other_form');
    newer.resolve(response({ ...fixture, form_name: 'other_form', revision: 'b'.repeat(64) }));
    expect((await second).ok).toBe(true);
    older.resolve(response(fixture));
    expect(await first).toEqual({ ok: false, reason: 'cancelled' });
    expect((await service.load('other_form')).ok).toBe(true);
    expect(fetch).toHaveBeenCalledTimes(2);

    service.clear();
    const pending = service.load('example_form');
    service.clear();
    expect(await pending).toEqual({ ok: false, reason: 'cancelled' });
    await service.load('example_form');
    expect(fetch).toHaveBeenCalledTimes(4);
  });

  it('rejects a late abort-ignoring fetch result without filling the cache', async () => {
    const pending = deferred<Response>();
    const fetch = vi
      .fn<ApiTransport>()
      .mockReturnValueOnce(pending.promise)
      .mockResolvedValueOnce(response(fixture));
    const service = new PublicSchemaService(new ApiClient(configuration, { fetch }));
    const controller = new AbortController();
    const first = service.load('example_form', controller.signal);
    controller.abort();
    expect(await first).toEqual({ ok: false, reason: 'cancelled' });
    pending.resolve(response(fixture));
    await pending.promise;
    expect((await service.load('example_form')).ok).toBe(true);
    expect(fetch).toHaveBeenCalledTimes(2);
  });
});
