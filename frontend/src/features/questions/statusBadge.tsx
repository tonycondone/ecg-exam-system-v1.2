import { Badge } from '@/components/Badge';
import type { QuestionStatus } from '@/types';

const toneByStatus: Record<QuestionStatus, 'gray' | 'yellow' | 'green' | 'red'> = {
  draft: 'gray',
  pending: 'yellow',
  approved: 'green',
  rejected: 'red',
};

export function QuestionStatusBadge({ status }: { status: QuestionStatus }) {
  return <Badge tone={toneByStatus[status]}>{status}</Badge>;
}
