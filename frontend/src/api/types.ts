export type ExtractionStatus = 'extracted' | 'repaired' | 'fallback';

export interface LineItem {
  description: string;
  quantity: number;
  unitPriceCents: number;
  amountCents: number;
}

/** The fields the service promises, already validated against the document. */
export interface InvoiceFields {
  supplier: string;
  invoiceNumber: string;
  issuedAt: string | null;
  dueAt: string | null;
  currency: string;
  subtotalCents: number;
  taxCents: number;
  totalCents: number;
  lineItems: LineItem[];
}

export interface ExtractionMeta {
  provider: string;
  model: string;
  attempts: number;
  prompt_tokens: number | null;
  completion_tokens: number | null;
  cost_usd: number;
  latency_ms: number | null;
}

export interface Extraction {
  run_id: number | null;
  status: ExtractionStatus;
  source: string;
  fields: InvoiceFields | null;
  warnings: string[];
  errors: string[];
  meta: ExtractionMeta;
}

/** What the page sends: one PDF, nothing else. */
export const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;
