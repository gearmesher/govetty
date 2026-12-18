import React, { useState } from 'react';

// Rough progress through whichever branch is currently active. Approximate
// on purpose -- the flow forks, so this is a sense of "getting there"
// rather than a precise step count.
export const PROGRESS_BY_STATE = {
  phoneEntry: 0.08,
  otpSending: 0.15,
  otpEntry: 0.2,
  otpVerifying: 0.25,
  registration: 0.35,
  registering: 0.4,
  petSelection: 0.35,
  slotSelection: 0.5,
  planSelection: 0.65,
  appointmentConfirmation: 1,
  checkingOut: 0.65,
  redirectingToStripe: 0.7,
  redirectingToAccount: 0.9,
  scheduleImmediateCall: 0.75,
  booking: 0.92,
  bookingConfirmation: 1,
  bookingCompleteNoCall: 1,
};

// Header shown above every screen in the app -- the Vetty-branded top bar
// from the client's dashboard mockup (logo, Notifications, "Talk to a Vet
// Now"). Notifications here is a tiny self-contained popover (this header
// is reused by every booking-wizard step, not just Personal Area, so it
// can't reach into any one screen's own state); the fuller Notifications
// section with real account-derived items lives on the Personal Area page
// itself. "Talk to a Vet Now" only makes sense as a jumping-off point, not
// mid-flow, so screens opt into it explicitly via showTalkToVet.
export function VettyHeader({ showTalkToVet, onTalkToVet }) {
  const [notifOpen, setNotifOpen] = useState(false);

  const handleTalkToVet = () => {
    if (onTalkToVet) {
      onTalkToVet();
      return;
    }
    const url = (typeof window !== 'undefined' && window.GovettyBooking && window.GovettyBooking.bookingUrl) || '/';
    window.location.assign(url);
  };

  // A plain <div>, not a <header> -- this sits inside the surrounding
  // WordPress theme's own page, which almost certainly has its own real
  // <header> targeted by sitewide theme CSS. Using the semantic tag here
  // risked inheriting that styling (e.g. a forced layout direction) and
  // breaking this bar's own flex layout.
  return (
    <div className="gv-topbar">
      <div className="gv-topbar-logo">Vetty</div>
      <div className="gv-topbar-actions">
        <div className="gv-topbar-notif">
          <button
            type="button"
            className="gv-topbar-btn gv-topbar-btn-secondary"
            onClick={() => setNotifOpen((v) => !v)}
            aria-expanded={notifOpen}
          >
            Notifications
          </button>
          {notifOpen && (
            <>
              <div className="gv-topbar-notif-overlay" onClick={() => setNotifOpen(false)} />
              <div className="gv-topbar-notif-panel" role="dialog" aria-label="Notifications">
                <p className="gv-hint">
                  You&rsquo;re all caught up. Updates about appointments and your account will show up here.
                </p>
              </div>
            </>
          )}
        </div>
        {showTalkToVet && (
          <button type="button" className="gv-topbar-btn" onClick={handleTalkToVet}>
            Talk to a Vet Now
          </button>
        )}
      </div>
    </div>
  );
}

// Personal Area (wide) renders as a full-bleed app shell -- header, then
// an edge-to-edge sidebar + content body -- rather than the centered,
// bordered card every booking-wizard step uses. PersonalArea supplies its
// own sidebar/content markup as children; Shell just supplies the frame.
function WideShell({ children, showTalkToVet, onTalkToVet }) {
  const mockMode = typeof window !== 'undefined' && window.GovettyBooking && window.GovettyBooking.mockMode;
  return (
    <div className="gv-root gv-app">
      <VettyHeader showTalkToVet={showTalkToVet} onTalkToVet={onTalkToVet} />
      {mockMode && (
        <div className="gv-mock-banner">
          Mock mode &mdash; no real API, SMS, or Stripe calls. Any 6-digit code works.
          <span className="gv-mock-banner-hint">
            Phone ends in 1: existing, one pet with calls &amp; one without &middot; 2: existing, no calls &middot;
            3: existing, has calls &middot; 4: two pets, no calls &middot; anything else: new customer
          </span>
        </div>
      )}
      <div className="gv-app-body">{children}</div>
    </div>
  );
}

