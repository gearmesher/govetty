import React from 'react';
import { Shell, ErrorBanner, Loading, LinkButton, PROGRESS_BY_STATE } from './shared/UI';
import { formatSlotDate } from './shared/slotUtils';

// Friendly copy lives here; prices and proration fields come from the API.
const PLAN_INFO = {
  single_call: {
    name: 'One-Time Call',
    description: 'Single video consultation, valid for 30 days.',
  },
  single_pet_monthly: {
    name: 'Monthly Subscription',
    description: 'Monthly subscription for this pet.',
    popular: true,
  },
  single_pet_yearly: {
    name: 'Annual Subscription',
    description: 'Billed annually for this pet.',
  },
  multi_pet_monthly: {
    name: 'Monthly Subscription',
    description: 'Monthly subscription for eligible pets on this plan.',
    popular: true,
  },
  multi_pet_yearly: {
    name: 'Annual Subscription',
    description: 'Annual subscription for eligible pets on this plan.',
  },
};

const SUBSCRIPTION_NAMES = {
  MONTHLY: 'Monthly plan',
  YEARLY: 'Annual plan',
};

function formatMoney(cents) {
  if (cents === null || cents === undefined || !Number.isFinite(Number(cents))) return '—';
  const amount = (Number(cents) / 100).toFixed(2).replace(/\.00$/, '');
  return `$${amount}`;
}

function getBillingInterval(plan) {
  const key = String(plan.plan_key || '');
  return (
    plan.billing_interval ||
    (key.endsWith('_yearly') ? 'year' : key.endsWith('_monthly') ? 'month' : null)
  );
}

function formatPlanPrice(plan) {
  const amount = formatMoney(plan.price);
  if (plan.prorated_until) return `${amount} due today`;

  const interval = getBillingInterval(plan);
  const intervalCount = Number(plan.billing_interval_count) || 1;
  if ('month' === interval) return `${amount}/${intervalCount === 1 ? 'mo' : `${intervalCount} mos`}`;
  if ('year' === interval) return `${amount}/${intervalCount === 1 ? 'yr' : `${intervalCount} yrs`}`;
  return amount;
}

function formatPlanDate(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value || ''));
  if (!match) return '';
  const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
  return Number.isNaN(date.getTime())
    ? ''
    : date.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
}

function formatRenewal(plan) {
  if (
    plan.renewal_price === null ||
    plan.renewal_price === undefined ||
    !Number.isFinite(Number(plan.renewal_price))
  ) {
    return null;
  }
  const renewalDate = formatPlanDate(plan.prorated_until);
  return `Next renewal: ${formatMoney(plan.renewal_price)}/year${renewalDate ? ` on ${renewalDate}` : ''}`;
}

function formatSubscriptionPet(pet) {
  const details = [];
  const subscriptionName = SUBSCRIPTION_NAMES[String(pet.subscription_type || '').toUpperCase()];
  if (subscriptionName) details.push(subscriptionName);

  if (pet.credits_left !== null && pet.credits_left !== undefined && pet.credits_left !== '') {
    const credits = Number(pet.credits_left);
    if (Number.isFinite(credits)) {
      details.push(`${credits} consultation${credits === 1 ? '' : 's'} remaining`);
    }
  }

  const renewalDate = formatPlanDate(pet.subscription_renewal_date);
  if (renewalDate) details.push(`Renewal date: ${renewalDate}`);
  return details.join(' · ');
}

function formatSlot(slot) {
  if (!slot) return '';
  const date = slot.date ? formatSlotDate(slot.date) : '';
  const time = [slot.time_start, slot.time_end].filter(Boolean).join('–');
  return [date, time, slot.vet_name || slot.veterinary_name].filter(Boolean).join(' · ');
}

export default function PlanSelection({
  plans,
  petsWithActiveSubscription = [],
  plansStatus,
  plansError,
  error,
  onSelect,
  onRetry,
  checkoutLoading,
  onBack,
  selectedSlot,
  slotHoldExpiresAt,
}) {
  const slotExpired = Boolean(slotHoldExpiresAt && Date.now() >= slotHoldExpiresAt);

  return (
    <Shell
      progress={PROGRESS_BY_STATE.planSelection}
      onBack={onBack}
      eyebrow="Choose your plan"
      title="How would you like to connect?"
      subtitle="Pick the option that fits how often you'll need a vet."
    >
      {selectedSlot && (
        <div className="gv-slot-hold-summary">
          <strong>Selected appointment</strong>
          <span>{formatSlot(selectedSlot)}</span>
        </div>
      )}
      {petsWithActiveSubscription.length > 0 && (
        <div className="gv-slot-hold-summary">
          <strong>Pets with active subscriptions</strong>
          {petsWithActiveSubscription.map((pet) => {
            const details = formatSubscriptionPet(pet);
            return (
              <span key={pet.id}>
                {pet.name}
                {details ? ` · ${details}` : ''}
              </span>
            );
          })}
        </div>
      )}
      <ErrorBanner code={error} />
      {plansStatus === 'loading' || plansStatus === 'idle' ? (
        <Loading label="Loading plans…" />
      ) : plansStatus === 'error' ? (
        <div>
          <ErrorBanner code={plansError} />
          <LinkButton onClick={onRetry}>Try again</LinkButton>
        </div>
      ) : plans.length === 0 ? (
        <div>
          <p className="gv-subtitle">No plans are available for this pet right now.</p>
          <LinkButton onClick={onRetry}>Try again</LinkButton>
        </div>
      ) : (
        <div className="gv-list">
          {plans.map((plan) => {
            const info = PLAN_INFO[plan.plan_key] || { name: plan.plan_key, description: '' };
            const renewal = formatRenewal(plan);
            return (
              <button
                key={plan.plan_key}
                type="button"
                className="gv-plan-card"
                disabled={checkoutLoading || slotExpired}
                onClick={() => onSelect(plan.plan_key)}
              >
                <div>
                  <div className="gv-plan-name">
                    {info.name}
                    {info.popular && <span className="gv-plan-popular">Most popular</span>}
                  </div>
                  <div className="gv-pet-meta">{info.description}</div>
                </div>
                <div className="gv-plan-price">
                  <span>{formatPlanPrice(plan)}</span>
                  {renewal && <div className="gv-pet-meta">{renewal}</div>}
                </div>
              </button>
            );
          })}
        </div>
      )}
      {checkoutLoading && <Loading label="Preparing secure checkout…" />}
    </Shell>
  );
}
