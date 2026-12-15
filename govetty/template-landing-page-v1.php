<?php
/**
 * Template Name: Landing Page v1
 * Template Post Type: page
 *
 * Standalone Vetty landing page (own header + footer).
 * Styles:  /landing-page-v1.css   (enqueued from functions.php)
 * Images:  Media Library uploads — see the $images array below.
 *
 * wp_head() / wp_footer() are still called, so the admin bar,
 * SEO and analytics plugins keep working.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* =========================================================
   CONTENT — edit text, links and images here
   ========================================================= */
$site = array(
	'name'         => 'Vetty',
	'description'  => 'Connect with a licensed veterinarian from home. $25/month for up to 4 virtual vet appointments.',
	'cta_url'      => '#pricing', // Where "Talk to a Vet" / "Ask Vetty" buttons go.
	'price'        => 25,
	'appointments' => 4,
);

/*
 * IMAGES — one entry per image, output with $lpv1_img( $images['key'] ).
 *
 * 'src'      Path relative to the site root, e.g. '/wp-content/uploads/2026/08/HeroImage.webp'
 *            (a full https:// URL also works). If the file is in the Media Library,
 *            wp_get_attachment_image() outputs it with srcset/sizes; otherwise a plain
 *            <img> is printed from this URL.
 * 'id'       Optional attachment ID — skips the URL lookup (used for the Featured Image).
 * 'size'     Registered image size for the largest srcset candidate ('full', 'large', or your own).
 * 'sizes'    How wide the image is drawn on screen at each breakpoint (matches landing-page-v1.css).
 * 'width' / 'height'   Used by the fallback <img> only (prevents layout shift).
 * 'priority' true = above the fold: eager + fetchpriority="high". false = lazy-loaded.
 */
$images = array(
	'hero' => array(
		'id'       => has_post_thumbnail() ? get_post_thumbnail_id() : 0, // Featured Image wins if set.
		'src'      => '/wp-content/uploads/2026/11/v1-hero.webp',
		'alt'      => 'Pet owner holding a golden retriever by the window',
		'class'    => 'hero-img',
		'size'     => 'full',
		'sizes'    => '(max-width: 860px) 100vw, 76vw',
		'width'    => 2280,
		'height'   => 1422,
		'priority' => true,
	),
	'vet_call' => array(
		'src'      => '/wp-content/uploads/2026/11/v1-vet-call.webp',
		'alt'      => 'Smiling veterinarian waving on a video call',
		'class'    => 'vet-photo',
		'size'     => 'full',
		'sizes'    => '(max-width: 600px) 100vw, (max-width: 860px) 560px, (max-width: 1100px) 50vw, 540px',
		'width'    => 1040,
		'height'   => 910,
		'priority' => false,
	),
	'dog_pip' => array(
		'src'      => '/wp-content/uploads/2026/08/dog-pip.webp',
		'alt'      => 'Golden retriever on the video call',
		'class'    => 'pip-photo',
		'size'     => 'medium_large',
		'sizes'    => '(max-width: 600px) 32vw, 180px',
		'width'    => 340,
		'height'   => 380,
		'priority' => false,
	),
	'cta' => array(
		'src'      => '/wp-content/uploads/2026/11/v1-cta.webp',
		'alt'      => 'Smiling woman on the sofa petting her golden retriever',
		'class'    => 'cta-img',
		'size'     => 'full',
		'sizes'    => '100vw',
		'width'    => 2400,
		'height'   => 907,
		'priority' => false,
	),
);

/**
 * Print one image from $images: Media Library match → wp_get_attachment_image()
 * with full srcset/sizes; no match → plain <img> from the URL.
 */
