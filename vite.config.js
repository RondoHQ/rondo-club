import { defineConfig, normalizePath } from 'vite';
import { sentryVitePlugin } from '@sentry/vite-plugin';
import { readFileSync } from 'node:fs';
const themeVersion = JSON.parse(readFileSync(new URL('./package.json', import.meta.url))).version;
const release = `rondo-club@${themeVersion}`;
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import { VitePWA } from 'vite-plugin-pwa';
import { resolve } from 'path';

// Keep the app entry and the helpers shared by the profile and other pages in
// one module. Follow only static imports so dialogs and the profile page itself
// remain lazy. Package dependencies are grouped by Rolldown.
function appChunk() {
  const root = normalizePath(resolve(__dirname, 'src')) + '/';
  const initial = new Set();
  const profile = new Set();
  function collect(id, context, modules) {
    if (modules.has(id)) return;
    modules.add(id);
    for (const dependency of context.getModuleInfo(id)?.importedIds ?? []) {
      if (dependency.startsWith(root)) collect(dependency, context, modules);
    }
  }
  return (id, context) => {
    if (!initial.size) {
      collect(root + 'main.jsx', context, initial);
      collect(root + 'pages/People/PersonDetail.jsx', context, profile);
    }
    if (initial.has(id) || (profile.has(id) && context.getModuleInfo(id)?.importers.length > 1)) {
      return 'shell';
    }
  };
}

