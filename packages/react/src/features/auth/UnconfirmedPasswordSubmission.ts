import type { ApiFailure } from '../../api/ApiResult.js';

/** Recognizes failures that cannot establish rejection after dispatch. */
export function isUnconfirmedPasswordResult({ error }: ApiFailure): boolean {
  return ['network', 'protocol', 'system', 'unavailable', 'uncertain'].includes(error.kind);
}

/** Owns the secretless outcome independently of any mounted form or form revision. */
export class UnconfirmedPasswordSubmission {
  readonly #listeners = new Set<() => void>();
  #isCurrent: (() => boolean) | undefined;

  getSnapshot = (): boolean => this.#isCurrent?.() ?? false;

  subscribe = (listener: () => void): (() => void) => {
    this.#listeners.add(listener);
    return () => this.#listeners.delete(listener);
  };

  retire(isCurrent: () => boolean = () => true): void {
    this.#isCurrent = isCurrent;
    for (const listener of this.#listeners) listener();
  }
}
