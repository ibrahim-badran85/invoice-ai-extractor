import type { Extraction } from './types';

/**
 * Errors come back as { error, message, errors, run_id, meta }. `errors` is a
 * list of human sentences from the validator, not a field map, so the page can
 * show them as they are.
 */
export class ApiError extends Error {
  constructor(
    readonly status: number,
    message: string,
    readonly code?: string,
    readonly details: string[] = [],
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

export interface ExtractApi {
  extract(file: File): Promise<Extraction>;
}

type FetchLike = (input: string, init?: RequestInit) => Promise<Response>;

interface Envelope<T> {
  data: T;
}

export function createExtractApi(baseUrl = '', fetchImpl: FetchLike = fetch): ExtractApi {
  return {
    extract: async (file: File): Promise<Extraction> => {
      const body = new FormData();
      body.append('document', file);

      const response = await fetchImpl(`${baseUrl}/api/extract`, {
        method: 'POST',
        body,
        headers: { Accept: 'application/json' },
      });

      const text = await response.text();
      const payload: unknown = text === '' ? null : JSON.parse(text);

      if (!response.ok) {
        const error = (payload ?? {}) as {
          message?: string;
          error?: string;
          errors?: string[] | Record<string, string[]>;
        };

        throw new ApiError(
          response.status,
          error.message ?? `Request failed with status ${response.status}`,
          error.error,
          normaliseDetails(error.errors),
        );
      }

      return (payload as Envelope<Extraction>).data;
    },
  };
}

/** The API sends a flat list here, but a 422 from Laravel's validator is a map. */
function normaliseDetails(errors: string[] | Record<string, string[]> | undefined): string[] {
  if (errors === undefined) {
    return [];
  }

  if (Array.isArray(errors)) {
    return errors;
  }

  return Object.entries(errors).flatMap(([field, messages]) => messages.map((message) => `${field}: ${message}`));
}

export const api = createExtractApi(import.meta.env.VITE_API_BASE_URL ?? '');
