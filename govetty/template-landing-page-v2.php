<?php
/**
 * Template Name: Landing Page v2
 * Template Post Type: page
 * Description: Vetty landing page — Concept 2 (XD). Standalone page with its own
 *              header (off-canvas menu) and footer. Styles: landing-page-v2.css
 *              (enqueued from functions.php, scoped to body.landing-page-v2).
 *
 * Images: upload these to the Media Library (November 2026 folder) so WordPress
 * can serve srcset/sizes. If an image isn't found there, a plain <img> pointing at
 * the same uploads URL is printed instead.
 *   v2-hero-phone.webp  (transparent background)
 *   v2-step-1.webp
 *   v2-step-2.webp
 *   v2-step-3.webp
 *
 * "The old way" icons (SVG, same folder — printed as plain <img>, no srcset needed):
 *   customer_service.svg, calendar.svg, car.svg, medical-history.svg
 */

// Safety check to prevent direct file access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================
 * Content — edit text, links and images here, not in the markup.
 * ========================================================== */

$lpv2_site = array(
	'name'         => 'Vetty',
	'cta_url'      => '#pricing', // Where every "Ask Vetty" button goes.
	'cta_label'    => 'Ask Vetty',
	'price'        => 25,
	'appointments' => 4,
	'upload_dir'   => '2026/11', // Media Library folder the v2-*.webp images live in.
);

// Links in the off-canvas menu (same items as v1). 'button' => true renders the item as the maroon pill.
$lpv2_nav = array(
	array( 'label' => 'How it works', 'url' => '#how-it-works' ),
	array( 'label' => 'Our Vets',     'url' => '#our-vets' ),
	array( 'label' => 'Pricing',      'url' => '#pricing' ),
	array( 'label' => 'About Us',     'url' => '#about' ),
);

// Icons are SVGs in the Media Library; w/h are each file's own viewBox size (XD export).
$lpv2_pain_points = array(
	array( 'icon' => 'customer-service.svg', 'w' => 67, 'h' => 67, 'title' => 'Clinic closed', 'text' => 'The concern doesn’t always happen during office hours.' ),
	array( 'icon' => 'calendar.svg',         'w' => 77, 'h' => 77, 'title' => 'Booked up',     'text' => 'You shouldn’t have to call around just to ask a question.' ),
	array( 'icon' => 'car.svg',              'w' => 86, 'h' => 41, 'title' => 'Long drive',    'text' => 'Get veterinary guidance without loading everyone into the car.' ),
	array( 'icon' => 'medical-history.svg',  'w' => 54, 'h' => 74, 'title' => 'Exam fees',     'text' => 'Everyday questions shouldn’t automatically start with an in-person visit.' ),
);

$lpv2_without = array(
	'Calling clinics.',
	'Finding an opening.',
	'Driving.',
	'Waiting.',
	'Rearranging your day.',
);

$lpv2_with = array(
	'Open Vetty.',
	'Connect with a licensed veterinarian.',
	'Get professional guidance from home.',
);

$lpv2_steps = array(
	array(
		'id'    => '',
		'title' => 'Book online',
		'text'  => 'Choose an available appointment.',
		'img'   => 'v2-step-1.webp',
		'alt'   => 'Pet owner holding a phone on a Vetty video call next to a golden retriever',
	),
	array(
		'id'    => 'our-vets', // "Our Vets" menu link lands here.
		'title' => 'Meet from home',
		'text'  => 'Speak face-to-face with a licensed veterinarian.',
		'img'   => 'v2-step-2.webp',
		'alt'   => 'Smiling veterinarian waving on a video call',
	),
	array(
		'id'    => '',
		'title' => 'Get next steps',
		'text'  => 'Understand the appropriate next step for your pet.',
		'img'   => 'v2-step-3.webp',
		'alt'   => 'Woman on a Vetty video call with her dog close to the camera',
	),
);

$lpv2_features = array(
	'Video Call with Vet',
	'Follow-up Support',
	'Prescription Routing',
	'Care Summary PDF',
	'Available 24/7',
);

