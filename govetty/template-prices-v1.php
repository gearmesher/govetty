<?php
/**
 * Template Name: Prices Template — V1 (Landing Page V1 style)
 * Post Type: page
 * Description: "Prices" page styled to match landing-page-v1: bold Archivo
 * headlines, uppercase buttons, rose price strip, cream rounded price cards.
 * Plan pricing comes from the booking plugin's /billing/getPlans
 * (see go_vetty_pricing_plans() in functions.php), not hard-coded here.
 */

// Safety check to prevent direct file access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$plans    = go_vetty_pricing_plans();
$features = go_vetty_pricing_features();
$check    = go_vetty_pricing_check_icon();
$monthly  = $plans[1];
?>

<main class="pv1-main">

	<!-- ============ HERO ============ -->
	<section class="pv1-hero">
		<div class="pv1-hero__media">
			<img src="/wp-content/uploads/2026/08/pricing-banner-scaled.webp" alt="Veterinarian caring for a pet in a bright clinic room" loading="eager" fetchpriority="high">
		</div>
		<div class="pv1-container pv1-hero__content">
			<h1>Simple, flexible care for your pet</h1>
			<p>Expert veterinary support, when you need it.</p>
			<a href="#pricing" class="pv1-btn pv1-btn--outline">See Plans</a>
		</div>
	</section>

	<div class="pv1-strip">
		<div class="pv1-container">
			<span><strong><?php echo esc_html( $monthly['price'] ); ?></strong>/month · up to 4 vet appointments per month</span>
		</div>
	</div>

	<!-- ============ PRICING PLANS ============ -->
	<section class="pv1-section" id="pricing" aria-label="Pricing plans">
		<div class="pv1-container">
			<h2 class="pv1-heading">Pick the plan that fits your pet</h2>

			<ul class="pv1-plans" role="list">
				<?php foreach ( $plans as $plan ) : ?>
					<li class="pv1-plan<?php echo $plan['featured'] ? ' pv1-plan--featured' : ''; ?>">
						<?php if ( $plan['badge'] ) : ?>
							<span class="pv1-plan__badge"><?php echo esc_html( $plan['badge'] ); ?></span>
						<?php endif; ?>

						<h3 class="pv1-plan__name"><?php echo esc_html( $plan['name'] ); ?></h3>
						<p class="pv1-plan__tagline"><?php echo esc_html( $plan['tagline'] ); ?></p>
						<p class="pv1-plan__price">
							<span class="pv1-plan__amount"><?php echo esc_html( $plan['price'] ); ?></span>
							<?php if ( $plan['period'] ) : ?>
								<span class="pv1-plan__period"><?php echo esc_html( $plan['period'] ); ?></span>
							<?php endif; ?>
						</p>

						<ul class="pv1-plan__features" role="list">
							<?php foreach ( $features as $feature ) : ?>
								<li><?php echo $check; /* phpcs:ignore WordPress.Security.EscapeOutput -- static icon markup, see go_vetty_pricing_check_icon(). */ ?><?php echo esc_html( $feature ); ?></li>
							<?php endforeach; ?>
						</ul>

						<a href="/talk-to-a-vet/?plan_key=<?php echo esc_attr( $plan['plan_key'] ); ?>" class="pv1-btn <?php echo $plan['featured'] ? 'pv1-btn--solid' : 'pv1-btn--outline'; ?>"><?php echo esc_html( $plan['cta'] ); ?></a>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</section>

	<!-- ============ INCLUDED IN EVERY VISIT ============ -->
	<section class="pv1-section" style="padding-top:0;">
		<div class="pv1-container">
			<h2 class="pv1-heading">Included in Every Visit</h2>

			<ul class="pv1-included-grid" role="list">
				<li class="pv1-included-item">
					<span class="pv1-included-item__icon"><img src="/wp-content/uploads/2026/08/icon-video-call.svg" alt="" aria-hidden="true"></span>
					<h3 class="pv1-included-item__title">Video Call with Vet</h3>
					<p class="pv1-included-item__desc">Book a video call with a licensed vet whenever a concern comes up.</p>
				</li>
				<li class="pv1-included-item">
					<span class="pv1-included-item__icon"><img src="/wp-content/uploads/2026/08/icon-followup-1.svg" alt="" aria-hidden="true"></span>
					<h3 class="pv1-included-item__title">Follow-up Support</h3>
					<p class="pv1-included-item__desc">Questions after your appointment are always welcome.</p>
				</li>
				<li class="pv1-included-item">
					<span class="pv1-included-item__icon"><img src="/wp-content/uploads/2026/08/icon-prescription.svg" alt="" aria-hidden="true"></span>
					<h3 class="pv1-included-item__title">Prescription Routing</h3>
					<p class="pv1-included-item__desc">Medications sent to your pharmacy of choice when appropriate.</p>
				</li>
				<li class="pv1-included-item">
					<span class="pv1-included-item__icon"><img src="/wp-content/uploads/2026/08/icon-pdf.svg" alt="" aria-hidden="true"></span>
					<h3 class="pv1-included-item__title">Care Summary PDF</h3>
					<p class="pv1-included-item__desc">A written summary of every visit, ready to share with your clinic.</p>
				</li>
			</ul>
		</div>
	</section>

	<!-- ============ FAQ ============ -->
	<section class="pv1-section" id="faq" style="padding-top:0;">
		<div class="pv1-container">
			<h2 class="pv1-heading">Frequently asked questions</h2>

			<div class="pv1-faq-list">
				<details class="pv1-faq-item">
					<summary><span>What's included in every plan?</span><span class="pv1-faq-icon" aria-hidden="true"></span></summary>
					<p class="pv1-faq-answer">Every plan includes a video call with a licensed vet, prescription routing, a written care summary, and 24/7 availability.</p>
				</details>
				<details class="pv1-faq-item">
					<summary><span>How do the monthly appointments work?</span><span class="pv1-faq-icon" aria-hidden="true"></span></summary>
					<p class="pv1-faq-answer">Your plan includes up to 4 virtual vet appointments each month. Book one whenever a concern comes up; unused appointments reset at the start of each billing month.</p>
				</details>
				<details class="pv1-faq-item">
					<summary><span>Can I cancel anytime?</span><span class="pv1-faq-icon" aria-hidden="true"></span></summary>
					<p class="pv1-faq-answer">Yes. Monthly and annual plans can be cancelled anytime from your Personal Area, no long-term contract required.</p>
				</details>
			</div>
		</div>
	</section>

	<!-- ============ CLOSING CTA ============ -->
	<section class="pv1-cta">
		<div class="pv1-cta__media"><img src="/wp-content/uploads/2026/08/pricing-banner-scaled.webp" alt="" aria-hidden="true"></div>
		<div class="pv1-container pv1-cta__content">
			<h2>Ready when your pet needs you.</h2>
			<p>Professional veterinary guidance, from home.</p>
			<a href="/talk-to-a-vet/" class="pv1-btn pv1-btn--light">Ask Vetty</a>
		</div>
	</section>

</main>

<?php get_footer(); ?>
