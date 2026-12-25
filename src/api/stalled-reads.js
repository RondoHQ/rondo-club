// A mobile connection can die without closing: the request stays pending for
// minutes and its page keeps loading. When nothing arrives for a while, send
// the same read once more and use whichever answers first. The first request is
// not aborted, so a server that is only slow still answers it on time.
const stalledAfter = 10000;

// Reads that rebuild large caches, call another service or produce a file.
const slowStalledAfter = 60000;
const slowRead = /\/(?:fees|volunteer-[a-z-]+|newsletter|lettermint|twelve|rabobank|narrowcasting)(?:[/?]|$)|\/export\b/;

export function recoverStalledReads(send) {
  return config => {
    const method = config.method || 'get';
    // Writes are never repeated. Reads with their own timeout fail and retry by themselves.
    if (method.toLowerCase() !== 'get' || config.timeout || config.signal) return send(config);

    const limit = config.responseType === 'blob' || slowRead.test(config.url) ? slowStalledAfter : stalledAfter;
    return new Promise((resolve, reject) => {
      const attempts = [];
      let timer;
      const attempt = (url, onDownloadProgress) => {
        const controller = new AbortController();
        attempts.push(controller);
        const settle = finish => result => {
          clearTimeout(timer);
          finish(result);
          for (const other of attempts) if (other !== controller) other.abort();
        };
        send({ ...config, url, onDownloadProgress, signal: controller.signal }).then(settle(resolve), settle(reject));
      };
      const watch = () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
          if (!navigator.onLine) return watch();
          // Browsers let an identical URL wait for the pending one's cache entry.
          attempt(`${config.url}${config.url.includes('?') ? '&' : '?'}_retry=1`);
        }, limit);
      };
      attempt(config.url, () => { if (attempts.length === 1) watch(); });
      watch();
    });
  };
}
