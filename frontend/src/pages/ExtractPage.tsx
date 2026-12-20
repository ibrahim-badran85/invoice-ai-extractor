import { useRef, useState } from 'react';
import { api, ApiError } from '../api/client';
import { MAX_UPLOAD_BYTES, type Extraction } from '../api/types';
import { ErrorBanner } from '../components/ErrorBanner';
import { StatusBadge } from '../components/StatusBadge';
import { formatCost, formatDate, formatLatency, formatMoney, formatTokens } from '../lib/money';
import { extractionTone, sourceLabel } from '../lib/status';

export function ExtractPage() {
  const input = useRef<HTMLInputElement>(null);
  const [file, setFile] = useState<File | null>(null);
  const [result, setResult] = useState<Extraction | null>(null);
  const [error, setError] = useState<unknown>(null);
  const [busy, setBusy] = useState(false);

  function choose(next: File | null) {
    setError(null);
    setResult(null);

    if (next === null) {
      setFile(null);
      return;
    }

    // The server validates this too; catching it here saves a pointless upload.
    if (next.type !== 'application/pdf' && !next.name.toLowerCase().endsWith('.pdf')) {
      setFile(null);
      setError(new Error('The document must be a PDF.'));
      return;
    }

    if (next.size > MAX_UPLOAD_BYTES) {
      setFile(null);
      setError(new Error('The document must be smaller than 10 MB.'));
      return;
    }

    setFile(next);
  }

  async function submit(event: React.FormEvent) {
    event.preventDefault();

    if (file === null || busy) {
      return;
    }

    setBusy(true);
    setError(null);

    try {
      setResult(await api.extract(file));
    } catch (caught) {
      setResult(null);
      setError(caught);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section>
      <div className="page-head">
        <div>
          <h1>Read an invoice PDF</h1>
          <p className="muted">
            Upload a supplier invoice. The service returns the fields it could validate against the document, the
            status of the answer, and what the run cost.
          </p>
        </div>
      </div>

      <form className="card" onSubmit={submit}>
        <div className="dropzone">
          <input
            ref={input}
            id="document"
            className="visually-hidden"
            type="file"
            accept="application/pdf,.pdf"
            onChange={(event) => choose(event.target.files?.[0] ?? null)}
          />
          <label className="dropzone-title" htmlFor="document">
            {file === null ? 'Choose a PDF invoice' : file.name}
          </label>
          <p className="muted">
            {file === null ? 'PDF only, up to 10 MB.' : `${(file.size / 1024).toFixed(0)} KB ready to send.`}
          </p>
          <div className="actions">
            <button type="button" className="button" onClick={() => input.current?.click()}>
              {file === null ? 'Choose file' : 'Choose another'}
            </button>
            <button type="submit" className="button button-primary" disabled={file === null || busy}>
              {busy ? 'Reading…' : 'Extract fields'}
            </button>
          </div>
        </div>
      </form>

      <ErrorBanner error={error} details={error instanceof ApiError ? error.details : []} />

      {result === null && error === null && <WhatYouGetBack />}
      {result !== null && <Result result={result} />}
    </section>
  );
}

function WhatYouGetBack() {
  return (
    <div className="card">
      <h2>What comes back</h2>
      <ul className="notes">
        <li>
          The fields the service could validate against the document: supplier, invoice number, dates, currency, line
          items, tax and total.
        </li>
        <li>
          An honest status: <strong>extracted</strong> when the first answer passed, <strong>repaired</strong> when it
          needed a second attempt, <strong>fallback</strong> when the rule-based parser answered instead.
        </li>
        <li>What the run cost and how long it took, so the price of each document is a number, not a guess.</li>
      </ul>
    </div>
  );
}

function Result({ result }: { result: Extraction }) {
  const fields = result.fields;

  return (
    <>
      <div className="card">
        <div className="result-head">
          <h2>
            {fields?.invoiceNumber ?? 'No invoice number'}{' '}
            <StatusBadge label={result.status} tone={extractionTone(result.status)} />
          </h2>
          <span className="muted">
            {sourceLabel(result.source)} · run #{result.run_id ?? '—'}
          </span>
        </div>

        {fields === null ? (
          <p className="muted">The service did not return fields for this document.</p>
        ) : (
          <>
            <dl className="facts">
              <div>
                <dt>Supplier</dt>
                <dd>{fields.supplier}</dd>
              </div>
              <div>
                <dt>Issued</dt>
                <dd>{formatDate(fields.issuedAt)}</dd>
              </div>
              <div>
                <dt>Due</dt>
                <dd>{formatDate(fields.dueAt)}</dd>
              </div>
              <div>
                <dt>Currency</dt>
                <dd>{fields.currency}</dd>
              </div>
            </dl>

            <table className="table table-compact">
              <thead>
                <tr>
                  <th>Description</th>
                  <th className="align-right">Qty</th>
                  <th className="align-right">Unit price</th>
                  <th className="align-right">Amount</th>
                </tr>
              </thead>
              <tbody>
                {fields.lineItems.map((item, index) => (
                  <tr key={`${item.description}-${index}`}>
                    <td>{item.description}</td>
                    <td className="align-right">{item.quantity}</td>
                    <td className="align-right">{formatMoney(item.unitPriceCents, fields.currency)}</td>
                    <td className="align-right">{formatMoney(item.amountCents, fields.currency)}</td>
                  </tr>
                ))}
              </tbody>
            </table>

            <dl className="totals">
              <div>
                <dt>Subtotal</dt>
                <dd>{formatMoney(fields.subtotalCents, fields.currency)}</dd>
              </div>
              <div>
                <dt>Tax</dt>
                <dd>{formatMoney(fields.taxCents, fields.currency)}</dd>
              </div>
              <div className="totals-total">
                <dt>Total</dt>
                <dd>{formatMoney(fields.totalCents, fields.currency)}</dd>
              </div>
            </dl>
          </>
        )}
      </div>

      <div className="grid">
        <div className="card">
          <h2>What it cost</h2>
          <dl className="facts">
            <div>
              <dt>Provider</dt>
              <dd>
                {result.meta.provider} / {result.meta.model}
              </dd>
            </div>
            <div>
              <dt>Attempts</dt>
              <dd>{result.meta.attempts}</dd>
            </div>
            <div>
              <dt>Tokens</dt>
              <dd>{formatTokens(result.meta.prompt_tokens, result.meta.completion_tokens)}</dd>
            </div>
            <div>
              <dt>Cost</dt>
              <dd>{formatCost(result.meta.cost_usd)}</dd>
            </div>
            <div>
              <dt>Latency</dt>
              <dd>{formatLatency(result.meta.latency_ms)}</dd>
            </div>
          </dl>
        </div>

        <div className="card">
          <h2>Notes from validation</h2>
          {result.warnings.length === 0 && result.errors.length === 0 ? (
            <p className="muted">Nothing to report: every check passed on the first answer.</p>
          ) : (
            <ul className="notes">
              {result.warnings.map((warning) => (
                <li key={warning}>{warning}</li>
              ))}
              {result.errors.map((item) => (
                <li key={item} className="note-error">
                  {item}
                </li>
              ))}
            </ul>
          )}
        </div>
      </div>

      <details className="card raw">
        <summary>Raw JSON</summary>
        <pre>{JSON.stringify(result, null, 2)}</pre>
      </details>
    </>
  );
}