export function Shell({ progress, eyebrow, title, subtitle, children, onBack, wide, showTalkToVet, onTalkToVet }) {
  const mockMode = typeof window !== 'undefined' && window.GovettyBooking && window.GovettyBooking.mockMode;

  if (wide) {
    return (
      <WideShell showTalkToVet={showTalkToVet} onTalkToVet={onTalkToVet}>
        {children}
      </WideShell>
    );
  }

  return (
    <div className="gv-root">
      <VettyHeader showTalkToVet={showTalkToVet} onTalkToVet={onTalkToVet} />
      <div className="gv-content-wrap">
        <div className="gv-shell">
          {mockMode && (
            <div className="gv-mock-banner">
              Mock mode &mdash; no real API, SMS, or Stripe calls. Any 6-digit code works.
              <span className="gv-mock-banner-hint">
                Phone ends in 1: existing, one pet with calls &amp; one without &middot; 2: existing, no calls &middot;
                3: existing, has calls &middot; 4: two pets, no calls &middot; anything else: new customer
              </span>
            </div>
          )}
          <div className="gv-card">
            {progress !== undefined && (
              <div className="gv-progress-track" role="progressbar" aria-valuenow={Math.round(progress * 100)} aria-valuemin={0} aria-valuemax={100}>
                <div className="gv-progress-fill" style={{ width: `${Math.round(progress * 100)}%` }} />
              </div>
            )}
            {onBack && (
              <button type="button" className="gv-back-link" onClick={onBack}>
                &larr; Back
              </button>
            )}
            {eyebrow && <p className="gv-eyebrow">{eyebrow}</p>}
            {title && <h1 className="gv-title">{title}</h1>}
            {subtitle && <p className="gv-subtitle">{subtitle}</p>}
            {children}
          </div>
        </div>
      </div>
    </div>
  );
}

// Small modal used by Personal Area's placeholder actions (features the
// mockup shows interaction for but that have no backend yet) -- same shape
// as the mockup's own <dialog>-based modal() helper, as a React component.
export function Modal({ title, children, onClose, confirmLabel, onConfirm, confirmDisabled }) {
  return (
    <div className="gv-modal-overlay" onMouseDown={onClose}>
      <div className="gv-modal" role="dialog" aria-modal="true" aria-label={title} onMouseDown={(e) => e.stopPropagation()}>
        {title && <h2 className="gv-modal-title">{title}</h2>}
        <div className="gv-modal-body">{children}</div>
        <div className="gv-modal-actions">
          {onConfirm && (
            <Button onClick={onConfirm} disabled={confirmDisabled}>
              {confirmLabel || 'OK'}
            </Button>
          )}
          <Button variant="secondary" onClick={onClose}>
            Close
          </Button>
        </div>
      </div>
    </div>
  );
}

// A short-lived toast, used by placeholder actions to confirm "this was
// noted" without implying anything was actually saved server-side.
export function Toast({ message, onClose }) {
  if (!message) return null;
  return (
    <div className="gv-toast">
      <span>{message}</span>
      <button type="button" className="gv-toast-close" onClick={onClose} aria-label="Dismiss">
        &times;
      </button>
    </div>
  );
}

export function Button({ children, variant = 'primary', ...props }) {
  const cls = variant === 'primary' ? 'gv-btn gv-btn-primary' : 'gv-btn gv-btn-secondary';
  return (
    <button type="button" className={cls} {...props}>
      {children}
    </button>
  );
}

export function LinkButton({ children, ...props }) {
  return (
    <button type="button" className="gv-btn-link" {...props}>
      {children}
    </button>
  );
}

