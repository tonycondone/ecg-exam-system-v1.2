import { useState } from 'react';
import { Button } from '@/components/Button';
import { Modal } from '@/components/Modal';
import { inputClassName } from '@/utils/ui';

const MINUTES = [5, 10, 15, 20, 30, 45, 60, 90, 120];

/** Asks "how many minutes?" for extra time, reopening or a later closing time. */
export function MinutesDialog({
  title,
  description,
  confirmLabel,
  initialMinutes = 10,
  isPending,
  error,
  onConfirm,
  onClose,
}: {
  title: string;
  description: string;
  confirmLabel: string;
  initialMinutes?: number;
  isPending: boolean;
  error?: string | null;
  onConfirm: (minutes: number) => void;
  onClose: () => void;
}) {
  const [minutes, setMinutes] = useState(initialMinutes);

  return (
    <Modal
      isOpen
      title={title}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button isLoading={isPending} onClick={() => onConfirm(minutes)}>
            {confirmLabel}
          </Button>
        </>
      }
    >
      <p className="mb-3 text-sm text-gray-700">{description}</p>
      <label htmlFor="test-day-minutes" className="mb-1 block text-sm font-medium text-gray-700">
        Minutes
      </label>
      <select
        id="test-day-minutes"
        className={`w-full ${inputClassName}`}
        value={minutes}
        onChange={(event) => setMinutes(Number(event.target.value))}
      >
        {MINUTES.map((m) => (
          <option key={m} value={m}>
            {m} minutes
          </option>
        ))}
      </select>
      {error && (
        <p className="mt-2 text-sm text-red-700" role="alert">
          {error}
        </p>
      )}
    </Modal>
  );
}

/** Shows a freshly made access code once, to read out to the candidate. */
export function CodeDialog({ name, code, onClose }: { name: string; code: string; onClose: () => void }) {
  return (
    <Modal
      isOpen
      title={`New code for ${name}`}
      onClose={onClose}
      footer={<Button onClick={onClose}>Done</Button>}
    >
      <p className="mb-3 text-sm text-gray-700">
        Read this code out to {name}. Their old code no longer works. It isn't shown again; if it's lost, make another.
      </p>
      <p className="text-center font-mono text-3xl font-semibold tracking-widest text-brand-700" aria-label={`Code ${code}`}>
        {code}
      </p>
    </Modal>
  );
}
