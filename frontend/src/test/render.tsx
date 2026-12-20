import type { ReactElement } from 'react';
import { render } from '@testing-library/react';

export function renderPage(ui: ReactElement) {
  return render(ui);
}
