import type { RuntimeConfiguration } from '@/runtimeConfiguration';

/** Emits only a closed vocabulary, without caller objects, values or exception prose. */
export function safeDiagnostics(configuration: RuntimeConfiguration) {
  return (
    event: 'documentation-ready' | 'documentation-unavailable' | 'documentation-operation'
  ) => {
    if (
      configuration.appDebug &&
      ['documentation-ready', 'documentation-unavailable', 'documentation-operation'].includes(
        event
      )
    )
      console.debug(`[Fight] ${event}`);
  };
}
