export const TEST_CODE = 'RONDO-TEST:0123456789.Abc_xyz';

// Re-arm only after seeing empty frames, never just because decoding was slow.
export function cameraGate() {
  let previous = '',
    absentSince = null;
  return (value, now) => {
    if (!value) {
      absentSince ??= now;
      if (now - absentSince >= 650) previous = '';
      return false;
    }
    absentSince = null;
    if (previous === value) return false;
    previous = value;
    return true;
  };
}

// A gap in a keyboard transmission invalidates the entire line, including its suffix.
export function keyboardGate() {
  let line = '',
    last = 0,
    broken = false;
  return (key, now) => {
    if (line && now - last > 800) broken = true;
    last = now;
    if (key === 'Enter') {
      const code = broken ? null : line;
      broken = false;
      line = '';
      return code;
    }
    if (key.length !== 1 || line.length >= 4096) broken = true;
    if (!broken) line += key;
    return '';
  };
}

const reasons = {
  revoked: 'Deze pas is ingetrokken.',
  no_pass_right: 'Geen geldig pasrecht.',
  former: 'Geen lid meer.',
  expired: 'Lidmaatschap verlopen.',
  unclaimed: 'Deze gastpas is nog niet geregistreerd.',
  host_ineligible: 'De uitnodiger kan geen gastpassen gebruiken.',
  wrong_match: 'Deze gastpas is voor een andere wedstrijd.',
};
const types = {
  bondslid: 'Bondslid',
  verenigingslid: 'Verenigingslid',
  businessclub: 'Businessclub',
  awc_sponsor: 'Sponsor',
  guest: 'Gastpas',
};

export function passResult(data, register) {
  const { person, guest, admission } = data;
  const time = admission?.scanned_at
    ? ' om ' + new Date(admission.scanned_at).toLocaleTimeString('nl-NL', { timeZone: 'Europe/Amsterdam' })
    : '';
  const result = {
    name: guest?.name || person?.name,
    photo: person?.photo_thumbnail || person?.thumbnail,
    member: !!person,
    detail: [
      types[data.pass_type] || 'Ledenpas',
      guest ? 'Gast van ' + guest.host_name : person?.is_sponsor && person.company_name,
    ]
      .filter(Boolean)
      .join(' · '),
  };
  if (data.valid === false)
    return { ...result, status: 'invalid', message: reasons[data.reason] || 'Ongeldige pas' };
  if (data.valid !== true) throw new Error();
  if (!register) return { ...result, status: 'info', message: 'Geldige pas · geen registratie' };
  if (admission?.recovered) return { ...result, status: 'recovered', message: 'Eerder geregistreerd' + time };
  if (admission?.duplicate) return { ...result, status: 'used', message: 'Al gescand' + time };
  if (admission?.counted !== true) throw new Error();
  return { ...result, status: 'valid', message: 'Toegang geregistreerd' };
}