$lpv1_img = function ( $img ) {
	$src = isset( $img['src'] ) ? $img['src'] : '';
	$url = preg_match( '#^https?://#i', $src ) ? $src : site_url( $src );

	$id = ! empty( $img['id'] ) ? (int) $img['id'] : attachment_url_to_postid( $url );

	$priority = ! empty( $img['priority'] );
	$attrs    = array(
		'class'    => isset( $img['class'] ) ? $img['class'] : '',
		'alt'      => isset( $img['alt'] ) ? $img['alt'] : '',
		'decoding' => 'async',
		'loading'  => $priority ? 'eager' : 'lazy',
	);
	if ( $priority ) {
		$attrs['fetchpriority'] = 'high';
	}

	if ( $id ) {
		// Media Library match found: optimized <img> with full srcset & sizes.
		if ( ! empty( $img['sizes'] ) ) {
			$attrs['sizes'] = $img['sizes'];
		}
		$size = ! empty( $img['size'] ) ? $img['size'] : 'full';
		$html = wp_get_attachment_image( $id, $size, false, $attrs );
		if ( $html ) {
			return $html;
		}
	}

	// Fallback: plain <img> from the full URL.
	$out = '<img src="' . esc_url( $url ) . '"';
	foreach ( $attrs as $name => $value ) {
		$out .= ' ' . $name . '="' . esc_attr( $value ) . '"';
	}
	if ( ! empty( $img['width'] ) && ! empty( $img['height'] ) ) {
		$out .= ' width="' . (int) $img['width'] . '" height="' . (int) $img['height'] . '"';
	}
	return $out . '>';
};

$nav = array(
	array( 'label' => 'How it works', 'url' => '#how-it-works' ),
	array( 'label' => 'Our Vets',     'url' => '#our-vets' ),
	array( 'label' => 'Pricing',      'url' => '#pricing' ),
	array( 'label' => 'About Us',     'url' => '#about' ),
);

/*
 * "Something changed" icons — SVGs uploaded to the Media Library.
 * 'w' / 'h'  = the SVG's own size (prevents layout shift).
 * 'scale'    = icon width as a % of the 110px circle, so all four look
 *              optically the same size (and shrink with the circle on mobile).
 */
$concerns = array(
	array(
		'icon'  => array( 'src' => '/wp-content/uploads/2026/11/customer-service.svg', 'w' => 67, 'h' => 67, 'scale' => 61 ),
		'title' => 'Acting weird?',
		'text'  => 'A sudden change has you paying closer attention.',
	),
	array(
		'icon'  => array( 'src' => '/wp-content/uploads/2026/11/calendar.svg', 'w' => 77, 'h' => 77, 'scale' => 64 ),
		'title' => 'New symptom?',
		'text'  => 'You noticed something unusual and want guidance.',
	),
	array(
		'icon'  => array( 'src' => '/wp-content/uploads/2026/11/car.svg', 'w' => 86, 'h' => 41, 'scale' => 74 ),
		'title' => '10 PM worry?',
		'text'  => 'Your regular clinic isn’t the easiest option right now.',
	),
	array(
		'icon'  => array( 'src' => '/wp-content/uploads/2026/11/medical-history.svg', 'w' => 54, 'h' => 74, 'scale' => 46 ),
		'title' => 'About to Google it?',
		'text'  => 'Skip the search spiral and ask a veterinarian.',
	),
);

$steps = array(
	array( 'title' => 'Concern', 'text' => 'Something feels off. Notice a symptom, behaviour change or concern.' ),
	array( 'title' => 'Vetty',   'text' => 'Connect with a licensed veterinarian from home.' ),
	array( 'title' => 'Plan',    'text' => 'Get professional guidance and an appropriate next step.' ),
);

$features = array(
	'Video Call with Vet',
	'Follow-up Support',
	'Prescription Routing',
	'Care Summary PDF',
	'Available 24/7',
);

// FAQ answers are not in the XD design — replace with approved copy.
$faqs = array(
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

$footer_cols = array(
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

/* =========================================================
   MARKUP
   ========================================================= */
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<?php if ( ! defined( 'WPSEO_VERSION' ) && ! class_exists( 'RankMath' ) && ! defined( 'AIOSEO_VERSION' ) ) : ?>
		<meta name="description" content="<?php echo esc_attr( $site['description'] ); ?>">
	<?php endif; ?>
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'landing-page-v1' ); ?>>
<?php wp_body_open(); ?>

<a class="lpv1-skip-link" href="#lpv1-main">Skip to content</a>

<!-- HEADER -->
<header class="site-header" id="top">
	<div class="container header-inner">
		<a href="#top" class="logo"><?php echo esc_html( $site['name'] ); ?></a>

		<button class="nav-toggle" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="lpv1-main-nav">
			<span></span><span></span><span></span>
		</button>

		<nav class="main-nav" id="lpv1-main-nav" aria-label="Main">
			<ul>
				<?php foreach ( $nav as $item ) : ?>
					<li><a href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['label'] ); ?></a></li>
				<?php endforeach; ?>
			</ul>
			<a href="<?php echo esc_url( $site['cta_url'] ); ?>" class="btn btn-solid">Talk to a Vet</a>
		</nav>
	</div>
