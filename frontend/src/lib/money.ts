/**
 * The API sends money as integer minor units plus a currency, so the exact
 * value survives the wire. This is the only place a Number appears, and only to
 * format for display.
 */
export function formatMoney(cents: number, currency: string): string {
  const value = cents / 100;

  try {
    return new Intl.NumberFormat('en-US', { style: 'currency', currency }).format(value);
  } catch {
    return `${value.toFixed(2)} ${currency}`;
  }
}

export function formatDate(value: string | null | undefined): string {
  if (value === null || value === undefined || value === '') {
    return '—';
  }

  const date = new Date(value);

  if (Number.isNaN(date.getTime())) {
    return '—';
  }

  return new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium' }).format(date);
}

/** Costs are fractions of a cent, so they need more precision than money. */
export function formatCost(usd: number): string {
  if (usd === 0) {
    return '$0';
  }

  return `$${usd.toFixed(usd < 0.01 ? 6 : 4)}`;
}

export function formatLatency(milliseconds: number | null): string {
  if (milliseconds === null) {
    return '—';
  }

  return milliseconds < 1000 ? `${milliseconds} ms` : `${(milliseconds / 1000).toFixed(2)} s`;
}

export function formatTokens(prompt: number | null, completion: number | null): string {
  if (prompt === null && completion === null) {
    return '—';
  }

  return `${prompt ?? 0} in / ${completion ?? 0} out`;
}
