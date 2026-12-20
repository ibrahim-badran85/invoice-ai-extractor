import { describe, expect, it, vi } from 'vitest';
import { ApiError, createExtractApi } from './client';
import { extraction } from '../test/fixtures';

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

const pdf = new File(['%PDF-1.4'], 'invoice.pdf', { type: 'application/pdf' });

describe('createExtractApi', () => {
  it('posts the file as multipart form data and unwraps the data envelope', async () => {
    const fetchImpl = vi.fn(async () => jsonResponse({ data: extraction }));
    const api = createExtractApi('', fetchImpl);

    const result = await api.extract(pdf);

    const [url, init] = fetchImpl.mock.calls[0] as unknown as [string, RequestInit];
    expect(url).toBe('/api/extract');
    expect(init.method).toBe('POST');
    expect(init.body).toBeInstanceOf(FormData);
    expect((init.body as FormData).get('document')).toBe(pdf);
    expect(result.fields?.invoiceNumber).toBe('INV-2026-0031');
    expect(result.meta.attempts).toBe(1);
  });

  it('sends the request to the configured origin', async () => {
    const fetchImpl = vi.fn(async () => jsonResponse({ data: extraction }));
    const api = createExtractApi('http://localhost:8080', fetchImpl);

    await api.extract(pdf);

    const [url] = fetchImpl.mock.calls[0] as unknown as [string];
    expect(url).toBe('http://localhost:8080/api/extract');
  });

  it('turns a 422 into an ApiError carrying the validation sentences', async () => {
    const fetchImpl = vi.fn(async () =>
      jsonResponse(
        {
          error: 'extraction_failed',
          message: 'No valid invoice data could be extracted from this document.',
          errors: ['lineItems.0.amountCents must equal quantity times unitPriceCents'],
          meta: { provider: 'fake', model: 'fixture', attempts: 2, cost_usd: 0 },
        },
        422,
      ),
    );
    const api = createExtractApi('', fetchImpl);

    await expect(api.extract(pdf)).rejects.toSatisfy(
      (error: unknown) =>
        error instanceof ApiError &&
        error.status === 422 &&
        error.code === 'extraction_failed' &&
        error.details[0] === 'lineItems.0.amountCents must equal quantity times unitPriceCents',
    );
  });

  it('flattens a Laravel validation map into readable details', async () => {
    const fetchImpl = vi.fn(async () =>
      jsonResponse({ message: 'The document must be a PDF.', errors: { document: ['The document must be a PDF.'] } }, 422),
    );
    const api = createExtractApi('', fetchImpl);

    await expect(api.extract(pdf)).rejects.toSatisfy(
      (error: unknown) => error instanceof ApiError && error.details[0] === 'document: The document must be a PDF.',
    );
  });
});
