import type { ReactNode } from 'react';
import { pageTitleClassName } from '@/utils/ui';

/**
 * Standard "New X" header row: heading on the left, actions on the right.
 * On a narrow screen the actions move below the heading (and wrap onto more
 * rows if needed) instead of squeezing their labels onto two lines.
 */
export function PageHeader({ title, actions }: { title: string; actions?: ReactNode }) {
  return (
    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
      <h1 className={pageTitleClassName}>{title}</h1>
      {actions && (
        <div className="flex max-w-full flex-wrap gap-2 [&_button]:whitespace-nowrap [&>div]:flex-wrap">{actions}</div>
      )}
    </div>
  );
}
