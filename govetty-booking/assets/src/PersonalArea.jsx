import React, { useEffect, useState } from 'react';
import { api } from './api';
import { Shell, ErrorBanner, Loading, errorMessage } from './components/shared/UI';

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

export default function PersonalArea() {
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [customer, setCustomer] = useState(null);
  const [pets, setPets] = useState([]);
  const [payments, setPayments] = useState([]);
  const [phoneRequest, setPhoneRequest] = useState(null);
  const [bookingTimezone, setBookingTimezone] = useState('');
  const [clock, setClock] = useState(Date.now());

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

  return (
    <Shell eyebrow="Personal Area" wide>
      {loading ? (
        <Loading label="Loading your account…" />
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
        <>
          <section className="gv-pa-section">
            <h2 className="gv-pa-heading">Account</h2>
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
          </section>

          <section className="gv-pa-section">
            <h2 className="gv-pa-heading">Your pets</h2>
            {pets.length === 0 ? (
              <p className="gv-subtitle">We couldn't find any pets on your account.</p>
            ) : null}
            <div className="gv-pa-pet-list">
              {pets.map((pet) => {
                const booked = !!pet.is_booked && !!pet.appointment_date && pet.appointment_date >= today;
                const subscription = formatPetSubscription(pet);
                return (
                  <div key={pet.id} className="gv-pa-pet-card">
                    <PetImageUpload pet={pet} booked={booked} onUpdated={handlePetImageUpdated} />
                    <div className="gv-pa-pet-info">
                      <p className="gv-pa-pet-name">{pet.name}</p>
                      <p className="gv-pa-pet-meta">{pet.type === 'dog' ? 'Dog' : pet.type === 'cat' ? 'Cat' : pet.type}</p>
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
          </section>

          <section className="gv-pa-section">
            <h2 className="gv-pa-heading">Payments &amp; subscriptions</h2>
            {payments.length === 0 ? (
              <p className="gv-subtitle">No payment history on this account yet.</p>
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
            <p className="gv-hint">
              This reflects checkout attempts made through this site, not a verified payment ledger -- for billing
              questions, contact support.
            </p>
          </section>
        </>
      )}
    </Shell>
  );
}
