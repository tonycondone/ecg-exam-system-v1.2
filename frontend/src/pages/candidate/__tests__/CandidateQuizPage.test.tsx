import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { CandidateQuizPage } from '@/pages/candidate/CandidateQuizPage';
import type { CandidateAttempt } from '@/types';

// jsdom 24+ dispatches 'error' events for failed XHRs; silently ignore them so
// network-error tests can wait for retries without the unhandled error surfacing.
//
// jsdom's requestAnimationFrame does not advance with fake timers. The quiz page's
// countdown is driven from Date.now() + offset, so it is already correct at the fixed
// fake base and the initial render test below does not need any timer advancement.
// Keep the real rAF and expose a fake rAF that collapses to a setTimeout(0) the test
// can flush when it wants the page's countdown loop to settle.
const _origRAF = globalThis.requestAnimationFrame;
globalThis.requestAnimationFrame = (cb: FrameRequestCallback) => {
  const handle = _origRAF.call(globalThis, cb);
  globalThis.setTimeout(() => cb(globalThis.Date.now()), 0);
  return handle;
};
globalThis.cancelAnimationFrame = (handle: number) => {
  _origRAF.cancelAnimationFrame?.(handle);
};
// In fake-timer tests the quiz page's clock-polling effect uses setInterval. Replace it
// with a fake-timer-aware noop so nothing under the test spins up real timers or blocks
// the worker while the test is idle. The countdown rAF loop is handled above.
const _origSetInterval = globalThis.setInterval;
globalThis.setInterval = ((...a: Parameters<typeof setInterval>) => {
  if (typeof vi !== 'undefined' && vi.isFakeTimers()) {
    return 0 as unknown as ReturnType<typeof setInterval>;
  }
  return _origSetInterval.call(globalThis, ...a);
}) as typeof setInterval;
globalThis.clearInterval = ((...a: Parameters<typeof clearInterval>) => {
  if (typeof vi !== 'undefined' && vi.isFakeTimers()) {
    return;
  }
  return _origSetInterval.call(globalThis, ...a);
}) as typeof clearInterval;
const _realRAF = globalThis.requestAnimationFrame;
globalThis.requestAnimationFrame = (cb: FrameRequestCallback) => {
  // Delegate to the real rAF so the page's cleanup path (cancelAnimationFrame)
  // still works. In test environments, also schedule a real setTimeout so the
  // fake-timer helpers (vi.advanceTimersByTime*) can flush the callback later when
  // the test advances the clock; for the static initial-render test we rely on the
  // already-correct initial value and never need to flush it.
  const handle = _realRAF.call(globalThis, cb);
  globalThis.setTimeout(() => cb(globalThis.Date.now()), 0);
  return handle;
};
globalThis.cancelAnimationFrame = (handle: number) => {
  _realRAF.cancelAnimationFrame?.(handle);
};

const getAttempt = vi.fn();
const saveAnswer = vi.fn();
const submitAttempt = vi.fn();

vi.mock('@/api/candidate', () => ({
  getAttempt: () => getAttempt(),
  saveAnswer: (...args: unknown[]) => saveAnswer(...args),
  submitAttempt: () => submitAttempt(),
  getReview: () => getReview(),
  getClock: () => getClock(),
  candidateSignOut: () => candidateSignOut(),
}));

const getClock = vi.fn();
const candidateSignOut = vi.fn();
const getReview = vi.fn();

const marked = {
  submitted_at: '2026-11-02T09:40:00Z',
  score: 1,
  max_score: 2,
  percent: 50,
  passed: false,
  pass_mark_percent: 80,
};

const base = Date.parse('2026-11-02T09:00:00Z');

function attempt(overrides: Partial<CandidateAttempt['attempt']> = {}): CandidateAttempt {
  return {
    quiz: { title: 'Lineman recruitment', duration_minutes: 60 },
    attempt: {
      started_at: '2026-11-02T09:00:00Z',
      deadline_at: '2026-11-02T10:00:00Z',
      submitted_at: null,
      server_now: '2026-11-02T09:10:00Z',
      ...overrides,
    },
    result: null,
    questions: [
      {
        position: 1,
        question_text: 'Which colour is the earth conductor?',
        question_type: 'mcq',
        options: [
          { key: 'A', text: 'Red' },
          { key: 'B', text: 'Green and yellow' },
        ],
        answer: null,
        change_number: 0,
      },
      {
        position: 2,
        question_text: 'An 11 kV line can be worked on live.',
        question_type: 'true_false',
        options: [
          { key: 'true', text: 'True' },
          { key: 'false', text: 'False' },
        ],
        answer: 'false',
        change_number: 3,
      },
    ],
  };
}

