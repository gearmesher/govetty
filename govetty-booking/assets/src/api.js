/**
 * Thin wrapper around fetch() for the govetty/v1 WP REST routes registered
 * by the GoVetty Booking plugin. Every call sends the WP REST nonce and
 * includes cookies, so the HttpOnly customer_token cookie rides along
 * automatically once /otp/verify has succeeded.
 *
 * GovettyBooking.root / GovettyBooking.nonce are localized onto the page
 * by govetty-booking.php (see wp_localize_script in the main plugin file).
 */

function getConfig() {
  if (typeof window === 'undefined' || !window.GovettyBooking) {
    throw new Error(
      'GovettyBooking config not found. Is the govetty-booking-config script enqueued on this page?'
    );
  }
  return window.GovettyBooking;
}

async function call(method, path, body) {
  const { root, nonce } = getConfig();
  const isFormEncoded = typeof body === 'string';

  const init = {
    method,
    credentials: 'same-origin',
    headers: {
      'X-WP-Nonce': nonce,
      ...getLogHeaders(path),
    },
  };

  if (body !== undefined && method !== 'GET') {
    init.headers['Content-Type'] = 'application/json';
    init.body = isFormEncoded ? body : JSON.stringify(body);
  }

  let url = root + path.replace(/^\//, '');
  if (body !== undefined && method === 'GET') {
    const qs = new URLSearchParams(body).toString();
    if (qs) url += (url.includes('?') ? '&' : '?') + qs;
  }

  const res = await fetch(url, init);
  let data = null;
  try {
    data = await res.json();
  } catch (e) {
    // Non-JSON response (shouldn't normally happen on these routes).
  }

  return { ok: res.ok, status: res.status, data: data || {} };
}

const LOG_GROUP_KEY = 'govettyBookingLogGroup';
const LOG_GROUP_IDLE_MS = 30 * 60 * 1000;
let fallbackLogGroupId = null;

function createLogGroupId() {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
    const random = Math.floor(Math.random() * 16);
    return (char === 'x' ? random : (random & 0x3) | 0x8).toString(16);
  });
}

function getLogGroupId() {
  const now = Date.now();
  try {
    const stored = JSON.parse(sessionStorage.getItem(LOG_GROUP_KEY) || 'null');
    if (
      stored &&
      typeof stored.id === 'string' &&
      /^[a-f0-9-]{36}$/i.test(stored.id) &&
      now - stored.lastSeen < LOG_GROUP_IDLE_MS
    ) {
      stored.lastSeen = now;
      sessionStorage.setItem(LOG_GROUP_KEY, JSON.stringify(stored));
      return stored.id;
    }

    const group = { id: createLogGroupId(), lastSeen: now };
    sessionStorage.setItem(LOG_GROUP_KEY, JSON.stringify(group));
    return group.id;
  } catch (e) {
    if (!fallbackLogGroupId) fallbackLogGroupId = createLogGroupId();
    return fallbackLogGroupId;
  }
}

function rotateLogGroupId() {
  const group = { id: createLogGroupId(), lastSeen: Date.now() };
  fallbackLogGroupId = group.id;
  try {
    sessionStorage.setItem(LOG_GROUP_KEY, JSON.stringify(group));
  } catch (e) {
    // Keep the new ID in memory if this browser blocks session storage.
  }
}

function getLogHeaders(path, screenOverride) {
  return {
    'X-Govetty-Log-Group-ID': getLogGroupId(),
    'X-Govetty-Page': window.location.pathname,
    'X-Govetty-Screen': screenOverride || getScreenForPath(path),
  };
}