// FAQ answers are not in the XD design — replace with approved copy.
$lpv2_faqs = array(
	array(
		'q' => 'What can Vetty help with?',
		'a' => 'Everyday questions and concerns: behaviour changes, new or mild symptoms, skin and ear issues, diet and general wellness. A licensed vet will talk through what you’re seeing and help you decide what to do next.',
	),
	array(
		'q' => 'When should I see an in-person or emergency vet?',
		'a' => 'If your pet has trouble breathing, uncontrolled bleeding, a seizure, suspected poisoning, collapse, or a serious injury, go to an emergency clinic right away. Vetty is not a replacement for emergency care.',
	),
	array(
		'q' => 'How do the 4 appointments per month work?',
		'a' => 'Your membership includes up to 4 virtual vet appointments each month. Book one whenever a concern comes up; unused appointments reset at the start of each billing month.',
	),
);

$lpv2_footer_cols = array(
	'Company' => array(
		array( 'label' => 'About Us',          'url' => '#about' ),
		array( 'label' => 'Our Veterinarians', 'url' => '#our-vets' ),
		array( 'label' => 'Careers',           'url' => '#' ),
		array( 'label' => 'Contact Us',        'url' => '#' ),
	),
	'Support' => array(
		array( 'label' => 'FAQ',            'url' => '#faq' ),
		array( 'label' => 'How It Works',   'url' => '#how-it-works' ),
		array( 'label' => 'Pricing',        'url' => '#pricing' ),
		array( 'label' => 'Privacy Policy', 'url' => '#' ),
	),
	'Legal' => array(
		array( 'label' => 'Terms of Service', 'url' => '#' ),
		array( 'label' => 'Privacy Policy',   'url' => '#' ),
		array( 'label' => 'Data Security',    'url' => '#' ),
		array( 'label' => 'Cookies Policy',   'url' => '#' ),
	),
);

/* ==========================================================
 * Helpers (prefixed + guarded so they never clash with the theme).
 * ========================================================== */

if ( ! function_exists( 'lpv2_image' ) ) {
	/**
	 * Print a Media Library image (with srcset) by filename, or fall back to a
	 * plain <img> at the same uploads URL if it isn't in the library yet.
	 *
	 * @param string $file   File name, e.g. "v2-step-1.webp".
	 * @param string $folder Uploads sub-folder, e.g. "2026/11".
	 * @param array  $attrs  alt, class, sizes, loading, fetchpriority, width, height.
	 */
	function lpv2_image( $file, $folder, $attrs = array() ) {
		$uploads = wp_get_upload_dir();
		$url     = trailingslashit( $uploads['baseurl'] ) . trailingslashit( $folder ) . $file;

		$attrs = wp_parse_args(
			$attrs,
			array(
				'alt'      => '',
				'class'    => '',
				'loading'  => 'lazy',
				'decoding' => 'async',
				'width'    => '',
				'height'   => '',
			)
		);

		$image_id = attachment_url_to_postid( $url );

		if ( $image_id ) {
			$width  = $attrs['width'];
			$height = $attrs['height'];
			unset( $attrs['width'], $attrs['height'] );
			if ( 'eager' === $attrs['loading'] ) {
				$attrs['loading'] = false; // Let fetchpriority=high work; never lazy-load above the fold.
			}
			echo wp_get_attachment_image( $image_id, 'full', false, $attrs ); // phpcs:ignore WordPress.Security.EscapeOutput -- core-escaped.
			return;
		}

		// Fallback: plain <img> at the expected uploads URL.
		printf( '<img src="%s"', esc_url( $url ) );
		foreach ( $attrs as $name => $value ) {
			if ( '' === $value || false === $value || 'sizes' === $name ) {
				continue;
			}
			printf( ' %s="%s"', esc_attr( $name ), esc_attr( $value ) );
		}
		echo '>';
	}
}

if ( ! function_exists( 'lpv2_svg_icon' ) ) {
	/**
	 * Print a decorative SVG icon from the uploads folder as a plain <img>.
	 * (wp_get_attachment_image() returns nothing for SVGs, so no library lookup.)
	 *
	 * @param string $file   File name, e.g. "car.svg".
	 * @param string $folder Uploads sub-folder, e.g. "2026/11".
	 * @param int    $width  Intrinsic width.
	 * @param int    $height Intrinsic height.
	 */
	function lpv2_svg_icon( $file, $folder, $width, $height ) {
		$uploads = wp_get_upload_dir();
		$url     = trailingslashit( $uploads['baseurl'] ) . trailingslashit( $folder ) . $file;

		printf(
			'<img src="%1$s" width="%2$d" height="%3$d" alt="" aria-hidden="true" loading="lazy" decoding="async">',
			esc_url( $url ),
			(int) $width,
			(int) $height
		);
	}
}

