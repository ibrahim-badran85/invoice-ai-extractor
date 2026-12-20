/**
 * Shows the server's own message and the sentences the validator returned, so a
 * refusal reads like "Line 2 amount does not match quantity times unit price"
 * rather than "Something went wrong".
 */
export function ErrorBanner({ error, details = [] }: { error: unknown; details?: string[] }) {
  if (error === null || error === undefined) {
    return null;
  }

  const message = error instanceof Error ? error.message : 'Something went wrong.';

  return (
    <div className="banner banner-error" role="alert">
      <div>
        <strong>{message}</strong>
        {details.length > 0 && (
          <ul>
            {details.map((detail) => (
              <li key={detail}>{detail}</li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}