function getScreenForPath(path) {
  const screens = {
    'otp/start': 'phoneEntry',
    'otp/verify': 'otpEntry',
    register: 'registration',
    'info/user': 'sessionCheck',
    'customer/dashboard': 'personalArea',
    'customer/phone-change-request': 'personalArea',
    'info/breeds': 'registration',
    'address/validate': 'registration',
    'address/suggest': 'registration',
    'address/place': 'registration',
    'billing/plans': 'planSelection',
    'billing/checkout': 'planSelection',
    'slot/available': 'slotSelection',
    'slot/reserve': 'slotSelection',
    'slot/book': 'bookingConfirmation',
    'customer/attach-pet': 'petRegistration',
    'customer/detach-pet': 'personalArea',
    'conference-token': 'personalArea',
    'image/upload': 'petRegistration',
    'image/assign': 'petProfile',
    'billing/confirm-return': 'paymentReturn',
    'billing/change-card': 'personalArea',
    'billing/card-update-status': 'personalArea',
  };
  return screens[path.replace(/^\//, '')] || 'unknown';
}

export const api = {
  otpStart: (phone) => call('POST', 'otp/start', { phone }),
  otpVerify: (phone, code) => call('POST', 'otp/verify', { phone, code }),
  register: (payload) => call('POST', 'register', payload),
  infoUser: () => call('GET', 'info/user'),
  dashboard: () => call('GET', 'customer/dashboard'),
  phoneChangeRequest: (requestedPhone) =>
    call('POST', 'customer/phone-change-request', { requested_phone: requestedPhone }),
  infoBreeds: () => call('GET', 'info/breeds'),
  addressValidate: (address) => call('POST', 'address/validate', { address }),
  addressSuggest: (input, session) => call('GET', 'address/suggest', { input, session }),
  addressPlace: (placeId, session) => call('GET', 'address/place', { place_id: placeId, session }),
  billingPlans: (petId) => call('GET', 'billing/plans', { pet_id: petId }),
  billingCheckout: (planKey, petIds) =>
    call('POST', 'billing/checkout', { plan_key: planKey, pet_ids: petIds }),
  slotAvailable: (petCount) => call('GET', 'slot/available', { pet_count: petCount }),
  slotReserve: (petId, slot) =>
    call('POST', 'slot/reserve', {
      pet_id: petId,
      vet_id: slot.vet_id ?? slot.id_veterinary,
      date: slot.date,
      time_start: slot.time_start,
      time_end: slot.time_end,
    }),
  slotBook: async (petId, slotId) => {
    const result = await call('POST', 'slot/book', { pet_id: petId, slot_id: slotId });
    if (result.ok && result.data.status === 'ok' && result.data.join_url) {
      rotateLogGroupId();
    }
    return result;
  },
  attachPet: (payload) => call('POST', 'customer/attach-pet', payload),
  detachPet: (petId) => call('POST', 'customer/detach-pet', { pet_id: petId }),
  conferenceToken: (petId) => call('GET', 'conference-token', { pet_id: petId }),
  imageUpload: (file) => {
    const { root, nonce } = getConfig();
    const form = new FormData();
    form.append('image', file);
    return fetch(root + 'image/upload', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-WP-Nonce': nonce, ...getLogHeaders('image/upload') },
      body: form,
    }).then(async (res) => {
      const data = await res.json().catch(() => ({}));
      return { ok: res.ok, status: res.status, data };
    });
  },
  // Streams a stored pet photo through the plugin (the CPP API needs the
  // server-side token, so <img src> can't hit it directly). Resolves to a
  // blob: URL, or null if the image isn't available.
  petImage: async (imageId) => {
    const { root, nonce } = getConfig();
    try {
      const res = await fetch(root + 'image/' + encodeURIComponent(imageId), {
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': nonce, ...getLogHeaders('image/get', 'petProfile') },
      });
      if (!res.ok) return null;
      return URL.createObjectURL(await res.blob());
    } catch (e) {
      return null;
    }
  },
  imageAssign: (imageId, petId) =>
    call('POST', 'image/assign', { image_id: imageId, pet_id: petId }),
  confirmReturn: (checkoutRef, outcome) =>
    call('POST', 'billing/confirm-return', { checkout_ref: checkoutRef, outcome }),
  changeCard: () => call('POST', 'billing/change-card'),
  cardUpdateStatus: (sessionId) => call('GET', 'billing/card-update-status', { session_id: sessionId }),
};

// -----------------------------------------------------------------------
// Continuation storage: survives the full-page redirect to Stripe and back.
// Only holds non-sensitive UI-flow state (which pet, which plan variant) --
// never the customer_token, which stays server-side in the HttpOnly cookie.
// -----------------------------------------------------------------------

const CONTINUATION_KEY = 'govettyBookingContinuation';

export function saveContinuation(data) {
  try {
    sessionStorage.setItem(CONTINUATION_KEY, JSON.stringify(data));
  } catch (e) {
    // sessionStorage unavailable (private browsing etc.) -- non-fatal,
    // the payment-success screen will just fall back to a generic state.
  }
}

export function readContinuation() {
  try {
    const raw = sessionStorage.getItem(CONTINUATION_KEY);
    return raw ? JSON.parse(raw) : null;
  } catch (e) {
    return null;
  }
}

export function clearContinuation() {
  try {
    sessionStorage.removeItem(CONTINUATION_KEY);
  } catch (e) {
    /* noop */
  }
}
