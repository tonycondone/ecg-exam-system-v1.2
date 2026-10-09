import type { ReactNode } from 'react';
import { Dialog } from '@ui5/webcomponents-react';

interface ModalProps {
  isOpen: boolean;
  title: string;
  onClose: () => void;
  children: ReactNode;
  footer?: ReactNode;
}

/**
 * SAPUI5 Dialog-backed modal. Keeps the same props as the old hand-rolled
 * overlay (isOpen/title/onClose/children/footer) so callers do not change,
 * but gains the Fiori look, focus handling, ESC-to-close and ARIA labelling
 * provided by the ui5-dialog web component.
 */
export function Modal({ isOpen, title, onClose, children, footer }: ModalProps) {
  if (!isOpen) return null;

  return (
    <Dialog
      open
      headerText={title}
      accessibleName={title}
      onClose={onClose}
      style={{ width: '28rem', maxWidth: '90vw' }}
      data-testid="modal-dialog"
    >
      <div className="p-1">{children}</div>
      {footer ? (
        <div slot="footer" className="flex justify-end gap-2 p-2">
          {footer}
        </div>
      ) : null}
    </Dialog>
  );
}

export default Modal;
