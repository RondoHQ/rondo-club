import { useLayoutEffect, useRef } from 'react';
import { flushSync } from 'react-dom';

const STEP = 50;
const MARGIN = 1500; // Pixels below the viewport that are rendered ahead of scrolling.

/**
 * Empty last row that keeps the full height of the table, so the scrollbar, footer and
 * restored scroll position stay in place. Asks for more rows when it nears the viewport.
 */
export default function RowSpacer({ rendered, hidden, setLimit }) {
  const ref = useRef(null);

  useLayoutEffect(() => {
    const spacer = ref.current;
    const top = spacer.getBoundingClientRect().top;
    const rowHeight = (top - spacer.parentElement.getBoundingClientRect().top) / rendered;
    spacer.style.height = `${rowHeight * hidden}px`;

    // Listens during capture because desktop scrolls inside <main> and phones scroll the page.
    const fill = (update) => {
      const missing = window.innerHeight + MARGIN - spacer.getBoundingClientRect().top;
      if (rowHeight > 0 && missing > 0) {
        update(rendered + Math.max(STEP, Math.ceil(missing / rowHeight)));
      }
    };
    // Synchronous, so no empty area is painted and printing sees every row.
    // eslint-disable-next-line @eslint-react/dom-no-flush-sync -- beforeprint and native find read the DOM before React's next paint.
    const setLimitNow = (limit) => flushSync(() => setLimit(limit));
    const handleScroll = () => fill(setLimitNow);
    const showAll = () => setLimitNow(Infinity);
    const handleKeyDown = (event) => {
      if ((event.ctrlKey || event.metaKey) && event.key?.toLowerCase() === 'f') showAll();
    };

    fill(setLimit);
    window.addEventListener('scroll', handleScroll, true);
    window.addEventListener('resize', handleScroll);
    window.addEventListener('beforeprint', showAll);
    window.addEventListener('keydown', handleKeyDown);
    return () => {
      window.removeEventListener('scroll', handleScroll, true);
      window.removeEventListener('resize', handleScroll);
      window.removeEventListener('beforeprint', showAll);
      window.removeEventListener('keydown', handleKeyDown);
    };
  }, [rendered, hidden, setLimit]);

  // Without this, browsers keep the spacer itself in view and jump along when rows are added above it.
  return <tr ref={ref} aria-hidden="true" style={{ overflowAnchor: 'none' }} />;
}
