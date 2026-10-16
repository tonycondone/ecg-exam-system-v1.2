import { useRef } from 'react';
import type { KeyboardEvent } from 'react';

interface CodeInputProps {
  value: string;
  onChange: (value: string) => void;
  autoFocus?: boolean;
  invalid?: boolean;
}

/**
 * Six single-digit boxes that behave like one field: typing advances,
 * Backspace on an empty box goes back, and pasting a whole code (or the
 * phone's one-time-code autofill) fills every box.
 */
export function CodeInput({ value, onChange, autoFocus = true, invalid = false }: CodeInputProps) {
  const refs = useRef<(HTMLInputElement | null)[]>([]);
  const digits = value.padEnd(6, ' ').split('').slice(0, 6);

  const set = (index: number, raw: string) => {
    const clean = raw.replace(/\D/g, '');
    if (clean.length > 1) {
      const next = clean.slice(0, 6);
      onChange(next);
      refs.current[Math.min(next.length, 5)]?.focus();
      return;
    }
    const chars = value.split('');
    chars[index] = clean;
    onChange(chars.join('').slice(0, 6));
    if (clean && index < 5) refs.current[index + 1]?.focus();
  };

  const onKeyDown = (index: number, event: KeyboardEvent<HTMLInputElement>) => {
    if (event.key === 'Backspace' && !digits[index].trim() && index > 0) {
      onChange(value.slice(0, index - 1));
      refs.current[index - 1]?.focus();
    }
  };

  return (
    <div className="code" role="group" aria-label="6-digit code">
      {digits.map((digit, index) => (
        <input
          key={index}
          ref={(element) => {
            refs.current[index] = element;
          }}
          inputMode="numeric"
          autoComplete={index === 0 ? 'one-time-code' : 'off'}
          aria-label={`Digit ${index + 1} of 6`}
          aria-invalid={invalid || undefined}
          maxLength={6}
          value={digit.trim()}
          autoFocus={autoFocus && index === 0}
          onChange={(event) => set(index, event.target.value)}
          onKeyDown={(event) => onKeyDown(index, event)}
        />
      ))}
    </div>
  );
}

export default CodeInput;
