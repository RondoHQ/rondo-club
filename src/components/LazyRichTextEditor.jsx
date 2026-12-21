import { lazy, Suspense } from 'react';

const RichTextEditor = lazy(() => import('./RichTextEditor'));

/** The editor library is larger than most pages: load it only once an editor is on screen. */
export default function LazyRichTextEditor(props) {
  return (
    <Suspense fallback={
      <div
        className="border border-gray-300 dark:border-gray-600 rounded-md p-3 animate-pulse bg-gray-100 dark:bg-gray-700"
        style={{ minHeight: props.minHeight ?? '120px' }}
      />
    }>
      <RichTextEditor {...props} />
    </Suspense>
  );
}
