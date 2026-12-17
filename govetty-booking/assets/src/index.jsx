import React from 'react';
import { createRoot } from 'react-dom/client';

import App from './App';
import PostPaymentApp from './PostPaymentApp';
import ResumePlanSelection from './ResumePlanSelection';
import PersonalArea from './PersonalArea';
import { readContinuation, clearContinuation } from './api';

// Marks the page as one of this plugin's own screens so booking-app.css
// can hide the surrounding theme's header/footer only here (see the
// "Theme header & footer" rules in booking-app.css) -- the rest of the
// site is untouched. Govetty_Shortcodes::maybe_add_app_page_body_class()
// already adds this same class server-side on every qualifying page load,
// so those rules are already active before this runs; this is just a
// belt-and-braces fallback, not the only thing adding the class.
function markAppPage() {
  if (typeof document !== 'undefined' && document.body) {
    document.body.classList.add('govetty-app-page');
  }
}

function mountBookingRoot() {
  const el = document.getElementById('govetty-booking-root');
  if (!el) return;
  markAppPage();

  const params = new URLSearchParams(window.location.search);
  const step = params.get('govetty_step');
  const checkoutRef = params.get('checkout_ref');

  if (step === 'payment-success') {
    const continuation = readContinuation();
    clearContinuation();
    createRoot(el).render(<PostPaymentApp continuation={continuation} checkoutRef={checkoutRef} />);
    return;
  }

  if (step === 'payment-cancelled') {
    const continuation = readContinuation();
    // Deliberately not cleared here -- ResumePlanSelection may need it
    // again if the customer picks a plan and gets sent to Stripe a second
    // time. It's cleared once they actually succeed (payment-success) or
    // when the tab is closed (sessionStorage).
    createRoot(el).render(<ResumePlanSelection continuation={continuation} checkoutRef={checkoutRef} />);
    return;
  }

  createRoot(el).render(<App />);
}

function mountPersonalArea() {
  const el = document.getElementById('govetty-personal-area-root');
  if (!el) return;
  markAppPage();
  createRoot(el).render(<PersonalArea />);
}

mountBookingRoot();
mountPersonalArea();
