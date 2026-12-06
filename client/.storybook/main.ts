import { mergeConfig } from 'vite';

import { applicationResolve } from '../vite.resolve.ts';

import type { StorybookConfig } from '@storybook/react-vite';

const config: StorybookConfig = {
  stories: [
    '../stories/**/*.stories.tsx',
    '../node_modules/@fight-systems/react-foundation/stories/**/*.stories.tsx'
  ],
  staticDirs: ['./assets'],
  addons: ['@storybook/addon-a11y'],
  framework: { name: '@storybook/react-vite', options: { builder: { configLoader: 'native' } } },
  core: { disableTelemetry: true, enableCrashReports: false },
  viteFinal(config, { configType }) {
    return mergeConfig(config, {
      cacheDir: '../.runs/cache/client/storybook-vite',
      build: { sourcemap: false, assetsInlineLimit: 0 },
      resolve: applicationResolve,
      // The local package is rebuilt without changing the dependency lock. Vite's lock-based
      // optimizer cache can otherwise serve old package code to the catalog browser.
      optimizeDeps: { force: true },
      // Only Storybook's middleware server uses bin/client's published 16006 port.
      // Browser tests supply their own server, not this Docker port mapping.
      ...(configType === 'DEVELOPMENT' && config.server?.middlewareMode
        ? { server: { hmr: { clientPort: 16006 } } }
        : {})
    });
  }
};

export default config;
