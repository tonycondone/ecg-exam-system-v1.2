// Trial screen: one page built with SakaniUI (@sakaniui/react) to judge whether
// the design system fits this product. Deliberately self-contained — static
// sample data, no API calls — and lazy-loaded from AppRoutes so its stylesheet
// only downloads when someone opens /design-trial. Delete this file, the route
// and the dependency to undo the experiment.
import '@sakaniui/react/tokens.css';
import '@sakaniui/react/style.css';
import './sakaniui-trial.css';
import { useMemo, useState, useSyncExternalStore } from 'react';
import { Badge, Button, Card, SegmentedControl, StatCard, Table } from '@sakaniui/react';
import type { TableColumn } from '@sakaniui/react';

interface SubjectRow {
  subject: string;
  questions: number;
  approved: number;
  passRate: number;
}

const ROWS: SubjectRow[] = [
  { subject: 'Cardiology', questions: 412, approved: 388, passRate: 94 },
  { subject: 'Anatomy', questions: 268, approved: 251, passRate: 91 },
  { subject: 'Pharmacology', questions: 197, approved: 171, passRate: 82 },
  { subject: 'Physiology', questions: 231, approved: 224, passRate: 88 },
  { subject: 'Pathology', questions: 176, approved: 149, passRate: 76 },
];

const COLUMNS: TableColumn<SubjectRow>[] = [
  { key: 'subject', header: 'Subject' },
  { key: 'questions', header: 'Questions', align: 'right' },
  { key: 'approved', header: 'Approved', align: 'right' },
  {
    key: 'passRate',
    header: 'Pass rate',
    align: 'right',
    render: (row) => (
      <Badge variant={row.passRate >= 90 ? 'success' : row.passRate >= 80 ? 'warning' : 'danger'}>
        {row.passRate}%
      </Badge>
    ),
  },
];

const FILTERS = [
  { value: 'all', label: 'All subjects' },
  ...ROWS.map((row) => ({ value: row.subject, label: row.subject })),
];

/**
 * SakaniUI's dark tokens hang off a `.dark` class, while this app marks the
 * theme with `data-theme` on <html> (set in AppLayout). Mirror it onto the
 * wrapper so the trial doesn't render light cards inside a dark shell, and
 * follow the toggle instead of reading the attribute once on mount.
 */
function subscribeTheme(onChange: () => void) {
  const observer = new MutationObserver(onChange);
  observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
  return () => observer.disconnect();
}

const useIsDark = () =>
  useSyncExternalStore(
    subscribeTheme,
    () => document.documentElement.dataset.theme === 'dark',
    () => false,
  );

/**
 * A throwaway SakaniUI screen: stat cards, a filter and a data table over the
 * same kind of question-bank numbers the real dashboard shows.
 */
export function SakaniTrialPage() {
  const [filter, setFilter] = useState('all');
  const dark = useIsDark();

  const rows = useMemo(
    () => (filter === 'all' ? ROWS : ROWS.filter((row) => row.subject === filter)),
    [filter],
  );

  return (
    <div className={`sakani-trial flex flex-col gap-6${dark ? ' dark' : ''}`}>
      <div className="page-head">
        <div>
          <h1>Question bank overview</h1>
          <p className="muted">A trial screen built with SakaniUI, using sample data.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" size="md">
            Export
          </Button>
          <Button variant="primary" size="md">
            New question
          </Button>
        </div>
      </div>

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard
          title="Questions in bank"
          value="1,284"
          delta="+46"
          trend="up"
          description="this month"
          sparkline={[18, 24, 21, 30, 28, 36, 41]}
        />
        <StatCard
          title="Awaiting approval"
          value="18"
          delta="-4"
          trend="down"
          badgeVariant="warning"
          description="since last week"
          sparkline={[26, 24, 25, 22, 21, 19, 18]}
        />
        <StatCard
          title="Approval rate"
          value="92.4%"
          delta="+1.8%"
          trend="up"
          description="last 30 days"
          sparkline={[88, 89, 90, 90, 91, 92, 92]}
        />
        <StatCard
          title="Live quizzes"
          value="7"
          description="3 invigilated today"
          sparkline={[5, 6, 6, 7, 7, 6, 7]}
        />
      </div>

      <Card title="Coverage by subject" description="Approved questions and candidate pass rates.">
        <div className="mb-4">
          {/* fullWidth: with equal segments SakaniUI sizes each one to the
              widest label, and "Pharmacology" then overflows its own padding. */}
          <SegmentedControl options={FILTERS} value={filter} onChange={setFilter} fullWidth />
        </div>
        <Table
          columns={COLUMNS}
          rows={rows}
          rowKey={(row) => row.subject}
          bordered={false}
          responsive="auto"
        />
      </Card>
    </div>
  );
}

export default SakaniTrialPage;
