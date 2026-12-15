<?php
/**
 * Template Name: Landing Page v3
 * Template Post Type: page
 * Description: Standalone "Vetty — Concept 3" landing page (XD design). Has its own
 * header + footer markup. Styles live in landing-page-v3.css, which functions.php
 * enqueues only on this page; every rule is scoped to body.landing-page-v3.
 *
 * Images: upload v3-hero-phone.webp and v3-concerns.webp to the Media Library
 * (they land in /wp-content/uploads/2026/11/). Paths, alt text and sizes are in
 * $lpv3_images below. The hero uses the page's Featured Image instead, if one is set.
 * All copy, links and prices are in the content arrays below — edit them there.
 */

// Safety check to prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================
 * Content & settings
 * ========================================================== */

$lpv3 = array(
	'price'        => 25,                            // Monthly price shown in hero, pricing card and closing CTA.
	'appointments' => 4,                             // Virtual appointments per month.
	'cta_url'      => home_url( '/talk-to-a-vet/' ), // Every "Ask Vetty" / "Talk to a Vet" button.
);

/*
 * Images. 'id' (a Media Library attachment ID) wins over 'src' and gives a full
 * responsive srcset; 'src' is the fallback path. 'sizes' matches the CSS widths.
 */
$lpv3_images = array(
	'hero'     => array(
		'id'       => has_post_thumbnail() ? get_post_thumbnail_id() : 0, // Featured Image wins if set.
		'src'      => '/wp-content/uploads/2026/11/v3-hero-phone.webp',
		'alt'      => 'Vetty video call with a smiling licensed veterinarian',
		'class'    => 'lpv3-hero__phone',
		'size'     => 'full',
		'sizes'    => '(max-width: 860px) 220px, (max-width: 1100px) 260px, 300px',
		'width'    => 720,
		'height'   => 1126,
		'priority' => true,
	),
	'concerns' => array(
		'id'       => 0,
		'src'      => '/wp-content/uploads/2026/11/v3-concerns.webp',
		'alt'      => 'Dog having its mouth and ears checked by several hands',
		'class'    => 'lpv3-split__img',
		'size'     => 'full',
		'sizes'    => '(max-width: 860px) min(100vw, 560px), 530px',
		'width'    => 1040,
		'height'   => 1038,
		'priority' => false,
	),
	'real_vet' => array(
		'id'       => 0,
		'src'      => '/wp-content/uploads/2026/11/v3-concerns.webp', // Design reuses the same photo — swap for a new one any time.
		'alt'      => 'Dog being gently examined',
		'class'    => 'lpv3-split__img',
		'size'     => 'full',
		'sizes'    => '(max-width: 860px) min(100vw, 560px), 530px',
		'width'    => 1040,
		'height'   => 1038,
		'priority' => false,
	),
);

if ( ! function_exists( 'lpv3_img' ) ) {
	/**
	 * Render one $lpv3_images entry.
	 * Attachment ID → wp_get_attachment_image() (srcset + sizes); otherwise a plain <img> from 'src'.
	 *
	 * @param array $img Image settings (id, src, alt, class, size, sizes, width, height, priority).
	 * @return string
	 */
	function lpv3_img( $img ) {
		$img = wp_parse_args(
			$img,
			array(
				'id'       => 0,
				'src'      => '',
				'alt'      => '',
				'class'    => '',
				'size'     => 'full',
				'sizes'    => '',
				'width'    => 0,
				'height'   => 0,
				'priority' => false,
			)
		);

		$loading = $img['priority']
			? array( 'loading' => 'eager', 'fetchpriority' => 'high' )
			: array( 'loading' => 'lazy' );

		if ( $img['id'] && wp_attachment_is_image( $img['id'] ) ) {
			$attr = array_merge(
				array(
					'class'    => $img['class'],
					'decoding' => 'async',
				),
				$loading
			);
			if ( $img['sizes'] ) {
				$attr['sizes'] = $img['sizes'];
			}
			// Keep the alt text set in the Media Library; fall back to ours if it's empty.
			if ( '' === trim( (string) get_post_meta( $img['id'], '_wp_attachment_image_alt', true ) ) ) {
				$attr['alt'] = $img['alt'];
			}
			return wp_get_attachment_image( $img['id'], $img['size'], false, $attr );
		}

		if ( '' === $img['src'] ) {
			return '';
		}

		$extra = '';
		foreach ( $loading as $key => $value ) {
			$extra .= sprintf( ' %s="%s"', $key, esc_attr( $value ) );
		}

		return sprintf(
			'<img src="%1$s" alt="%2$s" class="%3$s" width="%4$d" height="%5$d" decoding="async"%6$s>',
			esc_url( $img['src'] ),
			esc_attr( $img['alt'] ),
			esc_attr( $img['class'] ),
			(int) $img['width'],
			(int) $img['height'],
			$extra
		);
	}
}

