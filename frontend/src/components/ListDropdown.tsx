import { useEffect, useRef, useState } from 'react';
import type { CSSProperties, KeyboardEvent as ReactKeyboardEvent } from 'react';
import { createPortal } from 'react-dom';
import { Link } from 'react-router-dom';
import { Icon } from '@/components/Icon';
import type { ApiError } from '@/types';

export interface ListDropdownItem {
  id: number;
  name: string;
  /** Second line, e.g. "3 subjects, 12 questions". */
  meta: string;
  /** Grey the meta line (something is missing, like "No subjects yet"). */
  metaMuted?: boolean;
}

/**
 * "3 job roles ▾" / "2 subjects ▾": a compact dropdown listing the children
 * of a row (a directorate's job roles, a job role's subjects). It floats over
 * the list (portal, fixed position) so rows never jump, and closes on an
 * outside click, Escape, scrolling or resizing. Items rename in place; adding
 * goes to its own page.
 */
export function ListDropdown({
  label,
  emptyLabel,
  panelLabel,
  emptyText,
  items,
  open,
  onToggle,
  addLabel,
  addTo,
  onRename,
  onDelete,
}: {
  /** Button text when there are items, e.g. "3 job roles". */
  label: string;
  /** Button text when there are none, e.g. "No job roles". */
  emptyLabel: string;
  panelLabel: string;
  emptyText: string;
  items: ListDropdownItem[];
  open: boolean;
  onToggle: (open: boolean) => void;
  addLabel: string;
  addTo: string;
  /** Rejects with an ApiError when the server refuses (e.g. a duplicate name). */
  onRename: (item: ListDropdownItem, name: string) => Promise<void>;
  onDelete: (item: ListDropdownItem) => void;
}) {
  const buttonRef = useRef<HTMLButtonElement>(null);
  const panelRef = useRef<HTMLDivElement>(null);
  const [position, setPosition] = useState<CSSProperties>({});
  const [renaming, setRenaming] = useState<number | null>(null);

  useEffect(() => {
    if (!open) {
      setRenaming(null);
      return;
    }
    const rect = buttonRef.current?.getBoundingClientRect();
    if (rect) {
      const height = Math.min(48 * items.length + 70, 360);
      const up = rect.bottom + height + 12 > window.innerHeight && rect.top > height;
      setPosition(
        up
          ? { left: rect.left, bottom: window.innerHeight - rect.top + 6 }
          : { left: rect.left, top: rect.bottom + 6 },
      );
    }
    const close = () => onToggle(false);
    const onPointer = (event: MouseEvent) => {
      const target = event.target as Node;
      if (!panelRef.current?.contains(target) && !buttonRef.current?.contains(target)) close();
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
    // Position and listeners are set once per opening.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);

  return (
    <>
      <button
        ref={buttonRef}
        type="button"
        className={`jr-btn${open ? ' on' : ''}${items.length === 0 ? ' none' : ''}`}
        aria-expanded={open}
        aria-haspopup="true"
        onClick={() => onToggle(!open)}
      >
        {items.length === 0 ? emptyLabel : label}
        <Icon name="chev" size={14} />
      </button>
      {open &&
        createPortal(
          <div ref={panelRef} className="jr-panel" style={position} role="dialog" aria-label={panelLabel}>
            {items.length === 0 && <p className="jr-empty">{emptyText}</p>}
            {items.map((item) =>
              renaming === item.id ? (
                <RenameField
                  key={item.id}
                  item={item}
                  onCancel={() => setRenaming(null)}
                  onSave={async (name) => {
                    await onRename(item, name);
                    setRenaming(null);
                  }}
                />
              ) : (
                <div className="jr-item" key={item.id}>
                  <b>{item.name}</b>
                  <small className={item.metaMuted ? 'none' : ''}>{item.meta}</small>
                  <span className="jr-acts">
                    <button type="button" aria-label={`Rename ${item.name}`} onClick={() => setRenaming(item.id)}>
                      <Icon name="edit" size={15} />
                    </button>
                    <button type="button" aria-label={`Delete ${item.name}`} onClick={() => onDelete(item)}>
                      <Icon name="trash" size={15} />
                    </button>
                  </span>
                </div>
              ),
            )}
            <div className="jr-sep" />
            <Link className="jr-add" to={addTo}>
              <Icon name="plus" size={15} /> {addLabel}
            </Link>
          </div>,
          document.body,
        )}
    </>
  );
}

/** Renaming happens in place: the line becomes a field of the same height. */
function RenameField({
  item,
  onSave,
  onCancel,
}: {
  item: ListDropdownItem;
  onSave: (name: string) => Promise<void>;
  onCancel: () => void;
}) {
  const [value, setValue] = useState(item.name);
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const save = async () => {
    const name = value.trim();
    if (!name) return setError('Enter a name.');
    if (name === item.name) return onCancel();
    setSaving(true);
    try {
      await onSave(name);
    } catch (err) {
      const apiError = err as ApiError;
      setError(apiError.errors?.name?.[0] ?? apiError.message);
      setSaving(false);
    }
  };

  const onKeyDown = (event: ReactKeyboardEvent<HTMLInputElement>) => {
    if (event.key === 'Enter') {
      event.preventDefault();
      void save();
    }
    if (event.key === 'Escape') {
      event.stopPropagation();
      onCancel();
    }
  };

  return (
    <div className="jr-edit">
      <input
        autoFocus
        aria-label={`New name for ${item.name}`}
        value={value}
        disabled={saving}
        onChange={(event) => {
          setValue(event.target.value);
          setError(null);
        }}
        onKeyDown={onKeyDown}
      />
      <p className={error ? 'bad' : ''}>{error ?? 'Enter to save, Esc to cancel'}</p>
    </div>
  );
}
