import React, { useEffect, useState } from 'react';
import { api } from './api';
import { Shell, ErrorBanner, Loading, Modal, Toast, errorMessage } from './components/shared/UI';

// Mirrors PlanSelection.jsx's PLAN_INFO names -- kept as a small local copy
// rather than a shared import since this only needs the display name, not
// the fuller pricing-screen copy. Keep these two in sync if plan naming
// changes.
const PLAN_NAMES = {
  single_call: 'One-Time Call',
  single_pet_monthly: 'Monthly Subscription',
  single_pet_yearly: 'Annual Subscription',
  multi_pet_monthly: 'Monthly Subscription',
  multi_pet_yearly: 'Annual Subscription',
};

const SUBSCRIPTION_NAMES = {
  MONTHLY: 'Monthly plan',
  YEARLY: 'Annual plan',
};

// The local checkout-events log records what this widget saw happen, not a
// confirmed payment (see Govetty_Data_Store's docblock) -- label statuses
// honestly rather than implying a verified charge.
const STATUS_LABELS = {
  initiated: 'Checkout started',
  returned_success: 'Checkout completed',
  returned_cancelled: 'Checkout cancelled',
};

// Sidebar nav -- matches the client's dashboard mockup section-for-section.
// Pets, Subscriptions, Account & Billing and (most of) Appointments and
// Notifications are backed by real account data; Medical Records and Help
// & Support, plus a few actions within the others (reschedule, cancel,
// change plan, communication preferences), have no backend yet and are
// placeholders -- see openPlaceholder() below.
const NAV_ITEMS = [
  { key: 'overview', label: 'Overview' },
  { key: 'pets', label: 'My Pets' },
  { key: 'appointments', label: 'Appointments' },
  { key: 'subscriptions', label: 'Subscriptions' },
  { key: 'records', label: 'Medical Records' },
  { key: 'account', label: 'Account & Billing' },
  { key: 'notifications', label: 'Notifications' },
  { key: 'support', label: 'Help & Support' },
];

function formatPrice(cents) {
  if (cents === null || cents === undefined) return '—';
  return `$${(cents / 100).toFixed(2)}`;
}

function formatDate(mysqlDatetime) {
  if (!mysqlDatetime) return '—';
  // WP's current_time('mysql') string, e.g. "2026-09-29 14:32:00" -- treat
  // as local (site) time, which is close enough for a display date here.
  const iso = mysqlDatetime.replace(' ', 'T');
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return mysqlDatetime;
  return d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
}

function formatAppointmentDate(date) {
  if (!date) return '';
  const [year, month, day] = date.split('-').map(Number);
  const value = new Date(year, month - 1, day);
  if (Number.isNaN(value.getTime())) return date;
  return value.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
}

function formatPetSubscription(pet) {
  if (!pet.subscription_active) return '';
  const name = SUBSCRIPTION_NAMES[String(pet.subscription_type || '').toUpperCase()];
  if (!name) return '';
  const renewalDate = formatAppointmentDate(pet.subscription_renewal_date);
  return `${name}${renewalDate ? ` · Renewal date: ${renewalDate}` : ''}`;
}

function dateInTimezone(timeZone, timestamp) {
  try {
    const options = {
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
    };
    if (timeZone) options.timeZone = timeZone;
    const parts = new Intl.DateTimeFormat('en-CA', options).formatToParts(new Date(timestamp));
    const values = Object.fromEntries(parts.map(({ type, value }) => [type, value]));
    return `${values.year}-${values.month}-${values.day}`;
  } catch {
    const date = new Date(timestamp);
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
  }
}

// Phone changes aren't applied immediately -- the client wants a web admin
// to approve them first, so this submits a request rather than calling a
// "change my phone" endpoint. See class-govetty-data-store.php's docblock
// for the caveat on what an approval actually does today.
function PhoneEditor({ phone, phoneRequest, onSubmitted }) {
  const [editing, setEditing] = useState(false);
  const [value, setValue] = useState(phone || '');
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState(null);

  const pending = phoneRequest && phoneRequest.status === 'pending';

  const handleSave = async () => {
    setSubmitting(true);
    setError(null);
    const res = await api.phoneChangeRequest(value);
    setSubmitting(false);
    if (res.ok) {
      setEditing(false);
      onSubmitted(res.data.request);
    } else {
      setError(res.data.message || 'request_failed');
    }
  };

  if (pending) {
    return (
      <>
        <dd>{phone}</dd>
        <dd className="gv-hint gv-pa-phone-pending">
          Change to {phoneRequest.requested_phone} submitted -- waiting on admin approval.
        </dd>
      </>
    );
  }

  if (!editing) {
    return (
      <dd>
        {phone}{' '}
        <button type="button" className="gv-btn-link gv-pa-phone-edit" onClick={() => setEditing(true)}>
          Edit
        </button>
      </dd>
    );
  }

  return (
    <dd className="gv-pa-phone-editor">
      <input
        type="tel"
        className="gv-input gv-pa-phone-input"
        value={value}
        onChange={(e) => setValue(e.target.value)}
        disabled={submitting}
      />
      <button type="button" className="gv-btn gv-btn-secondary gv-pa-phone-btn" onClick={handleSave} disabled={submitting}>
        {submitting ? 'Submitting…' : 'Submit for approval'}
      </button>
      <button
        type="button"
        className="gv-btn-link gv-pa-phone-btn"
        onClick={() => {
          setEditing(false);
          setValue(phone || '');
          setError(null);
        }}
        disabled={submitting}
      >
        Cancel
      </button>
      {error && <p className="gv-hint">{errorMessage(error)}</p>}
      <p className="gv-hint">Phone number changes are reviewed by our team before they take effect.</p>
    </dd>
  );
}

