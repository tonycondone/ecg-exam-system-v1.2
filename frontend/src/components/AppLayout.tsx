import { Fragment, useCallback, useEffect, useState } from 'react';
import { setTheme as setUi5Theme } from '@ui5/webcomponents-base/dist/config/Theme.js';
import { useQuery } from '@tanstack/react-query';
import { Link, NavLink, Outlet, useLocation, useSearchParams } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { usePermissions } from '@/hooks/usePermissions';
import { Icon } from '@/components/Icon';
import type { IconName } from '@/components/Icon';
import { RANGES } from '@/api/admin';
import { getExamLab } from '@/api/quizzes';
import { initials, roleLabel } from '@/utils/people';
import logo from '@/assets/ecg-logo.png';

interface NavItem {
  to: string;
  label: string;
  icon: IconName;
  end?: boolean;
  show?: boolean;
  /** Shown under the item while you are in its section (path starts with `to`). */
  children?: SubNavItem[];
}

interface SubNavItem {
  to: string;
  label: string;
  end?: boolean;
  count?: number;
  /** A small heading shown above this item ("Tools"). */
  group?: string;
}

/** What pages rendered inside the layout can use (via useOutletContext). */
export interface LayoutContext {
  notify: (message: string) => void;
}

/**
 * The IT admin console: accounts and organisation only. IT admins manage
 * people and structure; they never see question content.
 */
const IT_ADMIN_NAV: NavItem[] = [
  { to: '/dashboard', label: 'Dashboard', icon: 'home', end: true },
  { to: '/users', label: 'Users', icon: 'users' },
  { to: '/directorates', label: 'Directorates', icon: 'doc' },
  { to: '/job-roles', label: 'Job roles', icon: 'case' },
  { to: '/activity', label: 'Activity log', icon: 'lines' },
  { to: '/sign-ins', label: 'Sign-in history', icon: 'clock' },
  { to: '/account', label: 'Account settings', icon: 'person' },
];

const readSetting = (key: string, fallback: string) => {
  try {
    return localStorage.getItem(key) ?? fallback;
  } catch {
    return fallback;
  }
};
const saveSetting = (key: string, value: string) => {
  try {
    localStorage.setItem(key, value);
  } catch {
    // Private window: keep the choice for this visit only.
  }
};
const onPhone = () => window.matchMedia('(max-width: 820px)').matches;

/**
 * Console shell: white sidebar with a solid blue bar on the current page,
 * a top line (menu, theme, activity, account), and a breadcrumb row. On
 * desktop the menu button collapses the sidebar to icons; on phones it
 * slides the sidebar in.
 */
