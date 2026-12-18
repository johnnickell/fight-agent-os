import type { ExtensionAPI } from '@earendil-works/pi-coding-agent';
import { truncateToWidth } from '@earendil-works/pi-tui';
import { installStagePresentation } from './observation/stage-presentation.mjs';

/** Render recognized process-stage tool rows without participating in execution */
export default function installBashStageRenderer(pi: ExtensionAPI) {
  installStagePresentation(pi, { truncateToWidth });
}
