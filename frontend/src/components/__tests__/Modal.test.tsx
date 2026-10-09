import { render, screen } from '@testing-library/react';
import { Modal } from '@/components/Modal';

describe('Modal (UI5 Dialog)', () => {
  it('renders nothing while closed', () => {
    const { container } = render(
      <Modal isOpen={false} title="Create directorate" onClose={() => undefined}>
        <p>Form body</p>
      </Modal>,
    );

    expect(container.querySelector('ui5-dialog')).toBeNull();
    expect(document.querySelector('ui5-dialog')).toBeNull();
  });

  it('mounts the ui5-dialog web component with the title and content', () => {
    render(
      <Modal isOpen title="Create directorate" onClose={() => undefined}>
        <p>Form body</p>
      </Modal>,
    );

    const dialog = document.querySelector('ui5-dialog');
    expect(dialog).not.toBeNull();
    expect(dialog?.getAttribute('header-text')).toBe('Create directorate');
    expect(dialog?.textContent).toContain('Form body');
    expect(screen.getByText('Form body')).toBeInTheDocument();
  });

  it('renders the footer slot when a footer is provided', () => {
    render(
      <Modal
        isOpen
        title="Reject question"
        onClose={() => undefined}
        footer={<button type="button">Confirm</button>}
      >
        <p>Body</p>
      </Modal>,
    );

    const footer = document.querySelector('[slot="footer"]');
    expect(footer).not.toBeNull();
    expect(screen.getByRole('button', { name: 'Confirm' })).toBeInTheDocument();
  });
});
