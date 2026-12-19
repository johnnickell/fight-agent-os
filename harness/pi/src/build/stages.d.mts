import type { ExtensionAPI, ExtensionContext } from '@earendil-works/pi-coding-agent';
import type { StageRole } from './authority.mjs';
export type StageRequest = {
  task: string; role: StageRole; checkout: string; head: string; attempt: string;
  base: string; branch: string; context: string; record: string; publicationBase?: string;
  provider: string; model: string; thinking: string; timeout: number;
  reviewBase?: string; standaloneReview?: boolean;
  reviewRetry?: { pass: 'standards' | 'spec'; findings: string };
  sync?: { pr: string; baseBranch: string; baseHead: string; publishedHead: string };
  repair: boolean; repairsUsed: number; repairLimit: number;
};
export type StageOptions = {
  registry: unknown; signal?: AbortSignal;
  findSession?: (cwd: string, id: string) => string | undefined;
  dispatched?: (identity: unknown) => void; onShutdown?: (cancel: () => void) => () => void; progress?: (value: unknown) => void;
};
export type StageOutcome = {
  route: string; id: string | null; parent: string; task: string; attempt: string;
  state: string; reason: string | null; acceptance: false; admitted?: boolean; executionSettled?: boolean;
  repairsUsed: number; repairLimit: number;
};
export declare function prepareStage(ctx: ExtensionContext, request: StageRequest, options: StageOptions): unknown;
export declare function runStage(pi: ExtensionAPI, ctx: ExtensionContext, request: StageRequest, options: StageOptions): Promise<StageOutcome>;
export declare function continueStage(pi: ExtensionAPI, ctx: ExtensionContext, refused: { task: string; attempt: string }, options: StageOptions): Promise<StageOutcome>;
