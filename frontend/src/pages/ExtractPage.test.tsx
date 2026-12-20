import { beforeEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ExtractPage } from './ExtractPage';
import { renderPage } from '../test/render';
import { extraction, repaired } from '../test/fixtures';
import { ApiError, api } from '../api/client';

vi.mock('../api/client', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../api/client')>();

  return { ...actual, api: { extract: vi.fn() } };
});

const fakeApi = api as unknown as { extract: ReturnType<typeof vi.fn> };

const pdf = new File(['%PDF-1.4'], 'INV-2026-0031.pdf', { type: 'application/pdf' });

async function chooseAndSubmit() {
  await userEvent.upload(screen.getByLabelText(/choose a pdf invoice/i, { selector: 'input' }), pdf);
  await userEvent.click(screen.getByRole('button', { name: /extract fields/i }));
}

describe('ExtractPage', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    fakeApi.extract.mockResolvedValue(extraction);
  });

  it('shows the file it is about to send', async () => {
    renderPage(<ExtractPage />);

    await userEvent.upload(screen.getByLabelText(/choose a pdf invoice/i, { selector: 'input' }), pdf);

    expect(screen.getByText('INV-2026-0031.pdf')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /extract fields/i })).toBeEnabled();
  });

  it('renders the extracted fields, the totals and what the run cost', async () => {
    renderPage(<ExtractPage />);

    await chooseAndSubmit();

    expect(await screen.findByText('INV-2026-0031')).toBeInTheDocument();
    expect(screen.getByText('Cedar & Co')).toBeInTheDocument();
    expect(screen.getByText('API integration package')).toBeInTheDocument();
    expect(screen.getByText('$5,883.00')).toBeInTheDocument();
    expect(screen.getByText('20 Dec 2026')).toBeInTheDocument();
    expect(screen.getByText('openai / gpt-4o-mini')).toBeInTheDocument();
    expect(screen.getByText('$0.000432')).toBeInTheDocument();
    expect(screen.getByText('extracted', { selector: 'span.badge' })).toBeInTheDocument();
  });

  it('says so when the answer needed a repair', async () => {
    fakeApi.extract.mockResolvedValue(repaired);
    renderPage(<ExtractPage />);

    await chooseAndSubmit();

    expect(await screen.findByText('repaired', { selector: 'span.badge' })).toBeInTheDocument();
    expect(screen.getByText('The first answer failed validation; one repair attempt was made.')).toBeInTheDocument();
    const attempts = within(screen.getByText('Attempts').closest('div') as HTMLElement);
    expect(attempts.getByText('2')).toBeInTheDocument();
  });

  it('shows the validation sentences when the service refuses the document', async () => {
    fakeApi.extract.mockRejectedValue(
      new ApiError(422, 'No valid invoice data could be extracted from this document.', 'extraction_failed', [
        'subtotalCents must equal the sum of the line totals',
      ]),
    );
    renderPage(<ExtractPage />);

    await chooseAndSubmit();

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'No valid invoice data could be extracted from this document.',
    );
    expect(screen.getByText('subtotalCents must equal the sum of the line totals')).toBeInTheDocument();
  });

  it('refuses a file that is not a PDF without calling the API', async () => {
    renderPage(<ExtractPage />);

    await userEvent.upload(
      screen.getByLabelText(/choose a pdf invoice/i, { selector: 'input' }),
      new File(['hello'], 'notes.txt', { type: 'text/plain' }),
      { applyAccept: false },
    );

    expect(await screen.findByRole('alert')).toHaveTextContent('The document must be a PDF.');
    expect(fakeApi.extract).not.toHaveBeenCalled();
  });

  it('keeps the button disabled until a file is chosen', async () => {
    renderPage(<ExtractPage />);

    expect(screen.getByRole('button', { name: /extract fields/i })).toBeDisabled();

    await userEvent.upload(screen.getByLabelText(/choose a pdf invoice/i, { selector: 'input' }), pdf);

    await waitFor(() => expect(screen.getByRole('button', { name: /extract fields/i })).toBeEnabled());
  });
});
