export const methods = { pin: 'Pin', cash: 'Contant', ideal: 'iDEAL via QR-code' };
const money = new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' });
export const euros = (cents) => money.format(cents / 100);
