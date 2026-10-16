import { useEffect, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useOutletContext, useSearchParams } from 'react-router-dom';
import { fetchAdminDashboard, RANGES } from '@/api/admin';
import type { ActivityEntry, AdminDashboard } from '@/api/admin';
import { unlockUser } from '@/api/users';
import { Icon } from '@/components/Icon';
import type { LayoutContext } from '@/components/AppLayout';
import { roleLabel } from '@/utils/people';
import { shortStamp } from '@/utils/dates';
import type { ApiError } from '@/types';

// The tag on each activity row: short label, colour, and a few words beside it.
const KIND: Record<string, [string, '' | 'warn' | 'bad', string]> = {
  'user.created': ['Created', '', 'Account created'],
  'user.updated': ['Updated', '', 'Details updated'],
  'user.deleted': ['Deleted', 'bad', 'Account deleted'],
  'user.unlocked': ['Unlocked', '', 'Unlocked'],
  'user.password_reset': ['Password', 'warn', 'Temporary password'],
  'user.two_factor_reset': ['Reset', 'warn', 'Authenticator reset'],
  'auth.account.locked': ['Locked', 'bad', 'Locked out'],
  'auth.two_factor.enabled': ['Linked', '', 'Authenticator linked'],
  'auth.password_changed': ['Password', '', 'Chose own password'],
};

const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;
const average = (values: number[]) =>
  values.length ? Math.round(values.reduce((a, b) => a + b, 0) / values.length) : 0;

/** Sign-ins as a line, failed attempts as bars underneath, on one row of days. */
function SignInChart({ series }: { series: AdminDashboard['series'] }) {
  const [narrow, setNarrow] = useState(() => window.matchMedia('(max-width: 820px)').matches);
  useEffect(() => {
    const query = window.matchMedia('(max-width: 820px)');
    const onChange = () => setNarrow(query.matches);
    query.addEventListener('change', onChange);
    return () => query.removeEventListener('change', onChange);
  }, []);

  const W = narrow ? 350 : 640;
  const left = 22;
  const right = W - 22;
  const top = 26;
  const base = 132;
  const barBase = 186;
  const barMax = 34;
  const n = series.length;
  const max = Math.max(...series.map((p) => p.sign_ins), 1);
  const maxFailed = Math.max(...series.map((p) => p.failed), 1);
  const x = (i: number) => (n === 1 ? (left + right) / 2 : left + (i * (right - left)) / (n - 1));
  const y = (v: number) => base - (v / max) * (base - top);

  let path = '';
  series.forEach((p, i) => {
    if (i === 0) {
      path = `M${x(0)},${y(p.sign_ins)}`;
      return;
    }
    const mid = (x(i - 1) + x(i)) / 2;
    path += ` C${mid},${y(series[i - 1].sign_ins)} ${mid},${y(p.sign_ins)} ${x(i)},${y(p.sign_ins)}`;
  });

  const step = n <= 7 ? 1 : Math.ceil(n / (narrow ? 4 : 6));
  const marked = series.map((_, i) => (n - 1 - i) % step === 0);
  const bar = Math.max(3, Math.min(22, ((right - left) / n) * 0.45));
  const label = (iso: string) => {
    const day = new Date(`${iso}T00:00:00`);
    return n <= 7
      ? day.toLocaleDateString('en-GB', { weekday: 'short' })
      : day.toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
  };

  return (
    <svg
      className="signin-chart"
      viewBox={`0 0 ${W} 214`}
      role="img"
      aria-label={series
        .map((p) => `${label(p.date)}: ${p.sign_ins} signed in, ${p.failed} failed attempts`)
        .join('. ')}
    >
      {series.map((_, i) => marked[i] && <path key={`g${i}`} className="grid" d={`M${x(i)} 8V${barBase}`} />)}
      <path className="grid" d={`M${left - 10} ${barBase}H${right + 10}`} />
      {series.map(
        (p, i) =>
          p.failed > 0 && (
            <rect
              key={`b${i}`}
              className="wrong"
              x={x(i) - bar / 2}
              width={bar}
              y={barBase - (p.failed / maxFailed) * barMax}
              height={(p.failed / maxFailed) * barMax}
              rx="1.5"
            >
              <title>{`${label(p.date)}: ${p.failed} failed attempts`}</title>
            </rect>
          ),
      )}
      <path className="stroke" d={path} />
      {n <= 14 &&
        series.map((p, i) => (
          <circle key={`c${i}`} cx={x(i)} cy={y(p.sign_ins)} r="4.5">
            <title>{`${label(p.date)}: ${p.sign_ins} signed in`}</title>
          </circle>
        ))}
      {n <= 14 &&
        series.map((p, i) => (
          <text key={`v${i}`} className="val" x={x(i)} y={y(p.sign_ins) - 10} textAnchor="middle">
            {p.sign_ins}
          </text>
        ))}
      {series.map(
        (p, i) =>
          marked[i] && (
            <text key={`t${i}`} x={x(i)} y="206" textAnchor="middle">
              {label(p.date)}
            </text>
          ),
      )}
    </svg>
  );
}