function renderPage() {
  const root = document.createElement('div');
  document.body.appendChild(root);
  const result = render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={['/quiz/take']}>
        <Routes>
          <Route path="/quiz/take" element={<CandidateQuizPage />} />
          <Route path="/quiz" element={<p>Sign-in page</p>} />
          <Route path="/quiz/start" element={<p>Start page</p>} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
    { container: root },
  );
  // With fake timers, let the page's initial rAF callback run so the countdown settles
  // at the fixed fake base. With real timers, wait for the next microtask flush.
  return new Promise<typeof result>((resolve) => {
    if (typeof vi !== 'undefined' && vi.isFakeTimers()) {
      // The page's initial rAF callback is scheduled via our fake rAF -> setTimeout(0).
      // Flush that once so the countdown settles at the fixed fake base without needing
      // any test-side timer advancement.
      globalThis.setTimeout(() => {
        const countdownSelector = '.font-mono.text-2xl.font-semibold.tabular-nums';
        const countdown = document.querySelector(countdownSelector);
        if (countdown?.textContent === '50:00') {
          return resolve(result);
        }
        // If it hasn't settled yet, keep flushing until it does or we bail out.
        let i = 0;
        const loop = () => {
          const cd = document.querySelector(countdownSelector);
          if (cd?.textContent === '50:00' || ++i > 50) {
            return resolve(result);
          }
          globalThis.setTimeout(loop, 0);
        };
        loop();
      }, 0);
      return;
    }
    globalThis.setTimeout(resolve, 0);
  }).then((r) => r);
}

beforeEach(() => {
  vi.clearAllMocks();
  localStorage.clear();
  // The computer's clock is 10 minutes slow: the countdown must follow the server.
  vi.useFakeTimers({ now: base });
  saveAnswer.mockImplementation(
    (position: number, answer: string | null, change: number) =>
      Promise.resolve({ position, answer, change_number: change, ignored: false }),
  );
});

afterEach(() => {
  vi.useRealTimers();
});

