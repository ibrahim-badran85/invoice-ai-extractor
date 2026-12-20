import { ExtractPage } from './pages/ExtractPage';

export function App() {
  return (
    <div className="app">
      <header className="topbar">
        <div className="brand">
          <span className="brand-mark">ie</span>
          <span>Invoice Extractor</span>
        </div>
        <nav className="nav">
          <span className="muted">PDF in, validated fields out</span>
        </nav>
      </header>

      <main className="content">
        <ExtractPage />
      </main>

      <footer className="footer">
        Laravel API and React page, same repository. See the README for the endpoint and the evaluation.
      </footer>
    </div>
  );
}
