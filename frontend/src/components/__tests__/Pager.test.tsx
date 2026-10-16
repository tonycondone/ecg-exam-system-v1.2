import { afterEach, describe, expect, it, vi } from 'vitest';
import { act, render, renderHook, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Pager } from '@/components/Pager';
import { pageOf, usePagination } from '@/hooks/usePagination';

describe('Pager', () => {
  it('shows where you are and moves between pages', async () => {
    const onPage = vi.fn();
    render(<Pager page={2} pageSize={10} total={57} onPage={onPage} noun="questions" />);

    expect(screen.getByText('Showing 11–20 of 57 questions')).toBeInTheDocument();
    expect(screen.getByText('Page 2 of 6')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Next' }));
    expect(onPage).toHaveBeenCalledWith(3);
    await userEvent.click(screen.getByRole('button', { name: 'Previous' }));
    expect(onPage).toHaveBeenCalledWith(1);
  });

  it('is hidden when everything fits on one page', () => {
    const { container } = render(<Pager page={1} pageSize={10} total={10} onPage={vi.fn()} />);
    expect(container).toBeEmptyDOMElement();
  });

  it('moves to the last page when the current one no longer exists', () => {
    const onPage = vi.fn();
    render(<Pager page={5} pageSize={10} total={23} onPage={onPage} />);
    expect(onPage).toHaveBeenCalledWith(3);
  });
});

describe('usePagination', () => {
  const setHeight = (height: number) => {
    Object.defineProperty(window, 'innerHeight', { configurable: true, value: height });
  };

  afterEach(() => setHeight(768));

  it('fits as many rows as the window allows, at least 5', () => {
    const element = document.createElement('div');
    element.getBoundingClientRect = () => ({ top: 200 }) as DOMRect;

    setHeight(1000);
    const { result } = renderHook(() => usePagination({ rowHeight: 50, reserve: 100 }));
    act(() => result.current.listRef(element));
    // (1000 - 200 - 100) / 50 = 14 rows
    expect(result.current.pageSize).toBe(14);

    setHeight(400);
    act(() => {
      window.dispatchEvent(new Event('resize'));
    });
    return new Promise<void>((resolve) =>
      setTimeout(() => {
        expect(result.current.pageSize).toBe(5);
        resolve();
      }, 200),
    );
  });

  it('keeps the rows you were looking at when the page size changes', async () => {
    const element = document.createElement('div');
    element.getBoundingClientRect = () => ({ top: 0 }) as DOMRect;

    setHeight(1100); // 20 rows of 50px after a 100px reserve
    const { result } = renderHook(() => usePagination({ rowHeight: 50, reserve: 100 }));
    act(() => result.current.listRef(element));
    act(() => result.current.setPage(3)); // rows 41-60

    setHeight(600); // 10 rows: row 41 is on page 5
    act(() => {
      window.dispatchEvent(new Event('resize'));
    });
    await new Promise((resolve) => setTimeout(resolve, 200));

    expect(result.current.pageSize).toBe(10);
    expect(result.current.page).toBe(5);
  });

  it('goes back to page 1 when the filter changes', () => {
    const { result, rerender } = renderHook(({ filter }) => usePagination({ rowHeight: 50, resetOn: [filter] }), {
      initialProps: { filter: 'all' },
    });
    act(() => result.current.setPage(4));
    rerender({ filter: 'pending' });
    expect(result.current.page).toBe(1);
  });

  it('slices one page out of a full list', () => {
    expect(pageOf([1, 2, 3, 4, 5, 6, 7], 2, 3)).toEqual([4, 5, 6]);
  });
});
