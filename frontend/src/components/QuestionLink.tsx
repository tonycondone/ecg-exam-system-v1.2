import { Link } from 'react-router-dom';

/**
 * A question's text in a table, linking to the question. Shown on at most two
 * lines (the rest is cut with "…"); the full text is in the tooltip and on the
 * question's page.
 */
export function QuestionLink({ id, text }: { id: number; text: string | null | undefined }) {
  return (
    <Link to={`/questions/${id}`} title={text ?? undefined} className="line-clamp-2 text-brand-600 hover:underline">
      {text || '—'}
    </Link>
  );
}
