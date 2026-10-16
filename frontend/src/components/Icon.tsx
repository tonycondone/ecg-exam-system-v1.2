import type { ReactNode } from 'react';

/**
 * Line icon set from the ECG design system (20x20 grid, 1.6 stroke,
 * currentColor). Decorative: always pair with visible text or an aria-label.
 */
const paths = {
  chart: <path d="M3 17V10M8 17V4M13 17V8M18 17V12" />,
  users: (
    <>
      <circle cx="7" cy="6" r="3.2" />
      <path d="M1 17c0-3.3 2.7-5.5 6-5.5s6 2.2 6 5.5" />
      <circle cx="14.5" cy="6.5" r="2.4" />
      <path d="M15 11.6c2.4.3 4 2.1 4 4.9" />
    </>
  ),
  building: (
    <>
      <rect x="3" y="2" width="14" height="16" rx="1.5" />
      <path d="M7 6h2M11 6h2M7 10h2M11 10h2M8.5 18v-4h3v4" />
    </>
  ),
  case: (
    <>
      <rect x="2" y="6" width="16" height="11" rx="2" />
      <path d="M7 6V4.5A1.5 1.5 0 0 1 8.5 3h3A1.5 1.5 0 0 1 13 4.5V6M2 11h16" />
    </>
  ),
  list: (
    <>
      <rect x="3" y="2" width="14" height="16" rx="2" />
      <path d="M7 7h6M7 10.5h6M7 14h4" />
    </>
  ),
  clock: (
    <>
      <circle cx="10" cy="10" r="8" />
      <path d="M10 5.5V10l3 2" />
    </>
  ),
  person: (
    <>
      <circle cx="10" cy="6.5" r="3.5" />
      <path d="M3 18c0-3.9 3.1-6.5 7-6.5s7 2.6 7 6.5" />
    </>
  ),
  lock: (
    <>
      <rect x="4" y="9" width="12" height="9" rx="2" />
      <path d="M6.5 9V6.5a3.5 3.5 0 0 1 7 0V9" />
    </>
  ),
  back: <path d="M9 5l-5 5 5 5M4 10h12" />,
  plus: <path d="M10 4v12M4 10h12" />,
  dots: (
    <>
      <circle cx="4" cy="10" r="1.3" />
      <circle cx="10" cy="10" r="1.3" />
      <circle cx="16" cy="10" r="1.3" />
    </>
  ),
  eye: (
    <>
      <path d="M1.5 10s3-6 8.5-6 8.5 6 8.5 6-3 6-8.5 6-8.5-6-8.5-6Z" />
      <circle cx="10" cy="10" r="2.5" />
    </>
  ),
  eyeOff: (
    <>
      <path d="M1.5 10s3-6 8.5-6 8.5 6 8.5 6-3 6-8.5 6-8.5-6-8.5-6Z" />
      <circle cx="10" cy="10" r="2.5" />
      <path d="M3 3l14 14" />
    </>
  ),
  check: <path d="M4 10.5l4 4 8-9" />,
  x: <path d="M5 5l10 10M15 5L5 15" />,
  chev: <path d="M5 8l5 5 5-5" />,
  home: <path d="M3.5 9.5L10 4l6.5 5.5V16a1 1 0 0 1-1 1H12v-4.5H8V17H4.5a1 1 0 0 1-1-1Z" />,
  right: <path d="M8 5l5 5-5 5" />,
  menu: <path d="M4 6h12M4 10h12M4 14h12" />,
  warn: <path d="M10 3.5L17.5 16h-15ZM10 8.5V12M10 14v.2" />,
  power: <path d="M10 3v7M6 5.5a6 6 0 1 0 8 0" />,
  signin: <path d="M9 4H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h4M8 10h9M14 7l3 3-3 3" />,
  doc: (
    <>
      <rect x="4" y="3" width="12" height="14" rx="1.5" />
      <path d="M8 7h4M8 10.5h4M8 14h1" />
    </>
  ),
  lines: <path d="M4 5h12M4 10h12M4 15h8" />,
  bell: <path d="M5 14V9a5 5 0 0 1 10 0v5l1.5 2h-13zM8.5 18h3" />,
  moon: <path d="M16.5 12.5A7 7 0 0 1 7.5 3.5a7 7 0 1 0 9 9Z" />,
  sun: (
    <>
      <circle cx="10" cy="10" r="3.5" />
      <path d="M10 2v2M10 16v2M2 10h2M16 10h2M4.3 4.3l1.4 1.4M14.3 14.3l1.4 1.4M4.3 15.7l1.4-1.4M14.3 5.7l1.4-1.4" />
    </>
  ),
  mail: (
    <>
      <rect x="3" y="5" width="14" height="10" rx="1.5" />
      <path d="M3.5 6l6.5 5 6.5-5" />
    </>
  ),
  trash: <path d="M4 6h12M8 6V4h4v2M6 6l.7 10.5h6.6L14 6" />,
  edit: <path d="M4 16l.8-3.6L13 4.2l2.8 2.8-8.2 8.2ZM11.5 5.7l2.8 2.8" />,
  upload: <path d="M10 13V3.5M6 7l4-4 4 4M3.5 13v2.5a1 1 0 0 0 1 1h11a1 1 0 0 0 1-1V13" />,
  search: (
    <>
      <circle cx="9" cy="9" r="5.5" />
      <path d="M13 13l4 4" />
    </>
  ),
  key: (
    <>
      <circle cx="6.5" cy="13.5" r="3.5" />
      <path d="M9 11l7.5-7.5M14 6l2 2M12 8l1.5 1.5" />
    </>
  ),
} satisfies Record<string, ReactNode>;

export type IconName = keyof typeof paths;

export function Icon({ name, size = 20 }: { name: IconName; size?: number }) {
  return (
    <svg
      width={size}
      height={size}
      viewBox="0 0 20 20"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.6"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      {paths[name]}
    </svg>
  );
}

export default Icon;
