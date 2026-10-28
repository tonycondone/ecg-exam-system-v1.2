import { QuestionLink } from '@/components/QuestionLink';
import type { TableColumn } from '@/components/Table';

/**
 * Shared by the tables that list questions (dashboard pipeline, Questions,
 * Approval queue): the question column is wide enough to read on a phone (the
 * table scrolls sideways for the rest), and short columns stay on one line
 * instead of wrapping word by word.
 */
export const oneLineClassName = 'whitespace-nowrap';

export function questionColumn<T extends { id: number; question_text?: string | null }>(): TableColumn<T> {
  return {
    key: 'question_text',
    header: 'Question',
    className: 'min-w-48 max-w-xl',
    render: (row) => <QuestionLink id={row.id} text={row.question_text} />,
  };
}
