export declare function isQuestion(skill: string): boolean;
export declare const skillEffects: Readonly<Record<string, string>>;
export type WorkflowScope = {taskId?: string | null; checkout?: string | null};
type ProjectBinding = { slug: string; installation: string; command: string; source?: string; supplier: string | null; main?: boolean };
export declare class WorkflowAccess {
  role: string;
  revision: number;
  skill: string;
  taskId: string | null;
  checkout: string | null;
  nativeCheckout: 'default' | 'explicit' | null;
  project: ProjectBinding | null;
  savedWork(scope: object): { checkout: string | null; admitted: boolean; kind: 'default' | 'explicit'; project: ProjectBinding | null } | undefined;
  resumeBuild(scope: object, hasSkill: (name: string) => boolean, persist: (role: string) => void): boolean;
  readonly launcher: string | null;
  constructor(phase?: string, scope?: WorkflowScope);
  static parseInput(text: string, source: string, hasSkill: (name: string) => boolean): {
    skill: string;
    taskId: string | null;
    checkout: string | undefined;
    buildScope: string | null | undefined;
  } | undefined;
  static restore(options: { phase?: string; sessionId: string; entries: { type: string; customType?: string; data?: unknown }[]; taskId?: string; checkout?: string }): WorkflowAccess;
  checkpoint(sessionId: string, role?: string): { sessionId: string; role: string; launcher: string | null; skill?: string; taskId?: string | null; checkout?: string | null };
  select(value: string, persist?: (role: string) => void): void;
  input(text: string, source: string, hasSkill: (name: string) => boolean, persist?: (role: string) => void,
    native?: { checkout?: string; kind?: 'default' | 'explicit' | null; project?: ProjectBinding | null; pending?: boolean }): true | undefined;
}
