<?php
/**
 * Template Name: Prices Template — V2 (Landing Page V2 style)
 * Post Type: page
 * Description: "Prices" page styled to match landing-page-v2: pill buttons,
 * decorative maroon circles, dark pricing panel with rose-light cards.
 * Three sections only — hero, pricing, included. Plan pricing comes from
 * the booking plugin's /billing/getPlans (see go_vetty_pricing_plans() in
 * functions.php), not hard-coded here.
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

<main class="pv2-main">

	<!-- ============ HERO ============ -->
	<section class="pv2-hero">
		<div class="pv2-hero__circle" aria-hidden="true"></div>
		<div class="pv2-container pv2-hero__inner">
			<h1>Simple, flexible care. <span>For your pet.</span></h1>
			<p>Expert veterinary support, when you need it.</p>

			<div class="pv2-offer">
				<div class="pv2-offer__price"><?php echo esc_html( $monthly['price'] ); ?><small>/ month</small></div>
				<div class="pv2-offer__appts">Up to <strong>4</strong> vet<br>appointments</div>
			</div>

			<a href="#pricing" class="pv2-btn pv2-btn--light">See Plans</a>
		</div>
	</section>

	<!-- ============ PRICING PLANS ============ -->
	<section class="pv2-section" id="pricing" aria-label="Pricing plans">
		<div class="pv2-container">
			<h2 class="pv2-heading">Pick the plan that fits your pet</h2>

			<div class="pv2-pricing-panel">
				<ul class="pv2-plans" role="list">
					<?php foreach ( $plans as $plan ) : ?>
						<li class="pv2-plan<?php echo $plan['featured'] ? ' pv2-plan--featured' : ''; ?>">
							<?php if ( $plan['badge'] ) : ?>
								<span class="pv2-plan__badge"><?php echo esc_html( $plan['badge'] ); ?></span>
							<?php endif; ?>

							<h3 class="pv2-plan__name"><?php echo esc_html( $plan['name'] ); ?></h3>
							<p class="pv2-plan__tagline"><?php echo esc_html( $plan['tagline'] ); ?></p>
							<p class="pv2-plan__price">
								<span class="pv2-plan__amount"><?php echo esc_html( $plan['price'] ); ?></span>
								<?php if ( $plan['period'] ) : ?>
									<span class="pv2-plan__period"><?php echo esc_html( $plan['period'] ); ?></span>
								<?php endif; ?>
							</p>

							<ul class="pv2-plan__features" role="list">
								<?php foreach ( $features as $feature ) : ?>
									<li><?php echo $check; /* phpcs:ignore WordPress.Security.EscapeOutput -- static icon markup, see go_vetty_pricing_check_icon(). */ ?><?php echo esc_html( $feature ); ?></li>
								<?php endforeach; ?>
							</ul>

							<a href="/talk-to-a-vet/?plan_key=<?php echo esc_attr( $plan['plan_key'] ); ?>" class="pv2-btn pv2-btn--solid"><?php echo esc_html( $plan['cta'] ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
	</section>

	<!-- ============ INCLUDED IN EVERY VISIT ============ -->
	<section class="pv2-section" style="padding-top:0;">
		<div class="pv2-container">
			<h2 class="pv2-heading">Included in Every Visit</h2>

			<ul class="pv2-included-grid" role="list">
				<li class="pv2-included-item">
					<span class="pv2-included-item__icon"><img src="/wp-content/uploads/2026/08/icon-video-call.svg" alt="" aria-hidden="true"></span>
					<h3 class="pv2-included-item__title">Video Call with Vet</h3>
					<p class="pv2-included-item__desc">Book a video call with a licensed vet whenever a concern comes up.</p>
				</li>
				<li class="pv2-included-item">
					<span class="pv2-included-item__icon"><img src="/wp-content/uploads/2026/08/icon-followup-1.svg" alt="" aria-hidden="true"></span>
					<h3 class="pv2-included-item__title">Follow-up Support</h3>
					<p class="pv2-included-item__desc">Questions after your appointment are always welcome.</p>
				</li>
				<li class="pv2-included-item">
					<span class="pv2-included-item__icon"><img src="/wp-content/uploads/2026/08/icon-prescription.svg" alt="" aria-hidden="true"></span>
					<h3 class="pv2-included-item__title">Prescription Routing</h3>
					<p class="pv2-included-item__desc">Medications sent to your pharmacy of choice when appropriate.</p>
				</li>
				<li class="pv2-included-item">
					<span class="pv2-included-item__icon"><img src="/wp-content/uploads/2026/08/icon-pdf.svg" alt="" aria-hidden="true"></span>
					<h3 class="pv2-included-item__title">Care Summary PDF</h3>
					<p class="pv2-included-item__desc">A written summary of every visit, ready to share with your clinic.</p>
				</li>
			</ul>
		</div>
	</section>

</main>

<?php get_footer(); ?>