export default defineConfig({
  plugins: [
    ...(process.env.SENTRY_AUTH_TOKEN ? [sentryVitePlugin({
      url: 'https://errors.rondo.club/', org: 'rondo', project: 'rondo-react',
      authToken: process.env.SENTRY_AUTH_TOKEN, telemetry: false,
      // The browser reads its release from window.rondoConfig. Compiling it in would
      // rename nearly every JavaScript file on each version bump.
      release: { name: release, inject: false, setCommits: { auto: true } },
      sourcemaps: { filesToDeleteAfterUpload: ['dist/**/*.map'] },
    })] : []),
    tailwindcss(),
    react(),
    VitePWA({
      registerType: 'prompt',
      // Registration happens in src/components/ReloadPrompt.jsx; the meta tags
      // and the manifest link are injected by PHP (functions.php) because
      // WordPress renders the shell, not an index.html the plugin can transform.
      injectRegister: null,

      // The manifest is served by WordPress at /manifest.webmanifest so its name
      // can follow the site title per deployment. See rondo_render_manifest().
      manifest: false,

      // WordPress serves the generated worker at /sw.js. Keeping the PWA base
      // separate from Vite's asset base makes the virtual registration module
      // use that root URL, which may control the complete application.
      base: '/',
      scope: '/',

      workbox: {
        sourcemap: false,
        // vite-plugin-pwa defaults navigateFallback to 'index.html'. That default
        // is wrong twice over here: WordPress renders the shell (there is no
        // index.html in the build, so createHandlerBoundToURL would throw and
        // kill the worker on startup), and a NavigationRoute would answer every
        // navigation from cache. The navigation route is defined under
        // runtimeCaching below instead.
        navigateFallback: undefined,
        // The generated file still lives in dist/, but WordPress exposes it at
        // /sw.js. Inline Workbox so relative imports do not incorrectly resolve
        // at the site root, and keep precache URLs pointing at dist assets.
        inlineWorkboxRuntime: true,
        modifyURLPrefix: {
          '': '/wp-content/themes/rondo-club/dist/',
        },
        // Keep the install burst small: only precache the app shell. Lazy page
        // chunks are cached when they are actually visited instead of making
        // every new user download the complete application up front. Icons are not
        // listed: every page and the manifest load them from public/icons/.
        globPatterns: [
          'assets/montserrat-latin-{600,700}-normal-*.woff2',
          'assets/main-*.css',
          'assets/{main,vendor,rolldown-runtime}-*.js',
          'offline.html',
        ],
        // The hash in these file names already identifies the content. Without a
        // revision Workbox may take them from the browser's HTTP cache, instead of
        // downloading again what the page has just loaded. The pattern is matched
        // after modifyURLPrefix, so it needs the dist/ path.
        dontCacheBustURLsMatching: /\/dist\/assets\//,
        cleanupOutdatedCaches: true,
        runtimeCaching: [
          {
            urlPattern: /\/wp-content\/themes\/rondo-club\/dist\/assets\/.*\.(?:js|css|woff2)$/i,
            handler: 'CacheFirst',
            options: {
              cacheName: 'rondo-assets',
              expiration: {
                maxEntries: 150,
                maxAgeSeconds: 60 * 60 * 24 * 365,
              },
              cacheableResponse: {
                statuses: [0, 200],
              },
            },
          },
          {
            // Release checks, contact rosters and private worklists need fresh network data.
            urlPattern: /\/wp-json\/rondo\/v1\/(?:surveys|public-surveys|version|app-access|my-teams|my-committees|volunteer-assignments|tournaments\/payments)(?:[/?]|$)/i,
            handler: 'NetworkOnly',
          },
          {
            // Account switches share the browser but must never share private API responses.
            urlPattern: /\/wp-json\/.*/i,
            handler: 'NetworkOnly',
          },
          {
            // WordPress renders the app shell per request — nonce, window.rondoConfig,
            // dashboard preload — so navigations MUST hit the network. Do not use
            // workbox's navigateFallback here: it binds a NavigationRoute to the
            // precached offline page and answers every navigation from cache,
            // online or not, which replaces the entire app with "je bent offline".
            // precacheFallback only kicks in when the network request actually fails.
            urlPattern: ({ request, url }) => request.mode === 'navigate'
              && !url.pathname.startsWith('/wp-admin')
              && !url.pathname.startsWith('/wp-login')
              && !url.pathname.startsWith('/wp-json'),
            handler: 'NetworkOnly',
            options: {
              precacheFallback: {
                fallbackURL: '/wp-content/themes/rondo-club/dist/offline.html',
              },
            },
          },
        ],
      },
      // Public assets are included through globPatterns so modifyURLPrefix is
      // applied consistently when the worker is served from /sw.js.
      includeAssets: [],
    }),
  ],

  // Base path for production builds - WordPress theme location
  base: '/wp-content/themes/rondo-club/dist/',

  // Inject build timestamp for version checking
  define: {
    __BUILD_TIME__: JSON.stringify(new Date().toISOString()),
  },

  // Build configuration
  build: {
    // Output to dist folder
    outDir: 'dist',
    sourcemap: 'hidden',

    // Generate manifest for WordPress to read
    manifest: true,

    // Files import each other by a fixed name; dist/importmap.json maps those
    // names to the hashed files, so editing one file does not rename the files
    // that import it. functions.php must print this map, or the app cannot start.
    chunkImportMap: process.env.RONDO_CHUNK_IMPORT_MAP === '1',

    // Entry point
    rollupOptions: {
      input: resolve(__dirname, 'src/main.jsx'),
      output: {
        codeSplitting: {
          groups: [
            // Keep stable libraries cacheable across releases. Group the remaining
            // static imports so the shell doesn't wait on individual helper files.
            {
              name: 'vendor',
              test: /[\\/]node_modules[\\/](?:react|react-dom|react-router|react-router-dom|@tanstack[\\/](?:react-query|query-core)|lucide-react|@icons-pack|date-fns|axios|react-hook-form|@sentry|web-vitals|react-simple-pull-to-refresh)[\\/]/,
            },
            { name: appChunk() },
          ],
        },
      },
    },

    // Don't empty outDir (preserves other files)
    emptyOutDir: true,
  },

  // Development server
  server: {
    port: 5173,
    strictPort: true,

    // Allow WordPress to access dev server
    cors: true,

    // HMR configuration
    hmr: {
      host: 'localhost',
    },
  },

  // Resolve aliases
  resolve: {
    alias: {
      '@': resolve(__dirname, 'src'),
    },
  },
});
