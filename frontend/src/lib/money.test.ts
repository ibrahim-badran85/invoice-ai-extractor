import { describe, expect, it } from 'vitest';
import { formatCost, formatDate, formatLatency, formatMoney, formatTokens } from './money';

describe('formatMoney', () => {
  it('turns minor units into a currency string', () => {
    expect(formatMoney(588_300, 'USD')).toBe('$5,883.00');
    expect(formatMoney(0, 'USD')).toBe('$0.00');
  });

  it('falls back to the raw amount when the currency code is not usable', () => {
    expect(formatMoney(1234, 'X')).toBe('12.34 X');
  });
});

describe('formatDate', () => {
  it('shows a dash for a missing or unparseable timestamp', () => {
    expect(formatDate(null)).toBe('—');
    expect(formatDate(undefined)).toBe('—');
    expect(formatDate('not-a-date')).toBe('—');
  });

  it('formats an ISO timestamp', () => {
    expect(formatDate('2026-12-20T08:41:19+00:00')).toBe('20 Dec 2026');
  });
});

describe('formatCost', () => {
  it('keeps the precision a fraction of a cent needs', () => {
    expect(formatCost(0)).toBe('$0');
    expect(formatCost(0.000432)).toBe('$0.000432');
    expect(formatCost(0.0123)).toBe('$0.0123');
  });
});

describe('formatLatency', () => {
  it('switches to seconds past a thousand milliseconds', () => {
    expect(formatLatency(940)).toBe('940 ms');
    expect(formatLatency(1185)).toBe('1.19 s');
    expect(formatLatency(null)).toBe('—');
  });
});

describe('formatTokens', () => {
  it('shows both directions, and a dash when there were none', () => {
    expect(formatTokens(1840, 260)).toBe('1840 in / 260 out');
    expect(formatTokens(null, null)).toBe('—');
  });
});
