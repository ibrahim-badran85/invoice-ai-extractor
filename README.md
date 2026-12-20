# Invoice AI Extractor

A Laravel 12 service that takes an uploaded invoice PDF and returns structured, validated data: supplier, invoice number, dates, currency, line items, tax and total. An LLM does the reading; the service decides whether to trust the answer.

The interesting part is not the model call. It is what happens around it: a strict schema the answer has to satisfy, one repair attempt with the validation errors fed back, a rule-based parser as a floor when the model cannot be trusted, a per-document cost ceiling that stops spending before it happens, and an evaluation set with a command that prints field-level accuracy instead of adjectives.

![ci](https://github.com/ibrahim-badran85/invoice-ai-extractor/actions/workflows/ci.yml/badge.svg)

## What it does

- `POST /api/extract` with a PDF, and get back validated JSON plus the run's metadata: provider, model, attempts, tokens, cost, latency.
- The model is asked for a JSON object that matches a schema, and the answer is checked twice: structurally against the schema, and arithmetically against the invoice itself (line amounts must equal quantity times unit price, the subtotal must be the sum of the lines, the total must be subtotal plus tax).
- A failing answer gets exactly one repair attempt, with the specific validation errors in the prompt.
- If the repair fails, or the provider is down, the rule-based parser reads the same text. Its output is validated the same way. If that fails too, the caller gets a 422 with the errors, never a half-filled invoice.
- Every run is stored with its token counts, cost, latency and status, so cost and quality are measurable rather than anecdotal.
- `php artisan eval:run` scores the pipeline against twelve sample invoices and prints per-field accuracy.

## Stack

| Piece | Choice |
| --- | --- |
| Framework | Laravel 12, PHP 8.3, REST only |
| PDF text | smalot/pdfparser, no external binaries |
| LLM | OpenAI Chat Completions with structured outputs, behind an `LlmProvider` interface |
| Database | MySQL 8.4 in compose, in-memory SQLite in tests |
| Tests | PHPUnit 11, 27 tests, 83 assertions |
| Runtime | Docker image with `php artisan serve` on port 8080 |

## Run it

```bash
docker compose up --build
```

Then:

```bash
curl -s -X POST http://localhost:8080/api/extract \
  -H 'Accept: application/json' \
  -F 'document=@eval/invoices/INV-2026-0031.pdf;type=application/pdf'
```

The default provider is `fake`: it answers from the fixtures in `eval/fixtures`, so the whole pipeline runs with no API key and no network. To use a real model, set `LLM_PROVIDER=openai` and `OPENAI_API_KEY` in the environment.

Without Docker:

```bash
composer install
cp .env.example .env          # point DB_* at your MySQL
php artisan key:generate
php artisan migrate
php artisan serve --port=8080
```

The sample PDFs are generated, not collected: `php tools/make-samples.php` rebuilds `eval/invoices`, `eval/expected` and `eval/fixtures` from the data in that script. Every supplier, address and amount in them is invented.

## API

| Method | Path | What it does |
| --- | --- | --- |
| `POST` | `/api/extract` | Multipart upload, field name `document`, PDF up to 10 MB. Rate limited per IP |
| `GET` | `/api/extractions/{id}` | The stored run: status, source, tokens, cost, latency |
| `GET` | `/up` | Health check |

A successful extraction, with the fixture provider:

```json
{
  "data": {
    "run_id": 1,
    "status": "extracted",
    "source": "llm",
    "fields": {
      "supplier": "Northwind Trading FZE",
      "invoiceNumber": "INV-2026-0031",
      "issuedAt": "2026-11-04",
      "dueAt": "2026-12-04",
      "currency": "USD",
      "subtotalCents": 530000,
      "taxCents": 58300,
      "totalCents": 588300,
      "lineItems": [
        { "description": "API integration package", "quantity": 2, "unitPriceCents": 250000, "amountCents": 500000 },
        { "description": "Developer training workshop", "quantity": 1, "unitPriceCents": 30000, "amountCents": 30000 }
      ]
    },
    "warnings": [],
    "errors": [],
    "meta": {
      "provider": "fake",
      "model": "fixture-model",
      "attempts": 1,
      "prompt_tokens": 940,
      "completion_tokens": 180,
      "cost_usd": 0.000249,
      "latency_ms": 940
    }
  }
}
```

A document the fixture provider does not know, so the rule-based parser takes over:

```json
{
  "data": {
    "status": "fallback",
    "source": "rules",
    "warnings": [
      "provider unavailable: no fixture for invoice INV-2026-0099",
      "the model did not produce a valid answer, so the rule-based parser was used"
    ],
    "fields": { "supplier": "Cedar & Co", "invoiceNumber": "INV-2026-0099", "totalCents": 199800, "...": "..." },
    "meta": { "provider": "fake", "attempts": 0, "cost_usd": 0 }
  }
}
```

Failure modes are explicit: `422 invalid_document`, `422 no_text_layer`, `422 cost_ceiling_exceeded`, `422 extraction_failed` (with per-field errors), `429` from the rate limiter, and `422` validation for a non-PDF upload.

## How a request flows

1. **Upload validation.** A form request enforces a PDF, under the configured size limit.
2. **Text extraction.** smalot/pdfparser reads the text layer. A scan with no text layer stops here with `no_text_layer`: OCR is a different problem and pretending otherwise would produce confident nonsense.
3. **Budget check.** Before any call, the worst-case cost is computed from the estimated prompt tokens plus the whole output budget, and compared with `LLM_MAX_COST_PER_DOCUMENT_MICROS`. Over the ceiling, the request stops with `cost_ceiling_exceeded` and the provider is never called.
4. **First attempt.** The prompt carries the schema and the document text. The answer must parse as JSON and pass `InvoiceValidator`.
5. **Repair attempt.** On failure, one more call goes out with the validation errors and the rejected answer in the prompt. The same budget check runs first, so a retry cannot quietly double the spend.
6. **Fallback.** If the model is unavailable or still wrong, `RuleBasedParser` reads the text with regular expressions, and its output goes through the same validator. Rules that guess wrong fail validation; they do not get to return plausible garbage.
7. **Record and respond.** The run is stored, logged as structured JSON with tokens, cost and latency, and returned with its status: `extracted`, `repaired`, `fallback` or `failed`.

## Cost control

Prices live in config as integer micro-dollars per million tokens (`LLM_PRICE_INPUT_MICROS_PER_MTOK`, `LLM_PRICE_OUTPUT_MICROS_PER_MTOK`). Cost arithmetic is integer-only, so a thousand documents add up exactly and a ceiling comparison is not a floating-point guess.

The ceiling is a worst-case check, not an after-the-fact report: the service refuses to start a call whose full output budget could break the limit, and refuses a repair attempt that could not fit under what is left. At the configured prices a document costs about **$0.00031** with 940 prompt tokens and 180 completion tokens, which is what the evaluation run reports as the average.

## Evaluation

Twelve synthetic invoices in five layouts: labelled lines, a bordered table, a labels variant ("Bill from", "Invoice #", "Amount due"), an inline variant (`2 x Item @ 2,500.00 = 5,000.00`), and a variant whose item rows wrap across two lines. Expected output for each is in `eval/expected`.

```bash
php artisan eval:run --provider=rules    # the fallback parser alone
php artisan eval:run --provider=fake     # the whole pipeline, scripted model answers
php artisan eval:run --provider=openai   # the real model, needs a key
```

`--provider=rules`, the rule-based parser alone:

```
Exact documents: 9/12 (75.0%)
field accuracy: supplier 75%, invoiceNumber 75%, issuedAt 75%, dueAt 75%, currency 75%,
                subtotal 75%, tax 75%, total 75%, line items 73.1%
```

`--provider=fake`, the full pipeline against the scripted answers in `eval/fixtures`:

```
Exact documents: 12/12 (100.0%)
field accuracy: every field 100%, line items 100%
Status: extracted=9, repaired=2, fallback=1
Average cost per document: $0.000311, average latency: 1185 ms
```

**What those numbers are, and are not.** The fixture provider replays answers written into `eval/fixtures` by `tools/make-samples.php`: nine are correct on the first attempt, two carry a deliberate defect (a date in the wrong format, a total that disagrees with the lines), and one gets two unusable answers so the rule-based parser has to rescue it. So the 100% measures the pipeline, not a model: it shows that the two defective answers were repaired and the one hopeless document fell back cleanly. It is not a claim about how often GPT-4o-mini reads an invoice correctly. For that number, run `--provider=openai` with a key; the command prints the same table.

The honest read of the 75% baseline is that the sample set is clean: it is rendered text, not scans, and the rule-based parser does well on clean text. Real invoices, with skewed scans, multiple languages and merged cells, are where a model earns its cost. The evaluation set should grow to cover that before anyone quotes a number from it.

## Decisions and tradeoffs

**The LLM is an interface, not a dependency.** `LlmProvider` has three implementations: OpenAI for real work, a fixture provider for running the whole pipeline without a key, and a scripted fake for tests. Nothing above the interface knows which one is in play, so the test suite never opens a socket and the retry, repair and fallback paths are tested deterministically.

**Validation is arithmetic, not vibes.** A JSON schema checks shape; `InvoiceValidator` checks meaning. The model cannot return a total that disagrees with its own line items, because that is exactly the kind of plausible-looking wrong answer that costs a finance team an afternoon.

**One repair attempt, then the floor.** Two attempts is a deliberate limit: a second failure is evidence the model is not going to get there, and each extra attempt costs money and latency. The fallback exists so a bad day at the provider is a degraded result rather than an outage.

**The fallback is validated too.** Returning the rule parser's best guess unchecked would be worse than failing: it looks like data. If the rules cannot produce a consistent invoice, the caller gets a 422.

**Cost ceiling before the call.** The check uses the worst case, so it can only be conservative. It is enforced per document across both attempts, not per attempt, so a retry cannot double the budget.

**Integer money everywhere.** Amounts arrive as minor units and stay that way; formatting to a decimal string happens at the edge. Costs are micro-dollars, for the same reason.

**No queue in this slice.** Extraction is synchronous so the API is easy to reason about and to demo. A real deployment would put the call on a queue, because a 30-second model call should not hold an HTTP request; the `ExtractionRun` table already has everything needed to poll a job's status.

**No authentication.** The endpoint is open, which is fine for a demo and not fine in production. An API key or per-tenant token is the first item below.

**Rate limiting and timeouts.** The route is throttled per IP, and the HTTP client has a timeout plus two retries on connection errors and 5xx. A provider outage turns into fallback, not into a hung request.

## Tests

```bash
composer test
```

```
  PASS  Tests\Feature\ExtractionTest
  ✓ it extracts fields from a valid model answer
  ✓ it retries once with the validation errors when the answer is not json
  ✓ it feeds arithmetic errors back before giving up on the model
  ✓ it falls back to the rule parser when both answers are invalid
  ✓ it falls back when the provider is down
  ✓ it returns 422 when neither the model nor the rules produce valid data
  ✓ it refuses to spend more than the per document ceiling
  ✓ it rejects a document without a text layer
  ✓ it rejects a non pdf upload
  ✓ it rate limits extraction requests
  ✓ the evaluation command reports accuracy
  PASS  Tests\Unit\CostCalculatorTest
  PASS  Tests\Unit\InvoiceValidatorTest
  PASS  Tests\Unit\PromptBuilderTest
  PASS  Tests\Unit\RuleBasedParserTest

  Tests:    27 passed (83 assertions)
  Duration: 0.36s
```

The feature tests go through the HTTP layer with `RefreshDatabase` and a real PDF from the sample set, so routing, upload handling, the extractor, the validator, the fallback and the run record are all exercised together. The cost-ceiling test asserts the provider was never called, which is the part that actually matters.

## Layout

```
app/
  Ai/                     provider contract, OpenAI and fixture providers, prompt, cost, schema
  Extraction/             the use case, validator, rule-based parser, PDF text, DTOs
  Http/                   request, controller, resource
  Console/Commands/       eval:run
  Models/ExtractionRun.php
eval/
  invoices/  expected/  fixtures/
tools/make-samples.php    rebuilds the evaluation set
tests/Feature  tests/Unit
```

## What I would do next

1. **Authenticate the endpoint** and add per-tenant rate limits, so one client cannot spend another's budget.
2. **Queue the extraction**, return `202` with a run id, and let the client poll. The run table is already the source of truth for that.
3. **OCR for scans.** The `no_text_layer` case is a real share of invoices; Tesseract or a document-AI provider would sit behind the same `PdfTextExtractor` interface.
4. **Grow the evaluation set** to fifty documents including scans, Arabic and French invoices, and deliberately awful layouts, then track accuracy per layout instead of one overall number.
5. **A confidence signal.** Right now the result is valid or not. A field-level confidence from the model, checked against the validator's arithmetic, would let a review queue prioritise the risky documents.
6. **Record real model output** into `eval/fixtures` from a live run, so the fixture provider reflects what the model actually says rather than what the generator imagines.
7. **A review UI and a corrections table**, so a human's fix becomes training data and an evaluation case.
8. **Prompt versioning.** The prompt is code today; it should be versioned and stored with each run, so a change in accuracy can be attributed.
9. **Structured extraction for more document types** with the same pipeline: credit notes, purchase orders, receipts.

## License

MIT.
