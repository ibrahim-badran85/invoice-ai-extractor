import type { ExtractionStatus } from '../api/types';

export type Tone = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

/**
 * The status is the honest part of the result: it says whether the model's
 * answer survived validation, needed a repair, or was replaced by the rules.
 */
export function extractionTone(status: ExtractionStatus): Tone {
  switch (status) {
    case 'extracted':
      return 'success';
    case 'repaired':
      return 'warning';
    case 'fallback':
      return 'info';
    default:
      return 'neutral';
  }
}

export function sourceLabel(source: string): string {
  switch (source) {
    case 'llm':
      return 'Model answer';
    case 'llm_repaired':
      return 'Model answer, repaired';
    case 'rules':
      return 'Rule-based parser';
    case 'none':
      return 'No source';
    case 'fixture':
      return 'Fixture provider';
    default:
      return source;
  }
}
