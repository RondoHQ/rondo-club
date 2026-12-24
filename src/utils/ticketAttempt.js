// One outstanding receipt per tab, operator and station. Never persist the bearer code.
export function ticketAttempt(user, { event, session, point }) {
  const key = ['rondo-scan', user, event, session, point].join('/');
  return {
    load() {
      try {
        const { order, request } = JSON.parse(sessionStorage.getItem(key) || '{}');
        if (
          Number.isSafeInteger(order) &&
          order > 0 &&
          /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(request)
        ) {
          return { order, request };
        }
      } catch {
        // Storage is optional on shared and private devices.
      }
      return null;
    },
    remember({ code, request }) {
      const match = /^rondo-ticket:([1-9]\d*):[1-9]\d*:[a-f0-9]{64}$/.exec(code);
      if (!match || !Number.isSafeInteger(Number(match[1]))) return null;
      const receipt = { order: Number(match[1]), request };
      try {
        sessionStorage.setItem(key, JSON.stringify(receipt));
      } catch {
        // The current page can still recover using its in-memory receipt.
      }
      return receipt;
    },
    clear() {
      try {
        sessionStorage.removeItem(key);
      } catch {
        // No persisted receipt.
      }
    },
  };
}
