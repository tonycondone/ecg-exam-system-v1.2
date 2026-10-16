import { useEffect, useRef, useState } from 'react';
import type { CSSProperties } from 'react';
import { createPortal } from 'react-dom';
import { Icon } from '@/components/Icon';

export interface RowMenuItem {
  label: string;
  onSelect: () => void;
  /** Red, for actions that take something away (reject, archive). */
  danger?: boolean;
  disabled?: boolean;
}

/**
 * The "⋯" actions menu for a table row, styled like the Users page's.
 * It floats (position: fixed) so a table's horizontal scroll can't clip it,
 * opens upwards near the bottom of the screen, and closes on a pick, an
 * outside click, Escape, scrolling or resizing.
 */
export function RowMenu({ label, items }: { label: string; items: RowMenuItem[] }) {
  const buttonRef = useRef<HTMLButtonElement>(null);
  const menuRef = useRef<HTMLDivElement>(null);
  const [position, setPosition] = useState<CSSProperties | null>(null);

  const close = () => setPosition(null);

  const toggle = () => {
    if (position) return close();
    const rect = buttonRef.current?.getBoundingClientRect();
    if (!rect) return;
    const right = window.innerWidth - rect.right;
    const openUp = rect.bottom + 48 * items.length + 24 > window.innerHeight;
    setPosition(
      openUp
        ? { position: 'fixed', right, top: 'auto', bottom: window.innerHeight - rect.top + 4 }
        : { position: 'fixed', right, top: rect.bottom + 4 },
    );
  };

  useEffect(() => {
    if (!position) return;
    const onPointer = (event: MouseEvent) => {
      const target = event.target as Node;
      if (!menuRef.current?.contains(target) && !buttonRef.current?.contains(target)) close();
    };
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        close();
        buttonRef.current?.focus();
      }
    };
    document.addEventListener('mousedown', onPointer);
    document.addEventListener('keydown', onKey);
    window.addEventListener('scroll', close, true);
    window.addEventListener('resize', close);
    return () => {
      document.removeEventListener('mousedown', onPointer);
      document.removeEventListener('keydown', onKey);
      window.removeEventListener('scroll', close, true);
      window.removeEventListener('resize', close);
    };
  }, [position]);

  // Move focus into the menu when it opens, for keyboard users.
  useEffect(() => {
    if (position) menuRef.current?.querySelector<HTMLButtonElement>('button:not(:disabled)')?.focus();
  }, [position]);

  return (
    <>
      <button
        ref={buttonRef}
        type="button"
        className="menu-btn"
        aria-label={label}
        aria-haspopup="menu"
        aria-expanded={position !== null}
        onClick={toggle}
      >
        <Icon name="dots" />
      </button>
      {position &&
        createPortal(
        <div ref={menuRef} className="menu" role="menu" style={{ ...position, zIndex: 50 }}>
          {items.map((item) => (
            <button
              key={item.label}
              type="button"
              role="menuitem"
              className={item.danger ? 'bad' : undefined}
              disabled={item.disabled}
              onClick={() => {
                close();
                item.onSelect();
              }}
            >
              {item.label}
            </button>
          ))}
        </div>,
          document.body,
        )}
    </>
  );
}
