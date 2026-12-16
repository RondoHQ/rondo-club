// wp_localize_script serializes scalar configuration values as strings, while
// the account and profile embedded by PHP contain numeric WordPress IDs.
export function matchesAccount(account, configuredId) {
  const id = account?.id;
  return Number.isSafeInteger(id) && id > 0 && String(id) === String(configuredId);
}