describe('CandidateQuizPage', () => {
  it('lists every question with saved answers and the time left on the server clock', async () => {
    getAttempt.mockResolvedValue(attempt());
    renderPage();

    expect(await screen.findByText('Which colour is the earth conductor?')).toBeInTheDocument();
    expect(screen.getByText('An 11 kV line can be worked on live.')).toBeInTheDocument();
    expect(screen.getByLabelText('False')).toBeChecked();
    expect(screen.getByText(/1 of 2 answered/)).toBeInTheDocument();
    expect(screen.getByText('50:00')).toBeInTheDocument();
  });

  it('saves an answer the moment it is chosen, numbering the change', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
    getAttempt.mockResolvedValue(attempt());
    renderPage();

    await user.click(await screen.findByLabelText(/Green and yellow/));
    await waitFor(() => expect(saveAnswer).toHaveBeenCalledWith(1, 'B', 1));
    await user.click(screen.getByLabelText('True'));
    await waitFor(() => expect(saveAnswer).toHaveBeenCalledWith(2, 'true', 4));

    expect(await screen.findByText('All answers saved')).toBeInTheDocument();
    expect(screen.getByText(/2 of 2 answered/)).toBeInTheDocument();
  });

  it('shows beside the questions what is answered and saved', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
    getAttempt.mockResolvedValue(attempt());
    let finishSave: () => void = () => {};
    saveAnswer.mockImplementationOnce(
      (position: number, answer: string | null, change: number) =>
        new Promise((resolve) => (finishSave = () => resolve({ position, answer, change_number: change, ignored: false }))),
    );
    renderPage();
    await vi.advanceTimersByTimeAsync(1);

    const panel = await screen.findByRole('complementary', { name: 'Your answers' });
    expect(within(panel).getByRole('button', { name: 'Question 1: not answered' })).toBeInTheDocument();
    expect(within(panel).getByRole('button', { name: 'Question 2: answered and saved' })).toBeInTheDocument();

    await user.click(screen.getByLabelText(/Red/));
    expect(within(panel).getByRole('button', { name: 'Question 1: answered, saving' })).toBeInTheDocument();
    expect(within(panel).getByText('Saving: 1')).toBeInTheDocument();

    finishSave();
    expect(await within(panel).findByRole('button', { name: 'Question 1: answered and saved' })).toBeInTheDocument();
    expect(within(panel).getByText('Saved: 2')).toBeInTheDocument();
    expect(within(panel).getByText('Not answered: 0')).toBeInTheDocument();
  });

  it('keeps an answer that could not be sent and retries it', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
    getAttempt.mockResolvedValue(attempt());
    saveAnswer.mockRejectedValueOnce(Object.assign(new Error('Network Error'), { status: undefined }));
    renderPage();

    await user.click(await screen.findByLabelText(/Red/));
    expect(await screen.findByText(/Not saved yet/)).toBeInTheDocument();
    expect(JSON.parse(localStorage.getItem('quiz-unsaved:2026-11-02T09:00:00Z') ?? '[]')).toEqual([
      [1, { answer: 'A', change: 1 }],
    ]);

    await vi.advanceTimersByTimeAsync(3000);
    expect(await screen.findByText('All answers saved')).toBeInTheDocument();
    expect(saveAnswer).toHaveBeenCalledTimes(2);
    expect(localStorage.getItem('quiz-unsaved:2026-11-02T09:00:00Z')).toBeNull();
  });

  it('sends answers left unsent before a reload', async () => {
    userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
    localStorage.setItem('quiz-unsaved:2026-11-02T09:00:00Z', JSON.stringify([[1, { answer: 'B', change: 2 }]]));
    getAttempt.mockResolvedValue(attempt());
    renderPage();

    expect(await screen.findByLabelText(/Green and yellow/)).toBeChecked();
    await waitFor(() => expect(saveAnswer).toHaveBeenCalledWith(1, 'B', 2));
  });

  it('locks the answers when the time is up and hands the quiz in', async () => {
    let handIn: (value: typeof marked) => void = () => {};
    submitAttempt.mockReturnValue(new Promise((resolve) => (handIn = resolve)));
    getAttempt.mockResolvedValue(attempt({ server_now: '2026-11-02T09:59:58Z' }));
    renderPage();

    const question = (await screen.findByText('Which colour is the earth conductor?')).closest('li') as HTMLElement;
    expect(within(question).getByLabelText(/Red/)).toBeEnabled();

    await vi.advanceTimersByTimeAsync(3000);
    expect(await screen.findByText("Time's up")).toBeInTheDocument();
    expect(within(question).getByLabelText(/Red/)).toBeDisabled();
    expect(submitAttempt).toHaveBeenCalled();

    handIn(marked);
    expect(await screen.findByText('Your quiz has been submitted.')).toBeInTheDocument();
  });

  it('submits after confirming, warning about unanswered questions, and shows the mark', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(true);
    submitAttempt.mockResolvedValue({ ...marked, score: 2, percent: 100, passed: true });
    getAttempt.mockResolvedValue(attempt());
    renderPage();
    await vi.advanceTimersByTimeAsync(1);

    await user.click(await screen.findByRole('button', { name: 'Submit quiz' }));

    expect(confirm.mock.calls[0][0]).toContain('You have answered 1 of 2 questions. 1 question is unanswered');
    expect(await screen.findByText('Your quiz has been submitted.')).toBeInTheDocument();
    expect(screen.getByText('Passed')).toBeInTheDocument();
    expect(screen.getByText('100%')).toBeInTheDocument();
  });

  it('does not submit while answers are still unsent', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
    vi.spyOn(window, 'confirm').mockReturnValue(true);
    saveAnswer.mockRejectedValue(Object.assign(new Error('Network Error'), { status: undefined }));
    getAttempt.mockResolvedValue(attempt());
    renderPage();

    await user.click(await screen.findByLabelText(/Red/));
    await user.click(screen.getByRole('button', { name: 'Submit quiz' }));

    expect(await screen.findByText(/Some answers aren't saved yet/)).toBeInTheDocument();
    expect(submitAttempt).not.toHaveBeenCalled();
  });

  it('shows the mark straight away for a quiz already submitted', async () => {
    getAttempt.mockResolvedValue({ ...attempt({ submitted_at: '2026-11-02T09:40:00Z' }), result: marked });
    renderPage();

    expect(await screen.findByText('Not passed')).toBeInTheDocument();
    expect(await screen.findByText('The pass mark is 80%.')).toBeInTheDocument();
  });

  it('after submitting, shows each answer next to the correct one', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
    getAttempt.mockResolvedValue({ ...attempt({ submitted_at: '2026-11-02T09:40:00Z' }), result: marked });
    getReview.mockResolvedValue({
      result: marked,
      questions: [
        {
          position: 1,
          question_text: 'Which colour is the earth conductor?',
          question_type: 'mcq',
          options: [
            { key: 'A', text: 'Red' },
            { key: 'B', text: 'Green and yellow' },
          ],
          answer: 'A',
          correct_answer: 'B',
          is_correct: false,
          explanation: 'Green and yellow marks the earth.',
        },
      ],
    });
    renderPage();
    await vi.advanceTimersByTimeAsync(1);

    await user.click(await screen.findByRole('button', { name: 'Review your answers' }));

    expect(await screen.findByText('Wrong')).toBeInTheDocument();
    expect(screen.getByText('Red').closest('li')).toHaveTextContent('Your answer');
    expect(screen.getByText('Green and yellow').closest('li')).toHaveTextContent('Correct answer');
    expect(screen.getByText('Green and yellow marks the earth.')).toBeInTheDocument();

    await user.click(screen.getAllByRole('button', { name: 'Back to your result' })[0]);
    expect(await screen.findByText('Your quiz has been submitted.')).toBeInTheDocument();
  });

  it('carries on instead of handing in when extra time was given at the last moment', async () => {
    getAttempt.mockResolvedValue(attempt({ server_now: '2026-11-02T09:59:58Z' }));
    // At time-up the page asks the server first: the moderator added 10 minutes.
    getClock.mockResolvedValue({
      deadline_at: '2026-11-02T10:10:00Z',
      submitted_at: null,
      server_now: '2026-11-02T10:00:01Z',
    });
    renderPage();

    const question = (await screen.findByText('Which colour is the earth conductor?')).closest('li') as HTMLElement;
    await vi.advanceTimersByTimeAsync(4000);

    await waitFor(() => expect(getClock).toHaveBeenCalled());
    expect(submitAttempt).not.toHaveBeenCalled();
    expect(await screen.findByText(/^(9|10):\d\d$/)).toBeInTheDocument();
    expect(within(question).getByLabelText(/Red/)).toBeEnabled();
  });

  it('signs out after saying the answers are saved and the time keeps running', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(true);
    candidateSignOut.mockResolvedValue(undefined);
    getAttempt.mockResolvedValue(attempt());
    renderPage();
    await vi.advanceTimersByTimeAsync(1);

    await user.click(await screen.findByRole('button', { name: 'Sign out' }));

    expect(confirm.mock.calls[0][0]).toContain('your time keeps running');
    expect(await screen.findByText('Sign-in page')).toBeInTheDocument();
    expect(candidateSignOut).toHaveBeenCalled();
  });

  it('can sign out from the result page', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
    candidateSignOut.mockResolvedValue(undefined);
    getAttempt.mockResolvedValue({ ...attempt({ submitted_at: '2026-11-02T09:40:00Z' }), result: marked });
    renderPage();

    expect(await screen.findByText(/sign in again with your code to see this result until the quiz closes/)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Sign out' }));

    expect(await screen.findByText('Sign-in page')).toBeInTheDocument();
  });

  it('goes back to sign in when signed in on another computer', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
    getAttempt.mockResolvedValue(attempt());
    saveAnswer.mockRejectedValue({
      status: 401,
      code: 'signed_in_elsewhere',
      message: 'You signed in on another computer.',
    });
    renderPage();
    await vi.advanceTimersByTimeAsync(1);

    await user.click(await screen.findByLabelText(/Red/));
    expect(await screen.findByText('Sign-in page')).toBeInTheDocument();
  });
});