const ERROR_MESSAGES = {
  invalid_or_expired: 'That code is incorrect or has expired. Check the digits and try again.',
  too_many_attempts: 'Maximum code attempts reached. Wait for the resend option to request a fresh code.',
  invalid_code_format: 'Enter all 6 digits from the text message.',
  invalid_phone: "That phone number doesn't look right.",
  send_failed: "We couldn't reach the server just now. Try again in a moment.",
  rate_limited: 'Too many requests. Wait a little while before trying again.',
  server_error: 'Something went wrong on our end. Try again in a moment.',
  checkout_session_failed: "We couldn't start checkout. Try again in a moment.",
  plan_inactive: 'That plan is no longer available -- pick another one.',
  too_many_pets_for_profile: "That's more pets than this plan allows -- pick a different plan.",
  validation_error: 'Double-check the highlighted fields and try again.',
  not_found: "We couldn't find that -- try again.",
  plans_load_failed: "We couldn't load the plans just now. Try again in a moment.",
  slots_load_failed: "We couldn't load available times just now. Try again in a moment.",
  slot_network_error: "We couldn't connect to the scheduling service. Check your connection and try again.",
  slot_book_failed: "We couldn't confirm the appointment. Please choose another time or contact GoVetty for help.",
  slot_reserve_failed: "We couldn't reserve that time. It may have just been taken. Please choose another slot.",
  slot_unavailable: "That time was just reserved by someone else. Please choose another slot.",
  slot_not_available: "That time is no longer available. Please choose another slot.",
  pet_already_booked: "This pet already has an appointment booked. You can book again after the appointment day.",
  slot_reservation_expired: "The five-minute slot reservation expired. Please choose another time.",
  slot_not_found: "That appointment time is no longer available. Please choose another slot.",
  slot_not_reserved: "That reservation is no longer valid. Please choose another time.",
  insufficient_consultation_balance: "This pet doesn't have an available call. Choose a plan to continue.",
  token_consumption_failed: "We couldn't use a consultation for this booking. Please check your pet's balance or contact GoVetty for help.",
  pet_attach_failed: "We couldn't add that pet. Check the details and try again.",
  pet_attach_refresh_failed: "Your pet may have been added, but we couldn't load your pet list. Please return to your account and try again.",
  not_logged_in: 'Your session has ended. Please log in again.',
  invalid_customer_token: 'Your session has ended. Please log in again.',
  customer_not_found: "We couldn't find your account. Please log in again.",
  pet_not_found: "We couldn't find that pet on your account.",
  invalid_pet_id: "We couldn't find that pet on your account.",
};

export function errorMessage(code) {
  if (ERROR_MESSAGES[code]) return ERROR_MESSAGES[code];
  const statusMatch = typeof code === 'string' && code.match(/^slot_http_(\d{3})$/);
  if (statusMatch) {
    return `The scheduling service returned an HTTP ${statusMatch[1]} error. Please try again.`;
  }
  if (typeof code === 'string' && /^[a-zA-Z0-9 _.-]{1,120}$/.test(code)) {
    const message = code.replace(/[_-]+/g, ' ').trim();
    return `The service reported: ${message}. Please try again.`;
  }
  return 'Something went wrong. Please try again.';
}

export function ErrorBanner({ code }) {
  if (!code) return null;
  return <div className="gv-error">{errorMessage(code)}</div>;
}

// `page` is for a Loading that is the sole content of a whole screen (no
// title/subtitle above it) -- it sits top-center of the page/content area
// instead of the default left-aligned, inline-with-other-content look that
// screens with their own heading already use.
export function Loading({ label, page }) {
  return (
    <div className={`gv-loading${page ? ' gv-loading--page' : ''}`}>
      <span className="gv-spinner" aria-hidden="true" />
      <span>{label}</span>
    </div>
  );
}
