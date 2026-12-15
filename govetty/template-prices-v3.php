<?php
/**
 * Template Name: Prices Template — V3 (Landing Page V3 style)
 * Post Type: page
 * Description: "Prices" page styled to match landing-page-v3: rose eyebrows,
 * rounded rose-light cards, red step-number badges. Three sections only —
 * hero, pricing, included. Plan pricing comes from the booking plugin's
 * /billing/getPlans (see go_vetty_pricing_plans() in functions.php), not
 * hard-coded here.
 */

// Safety check to prevent direct file access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$plans    = go_vetty_pricing_plans();
$features = go_vetty_pricing_features();
$check    = go_vetty_pricing_check_icon();
?>

<main class="pv3-main">

	<!-- ============ HERO ============ -->
	<section class="pv3-hero">
		<div class="pv3-container">
			<h1>Simple, flexible care for your pet</h1>
			<p>Expert veterinary support, when you need it.</p>
			<a href="#pricing" class="pv3-btn pv3-btn--rose">See Plans</a>
		</div>
	</section>

	<!-- ============ PRICING PLANS ============ -->
	<section class="pv3-section" id="pricing" aria-label="Pricing plans">
		<div class="pv3-container">
			<span class="pv3-eyebrow">Pricing</span>
			<h2 class="pv3-heading">Pick the plan that fits your pet</h2>

			<ul class="pv3-plans" role="list">
				<?php foreach ( $plans as $plan ) : ?>
					<li class="pv3-plan<?php echo $plan['featured'] ? ' pv3-plan--featured' : ''; ?>">
						<?php if ( $plan['badge'] ) : ?>
							<span class="pv3-plan__badge"><?php echo esc_html( $plan['badge'] ); ?></span>
						<?php endif; ?>

						<h3 class="pv3-plan__name"><?php echo esc_html( $plan['name'] ); ?></h3>
						<p class="pv3-plan__tagline"><?php echo esc_html( $plan['tagline'] ); ?></p>
						<p class="pv3-plan__price">
							<span class="pv3-plan__amount"><?php echo esc_html( $plan['price'] ); ?></span>
							<?php if ( $plan['period'] ) : ?>
								<span class="pv3-plan__period"><?php echo esc_html( $plan['period'] ); ?></span>
							<?php endif; ?>
						</p>

						<ul class="pv3-plan__features" role="list">
							<?php foreach ( $features as $feature ) : ?>
								<li><?php echo $check; /* phpcs:ignore WordPress.Security.EscapeOutput -- static icon markup, see go_vetty_pricing_check_icon(). */ ?><?php echo esc_html( $feature ); ?></li>
							<?php endforeach; ?>
						</ul>

						<a href="/talk-to-a-vet/?plan_key=<?php echo esc_attr( $plan['plan_key'] ); ?>" class="pv3-btn <?php echo $plan['featured'] ? 'pv3-btn--rose' : 'pv3-btn--dark'; ?>"><?php echo esc_html( $plan['cta'] ); ?></a>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</section>

	<!-- ============ INCLUDED IN EVERY VISIT ============ -->
	<section class="pv3-section" style="padding-top:0;">
		<div class="pv3-container">
			<span class="pv3-eyebrow">What's included</span>
			<h2 class="pv3-heading">Included in Every Visit</h2>

			<ul class="pv3-included-grid" role="list">
				<li class="pv3-included-item">
					<span class="pv3-included-item__icon"><img src="/wp-content/uploads/2026/08/icon-video-call.svg" alt="" aria-hidden="true"></span>
					<h3 class="pv3-included-item__title">Video Call with Vet</h3>
					<p class="pv3-included-item__desc">Book a video call with a licensed vet whenever a concern comes up.</p>
				</li>
				<li class="pv3-included-item">
					<span class="pv3-included-item__icon"><img src="/wp-content/uploads/2026/08/icon-followup-1.svg" alt="" aria-hidden="true"></span>
					<h3 class="pv3-included-item__title">Follow-up Support</h3>
					<p class="pv3-included-item__desc">Questions after your appointment are always welcome.</p>
				</li>
				<li class="pv3-included-item">
					<span class="pv3-included-item__icon"><img src="/wp-content/uploads/2026/08/icon-prescription.svg" alt="" aria-hidden="true"></span>
					<h3 class="pv3-included-item__title">Prescription Routing</h3>
					<p class="pv3-included-item__desc">Medications sent to your pharmacy of choice when appropriate.</p>
				</li>
				<li class="pv3-included-item">
					<span class="pv3-included-item__icon"><img src="/wp-content/uploads/2026/08/icon-pdf.svg" alt="" aria-hidden="true"></span>
					<h3 class="pv3-included-item__title">Care Summary PDF</h3>
					<p class="pv3-included-item__desc">A written summary of every visit, ready to share with your clinic.</p>
				</li>
			</ul>
		</div>
	</section>

</main>

<?php get_footer(); ?>