if ( ! function_exists( 'lpv2_check' ) ) {
	/**
	 * Check icon used in the membership card.
	 *
	 * @return string Inline SVG (static markup).
	 */
	function lpv2_check() {
		return '<svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true" focusable="false"><circle cx="10" cy="10" r="10" fill="currentColor"/><path d="M6 10.2l2.6 2.6L14 7.4" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}
}

// Shared "Ask Vetty" button markup; {class} is swapped per placement.
$lpv2_cta = '<a href="' . esc_url( $lpv2_site['cta_url'] ) . '" class="btn {class}">' . esc_html( $lpv2_site['cta_label'] ) . '</a>';
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="theme-color" content="#300205">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'landing-page-v2' ); ?>>
<?php wp_body_open(); ?>

<a class="lpv2-skip-link" href="#lpv2-main">Skip to content</a>

<!-- HEADER (a div with role="banner", not <header>: the theme's header.css forces every <header> to position: relative !important on mobile) -->
<div class="site-header" id="top" role="banner">
	<div class="container header-inner">
		<a href="#top" class="logo"><?php echo esc_html( $lpv2_site['name'] ); ?></a>
		<button class="lpv2-menu-toggle" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="lpv2-offcanvas">
			<span></span><span></span><span></span>
		</button>
	</div>
</div>

<!-- OFF-CANVAS MENU -->
<div class="offcanvas-backdrop" data-lpv2-close aria-hidden="true"></div>
<div class="offcanvas" id="lpv2-offcanvas" role="dialog" aria-modal="true" aria-label="Menu" inert>
	<div class="offcanvas-head">
		<a href="#top" class="logo"><?php echo esc_html( $lpv2_site['name'] ); ?></a>
		<button class="offcanvas-close" type="button" aria-label="Close menu" data-lpv2-close>
			<svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true" focusable="false"><path d="M5 5l14 14M19 5L5 19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
		</button>
	</div>
	<nav class="offcanvas-nav" aria-label="Main">
		<ul>
			<?php foreach ( $lpv2_nav as $lpv2_item ) : ?>
				<?php if ( ! empty( $lpv2_item['button'] ) ) : ?>
					<li class="offcanvas-nav-cta"><a href="<?php echo esc_url( $lpv2_item['url'] ); ?>" class="btn btn-solid"><?php echo esc_html( $lpv2_item['label'] ); ?></a></li>
				<?php else : ?>
					<li><a href="<?php echo esc_url( $lpv2_item['url'] ); ?>"><?php echo esc_html( $lpv2_item['label'] ); ?></a></li>
				<?php endif; ?>
			<?php endforeach; ?>
		</ul>
	</nav>
	<?php echo str_replace( '{class}', 'btn-light offcanvas-cta', $lpv2_cta ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?>
</div>

<main id="lpv2-main">

	<!-- HERO -->
	<section class="hero">
		<div class="hero-circle" aria-hidden="true"></div>
		<div class="container hero-inner">
			<div class="hero-text">
				<h1>Your vet is closed. <span>Your question isn’t going away.</span></h1>
				<p>Skip the calls, long drives and waiting rooms when what you need is professional veterinary guidance.</p>

				<div class="hero-offer">
					<div class="offer-price">$<?php echo esc_html( $lpv2_site['price'] ); ?><small>/ month</small></div>
					<div class="offer-appts">
						<span class="up">Up<br>to</span>
						<span class="num"><?php echo esc_html( $lpv2_site['appointments'] ); ?></span>
						<span class="label">vet<br>appointments</span>
					</div>
				</div>

				<?php echo str_replace( '{class}', 'btn-light', $lpv2_cta ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</div>

			<div class="hero-phone">
				<?php
				lpv2_image(
					'v2-hero-phone.webp',
					$lpv2_site['upload_dir'],
					array(
						'alt'           => 'Vetty app showing a live video call with Dr. Sarah Mitchell, licensed veterinarian',
						'class'         => 'hero-phone-img',
						'width'         => 954,
						'height'        => 1526,
						'loading'       => 'eager',
						'fetchpriority' => 'high',
						'sizes'         => '(max-width: 520px) 70vw, (max-width: 860px) 380px, 460px',
					)
				);
				?>
			</div>
		</div>
	</section>

	<!-- THE OLD WAY -->
	<section class="section old-way">
		<div class="container">
			<h2 class="section-title">The old way can be a lot</h2>
			<p class="section-intro">Not every question needs a waiting room.</p>

			<div class="card-grid">
				<?php foreach ( $lpv2_pain_points as $lpv2_p ) : ?>
					<div class="pain-card">
						<div class="pain-icon"><?php lpv2_svg_icon( $lpv2_p['icon'], $lpv2_site['upload_dir'], $lpv2_p['w'], $lpv2_p['h'] ); ?></div>
						<h3><?php echo esc_html( $lpv2_p['title'] ); ?></h3>
						<p><?php echo esc_html( $lpv2_p['text'] ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="center">
				<?php echo str_replace( '{class}', 'btn-solid', $lpv2_cta ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</div>
		</div>
	</section>

	<!-- WITHOUT / WITH -->
	<section class="compare">
		<div class="compare-shape compare-shape-left" aria-hidden="true"></div>
		<div class="compare-shape compare-shape-right" aria-hidden="true"></div>
		<div class="container compare-inner">
			<div class="compare-col">
				<h2>Without Vetty</h2>
				<ul class="dot-list hollow">
					<?php foreach ( $lpv2_without as $lpv2_line ) : ?>
						<li><?php echo esc_html( $lpv2_line ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
			<div class="compare-col">
				<h2>With Vetty!</h2>
				<ul class="dot-list filled">
					<?php foreach ( $lpv2_with as $lpv2_line ) : ?>
						<li><?php echo esc_html( $lpv2_line ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
	</section>

	<!-- HOW IT WORKS -->
	<section class="section how" id="how-it-works">
		<div class="container">
			<h2 class="section-title">How Vetty Works</h2>
			<p class="section-intro">Less logistics. More answers.</p>

			<ol class="how-steps">
				<?php foreach ( $lpv2_steps as $lpv2_i => $lpv2_s ) : ?>
					<li class="how-step<?php echo ( $lpv2_i % 2 ) ? ' reverse' : ''; ?>"<?php echo $lpv2_s['id'] ? ' id="' . esc_attr( $lpv2_s['id'] ) . '"' : ''; ?>>
						<div class="how-media">
							<?php
							lpv2_image(
								$lpv2_s['img'],
								$lpv2_site['upload_dir'],
								array(
									'alt'    => $lpv2_s['alt'],
									'class'  => 'how-img',
									'width'  => 1140,
									'height' => 740,
									'sizes'  => '(max-width: 860px) calc(100vw - 48px), 520px',
								)
							);
							?>
						</div>
						<div class="how-text">
							<span class="step-num" aria-hidden="true"><?php echo esc_html( $lpv2_i + 1 ); ?></span>
							<h3><?php echo esc_html( $lpv2_s['title'] ); ?></h3>
							<p><?php echo esc_html( $lpv2_s['text'] ); ?></p>
						</div>
					</li>
				<?php endforeach; ?>
			</ol>
		</div>
	</section>

	<!-- PRICING -->
	<section class="pricing" id="pricing">
		<div class="container">
			<div class="pricing-box">
				<div class="pricing-text">
					<h2><?php echo esc_html( $lpv2_site['appointments'] ); ?> virtual vet appointments. <span>Every month.</span></h2>
					<p>For the everyday questions, symptoms and concerns that come up throughout the month.</p>
					<?php echo str_replace( '{class}', 'btn-light', $lpv2_cta ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>

				<div class="price-card">
					<div class="price-main">
						<span class="price-label">Membership</span>
						<div class="price-amount">$<?php echo esc_html( $lpv2_site['price'] ); ?><small>/ month</small></div>
					</div>
					<ul class="price-features">
						<?php foreach ( $lpv2_features as $lpv2_f ) : ?>
							<li><?php echo lpv2_check(); // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG. ?><?php echo esc_html( $lpv2_f ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			</div>
		</div>
	</section>

	<!-- FAQ -->
	<section class="section faq" id="faq">
		<div class="container faq-inner">
			<h2 class="faq-title">FAQs</h2>
			<div class="faq-list">
				<?php foreach ( $lpv2_faqs as $lpv2_faq ) : ?>
					<details class="faq-item">
						<summary><span class="faq-q"><?php echo esc_html( $lpv2_faq['q'] ); ?></span><span class="faq-icon" aria-hidden="true"></span></summary>
						<div class="faq-answer"><p><?php echo esc_html( $lpv2_faq['a'] ); ?></p></div>
					</details>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<!-- CLOSING CTA -->
	<section class="cta-banner">
		<div class="cta-shape" aria-hidden="true"></div>
		<div class="container cta-inner">
			<h2>Skip the runaround. <span>Ask Vetty!</span></h2>
			<p>Veterinary guidance without making a waiting room your first step.</p>
			<?php echo str_replace( '{class}', 'btn-light', $lpv2_cta ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</div>
	</section>

</main>

<!-- FOOTER -->
<footer class="site-footer" id="about">
	<div class="container footer-inner">
		<a href="#top" class="footer-logo"><?php echo esc_html( $lpv2_site['name'] ); ?></a>

		<div class="footer-cols">
			<?php foreach ( $lpv2_footer_cols as $lpv2_heading => $lpv2_links ) : ?>
				<div class="footer-col">
					<h4><?php echo esc_html( $lpv2_heading ); ?></h4>
					<ul>
						<?php foreach ( $lpv2_links as $lpv2_link ) : ?>
							<li><a href="<?php echo esc_url( $lpv2_link['url'] ); ?>"><?php echo esc_html( $lpv2_link['label'] ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
	<div class="container footer-bottom">
		&copy; <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php echo esc_html( $lpv2_site['name'] ); ?>. All rights reserved.
	</div>
</footer>

<script>
(function () {
	'use strict';
	var body     = document.body;
	var header   = document.querySelector('.landing-page-v2 .site-header');
	var toggle   = document.querySelector('.landing-page-v2 .lpv2-menu-toggle');
	var panel    = document.getElementById('lpv2-offcanvas');
	var closers  = document.querySelectorAll('.landing-page-v2 [data-lpv2-close]');
	var focusSel = 'a[href], button:not([disabled])';

	// Solid header once the page scrolls past the top
	function onScroll() {
		if (header) header.classList.toggle('is-scrolled', window.scrollY > 40);
	}
	window.addEventListener('scroll', onScroll, { passive: true });
	onScroll();

	// Off-canvas menu
	function isOpen() { return panel && panel.classList.contains('is-open'); }
	function setMenu(open, restoreFocus) {
		if (!toggle || !panel) return;
		panel.classList.toggle('is-open', open);
		body.classList.toggle('lpv2-menu-open', open);
		toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
		if (open) {
			panel.removeAttribute('inert');
			var first = panel.querySelector('.offcanvas-nav a');
			if (first) first.focus({ preventScroll: true });
		} else {
			panel.setAttribute('inert', '');
			if (restoreFocus) toggle.focus({ preventScroll: true });
		}
	}
	if (toggle && panel) {
		toggle.addEventListener('click', function () { setMenu(!isOpen(), false); });
		closers.forEach(function (el) {
			el.addEventListener('click', function () { setMenu(false, true); });
		});
		panel.querySelectorAll('.offcanvas-nav a, .offcanvas-cta, .offcanvas-head .logo').forEach(function (a) {
			a.addEventListener('click', function () { setMenu(false, false); });
		});
		document.addEventListener('keydown', function (e) {
			if (!isOpen()) return;
			if (e.key === 'Escape') { setMenu(false, true); return; }
			// Keep Tab focus inside the open panel
			if (e.key === 'Tab') {
				var items = panel.querySelectorAll(focusSel);
				if (!items.length) return;
				var firstEl = items[0], lastEl = items[items.length - 1];
				if (e.shiftKey && document.activeElement === firstEl) { e.preventDefault(); lastEl.focus(); }
				else if (!e.shiftKey && document.activeElement === lastEl) { e.preventDefault(); firstEl.focus(); }
			}
		});
	}

	// FAQ: only one item open at a time
	var faqs = document.querySelectorAll('.landing-page-v2 .faq-item');
	faqs.forEach(function (item) {
		item.addEventListener('toggle', function () {
			if (!item.open) return;
			faqs.forEach(function (other) { if (other !== item) other.open = false; });
		});
	});
})();
</script>

<?php wp_footer(); ?>
</body>
</html>