export function AppLayout() {
  const { user, logout } = useAuth();
  const permissions = usePermissions();
  const location = useLocation();
  const [params, setParams] = useSearchParams();
  const isSuperadmin = user?.role === 'superadmin';

  const [mini, setMini] = useState(() => readSetting('sidebar', 'full') === 'mini');
  const [theme, setTheme] = useState(() => readSetting('theme', 'light'));
  const [open, setOpen] = useState(false);
  const [menuOpen, setMenuOpen] = useState(false);
  const [toast, setToast] = useState<string | null>(null);

  useEffect(() => saveSetting('sidebar', mini ? 'mini' : 'full'), [mini]);

  // Dark mode for every role. The console uses the theme tokens; the question
  // pages' light Tailwind colours are mapped to dark ones in ecg-theme.css,
  // and UI5 dialogs switch to SAP's own dark theme.
  const dark = theme === 'dark';
  useEffect(() => {
    document.documentElement.dataset.theme = dark ? 'dark' : 'light';
    void setUi5Theme(dark ? 'sap_horizon_dark' : 'sap_horizon');
    saveSetting('theme', theme);
  }, [dark, theme]);

  useEffect(() => {
    setOpen(false);
    setMenuOpen(false);
  }, [location.pathname]);

  useEffect(() => {
    if (!toast) return;
    const timer = setTimeout(() => setToast(null), 5000);
    return () => clearTimeout(timer);
  }, [toast]);

  const notify = useCallback((message: string) => setToast(message), []);

  // Invigilators: Exam lab and All quizzes, each with its own sub-pages and
  // live counts (refreshed with the lists, every 15 seconds).
  const invigilator = permissions.isInvigilator();
  const { data: lab } = useQuery({
    queryKey: ['exam-lab'],
    queryFn: getExamLab,
    enabled: invigilator,
    refetchInterval: 15_000,
  });
  const INVIGILATOR_NAV: NavItem[] = [
    {
      to: '/exam-lab',
      label: 'Exam lab',
      icon: 'clock',
      children: [
        { to: '/exam-lab/open', label: 'Open', count: lab?.counts.open },
        { to: '/exam-lab/upcoming', label: 'Upcoming', count: lab?.counts.scheduled },
        { to: '/exam-lab/completed', label: 'Completed', count: lab?.counts.closed_today },
        { to: '/exam-lab/attendance', label: 'Attendance sheets', group: 'Tools' },
        { to: '/exam-lab/reports', label: 'Session reports' },
        { to: '/exam-lab/display', label: 'Room display' },
      ],
    },
    {
      to: '/quizzes',
      label: 'All quizzes',
      icon: 'list',
      children: [
        { to: '/quizzes', label: 'All', end: true, count: lab?.counts.all },
        { to: '/quizzes/completed', label: 'Completed', count: lab?.counts.closed },
      ],
    },
  ];

  const nav: NavItem[] = isSuperadmin
    ? IT_ADMIN_NAV
    : invigilator
      ? INVIGILATOR_NAV
      : (
      [
        { to: '/dashboard', label: 'Dashboard', icon: 'home', end: true, show: !permissions.isInvigilator() },
        {
          to: '/questions',
          label: permissions.isExaminer() ? 'My questions' : 'Questions',
          icon: 'doc',
          end: true,
          show: permissions.canManageQuestions(),
        },
        { to: '/questions/new', label: 'New question', icon: 'plus', show: permissions.canManageQuestions() },
        { to: '/questions/import', label: 'Upload questions', icon: 'upload', show: permissions.canManageQuestions() },
        { to: '/approvals', label: 'Approvals', icon: 'check', show: permissions.canApprove() },
        { to: '/question-bank', label: 'Question bank', icon: 'list', show: permissions.canDrawSets() },
        { to: '/question-sets', label: 'Question sets', icon: 'case', show: permissions.canDrawSets() },
        { to: '/quizzes', label: 'Quizzes', icon: 'clock', show: permissions.canViewQuizzes() },
      ] satisfies NavItem[]
    ).filter((item) => item.show !== false);

  const section = nav
    .slice()
    .sort((a, b) => b.to.length - a.to.length)
    .find((item) => location.pathname.startsWith(item.to));
  const current = section?.label ?? 'Dashboard';
  const sub = section?.children
    ?.slice()
    .sort((a, b) => b.to.length - a.to.length)
    .find((child) => (child.end ? location.pathname === child.to : location.pathname.startsWith(child.to)));

  const onDashboard = location.pathname === '/dashboard';
  const days = RANGES.some((range) => range.days === Number(params.get('days')))
    ? Number(params.get('days'))
    : 7;

  const name = user?.name ?? '';
  const toggleTheme = () => setTheme(dark ? 'light' : 'dark');

  return (
    <div className={`app${mini ? ' mini' : ''}${open ? ' open' : ''}`}>
      <aside className="side" aria-label="Menu">
        <div className="side-logo">
          <img src={logo} alt="" />
          <b>Exam system</b>
        </div>
        <div className="side-hi">
          <i>{initials(name)}</i>
          <div>
            <small>Hello,</small>
            <b>{name}</b>
          </div>
        </div>
        <nav className="side-nav">
          {nav.map((item) => (
            <Fragment key={item.to}>
              <NavLink to={item.to} end={item.end} title={item.label}>
                <i>
                  <Icon name={item.icon} size={16} />
                </i>
                <span>{item.label}</span>
              </NavLink>
              {item.children && section === item && (
                <div className="side-sub">
                  {item.children.map((child) => (
                    <Fragment key={child.to}>
                      {child.group && <p className="side-group">{child.group}</p>}
                      <Link to={child.to} className={sub === child ? 'cur' : undefined} aria-current={sub === child ? 'page' : undefined}>
                        <span>{child.label}</span>
                        {child.count !== undefined && <em>{child.count}</em>}
                      </Link>
                    </Fragment>
                  ))}
                </div>
              )}
            </Fragment>
          ))}
          <button type="button" onClick={() => void logout()} title="Log out">
            <i>
              <Icon name="power" size={16} />
            </i>
            <span>Log out</span>
          </button>
        </nav>
      </aside>
      <div className="side-shade" onClick={() => setOpen(false)} />

      <div className="app-main">
        <header className="topline">
          <button
            type="button"
            className="burger"
            aria-label={onPhone() ? 'Open menu' : mini ? 'Expand menu' : 'Collapse menu'}
            aria-expanded={onPhone() ? open : !mini}
            onClick={() => (onPhone() ? setOpen(!open) : setMini(!mini))}
          >
            <Icon name="menu" size={18} />
          </button>
          <span className="bar-brand">
            <img src={logo} alt="" />
            Exam system
          </span>
          <button
            type="button"
            className="bar-i theme"
            onClick={toggleTheme}
            aria-label={dark ? 'Switch to light mode' : 'Switch to dark mode'}
          >
            <Icon name={dark ? 'sun' : 'moon'} size={20} />
          </button>
          {isSuperadmin && (
            <Link className="bar-i" to="/activity" aria-label="Activity log">
              <Icon name="bell" size={20} />
            </Link>
          )}
          <div className="bar-me">
            <button
              type="button"
              onClick={() => setMenuOpen(!menuOpen)}
              aria-expanded={menuOpen}
              aria-label="Your account"
            >
              <i>{initials(name)}</i>
              <Icon name="chev" size={14} />
            </button>
            {menuOpen && (
              <div className="bar-menu">
                <div>
                  <b>{name}</b>
                  <small>{user?.email}</small>
                  <small>{user ? roleLabel(user.role) : ''}</small>
                </div>
                {isSuperadmin && (
                  <Link to="/account">
                    <Icon name="person" size={16} /> Account settings
                  </Link>
                )}
                <button type="button" onClick={toggleTheme}>
                  <Icon name={dark ? 'sun' : 'moon'} size={16} /> {dark ? 'Light mode' : 'Dark mode'}
                </button>
                <button type="button" onClick={() => void logout()}>
                  <Icon name="power" size={16} /> Log out
                </button>
              </div>
            )}
          </div>
        </header>

        <div className="crumbs">
          <Icon name="home" size={18} />
          <Link to="/dashboard">Home</Link>
          <Icon name="right" size={14} />
          {sub ? (
            <>
              <Link to={section?.to ?? '/'}>{current}</Link>
              <Icon name="right" size={14} />
              <span>{sub.label}</span>
            </>
          ) : (
            <span>{current}</span>
          )}
          {isSuperadmin && onDashboard && (
            <div className="range" role="group" aria-label="Chart period">
              {RANGES.map((range) => (
                <button
                  key={range.days}
                  type="button"
                  className={range.days === days ? 'on' : ''}
                  aria-pressed={range.days === days}
                  onClick={() => setParams(range.days === 7 ? {} : { days: String(range.days) })}
                >
                  {range.label}
                </button>
              ))}
            </div>
          )}
        </div>

        <main className="page">
          <Outlet context={{ notify } satisfies LayoutContext} />
        </main>
      </div>

      {toast && (
        <div className="toast" role="status">
          {toast}
        </div>
      )}
    </div>
  );
}

export default AppLayout;