/** A ring split into finished, in progress and not started. */
function Ring({ parts }: { parts: { value: number; tone: string }[] }) {
  const circumference = 2 * Math.PI * 14;
  const total = parts.reduce((sum, part) => sum + part.value, 0);
  let offset = 0;
  return (
    <svg className="ring" width="96" height="96" viewBox="0 0 36 36" aria-hidden="true">
      <circle className="none" cx="18" cy="18" r="14" />
      {total > 0 &&
        parts.map((part) => {
          const length = (part.value / total) * circumference;
          const arc = (
            <circle
              key={part.tone}
              className={part.tone}
              cx="18"
              cy="18"
              r="14"
              strokeDasharray={`${length} ${circumference}`}
              strokeDashoffset={-offset}
              transform="rotate(-90 18 18)"
            />
          );
          offset += length;
          return arc;
        })}
    </svg>
  );
}

export function AdminDashboardPage() {
  const [params] = useSearchParams();
  const { notify } = useOutletContext<LayoutContext>();
  const queryClient = useQueryClient();
  const days = RANGES.some((range) => range.days === Number(params.get('days')))
    ? Number(params.get('days'))
    : 7;

  const { data, error, isLoading } = useQuery({
    queryKey: ['admin', 'dashboard', days],
    queryFn: () => fetchAdminDashboard(days),
  });

  if (error) return <p className="notice">{(error as ApiError).message}</p>;
  if (isLoading || !data) return <p className="muted">Loading the dashboard...</p>;

  const { totals, sign_ins: signIns, series, setup } = data;
  const change = signIns.change_from_yesterday;
  const locked = new Set(data.locked_users);
  const offered = new Set<number>();

  const unlock = async (entry: ActivityEntry) => {
    if (!entry.subject) return;
    try {
      await unlockUser(entry.subject.id);
      notify(`${entry.subject.name} was unlocked.`);
      void queryClient.invalidateQueries({ queryKey: ['admin'] });
      void queryClient.invalidateQueries({ queryKey: ['users'] });
    } catch (err) {
      notify((err as ApiError).message);
    }
  };

  return (
    <div className="dashboard">
      <div className="tiles">
        <Link className="box tile" to="/users">
          <div>
            <Icon name="users" size={24} />
            <small>Users</small>
          </div>
          <strong>{totals.total}</strong>
        </Link>
        <Link className="box tile" to="/sign-ins">
          <div>
            <Icon name="signin" size={24} />
            <small>Signed in today</small>
          </div>
          <strong>{signIns.signed_in}</strong>
        </Link>
        <Link className="box tile" to="/users?status=pending">
          <div>
            <Icon name="mail" size={24} />
            <small>Pending setup</small>
          </div>
          <strong>{totals.pending}</strong>
        </Link>
        <Link className={`box tile${totals.locked > 0 ? ' bad' : ''}`} to="/users?status=locked">
          <div>
            <Icon name="lock" size={24} />
            <small>Locked out</small>
          </div>
          <strong>{totals.locked}</strong>
        </Link>
      </div>

      <section className="box">
        <div className="box-head">
          <h2>Sign-in activity</h2>
          <Link to="/sign-ins">Open sign-in history</Link>
        </div>
        <div className="signin">
          <div className="signin-facts">
            <div>
              <strong className="blue">
                {signIns.signed_in}
                <small> of {signIns.total}</small>
              </strong>
              <span>signed in today</span>
              <em className="note blue">
                {change === 0
                  ? 'Same as yesterday'
                  : `${Math.abs(change)} ${change > 0 ? 'more' : 'fewer'} than yesterday`}
              </em>
            </div>
            <div>
              <strong className="blue">{average(series.map((p) => p.sign_ins))}</strong>
              <span>sign-ins a day</span>
            </div>
            <div>
              <strong className="red">{average(series.map((p) => p.failed))}</strong>
              <span>failed attempts a day</span>
              <em className="note red">
                {totals.locked === 0
                  ? 'Nobody is locked out'
                  : `${plural(totals.locked, 'account', 'accounts')} locked out`}
              </em>
            </div>
          </div>
          <div className="signin-plot">
            <div className="signin-key">
              <span>
                <i className="k-line" />
                Signed in
              </span>
              <span>
                <i className="k-bar" />
                Failed attempts
              </span>
            </div>
            <SignInChart series={series} />
          </div>
        </div>
      </section>

      <div className="lower">
        <section className="box">
          <div className="box-head">
            <h2>Activity</h2>
            <Link to="/activity">Open activity log</Link>
          </div>
          {data.recent_activity.length === 0 ? (
            <p className="empty" style={{ margin: 20 }}>
              Nothing has happened yet. Activity appears here once you create your first user.
            </p>
          ) : (
            data.recent_activity.map((entry) => {
              const [tag, tone, words] = KIND[entry.action] ?? ['Update', '', entry.description];
              const id = entry.subject?.id;
              const canUnlock = id !== undefined && locked.has(id) && !offered.has(id);
              if (canUnlock) offered.add(id);
              return (
                <div className="act" key={entry.id}>
                  <div className="act-when">
                    <b>{shortStamp(entry.created_at)}</b>
                    <span className={tone}>{tag}</span>
                  </div>
                  <div className="act-who">
                    <b>{entry.subject?.name ?? entry.description}</b>
                    <small>
                      {entry.subject
                        ? [roleLabel(entry.subject.role), entry.subject.directorate].filter(Boolean).join(', ')
                        : `By ${entry.actor?.name ?? 'the system'}`}
                    </small>
                  </div>
                  {canUnlock ? (
                    <button type="button" onClick={() => void unlock(entry)}>
                      Unlock
                    </button>
                  ) : (
                    <small className="act-what" title={entry.description}>
                      {entry.subject ? words : ''}
                    </small>
                  )}
                </div>
              );
            })
          )}
        </section>

        <section className="box">
          <div className="box-head">
            <h2>Account setup</h2>
          </div>
          <div className="setup">
            <Ring
              parts={[
                { value: setup.finished, tone: 'blue' },
                { value: setup.in_progress, tone: 'yellow' },
                { value: setup.not_started, tone: 'red' },
              ]}
            />
            <div className="setup-3">
              <div>
                <i className="blue" />
                <b>{setup.finished}</b>
                <small>Finished</small>
              </div>
              <div>
                <i className="yellow" />
                <b>{setup.in_progress}</b>
                <small>In progress</small>
              </div>
              <div>
                <i className="red" />
                <b>{setup.not_started}</b>
                <small>Not started</small>
              </div>
            </div>
          </div>
        </section>
      </div>
    </div>
  );
}

export default AdminDashboardPage;
