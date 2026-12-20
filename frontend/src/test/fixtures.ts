import type { Extraction } from '../api/types';

export const extraction: Extraction = {
  run_id: 7,
  status: 'extracted',
  source: 'llm',
  fields: {
    supplier: 'Cedar & Co',
    invoiceNumber: 'INV-2026-0031',
    issuedAt: '2026-12-20T08:41:19+00:00',
    dueAt: '2027-01-19T08:41:19+00:00',
    currency: 'USD',
    subtotalCents: 530_000,
    taxCents: 58_300,
    totalCents: 588_300,
    lineItems: [
      { description: 'API integration package', quantity: 2, unitPriceCents: 250_000, amountCents: 500_000 },
      { description: 'Developer training workshop (per seat)', quantity: 1, unitPriceCents: 30_000, amountCents: 30_000 },
    ],
  },
  warnings: [],
  errors: [],
  meta: {
    provider: 'openai',
    model: 'gpt-4o-mini',
    attempts: 1,
    prompt_tokens: 1840,
    completion_tokens: 260,
    cost_usd: 0.000432,
    latency_ms: 1185,
  },
};

export const repaired: Extraction = {
  ...extraction,
  status: 'repaired',
  source: 'llm_repaired',
  meta: { ...extraction.meta, attempts: 2 },
  warnings: ['The first answer failed validation; one repair attempt was made.'],
};
