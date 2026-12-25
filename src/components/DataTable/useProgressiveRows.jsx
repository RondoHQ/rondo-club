import { useState } from 'react';
import RowSpacer from './RowSpacer';

const INITIAL_ROWS = 100; // Tables up to this length render completely.

/**
 * Renders the first rows of a long table and adds the rest while scrolling.
 * Rendered rows stay in the DOM, so focus and row heights are never lost.
 *
 * Only what is drawn is limited: keep using `rows` for totals, exports and selection.
 *
 * @param {Array} rows - All rows, filtered and sorted
 * @param {string} resetKey - Start again from the first rows when this changes (sorting, filters)
 * @returns {{ visibleRows: Array, spacer: ReactNode }} Render `spacer` after the rows in <tbody>;
 *   it is null when every row is rendered. Set `aria-rowcount` on the table while it is not.
 */
export function useProgressiveRows(rows, resetKey) {
  const [limit, setLimit] = useState(INITIAL_ROWS);
  const [previousKey, setPreviousKey] = useState(resetKey);
  if (previousKey !== resetKey) {
    setPreviousKey(resetKey);
    setLimit(INITIAL_ROWS);
  }

  const hidden = Math.max(0, rows.length - limit);

  return {
    visibleRows: hidden > 0 ? rows.slice(0, limit) : rows,
    spacer: hidden > 0 ? <RowSpacer rendered={limit} hidden={hidden} setLimit={setLimit} /> : null,
  };
}
