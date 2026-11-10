import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { inputClassName } from '@/utils/ui';

/** A page heading with a line under it and actions on the right. */
export function LabHeader({
  title,
  subtitle,
  actions,
}: {
  title: string;
  subtitle?: ReactNode;
  actions?: ReactNode;
}) {
  return (
    <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
      <div className="min-w-0">
        <h1 className="text-2xl font-bold text-gray-900">{title}</h1>
        {subtitle && <p className="mt-1 text-sm text-gray-500">{subtitle}</p>}
      </div>
      {actions && (
        <div className="flex max-w-full flex-wrap gap-2 [&_button]:whitespace-nowrap">
          {actions}
        </div>
      )}
    </div>
  );
}

/** The grey box of counts used on quiz pages. */
export function Stats({
  items,
}: {
  items: { label: string; value: ReactNode; of?: ReactNode; tone?: 'green' }[];
}) {
  return (
    <dl
      className="mb-4 grid grid-cols-2 gap-3 rounded-md bg-gray-50 p-3 text-sm sm:grid-cols-[repeat(var(--n),minmax(0,1fr))]"
      style={{ ['--n' as string]: items.length }}
    >
      {items.map((item) => (
        <div key={item.label}>
          <dt className="text-xs text-gray-500">{item.label}</dt>
          <dd
            className={`text-lg font-semibold ${item.tone === 'green' ? 'text-green-700' : 'text-gray-900'}`}
          >
            {item.value}
            {item.of !== undefined && (
              <span className="text-sm font-normal text-gray-500"> of {item.of}</span>
            )}
          </dd>
        </div>
      ))}
    </dl>
  );
}

/** Tabs that are links, in the style of the questions page. */
export function LinkTabs({ tabs }: { tabs: { to: string; label: string; active: boolean }[] }) {
  return (
    <div className="mb-4 flex gap-1 overflow-x-auto border-b border-gray-200">
      {tabs.map((tab) => (
        <Link
          key={tab.to}
          to={tab.to}
          aria-current={tab.active ? 'page' : undefined}
          className={`shrink-0 px-3 py-2 text-sm font-medium whitespace-nowrap hover:no-underline ${
            tab.active
              ? 'border-b-2 border-brand-600 text-brand-700'
              : 'text-gray-500 hover:text-gray-700'
          }`}
        >
          {tab.label}
        </Link>
      ))}
    </div>
  );
}

/** Search box (applies on Enter) followed by any number of selects, and a count on the right. */
export function ListFilters({
  search,
  onSearch,
  placeholder,
  count,
  children,
}: {
  search: string;
  onSearch: (value: string) => void;
  placeholder: string;
  count?: string;
  children?: ReactNode;
}) {
  return (
    <div className="mb-4 flex flex-wrap items-center gap-2">
      <input
        type="search"
        className={`w-full sm:w-64 ${inputClassName}`}
        placeholder={placeholder}
        aria-label={placeholder}
        defaultValue={search}
        onKeyDown={(event) => {
          if (event.key === 'Enter') onSearch(event.currentTarget.value.trim());
        }}
        onChange={(event) => {
          if (event.target.value === '') onSearch('');
        }}
      />
      {children}
      {count && <span className="ml-auto text-xs text-gray-500">{count}</span>}
    </div>
  );
}

/** A count of numbers, with "of N" in grey so the main number reads first. */
export const OfTotal = ({ value, total }: { value: number; total: number }) => (
  <span className="whitespace-nowrap">
    {value} <span className="text-gray-400">of {total}</span>
  </span>
);