// Header navigation.
$lpv3_nav = array(
	array( 'label' => 'How it works', 'url' => 'https://www.staging.govetty.com/landing-page-v1/#how-it-works' ),
	array( 'label' => 'Our Vets',     'url' => 'https://www.staging.govetty.com/landing-page-v1/#our-vets' ),
	array( 'label' => 'Pricing',      'url' => 'https://www.staging.govetty.com/landing-page-v1/#pricing' ),
	array( 'label' => 'About Us',     'url' => 'https://www.staging.govetty.com/landing-page-v1/#about' ),
);

// The three numbered callouts floating around the phone in the hero.
$lpv3_hero_callouts = array(
	'Open Vetty.',
	'Connect with a licensed veterinarian.',
	'Get professional guidance from home.',
);

// "For all the little things" accordion. 'more' isn't in the XD design — replace with approved copy.
$lpv3_concerns = array(
	array(
		'title' => 'Scratching?',
		'text'  => 'Skin and allergy questions.',
		'more'  => 'Itching, hot spots, rashes, hair loss or ear scratching — a vet can help you figure out what might be causing it and what to try next.',
	),
	array(
		'title' => 'Throwing up?',
		'text'  => 'Digestive symptoms and concerns.',
		'more'  => 'Vomiting, diarrhea, not eating or an upset stomach — talk through the symptoms and learn whether home care or a clinic visit makes sense.',
	),
	array(
		'title' => 'Acting off?',
		'text'  => 'Behaviour changes you want to understand.',
		'more'  => 'Lethargy, hiding, restlessness or sudden changes in habits — a vet can help you understand what you’re seeing.',
	),
	array(
		'title' => 'Not sure?',
		'text'  => 'Those “does this need a vet?” moments.',
		'more'  => 'When you can’t tell if something is serious, a quick call with a licensed vet helps you decide on the right next step.',
	),
);

$lpv3_steps = array(
	array( 'title' => 'Tell us about your pet', 'text' => 'Create your account and share what’s going on' ),
	array( 'title' => 'Choose an appointment',  'text' => 'Book an available time that works for you' ),
	array( 'title' => 'Talk to a licensed vet', 'text' => 'Get professional guidance from home. Treatment, a prescription when medically appropriate, or in-person care may be recommended based on the situation.' ),
);

$lpv3_features = array(
	'Video Call with Vet',
	'Follow-up Support',
	'Prescription Routing',
	'Care Summary PDF',
	'Available 24/7',
);

// FAQ answers aren't in the XD design — replace with approved copy.
$lpv3_faqs = array(
	array(
		'q' => 'What can Vetty help with?',
		'a' => 'Everyday questions and concerns: behaviour changes, new or mild symptoms, skin and ear issues, diet and general wellness. A licensed vet will talk through what you’re seeing and help you decide what to do next.',
	),
	array(
		'q' => 'When should I see an in-person or emergency vet?',
		'a' => 'If your pet has trouble breathing, uncontrolled bleeding, a seizure, suspected poisoning, collapse, or a serious injury, go to an emergency clinic right away. Vetty is not a replacement for emergency care.',
	),
	array(
		'q' => sprintf( 'How do the %d appointments per month work?', $lpv3['appointments'] ),
		'a' => sprintf( 'Your membership includes up to %d virtual vet appointments each month. Book one whenever a concern comes up; unused appointments reset at the start of each billing month.', $lpv3['appointments'] ),
	),
);