</header>

<main id="lpv1-main">

	<!-- HERO -->
	<section class="hero">
		<div class="hero-media"><?php echo $lpv1_img( $images['hero'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $lpv1_img. ?></div>
		<div class="container hero-content">
			<h1>Something<br>feels off?<br>Ask Vetty.</h1>
			<p>When your pet starts acting differently, a symptom shows up, or you’re simply not sure what to do, connect with a licensed veterinarian from home.</p>
			<a href="<?php echo esc_url( $site['cta_url'] ); ?>" class="btn btn-outline">Ask Vetty</a>
		</div>
	</section>

	<!-- PRICE STRIP -->
	<div class="price-strip">
		<div class="container">
			<span class="price-strip-item"><strong>$<?php echo esc_html( $site['price'] ); ?></strong>/month</span>
			<span class="sep" aria-hidden="true">|</span>
			<span class="price-strip-item">up to <strong><?php echo esc_html( $site['appointments'] ); ?></strong> vet appointments per month</span>
		</div>
	</div>

	<!-- SOMETHING CHANGED -->
	<section class="section concerns">
		<div class="container">
			<h2 class="section-title">Something changed. Now what?</h2>
			<p class="section-intro">Pet concerns often start with a small change that makes you wonder whether something is wrong.</p>

			<div class="concern-grid">
				<?php foreach ( $concerns as $c ) : ?>
					<div class="concern">
						<div class="concern-icon">
							<img src="<?php echo esc_url( site_url( $c['icon']['src'] ) ); ?>" alt="" width="<?php echo (int) $c['icon']['w']; ?>" height="<?php echo (int) $c['icon']['h']; ?>" style="width:<?php echo (int) $c['icon']['scale']; ?>%" loading="lazy" decoding="async">
						</div>
						<h3><?php echo esc_html( $c['title'] ); ?></h3>
						<p><?php echo esc_html( $c['text'] ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<!-- FROM UNCERTAINTY -->
	<section class="section dark split" id="our-vets">
		<div class="container split-inner">
			<div class="split-media">
				<?php echo $lpv1_img( $images['vet_call'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php /* echo $lpv1_img( $images['dog_pip'] ); // phpcs:ignore WordPress.Security.EscapeOutput */ ?>
			</div>
			<div class="split-text">
				<h2>From uncertainty to the next step</h2>
				<p class="lead">Before you spend the next hour searching for answers.</p>
				<p>Tell Vetty what’s going on. A licensed veterinarian can talk through your concern, provide professional guidance, and help you understand what to do next.</p>
				<a href="<?php echo esc_url( $site['cta_url'] ); ?>" class="btn btn-outline">Talk to a Vet</a>
			</div>
		</div>
	</section>

	<!-- HOW IT WORKS -->
	<section class="section steps" id="how-it-works">
		<div class="container">
			<h2 class="section-title">How Vetty Works</h2>
			<ol class="step-grid">
				<?php foreach ( $steps as $i => $s ) : ?>
					<li class="step">
						<span class="step-num" aria-hidden="true"><?php echo (int) $i + 1; ?></span>
						<h3><?php echo esc_html( $s['title'] ); ?></h3>
						<p><?php echo esc_html( $s['text'] ); ?></p>
					</li>
				<?php endforeach; ?>
			</ol>
		</div>
	</section>

	<!-- PRICING -->
	<section class="section dark pricing" id="pricing">
		<div class="container pricing-inner">
			<div class="pricing-text">
				<h2><?php echo esc_html( $site['appointments'] ); ?> virtual vet appointments. <span>Every month</span></h2>
				<p>For the everyday questions, symptoms and concerns that come up throughout the month.</p>
				<a href="<?php echo esc_url( $site['cta_url'] ); ?>" class="btn btn-light">Ask Vetty</a>
			</div>

			<div class="price-card">
				<div class="price-main">
					<span class="price-label">Membership</span>
					<div class="price-amount">$<?php echo esc_html( $site['price'] ); ?><small>/ month</small></div>
				</div>
				<ul class="price-features">
					<?php foreach ( $features as $f ) : ?>
						<li>
							<svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true" focusable="false"><circle cx="10" cy="10" r="10" fill="currentColor"/><path d="M6 10.2l2.6 2.6L14 7.4" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
							<?php echo esc_html( $f ); ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
	</section>

	<!-- FAQ -->
	<section class="section faq" id="faq">
		<div class="container">
			<h2 class="section-title left">Frequently asked questions</h2>
			<div class="faq-list">
				<?php foreach ( $faqs as $faq ) : ?>
					<details class="faq-item">
						<summary><span class="faq-q"><?php echo esc_html( $faq['q'] ); ?></span><span class="faq-icon" aria-hidden="true"></span></summary>
						<div class="faq-answer"><p><?php echo esc_html( $faq['a'] ); ?></p></div>
					</details>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<?php
	// Anything typed into the page editor appears here (optional).
	while ( have_posts() ) :
		the_post();
		if ( '' !== trim( get_the_content() ) ) :
			?>
			<section class="section page-content">
				<div class="container entry-content"><?php the_content(); ?></div>
			</section>
			<?php
		endif;
	endwhile;
	?>

	<!-- CLOSING CTA -->
	<section class="cta-banner">
		<div class="cta-media"><?php echo $lpv1_img( $images['cta'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
		<div class="container cta-content">
			<h2>Something<br>feels off?<br>Ask Vetty</h2>
			<p>Professional veterinary guidance,<br>from home.</p>
			<a href="<?php echo esc_url( $site['cta_url'] ); ?>" class="btn btn-outline">Ask Vetty</a>
		</div>
	</section>

</main>

<!-- FOOTER -->
<footer class="site-footer" id="about">
	<div class="container footer-inner">
		<a href="#top" class="footer-logo"><?php echo esc_html( $site['name'] ); ?></a>

		<div class="footer-cols">
			<?php foreach ( $footer_cols as $heading => $links ) : ?>
				<div class="footer-col">
					<h4><?php echo esc_html( $heading ); ?></h4>
					<ul>
						<?php foreach ( $links as $link ) : ?>
							<li><a href="<?php echo esc_url( $link['url'] ); ?>"><?php echo esc_html( $link['label'] ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
	<div class="container footer-bottom">
		&copy; <?php echo esc_html( date_i18n( 'Y' ) ); ?> <?php echo esc_html( $site['name'] ); ?>. All rights reserved.
	</div>
</footer>

<script>
(function () {
	'use strict';
	var body   = document.body;
	var toggle = document.querySelector('.landing-page-v1 .nav-toggle');
	var nav    = document.getElementById('lpv1-main-nav');
	var mq     = window.matchMedia('(max-width: 860px)');

	// Mobile menu
	function setMenu(open) {
		if (!toggle || !nav) return;
		nav.classList.toggle('is-open', open);
		body.classList.toggle('lpv1-menu-open', open);
		toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
	}
	if (toggle && nav) {
		toggle.addEventListener('click', function () { setMenu(!nav.classList.contains('is-open')); });
		nav.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', function () { setMenu(false); }); });
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && nav.classList.contains('is-open')) { setMenu(false); toggle.focus(); }
		});
		document.addEventListener('click', function (e) {
			if (nav.classList.contains('is-open') && !e.target.closest('.site-header')) setMenu(false);
		});
		var onChange = function (e) { if (!e.matches) setMenu(false); };
		if (mq.addEventListener) mq.addEventListener('change', onChange); else if (mq.addListener) mq.addListener(onChange);
	}

	// FAQ: only one item open at a time
	var items = document.querySelectorAll('.landing-page-v1 .faq-item');
	items.forEach(function (item) {
		item.addEventListener('toggle', function () {
			if (!item.open) return;
			items.forEach(function (other) { if (other !== item) other.open = false; });
		});
	});
})();
</script>

<?php wp_footer(); ?>
</body>
</html>
