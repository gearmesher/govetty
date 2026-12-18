import React, { useEffect } from 'react';
import { useMachine } from '@xstate/react';
import machine from './bookingMachine';

import PhoneEntry from './components/PhoneEntry';
import OtpEntry from './components/OtpEntry';
import Registration from './components/Registration';
import PetSelection from './components/PetSelection';
import PetRegistration from './components/PetRegistration';
import PlanSelection from './components/PlanSelection';
import SlotSelection from './components/SlotSelection';
import RedirectingToAccount from './components/RedirectingToAccount';
import RedirectingToStripe from './components/RedirectingToStripe';
import { SlotRequestStatus } from './components/BookingConfirmation';
import { Shell, Loading } from './components/shared/UI';

function goToPersonalArea() {
  const url =
    (typeof window.GovettyBooking !== 'undefined' && window.GovettyBooking.personalAreaUrl) || '/';
  window.location.assign(url);
}

export default function App() {
  const [state, send] = useMachine(machine);
  const { context } = state;
  const holdActive =
    state.matches('slotSelection') ||
    state.matches('booking') ||
    state.matches('reservingSlot') ||
    state.matches('waitingForBalance') ||
    state.matches('waitingForBalanceRetry') ||
    state.matches('planSelection') ||
    state.matches('checkingOut');

  useEffect(() => {
    if (context.customer && typeof window !== 'undefined') {
      window.dispatchEvent(new Event('govetty:session-changed'));
    }
  }, [context.customer]);

  useEffect(() => {
    if (!holdActive || !context.slotHoldExpiresAt) return undefined;
    const remaining = context.slotHoldExpiresAt - Date.now();
    const timeout = window.setTimeout(() => send({ type: 'SLOT_HOLD_EXPIRED' }), Math.max(0, remaining));
    return () => window.clearTimeout(timeout);
  }, [context.slotHoldExpiresAt, holdActive, state.value, send]);

  if (state.matches('checkingSession')) {
    return (
      <Shell>
        <Loading label="One moment…" page />
      </Shell>
    );
  }

  if (state.matches('phoneEntry') || state.matches('otpSending')) {
    return (
      <PhoneEntry
        onSubmit={(phone) => send({ type: 'SUBMIT_PHONE', phone })}
        loading={state.matches('otpSending')}
        error={context.otpError}
        loginOnly={context.loginOnly}
      />
    );
  }

  if (state.matches('otpEntry') || state.matches('otpVerifying')) {
    return (
      <OtpEntry
        phone={context.phone}
        otpSentAt={context.otpSentAt}
        canResend={context.canResend}
        loading={state.matches('otpVerifying')}
        error={context.otpError}
        attemptsRemaining={context.otpAttemptsRemaining}
        onSubmit={(code) => send({ type: 'SUBMIT_CODE', code })}
        onResend={() => send({ type: 'RESEND' })}
        onEditPhone={() => send({ type: 'EDIT_PHONE' })}
      />
    );
  }

  if (state.matches('registration') || state.matches('registering')) {
    return (
      <Registration
        phone={context.phone}
        breeds={context.breeds}
        loading={state.matches('registering')}
        error={context.registrationError}
        onBack={() => send({ type: 'BACK_TO_OTP' })}
        onSubmit={(payload) => send({ type: 'SUBMIT_REGISTRATION', payload })}
      />
    );
  }

  if (state.matches('petRegistration') || state.matches('attachingPet')) {
    return (
      <PetRegistration
        breeds={context.breeds}
        pets={context.pets}
        loading={state.matches('petRegistration.loadingBreeds') || state.matches('attachingPet')}
        error={context.registrationError}
        onBack={() => send({ type: 'BACK_TO_PETS' })}
        onSubmit={(payload) => send({ type: 'SUBMIT_NEW_PET', payload })}
      />
    );
  }

  if (state.matches('petSelection')) {
    return (
      <PetSelection
        customer={context.customer}
        pets={context.pets}
        error={context.petSelectionError}
        onSelect={(petId) => send({ type: 'SELECT_PET', petId })}
        onAddPet={() => send({ type: 'ADD_PET' })}
        onBack={goToPersonalArea}
      />
    );
  }

  if (
    state.matches('slotSelection') ||
    state.matches('reservingSlot') ||
    state.matches('booking') ||
    state.matches('waitingForBalance') ||
    state.matches('waitingForBalanceRetry')
  ) {
    const waitingForBalance = state.matches('waitingForBalance') || state.matches('waitingForBalanceRetry');
    return (
      <SlotSelection
        slots={context.slots}
        loading={context.slotsLoading}
        error={context.slotError || context.bookingError}
        booking={state.matches('reservingSlot') || state.matches('booking') || waitingForBalance}
        bookingLabel={waitingForBalance ? 'Confirming your payment…' : 'Holding your selected time…'}
        onSelect={(slot) => send({ type: 'SELECT_SLOT', slot })}
        onRetry={() => send({ type: 'RETRY_SLOTS' })}
        selectedSlot={context.selectedSlot}
        onBack={() =>
          context.petSelectionSkipped
            ? goToPersonalArea()
            : send({ type: 'BACK_TO_PETS' })
        }
      />
    );
  }

  if (state.matches('planSelection') || state.matches('checkingOut')) {
    return (
      <PlanSelection
        plans={context.plans}
        petsWithActiveSubscription={context.petsWithActiveSubscription}
        plansStatus={context.plansStatus}
        plansError={context.plansError}
        error={context.checkoutError}
        checkoutLoading={state.matches('checkingOut')}
        onBack={() => send({ type: 'BACK_TO_SLOTS' })}
        selectedSlot={context.selectedSlot}
        slotHoldExpiresAt={context.slotHoldExpiresAt}
        onRetry={() => send({ type: 'RETRY_PLANS' })}
        onSelect={(planKey) => send({ type: 'SELECT_PLAN', planKey })}
      />
    );
  }

  if (state.matches('redirectingToStripe')) {
    return <RedirectingToStripe />;
  }

  if (state.matches('redirectingToAccount')) {
    return <RedirectingToAccount />;
  }

  if (state.matches('appointmentConfirmation')) {
    const pet = context.pets.find((p) => p.id === context.selectedPetId);
    const slot = context.slots.find((item) => String(item.slot_id) === String(context.selectedSlotId));
    return (
      <SlotRequestStatus
        slot={slot || context.selectedSlot}
        petName={pet && pet.name}
        joinUrl={context.joinUrl}
        onBack={() => send({ type: 'BACK_TO_SLOTS' })}
      />
    );
  }

  return (
    <Shell title="One moment">
      <Loading label="Loading…" />
    </Shell>
  );
}
