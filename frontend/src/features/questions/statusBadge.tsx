import { Badge } from '@/components/Badge';
import type { QuestionStatus, UserStatus } from '@/types';

/**
 * Centralised status→tone mapping so pages stop re-deciding which colour a
 * status badge should be (previously scattered across 3+ pages).
 * Must mirror backend enums exactly (see backend/app/Enums/).
 */
const QUESTION_TONE: Record<QuestionStatus, 'gray' | 'yellow' | 'green' | 'red' | 'blue'> = {
  draft: 'gray',
  pending: 'yellow',
  approved: 'green',
  rejected: 'red',
  archived: 'blue',
};

const ACTIVE_INACTIVE_TONE: Record<UserStatus, 'green' | 'gray'> = {
  active: 'green',
  inactive: 'gray',
};

export function QuestionStatusBadge({ status }: { status: QuestionStatus }) {
  return <Badge tone={QUESTION_TONE[status]}>{status}</Badge>;
}

export function ActiveInactiveBadge({ status }: { status: UserStatus }) {
  return <Badge tone={ACTIVE_INACTIVE_TONE[status]}>{status}</Badge>;
}
