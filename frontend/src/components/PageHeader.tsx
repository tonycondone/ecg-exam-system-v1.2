import type { ReactNode } from 'react';
import { pageTitleClassName } from '@/utils/ui';

/** Standard "New X" header row: heading on the left, action on the right. */
export function PageHeader({ title, actions }: { title: string; actions?: ReactNode }) {
  return (
    <div className="mb-4 flex items-center justify-between">
      <h1 className={pageTitleClassName}>{title}</h1>
      {actions}
    </div>
  );
}
