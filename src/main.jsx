import { matchesAccount } from './api/accountSnapshot';
import { reportError, reportReactError } from './utils/error-monitoring';
import ReactDOM from 'react-dom/client';
import { RouterProvider } from 'react-router-dom';
import { QueryClient, QueryClientProvider, onlineManager } from '@tanstack/react-query';
import router from './router';
import { preloadPageData } from './api/pageQueries';
import { preloadPage } from './lazyPages';
import '@fontsource/montserrat/600.css';  // Semi-bold for headings
import '@fontsource/montserrat/700.css';  // Bold for headings
import './index.css';

// Configure TanStack Query to use browser online/offline events
onlineManager.setEventListener((setOnline) => {
  const handleOnline = () => setOnline(true);
  const handleOffline = () => setOnline(false);

  window.addEventListener('online', handleOnline);
  window.addEventListener('offline', handleOffline);

  return () => {
    window.removeEventListener('online', handleOnline);
    window.removeEventListener('offline', handleOffline);
  };
});

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 5 * 60 * 1000, // 5 minutes
      refetchOnWindowFocus: false, // Prevents refetch on tab switch
      refetchOnMount: false, // Prevents refetch when component remounts with cached data
      refetchOnReconnect: false, // Prevents refetch on network reconnection
      retry: 1,
    },
  },
});

// Everything the first render needs has arrived; lazy pages watch their own chunk.
window.rondoEntryLoaded?.();

const rootElement = document.getElementById('root');

if (rootElement) {
  if (window.rondoConfig?.isLoggedIn) {
    preloadPage(window.location.pathname);
    if (matchesAccount(window.__rondoAccount, window.rondoConfig.userId)) {
      const { pathname, search } = window.location;
      preloadPageData(queryClient, pathname, window.__rondoAccount, new URLSearchParams(search).get('status'), window.__rondoProfile);
    }
  }
  delete window.__rondoProfile;
  try {
    ReactDOM.createRoot(rootElement, {
      onUncaughtError: reportReactError,
      onCaughtError: reportReactError,
    }).render(
      <QueryClientProvider client={queryClient}>
        <RouterProvider router={router} />
      </QueryClientProvider>
    );
  } catch (error) {
    reportError(error);
    rootElement.innerHTML = '<div style="padding: 20px; color: red;"><h1>Error Loading Application</h1><p>Please check the browser console for details.</p></div>';
  }
}