$lpv3_footer_cols = array(
	'Company' => array(
		array( 'label' => 'About Us',          'url' => 'https://www.staging.govetty.com/landing-page-v1/#about' ),
		array( 'label' => 'Our Veterinarians', 'url' => 'https://www.staging.govetty.com/landing-page-v1/#our-vets' ),
		array( 'label' => 'Careers',           'url' => '#' ),
		array( 'label' => 'Contact Us',        'url' => '#' ),
	),
	'Support' => array(
		array( 'label' => 'FAQ',            'url' => '#faq' ),
		array( 'label' => 'How It Works',   'url' => 'https://www.staging.govetty.com/landing-page-v1/#how-it-works' ),
		array( 'label' => 'Pricing',        'url' => 'https://www.staging.govetty.com/landing-page-v1/#pricing' ),
		array( 'label' => 'Privacy Policy', 'url' => '#' ),
	),
	'Legal'   => array(
		array( 'label' => 'Terms of Service', 'url' => '#' ),
		array( 'label' => 'Privacy Policy',   'url' => '#' ),
		array( 'label' => 'Data Security',    'url' => '#' ),
		array( 'label' => 'Cookies Policy',   'url' => '#' ),
	),
);

// Check icon used in the membership card.
$lpv3_check_icon = '<svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true" focusable="false"><circle cx="10" cy="10" r="10" fill="currentColor"/><path d="M6 10.2l2.6 2.6L14 7.4" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';

$lpv3_price = '$' . (int) $lpv3['price'];
$lpv3_appts = (int) $lpv3['appointments'];

?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php if ( ! defined( 'WPSEO_VERSION' ) && ! class_exists( 'RankMath' ) ) : // Let an SEO plugin own the description if one is active. ?>
	<meta name="description" content="<?php echo esc_attr( sprintf( 'When something comes up, talk to a licensed veterinarian from home. Up to %d virtual vet appointments every month for %s.', $lpv3_appts, $lpv3_price ) ); ?>">
	<?php endif; ?>
	<?php wp_head(); ?>
</head>

<body <?php body_class( 'landing-page-v3' ); ?>>
<?php wp_body_open(); ?>

<a class="screen-reader-text" href="#lpv3-main"><?php esc_html_e( 'Skip to content', 'go-vetty' ); ?></a>

<!-- ============ HEADER ============ -->
<header class="lpv3-header" id="top">
	<div class="lpv3-container lpv3-header__inner">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="lpv3-logo" aria-label="<?php esc_attr_e( 'Vetty home', 'go-vetty' ); ?>">
			<?php
			if ( function_exists( 'go_vetty_brand_logo' ) ) {
				go_vetty_brand_logo( 'maroon', 'lpv3-logo__img', true );
			} else {
				echo '<span class="lpv3-logo__text">Vetty</span>';
			}
			?>
		</a>

		<button class="lpv3-nav-toggle" type="button" aria-label="<?php esc_attr_e( 'Open menu', 'go-vetty' ); ?>" aria-expanded="false" aria-controls="lpv3-nav">
			<span></span><span></span><span></span>
		</button>

		<nav class="lpv3-nav" id="lpv3-nav" aria-label="<?php esc_attr_e( 'Primary navigation', 'go-vetty' ); ?>">
			<ul>
				<?php foreach ( $lpv3_nav as $lpv3_item ) : ?>
					<li><a href="<?php echo esc_url( $lpv3_item['url'] ); ?>"><?php echo esc_html( $lpv3_item['label'] ); ?></a></li>
				<?php endforeach; ?>
			</ul>
			<a href="<?php echo esc_url( $lpv3['cta_url'] ); ?>" class="lpv3-btn lpv3-btn--nav">Talk to a Vet</a>
		</nav>
	</div>
</header>