function PetImageUpload({ pet, booked, onUpdated }) {
  const [uploading, setUploading] = useState(false);
  const [error, setError] = useState(null);
  const [preview, setPreview] = useState(null);
  const [savedUrl, setSavedUrl] = useState(null);
  const hasImage = !!pet.image_id;

  // Load the photo already on file (if any) so it can sit at the top of
  // the pet card. Falls back to the initial-letter tile when there isn't
  // one or it can't be fetched.
  useEffect(() => {
    let cancelled = false;
    let objectUrl = null;
    if (!pet.image_id) {
      setSavedUrl(null);
      return undefined;
    }
    api.petImage(pet.image_id).then((url) => {
      objectUrl = url;
      if (cancelled) {
        if (url) URL.revokeObjectURL(url);
      } else {
        setSavedUrl(url);
      }
    });
    return () => {
      cancelled = true;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [pet.image_id]);

  const handleFile = async (e) => {
    const file = e.target.files[0];
    if (!file) return;
    setUploading(true);
    setError(null);

    const uploadRes = await api.imageUpload(file);
    if (!uploadRes.ok) {
      setUploading(false);
      setError(uploadRes.data.message || 'upload_failed');
      return;
    }

    const assignRes = await api.imageAssign(uploadRes.data.image_id, pet.id);
    setUploading(false);
    if (assignRes.ok) {
      setPreview(URL.createObjectURL(file));
      onUpdated(pet.id, uploadRes.data.image_id);
    } else {
      setError(assignRes.data.message || 'assign_failed');
    }
  };

  const shownUrl = preview || savedUrl;

  return (
    <>
      <div className="gv-pa-pet-photo">
        {shownUrl ? (
          <img src={shownUrl} alt={pet.name ? `Photo of ${pet.name}` : 'Pet photo'} />
        ) : (
          <span className="gv-pa-pet-initial" aria-hidden="true">
            {(pet.name || '?').trim().charAt(0).toUpperCase()}
          </span>
        )}
        {booked && <span className="gv-pa-booked-badge">Booked</span>}
      </div>
      <div className="gv-pet-photo">
        <label className="gv-upload-dropzone gv-upload-dropzone-sm" htmlFor={`gv-pa-photo-${pet.id}`}>
          {uploading ? 'Uploading…' : hasImage || preview ? 'Replace photo' : 'Add a photo'}
        </label>
        <input
          id={`gv-pa-photo-${pet.id}`}
          type="file"
          accept="image/jpeg,image/png"
          style={{ display: 'none' }}
          onChange={handleFile}
        />
        {error && <p className="gv-hint">Couldn't upload that image -- try again in a moment.</p>}
      </div>
    </>
  );
}

// "Book" for one pet: the booking page with that pet already chosen (see
// bookingMachine.js, govetty_pet). Slot selection, plan and payment follow
// the same flow as "Talk to a Vet Now".
function bookUrl(petId) {
  const base = (window.GovettyBooking && window.GovettyBooking.bookingUrl) || '/';
  return base + (base.includes('?') ? '&' : '?') + 'govetty_pet=' + encodeURIComponent(petId);
}

function addPetUrl() {
  const base = (window.GovettyBooking && window.GovettyBooking.bookingUrl) || '/';
  return base + (base.includes('?') ? '&' : '?') + 'govetty_action=add_pet';
}

// The CRM builds its own success/cancel addresses from the single
// return_url the change-card request sends it (return_url?card_update=
// success&session_id=... or ?card_update=canceled) -- these just land back
// on this same page, so read and clear them once rather than routing
// through index.jsx like the booking flow's govetty_step does.
const CARD_UPDATE_POLL_MS = 2500;
const CARD_UPDATE_MAX_POLLS = 8;

function clearCardUpdateParams() {
  const url = new URL(window.location.href);
  url.searchParams.delete('card_update');
  url.searchParams.delete('session_id');
  window.history.replaceState({}, '', url.toString());
}

// card_update/session_id round-trip through the URL, which the client's
// own spec notes "can be changed by anyone" -- this is the real
// confirmation, polling while the CRM is still mid-update.
async function pollCardUpdateStatus(sessionId, attempt, setCardUpdate) {
  const res = await api.cardUpdateStatus(sessionId);
  if (!res.ok || res.data.status !== 'ok') {
    setCardUpdate({ kind: 'try_again' });
    return;
  }
  const { card_update: cardUpdateState, payment_due: paymentDue } = res.data;
  if (cardUpdateState === 'completed') {
    setCardUpdate({ kind: 'completed', paymentDue: !!paymentDue });
  } else if (cardUpdateState === 'processing' && attempt < CARD_UPDATE_MAX_POLLS) {
    window.setTimeout(() => pollCardUpdateStatus(sessionId, attempt + 1, setCardUpdate), CARD_UPDATE_POLL_MS);
  } else {
    setCardUpdate({ kind: 'try_again' });
  }
}

function CardUpdateBanner({ cardUpdate }) {
  if (!cardUpdate) return null;
  if (cardUpdate.kind === 'checking') {
    return <Loading label="Confirming your card update…" />;
  }
  if (cardUpdate.kind === 'completed') {
    return (
      <p className="gv-hint gv-pa-card-msg">
        Your card was updated.
        {cardUpdate.paymentDue ? ' Your outstanding balance is being charged to it now.' : ''}
      </p>
    );
  }
  if (cardUpdate.kind === 'canceled') {
    return <p className="gv-hint gv-pa-card-msg">The card was not updated. Your current card stays in use.</p>;
  }
  if (cardUpdate.kind === 'try_again') {
    return <p className="gv-hint gv-pa-card-msg">We couldn't confirm the card update.</p>;
  }
  if (cardUpdate.kind === 'error') {
    return <p className="gv-hint gv-pa-card-msg">{errorMessage(cardUpdate.code)}</p>;
  }
  return null;
}

export default function PersonalArea() {
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [customer, setCustomer] = useState(null);
  const [pets, setPets] = useState([]);
  const [payments, setPayments] = useState([]);
  const [phoneRequest, setPhoneRequest] = useState(null);
  const [bookingTimezone, setBookingTimezone] = useState('');
  const [clock, setClock] = useState(Date.now());
  const [cardUpdate, setCardUpdate] = useState(null);
  const [cardBusy, setCardBusy] = useState(false);
  const [screen, setScreen] = useState('overview');
  const [apptTab, setApptTab] = useState('upcoming');
  const [placeholder, setPlaceholder] = useState(null);
  const [toast, setToast] = useState(null);
  const [prefs, setPrefs] = useState({ emailReminders: true, smsReminders: true, marketing: false });

  // Shared stand-in for any action the mockup shows but that has no
  // backend yet (reschedule, cancel, change plan, medical records
  // requests, support submissions). Explains plainly that nothing was
  // sent anywhere rather than faking a confirmation.
  const openPlaceholder = (title, body) => setPlaceholder({ title, body });

  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    const outcome = params.get('card_update');
    if (!outcome) return;
    const sessionId = params.get('session_id');
    clearCardUpdateParams();
    // The Change card button only lives on the Account & Billing screen,
    // so land there on return from Stripe -- otherwise the confirmation
    // banner would update state the customer can't see.
    setScreen('account');

    if (outcome === 'canceled') {
      setCardUpdate({ kind: 'canceled' });
    } else if (outcome === 'success' && sessionId) {
      setCardUpdate({ kind: 'checking' });
      pollCardUpdateStatus(sessionId, 0, setCardUpdate);
    }
  }, []);

  const handleChangeCard = async () => {
    setCardBusy(true);
    setCardUpdate(null);
    const res = await api.changeCard();
    if (res.ok && res.data.url) {
      window.location.href = res.data.url;
    } else {
      setCardBusy(false);
      setCardUpdate({ kind: 'error', code: res.data.message });
    }
  };

  useEffect(() => {
    const interval = window.setInterval(() => setClock(Date.now()), 60 * 1000);
    return () => window.clearInterval(interval);
  }, []);

  useEffect(() => {
    (async () => {
      const res = await api.dashboard();
      setLoading(false);
      if (res.ok) {
        setCustomer(res.data.customer || null);
        setPets(res.data.pets || []);
        setPayments(res.data.payments || []);
        setPhoneRequest(res.data.phone_request || null);
        setBookingTimezone(res.data.booking_timezone || '');
      } else {
        setError(res.data.message || 'not_logged_in');
      }
    })();
  }, []);

  const handlePetImageUpdated = (petId, imageId) => {
    setPets((prev) => prev.map((p) => (p.id === petId ? { ...p, image_id: imageId } : p)));
  };
  const today = dateInTimezone(bookingTimezone, clock);
  const isBooked = (pet) => !!pet.is_booked && !!pet.appointment_date && pet.appointment_date >= today;
  const bookedPets = pets.filter(isBooked);
  const upcomingCount = bookedPets.length;
  const activePlanCount = pets.filter((p) => p.subscription_active).length;

  return (
    <Shell wide showTalkToVet>
      {loading ? (
        <Loading label="Loading your account…" page />
      ) : error === 'not_logged_in' ? (
        <div>
          <p className="gv-subtitle">You're logged out. Log in with your phone number to see your account.</p>
          <a
            className="gv-btn gv-btn-primary"
            style={{ display: 'inline-block', textDecoration: 'none', textAlign: 'center' }}
            href={(window.GovettyBooking && window.GovettyBooking.loginUrl) || '/'}
          >
            Log in
          </a>
        </div>
      ) : error ? (
        <ErrorBanner code={error} />
      ) : (
        <div className="gv-pa-layout">
          <nav className="gv-pa-sidenav">
            <div className="gv-pa-sidenav-label">Client portal</div>
            {NAV_ITEMS.map((item) => (
              <button
                key={item.key}
                type="button"
                className={`gv-pa-nav-btn${screen === item.key ? ' active' : ''}`}
                onClick={() => setScreen(item.key)}
              >
                {item.label}
              </button>
            ))}
            <div className="gv-pa-sidenav-foot">
              <strong className="gv-pa-sidenav-name">
                {customer?.first_name} {customer?.last_name}
              </strong>
              <span className="gv-pa-sidenav-role">My account</span>
              {/* Delegated to the sitewide login-widget.js click handler
                  (see Govetty_Shortcodes::render_login()'s logged-in menu
                  item) -- that script is already enqueued on every page
                  and listens for [data-govetty-logout] clicks on the
                  document, so no logout logic needs to be duplicated
                  here. */}
              <button type="button" className="gv-btn-link gv-pa-sidenav-logout" data-govetty-logout="1" data-redirect="/">
                Log out
              </button>
            </div>
          </nav>

          <div className="gv-pa-content">
            <Toast message={toast} onClose={() => setToast(null)} />

            {screen === 'overview' && (
              <>
                <h1 className="gv-title">Welcome back, {customer?.first_name}!</h1>
                <p className="gv-subtitle">Here's everything you need to manage your pets' care.</p>
                <div className="gv-pa-stats">
                  <button type="button" className="gv-pa-stat-card" onClick={() => setScreen('pets')}>
                    <span className="gv-pa-stat-number">{pets.length}</span>
                    <span className="gv-pa-stat-label">Your pets</span>
                  </button>
                  <button type="button" className="gv-pa-stat-card" onClick={() => setScreen('appointments')}>
                    <span className="gv-pa-stat-number">{upcomingCount}</span>
                    <span className="gv-pa-stat-label">Upcoming appointments</span>
                  </button>
                  <button type="button" className="gv-pa-stat-card" onClick={() => setScreen('subscriptions')}>
                    <span className="gv-pa-stat-number">{activePlanCount}</span>
                    <span className="gv-pa-stat-label">Active plans</span>
                  </button>
                </div>

                <div className="gv-pa-section-head" style={{ marginTop: 24 }}>
                  <h2 className="gv-title" style={{ fontSize: 19 }}>My pets</h2>
                  <a className="gv-btn-link" href={addPetUrl()}>+ Add a pet</a>
                </div>
                {pets.length === 0 ? (
                  <p className="gv-pa-empty">We couldn't find any pets on your account.</p>
                ) : (
                  <div className="gv-pa-grid-2">
                    {pets.map((pet) => (
                      <div key={pet.id} className="gv-pa-card">
                        <p className="gv-pa-pet-name" style={{ marginBottom: 2 }}>{pet.name}</p>
                        <p className="gv-pa-pet-meta">
                          {formatPetSubscription(pet) || 'No active plan'}
                        </p>
                        <div className="gv-pa-actions">
                          {isBooked(pet) ? (
                            <span className="gv-btn-link" style={{ cursor: 'default' }}>Appointment booked</span>
                          ) : (
                            <a className="gv-btn-link" href={bookUrl(pet.id)}>Book appointment</a>
                          )}
                          <button type="button" className="gv-btn-link" onClick={() => setScreen('pets')}>
                            View profile
                          </button>
                        </div>
                      </div>
                    ))}
                  </div>
                )}

                <div className="gv-pa-section-head" style={{ marginTop: 24 }}>
                  <h2 className="gv-title" style={{ fontSize: 19 }}>Upcoming appointments</h2>
                  <button type="button" className="gv-btn-link" onClick={() => setScreen('appointments')}>
                    View all
                  </button>
                </div>
                {bookedPets.length === 0 ? (
                  <p className="gv-pa-empty">No upcoming appointments.</p>
                ) : (
                  bookedPets.map((pet) => (
                    <div key={pet.id} className="gv-pa-card">
                      <p className="gv-pa-pet-name" style={{ marginBottom: 2 }}>{pet.name}</p>
                      <p className="gv-pa-pet-meta">
                        {formatAppointmentDate(pet.appointment_date)}
                        {pet.appointment_time_start ? `, ${pet.appointment_time_start}` : ''}
                        {pet.appointment_time_end ? `–${pet.appointment_time_end}` : ''}
                      </p>
                    </div>
                  ))
                )}

                <div className="gv-pa-grid-2" style={{ marginTop: 24 }}>
                  <div className="gv-pa-card">
                    <h2 className="gv-title" style={{ fontSize: 17 }}>Medical records</h2>
                    <p className="gv-hint" style={{ marginBottom: 10 }}>
                      Access visit summaries and documents.
                    </p>
                    <button type="button" className="gv-btn-link" onClick={() => setScreen('records')}>
                      View medical records →
                    </button>
                  </div>
                  <div className="gv-pa-card">
                    <h2 className="gv-title" style={{ fontSize: 17 }}>Need a hand?</h2>
                    <p className="gv-hint" style={{ marginBottom: 10 }}>
                      Our support team is here to help.
                    </p>
                    <button type="button" className="gv-btn-link" onClick={() => setScreen('support')}>
                      Contact Vetty Support →
                    </button>
                  </div>
                </div>
              </>
            )}

            {screen === 'pets' && (
              <>
                <h1 className="gv-title">My pets</h1>
                <p className="gv-subtitle">Manage your pets, their photos and appointments.</p>
                {pets.length === 0 ? (
                  <p className="gv-subtitle">We couldn't find any pets on your account.</p>
                ) : null}
                <div className="gv-pa-pet-list">
                  {pets.map((pet) => {
                    const booked = isBooked(pet);
                    const subscription = formatPetSubscription(pet);
                    return (
                      <div key={pet.id} className="gv-pa-pet-card">
                        <PetImageUpload pet={pet} booked={booked} onUpdated={handlePetImageUpdated} />
                        <div className="gv-pa-pet-info">
                          <p className="gv-pa-pet-name">{pet.name}</p>
                          <p className="gv-pa-pet-meta">
                            {pet.type === 'dog' ? 'Dog' : pet.type === 'cat' ? 'Cat' : pet.type}
                          </p>
                          <p className="gv-pa-pet-meta">
                            {pet.token_amount > 0
                              ? `${pet.token_amount} call${pet.token_amount === 1 ? '' : 's'} available`
                              : 'No calls available'}
                          </p>
                          {subscription && <p className="gv-pa-pet-meta">{subscription}</p>}
                          {booked && (
                            <p className="gv-pa-pet-meta">
                              Appointment: {formatAppointmentDate(pet.appointment_date)}
                              {pet.appointment_time_start ? `, ${pet.appointment_time_start}` : ''}
                              {pet.appointment_time_end ? `–${pet.appointment_time_end}` : ''}
                            </p>
                          )}
                        </div>
                        {booked ? (
                          <button className="gv-btn gv-btn-primary gv-pa-pet-book" type="button" disabled>
                            Book
                          </button>
                        ) : (
                          <a className="gv-btn gv-btn-primary gv-pa-pet-book" href={bookUrl(pet.id)}>
                            Book
                          </a>
                        )}
                      </div>
                    );
                  })}
                  <a className="gv-pa-add-pet" href={addPetUrl()}>
                    <span className="gv-pa-add-pet-icon" aria-hidden="true">+</span>
                    <span>Book another pet</span>
                  </a>
                </div>
              </>
            )}

            {screen === 'appointments' && (
              <>
                <div className="gv-pa-section-head">
                  <div>
                    <h1 className="gv-title">Appointments</h1>
                    <p className="gv-subtitle">Book, manage and review your veterinary consultations.</p>
                  </div>
                  <a className="gv-btn gv-btn-primary" style={{ width: 'auto', textDecoration: 'none' }} href={addPetUrl()}>
                    + Book appointment
                  </a>
                </div>
                <div className="gv-pa-tabs">
                  <button
                    type="button"
                    className={apptTab === 'upcoming' ? 'gv-btn gv-btn-primary' : 'gv-btn gv-btn-secondary'}
                    onClick={() => setApptTab('upcoming')}
                  >
                    Upcoming
                  </button>
                  <button
                    type="button"
                    className={apptTab === 'past' ? 'gv-btn gv-btn-primary' : 'gv-btn gv-btn-secondary'}
                    onClick={() => setApptTab('past')}
                  >
                    Past
                  </button>
                </div>

                {apptTab === 'upcoming' ? (
                  bookedPets.length === 0 ? (
                    <p className="gv-pa-empty">No upcoming appointments.</p>
                  ) : (
                    bookedPets.map((pet) => (
                      <div key={pet.id} className="gv-pa-card">
                        <div className="gv-pa-row">
                          <div>
                            <p className="gv-pa-pet-name" style={{ marginBottom: 2 }}>{pet.name} · Video consultation</p>
                            <p className="gv-pa-pet-meta">
                              {formatAppointmentDate(pet.appointment_date)}
                              {pet.appointment_time_start ? `, ${pet.appointment_time_start}` : ''}
                              {pet.appointment_time_end ? `–${pet.appointment_time_end}` : ''}
                            </p>
                          </div>
                          <span className="gv-pa-tag">Upcoming</span>
                        </div>
                        <p className="gv-hint" style={{ marginTop: 10 }}>
                          You'll receive a link to join closer to your appointment time.
                        </p>
                        <div className="gv-pa-actions">
                          <button
                            type="button"
                            className="gv-btn-link"
                            onClick={() =>
                              openPlaceholder(
                                'Reschedule appointment',
                                "Rescheduling from here isn't connected yet. Please contact Vetty Support to move this appointment."
                              )
                            }
                          >
                            Reschedule
                          </button>
                          <button
                            type="button"
                            className="gv-btn-link"
                            onClick={() =>
                              openPlaceholder(
                                'Cancel appointment',
                                "Cancelling from here isn't connected yet. Please contact Vetty Support to cancel this appointment."
                              )
                            }
                          >
                            Cancel
                          </button>
                        </div>
                      </div>
                    ))
                  )
                ) : (
                  <p className="gv-pa-empty">
                    Your appointment history isn't available here yet.{' '}
                    <button type="button" className="gv-btn-link" onClick={() => setScreen('support')}>
                      Contact Vetty Support
                    </button>{' '}
                    if you need details about a past visit.
                  </p>
                )}
              </>
            )}

            {screen === 'subscriptions' && (
              <>
                <h1 className="gv-title">Subscriptions</h1>
                <p className="gv-subtitle">Manage your plans and renewals.</p>
                {pets.length === 0 ? (
                  <p className="gv-pa-empty">We couldn't find any pets on your account.</p>
                ) : (
                  pets.map((pet) => {
                    const subscriptionName = SUBSCRIPTION_NAMES[String(pet.subscription_type || '').toUpperCase()];
                    return (
                      <div key={pet.id} className="gv-pa-card">
                        <div className="gv-pa-row">
                          <p className="gv-pa-pet-name" style={{ marginBottom: 0 }}>
                            {pet.name} · {pet.subscription_active ? subscriptionName || 'Active membership' : 'No active plan'}
                          </p>
                          <span className={pet.subscription_active ? 'gv-pa-tag' : 'gv-pa-tag-muted'}>
                            {pet.subscription_active ? 'Active' : 'Inactive'}
                          </span>
                        </div>
                        {pet.subscription_active && (
                          <p className="gv-pa-pet-meta">
                            Next renewal: {formatAppointmentDate(pet.subscription_renewal_date) || '—'}
                          </p>
                        )}
                        <p className="gv-pa-pet-meta">
                          {pet.token_amount > 0
                            ? `${pet.token_amount} call${pet.token_amount === 1 ? '' : 's'} available`
                            : 'No calls available'}
                        </p>
                        <div className="gv-pa-actions">
                          {pet.subscription_active ? (
                            <>
                              <button
                                type="button"
                                className="gv-btn-link"
                                onClick={() =>
                                  openPlaceholder(
                                    `Change plan for ${pet.name}`,
                                    "Changing plans from here isn't connected yet. Please contact Vetty Support to switch this pet's plan."
                                  )
                                }
                              >
                                Change plan
                              </button>
                              <button
                                type="button"
                                className="gv-btn-link"
                                onClick={() =>
                                  openPlaceholder(
                                    `Cancel ${pet.name}'s subscription`,
                                    "Cancelling from here isn't connected yet. Please contact Vetty Support to cancel this subscription."
                                  )
                                }
                              >
                                Request cancellation
                              </button>
                            </>
                          ) : (
                            <a className="gv-btn-link" href={bookUrl(pet.id)}>
                              Book &amp; choose a plan
                            </a>
                          )}
                        </div>
                      </div>
                    );
                  })
                )}
                <p className="gv-hint">
                  Payment method and billing history are under{' '}
                  <button type="button" className="gv-btn-link" onClick={() => setScreen('account')}>
                    Account &amp; Billing
                  </button>
                  .
                </p>
              </>
            )}

            {screen === 'records' && (
              <>
                <h1 className="gv-title">Medical records</h1>
                <p className="gv-subtitle">View and request your pets' veterinary documents.</p>
                <div className="gv-pa-card">
                  <p className="gv-pa-empty" style={{ marginBottom: 12 }}>
                    Medical records aren't available to view online yet.
                  </p>
                  <button
                    type="button"
                    className="gv-btn gv-btn-secondary"
                    style={{ width: 'auto' }}
                    onClick={() =>
                      openPlaceholder(
                        'Request medical records',
                        "Requesting records from here isn't connected yet. Please contact Vetty Support directly for copies of visit summaries, prescriptions or care instructions."
                      )
                    }
                  >
                    Request records
                  </button>
                </div>
              </>
            )}

            {screen === 'account' && (
              <>
                <h1 className="gv-title">Account &amp; billing</h1>
                <p className="gv-subtitle">Manage your personal information, payments and preferences.</p>

                <div className="gv-pa-card">
                  <h2 className="gv-title" style={{ fontSize: 18 }}>Personal information</h2>
                  <dl className="gv-pa-account-grid">
                    <dt>Name</dt>
                    <dd>
                      {customer?.first_name} {customer?.last_name}
                    </dd>
                    {customer?.phone ? (
                      <>
                        <dt>Phone</dt>
                        <PhoneEditor phone={customer.phone} phoneRequest={phoneRequest} onSubmitted={setPhoneRequest} />
                      </>
                    ) : null}
                  </dl>
                </div>

                <div className="gv-pa-card">
                  <h2 className="gv-title" style={{ fontSize: 18 }}>Payment method</h2>
                  <p className="gv-hint" style={{ marginBottom: 12 }}>
                    Update the card used for your subscriptions and calls.
                  </p>
                  <div className="gv-pa-card-update">
                    <CardUpdateBanner cardUpdate={cardUpdate} />
                    {cardUpdate?.kind !== 'checking' && (
                      <button
                        type="button"
                        className="gv-btn gv-btn-secondary gv-pa-change-card"
                        style={{ width: 'auto' }}
                        onClick={handleChangeCard}
                        disabled={cardBusy}
                      >
                        {cardBusy ? 'Redirecting…' : 'Change card'}
                      </button>
                    )}
                  </div>
                </div>

                <div className="gv-pa-card">
                  <h2 className="gv-title" style={{ fontSize: 18 }}>Billing history</h2>
                  {payments.length === 0 ? (
                    <p className="gv-pa-empty">No payment history on this account yet.</p>
                  ) : (
                    <div className="gv-pa-table-wrap">
                      <table className="gv-pa-table">
                        <thead>
                          <tr>
                            <th>Date</th>
                            <th>Pet</th>
                            <th>Plan</th>
                            <th>Amount</th>
                            <th>Status</th>
                          </tr>
                        </thead>
                        <tbody>
                          {payments.map((row, i) => (
                            <tr key={i}>
                              <td>{formatDate(row.created_at)}</td>
                              <td>{row.pet_name || '—'}</td>
                              <td>{PLAN_NAMES[row.plan_key] || row.plan_key}</td>
                              <td>{formatPrice(row.price_cents)}</td>
                              <td>
                                <span className={`gv-pa-status gv-pa-status-${row.status}`}>
                                  {STATUS_LABELS[row.status] || row.status}
                                </span>
                              </td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  )}
                  <p className="gv-hint" style={{ marginTop: payments.length === 0 ? 0 : 12 }}>
                    This reflects checkout attempts made through this site, not a verified payment ledger -- for
                    billing questions, contact support.
                  </p>
                </div>

                <div className="gv-pa-card">
                  <h2 className="gv-title" style={{ fontSize: 18 }}>Communication preferences</h2>
                  {[
                    { key: 'emailReminders', label: 'Email appointment reminders' },
                    { key: 'smsReminders', label: 'SMS appointment reminders' },
                    { key: 'marketing', label: 'Vetty news and promotional offers' },
                  ].map((item) => (
                    <label key={item.key} className="gv-pa-pref-row">
                      {item.label}
                      <input
                        type="checkbox"
                        checked={prefs[item.key]}
                        onChange={(e) => setPrefs((prev) => ({ ...prev, [item.key]: e.target.checked }))}
                      />
                    </label>
                  ))}
                  <button
                    type="button"
                    className="gv-btn gv-btn-secondary"
                    style={{ width: 'auto', marginTop: 14 }}
                    onClick={() => setToast("Noted -- preferences aren't connected to live settings yet.")}
                  >
                    Save preferences
                  </button>
                </div>
              </>
            )}

            {screen === 'notifications' && (
              <>
                <h1 className="gv-title">Notifications</h1>
                <p className="gv-subtitle">Stay up to date with appointments and your account.</p>

                {cardUpdate && (cardUpdate.kind === 'try_again' || cardUpdate.kind === 'error') && (
                  <div className="gv-pa-notice">
                    <strong>Card update needs attention</strong>
                    <p>We couldn't confirm your recent card update.</p>
                    <button type="button" className="gv-btn-link" onClick={() => setScreen('account')}>
                      Go to Account &amp; Billing
                    </button>
                  </div>
                )}

                {phoneRequest && phoneRequest.status === 'pending' && (
                  <div className="gv-pa-notice">
                    <strong>Phone number change pending</strong>
                    <p>Your request to change your phone number is awaiting admin approval.</p>
                    <button type="button" className="gv-btn-link" onClick={() => setScreen('account')}>
                      View account
                    </button>
                  </div>
                )}

                {bookedPets.map((pet) => (
                  <div key={pet.id} className="gv-pa-notice">
                    <strong>Upcoming appointment</strong>
                    <p>
                      {pet.name} · {formatAppointmentDate(pet.appointment_date)}
                      {pet.appointment_time_start ? ` at ${pet.appointment_time_start}` : ''}
                    </p>
                    <button type="button" className="gv-btn-link" onClick={() => setScreen('appointments')}>
                      View appointment
                    </button>
                  </div>
                ))}

                {bookedPets.length === 0 &&
                  !(phoneRequest && phoneRequest.status === 'pending') &&
                  !(cardUpdate && (cardUpdate.kind === 'try_again' || cardUpdate.kind === 'error')) && (
                    <p className="gv-pa-empty">You don't have any notifications right now.</p>
                  )}
              </>
            )}

            {screen === 'support' && (
              <>
                <h1 className="gv-title">Help &amp; support</h1>
                <p className="gv-subtitle">We're here to help you and your pets.</p>

                <div className="gv-pa-grid-2">
                  <div className="gv-pa-card">
                    <h2 className="gv-title" style={{ fontSize: 17 }}>Contact Vetty Support</h2>
                    <p className="gv-hint" style={{ marginBottom: 10 }}>Have a question or need assistance?</p>
                    <button
                      type="button"
                      className="gv-btn gv-btn-primary"
                      style={{ width: 'auto' }}
                      onClick={() =>
                        openPlaceholder(
                          'Contact Vetty Support',
                          "This request form isn't connected to our support team yet. Please reach out to Vetty Support through your usual contact method for now."
                        )
                      }
                    >
                      Send a message
                    </button>
                  </div>
                  <div className="gv-pa-card">
                    <h2 className="gv-title" style={{ fontSize: 17 }}>Submit a request</h2>
                    <p className="gv-hint" style={{ marginBottom: 10 }}>
                      Get help with changes that require our support team.
                    </p>
                    <button
                      type="button"
                      className="gv-btn gv-btn-secondary"
                      style={{ width: 'auto' }}
                      onClick={() =>
                        openPlaceholder(
                          'Submit a request',
                          "This request form isn't connected to our support team yet. Please reach out to Vetty Support through your usual contact method for now."
                        )
                      }
                    >
                      New request
                    </button>
                  </div>
                </div>

                <div className="gv-pa-card">
                  <h2 className="gv-title" style={{ fontSize: 18 }}>FAQs</h2>
                  <details className="gv-pa-faq">
                    <summary>How do I book an appointment for my pet?</summary>
                    <p>
                      From My Pets or Appointments, select Book appointment for the pet you'd like to schedule a
                      video consultation for.
                    </p>
                  </details>
                  <details className="gv-pa-faq">
                    <summary>How do I update my phone number?</summary>
                    <p>
                      Go to Account &amp; Billing and select Edit next to your phone number. Changes are reviewed
                      by our team before they take effect.
                    </p>
                  </details>
                  <details className="gv-pa-faq">
                    <summary>How do I update my card on file?</summary>
                    <p>
                      Go to Account &amp; Billing and select Change card. You'll be taken to a secure page to enter
                      your new card -- no charge is made, but any outstanding balance is charged right away.
                    </p>
                  </details>
                  <details className="gv-pa-faq">
                    <summary>Where can I see my payment history?</summary>
                    <p>Billing history is listed under Account &amp; Billing.</p>
                  </details>
                </div>
              </>
            )}
          </div>
        </div>
      )}

      {placeholder && (
        <Modal title={placeholder.title} onClose={() => setPlaceholder(null)}>
          <p>{placeholder.body}</p>
        </Modal>
      )}
    </Shell>
  );
}