<main id="lpv3-main" class="lpv3-main">

	<!-- ============ HERO ============ -->
	<section class="lpv3-hero">
		<div class="lpv3-container lpv3-hero__inner">
			<div class="lpv3-hero__text">
				<h1>Itchy? Not Eating? Upset Stomach?</h1>
				<p class="lpv3-hero__lead">When something comes up, here’s what Vetty can do.</p>

				<div class="lpv3-offer">
					<div class="lpv3-offer__appts"><span><?php echo esc_html( $lpv3_appts ); ?> virtual</span> monthly appointments</div>
					<div class="lpv3-offer__price"><?php echo esc_html( $lpv3_price ); ?><small>/ month</small></div>
				</div>

				<a href="<?php echo esc_url( $lpv3['cta_url'] ); ?>" class="lpv3-btn lpv3-btn--rose">Ask Vetty</a>
			</div>

			<div class="lpv3-hero__visual">
				<?php echo lpv3_img( $lpv3_images['hero'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside lpv3_img(). ?>
				<ol class="lpv3-callouts">
					<?php foreach ( $lpv3_hero_callouts as $lpv3_i => $lpv3_callout ) : ?>
						<li class="lpv3-callout lpv3-callout--<?php echo (int) $lpv3_i + 1; ?>">
							<span class="lpv3-callout__num" aria-hidden="true"><?php echo (int) $lpv3_i + 1; ?></span><?php echo esc_html( $lpv3_callout ); ?>
						</li>
					<?php endforeach; ?>
				</ol>
			</div>
		</div>
	</section>

	<!-- ============ EVERYDAY CONCERNS ============ -->
	<section class="lpv3-section lpv3-concerns">
		<div class="lpv3-container lpv3-split">
			<div class="lpv3-split__text">
				<span class="lpv3-eyebrow">Everyday concerns</span>
				<h2 class="lpv3-title">For all the little things that come up</h2>

				<div class="lpv3-concerns__list">
					<?php foreach ( $lpv3_concerns as $lpv3_concern ) : ?>
						<details class="lpv3-concern">
							<summary>
								<span><strong><?php echo esc_html( $lpv3_concern['title'] ); ?></strong> <?php echo esc_html( $lpv3_concern['text'] ); ?></span>
								<span class="lpv3-plus" aria-hidden="true"></span>
							</summary>
							<p><?php echo esc_html( $lpv3_concern['more'] ); ?></p>
						</details>
					<?php endforeach; ?>
				</div>
			</div>
			<div class="lpv3-split__media">
				<?php echo lpv3_img( $lpv3_images['concerns'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside lpv3_img(). ?>
			</div>
		</div>
	</section>

	<!-- ============ HOW IT WORKS ============ -->
	<section class="lpv3-section lpv3-steps" id="how-it-works">
		<div class="lpv3-container">
			<span class="lpv3-eyebrow lpv3-center">How it works</span>
			<h2 class="lpv3-title lpv3-title--light lpv3-center">From pet concern to licensed vet</h2>

			<ol class="lpv3-steps__grid">
				<?php foreach ( $lpv3_steps as $lpv3_i => $lpv3_step ) : ?>
					<li class="lpv3-step">
						<span class="lpv3-step__num" aria-hidden="true"><?php echo (int) $lpv3_i + 1; ?></span>
						<h3><?php echo esc_html( $lpv3_step['title'] ); ?></h3>
						<p><?php echo esc_html( $lpv3_step['text'] ); ?></p>
					</li>
				<?php endforeach; ?>
			</ol>
		</div>
	</section>

	<!-- ============ PRICING ============ -->
	<section class="lpv3-section lpv3-pricing" id="pricing">
		<div class="lpv3-container lpv3-pricing__inner">
			<div class="lpv3-pricing__text">
				<h2 class="lpv3-title"><?php echo esc_html( $lpv3_appts ); ?> virtual vet appointments. <span>Every month.</span></h2>
				<p>For the everyday questions, symptoms and concerns that come up throughout the month.</p>
			</div>

			<div class="lpv3-price-card">
				<div class="lpv3-price-card__main">
					<span class="lpv3-price-card__label">Membership</span>
					<div class="lpv3-price-card__amount"><?php echo esc_html( $lpv3_price ); ?><small>/ month</small></div>
					<a href="<?php echo esc_url( $lpv3['cta_url'] ); ?>" class="lpv3-btn lpv3-btn--dark">Ask Vetty</a>
				</div>
				<ul class="lpv3-price-card__features">
					<?php foreach ( $lpv3_features as $lpv3_feature ) : ?>
						<li><?php echo $lpv3_check_icon; // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG defined above. ?><?php echo esc_html( $lpv3_feature ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
	</section>

	<!-- ============ NO MORE GUESSING ============ -->
	<section class="lpv3-section lpv3-real-vet" id="our-vets">
		<div class="lpv3-container lpv3-split lpv3-split--reverse">
			<div class="lpv3-split__media">
				<?php echo lpv3_img( $lpv3_images['real_vet'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside lpv3_img(). ?>
			</div>
			<div class="lpv3-split__text">
				<span class="lpv3-eyebrow">No more guessing</span>
				<h2 class="lpv3-title">A real veterinarian on the other side of the screen</h2>
				<p class="lpv3-body">Vetty makes virtual veterinary care feel straightforward: you bring the concern, a licensed veterinarian helps you understand the next step.</p>
			</div>
		</div>
	</section>

	<!-- ============ FAQ ============ -->
	<section class="lpv3-section lpv3-faq" id="faq">
		<div class="lpv3-container">
			<span class="lpv3-eyebrow">Frequently asked questions</span>
			<h2 class="lpv3-title">Before you get started</h2>

			<div class="lpv3-faq__list">
				<?php foreach ( $lpv3_faqs as $lpv3_faq ) : ?>
					<details class="lpv3-faq__item">
						<summary><?php echo esc_html( $lpv3_faq['q'] ); ?><span class="lpv3-plus" aria-hidden="true"></span></summary>
						<div class="lpv3-faq__answer"><p><?php echo esc_html( $lpv3_faq['a'] ); ?></p></div>
					</details>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<!-- ============ CLOSING CTA ============ -->
	<section class="lpv3-cta">
		<div class="lpv3-container">
			<h2>The next time something comes up, start with Vetty</h2>
			<p>Up to <?php echo esc_html( $lpv3_appts ); ?> virtual vet appointments every month for <strong><?php echo esc_html( $lpv3_price ); ?></strong></p>
			<a href="<?php echo esc_url( $lpv3['cta_url'] ); ?>" class="lpv3-btn lpv3-btn--rose">Ask Vetty</a>
		</div>
	</section>

</main>

<!-- ============ FOOTER ============ -->
<footer class="lpv3-footer" id="about">
	<div class="lpv3-footer__arc lpv3-footer__arc--1" aria-hidden="true"></div>
	<div class="lpv3-footer__arc lpv3-footer__arc--2" aria-hidden="true"></div>

	<div class="lpv3-container lpv3-footer__inner">
		<a href="#top" class="lpv3-footer__logo" aria-label="<?php esc_attr_e( 'Vetty — back to top', 'go-vetty' ); ?>">
			<?php
			// Wordmark tinted rose-light (#f7e6e3) as in the design: the theme's white SVG is used as a CSS mask.
			$lpv3_logo_svg = get_theme_file_path( '/assets/brand/vetty-logo-white.svg' );
			if ( file_exists( $lpv3_logo_svg ) ) :
				?>
				<span class="lpv3-footer__logo-mark" style="--lpv3-logo: url('<?php echo esc_url( get_theme_file_uri( '/assets/brand/vetty-logo-white.svg' ) ); ?>');" aria-hidden="true"></span>
			<?php else : ?>
				<span class="lpv3-logo__text">Vetty</span>
			<?php endif; ?>
		</a>

		<div class="lpv3-footer__cols">
			<?php foreach ( $lpv3_footer_cols as $lpv3_heading => $lpv3_links ) : ?>
				<div class="lpv3-footer__col">
					<h4><?php echo esc_html( $lpv3_heading ); ?></h4>
					<ul>
						<?php foreach ( $lpv3_links as $lpv3_link ) : ?>
							<li><a href="<?php echo esc_url( $lpv3_link['url'] ); ?>"><?php echo esc_html( $lpv3_link['label'] ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
</footer>

<script>
( function () {
	// Mobile menu toggle.
	var toggle = document.querySelector( '.lpv3-nav-toggle' );
	var nav    = document.getElementById( 'lpv3-nav' );
	if ( toggle && nav ) {
		var setOpen = function ( open ) {
			nav.classList.toggle( 'is-open', open );
			toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			toggle.setAttribute( 'aria-label', open ? 'Close menu' : 'Open menu' );
		};
		toggle.addEventListener( 'click', function () {
			setOpen( ! nav.classList.contains( 'is-open' ) );
		} );
		nav.querySelectorAll( 'a' ).forEach( function ( a ) {
			a.addEventListener( 'click', function () { setOpen( false ); } );
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && nav.classList.contains( 'is-open' ) ) {
				setOpen( false );
				toggle.focus();
			}
		} );
		window.matchMedia( '(min-width: 861px)' ).addEventListener( 'change', function ( mq ) {
			if ( mq.matches ) { setOpen( false ); }
		} );
	}

	// FAQ: keep only one item open at a time.
	var items = document.querySelectorAll( '.lpv3-faq__item' );
	items.forEach( function ( item ) {
		item.addEventListener( 'toggle', function () {
			if ( ! item.open ) { return; }
			items.forEach( function ( other ) {
				if ( other !== item ) { other.open = false; }
			} );
		} );
	} );
} )();
</script>

<?php wp_footer(); ?>
</body>
</html>
