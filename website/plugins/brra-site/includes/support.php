<?php
/**
 * "How we support match officials" interactive section: [brra_support].
 *
 * Click or tap one of the six: it turns to the top, its icon shows in the middle and its details open.
 * style="ring" (round badges on a circle) or style="wheel" (one wheel of labelled segments);
 * layout="side" (details beside the wheel) or layout="stack" (big wheel centred, details underneath).
 * Defaults come from the brra_support_style and brra_support_layout options.
 * Without JavaScript the six points show as a plain list of cards.
 *
 * @package brra-site
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	function () {
		add_shortcode( 'brra_support', 'brra_shortcode_support' );
	}
);

/**
 * Brand line icons, drawn on a 48 x 48 grid (stroke only, coloured by CSS).
 */
function brra_support_icons() {
	return array(
		'board'     => '<rect x="5" y="7" width="38" height="27" rx="2.5"/><path d="M14 34l-4 8M34 34l4 8"/><path d="M11 13l5 5M16 13l-5 5"/><circle cx="34" cy="26" r="3.5"/><path d="M18 21c5-6 10-6 13 0" stroke-dasharray="3 3.5"/><path d="M28 18.5l3.2 2.6-.4-4.1"/>',
		'mic'       => '<rect x="17" y="5" width="14" height="22" rx="7"/><path d="M11 21a13 13 0 0 0 26 0"/><path d="M24 34v8M16 42h16"/><path d="M17 14h5M17 19h5"/>',
		'talk'      => '<path d="M7 8h21a4 4 0 0 1 4 4v10a4 4 0 0 1-4 4H16l-7 6v-6H7a4 4 0 0 1-4-4V12a4 4 0 0 1 4-4z"/><path d="M17.5 22c-4-2.8-6-4.8-4.3-6.8 1.3-1.5 3.3-1.1 4.3.4 1-1.5 3-1.9 4.3-.4 1.7 2-.3 4-4.3 6.8z"/><path d="M36 17h5a4 4 0 0 1 4 4v9a4 4 0 0 1-4 4h-1v6l-7-6h-9a4 4 0 0 1-4-4v-1"/>',
		'calendar'  => '<rect x="5" y="9" width="38" height="33" rx="3.5"/><path d="M5 18h38M15 5v8M33 5v8"/><path d="M15.5 30l5.5 5.5L33 24"/>',
		'stopwatch' => '<circle cx="24" cy="27" r="15"/><path d="M24 27v-8M20 4h8M24 4v8M36 14l3-3"/><path d="M24 27l6 4"/>',
		'people'    => '<circle cx="24" cy="15" r="5.5"/><path d="M14 40c0-7 4.5-11.5 10-11.5S34 33 34 40"/><circle cx="10.5" cy="19.5" r="4"/><circle cx="37.5" cy="19.5" r="4"/><path d="M3 37c0-5.5 3.2-8.6 7.5-8.6M45 37c0-5.5-3.2-8.6-7.5-8.6"/>',
	);
}

/**
 * The six ways we support officials. Text is plain; 'link' is array( label, url ) or empty.
 * Filter brra_support_items to change them.
 */
function brra_support_items() {
	$items = array(
		array(
			'icon'  => 'board',
			'short' => 'Development sessions',
			'title' => 'Monthly Development Sessions',
			'text'  => array( 'First Thursday of the month: Laws of the Game, match clips and scenarios, with food and a catch-up afterwards.', "St Mary's Social Club, Radcliffe. Doors 7pm for a 7.30pm start." ),
			'link'  => array( 'See upcoming events', home_url( '/upcoming-events/' ) ),
		),
		array(
			'icon'  => 'mic',
			'short' => 'Guest speakers',
			'title' => 'Guest speakers',
			'text'  => array( 'Officials and coaches from grassroots to the professional game share what it really takes.', 'Recent guests include Peter Wright, former EFL official and now a performance coach.' ),
			'link'  => array( "See who's next", home_url( '/upcoming-events/' ) ),
		),
		array(
			'icon'  => 'talk',
			'short' => 'Mentoring',
			'title' => 'Mentoring and wellbeing',
			'text'  => array( 'Someone to talk to after a tough game, help with assessments and promotion, and support for new referees.', 'Grab any of the committee at a meeting, or email us.' ),
			'link'  => array( 'mail@buryrefs.org.uk', 'mailto:mail@buryrefs.org.uk' ),
		),
		array(
			'icon'  => 'calendar',
			'short' => 'Appointments',
			'title' => 'Appointments published',
			'text'  => array( "Members' match appointments shared every week, with the best featured on our social media." ),
			'link'  => array(),
		),
		array(
			'icon'  => 'stopwatch',
			'short' => 'Fitness',
			'title' => 'Fitness and training events',
			'text'  => array( 'Sessions to help you pass fitness tests and stay sharp through the season.' ),
			'link'  => array(),
		),
		array(
			'icon'  => 'people',
			'short' => 'Community',
			'title' => 'A community off the pitch',
			'text'  => array( "A members' WhatsApp community, the Christmas social and other events through the year." ),
			'link'  => array( 'Become a member', home_url( '/membership/' ) ),
		),
	);
	return apply_filters( 'brra_support_items', $items );
}

/**
 * Inline SVG for one icon.
 *
 * @param string $key Icon key.
 */
function brra_support_icon_svg( $key ) {
	$icons = brra_support_icons();
	$paths = isset( $icons[ $key ] ) ? $icons[ $key ] : $icons['people'];
	return '<svg viewBox="0 0 48 48" class="brra-sup__icon" aria-hidden="true" focusable="false">' . $paths . '</svg>';
}

/**
 * The section.
 *
 * @param array $atts Shortcode attributes: style (ring|wheel), layout (side|stack), title, intro.
 */
function brra_shortcode_support( $atts ) {
	$atts  = shortcode_atts(
		array(
			'style'  => get_option( 'brra_support_style', 'ring' ),
			'layout' => get_option( 'brra_support_layout', 'side' ),
			'title' => 'How we support match officials',
			'intro' => 'Six ways Bury & Rochdale RA backs you, from your first match to the professional game.',
		),
		$atts,
		'brra_support'
	);
	$style = 'wheel' === $atts['style'] ? 'wheel' : 'ring';
	$extra = 'stack' === $atts['layout'] ? ' brra-sup--stack' : '';
	wp_enqueue_style( 'brra-support', BRRA_SITE_URL . 'assets/support.css', array(), BRRA_SITE_VERSION );
	wp_enqueue_script( 'brra-support', BRRA_SITE_URL . 'assets/support.js', array(), BRRA_SITE_VERSION, true );
	$bg = apply_filters( 'brra_support_background', BRRA_SITE_URL . 'assets/support-bg.jpg' );

	ob_start();
	?>
	<section id="what-we-do" class="brra-sup brra-sup--<?php echo esc_attr( $style . $extra ); ?> brra-on-dark" data-mode="<?php echo esc_attr( $style ); ?>" aria-labelledby="brra-sup-title">
		<div class="brra-sup__bg" style="background-image:url('<?php echo esc_url( $bg ); ?>')"></div>
		<div class="brra-sup__inner">
			<div class="brra-sup__head">
				<p class="is-style-eyebrow brra-sup__eyebrow">What we do</p>
				<h2 class="brra-sup__title" id="brra-sup-title"><?php echo esc_html( $atts['title'] ); ?></h2>
				<?php if ( $atts['intro'] ) : ?>
					<p class="brra-sup__lead"><?php echo esc_html( $atts['intro'] ); ?></p>
				<?php endif; ?>
			</div>
			<div class="brra-sup__visual"><div class="brra-sup__stage"></div></div>
			<div class="brra-sup__panels">
				<?php foreach ( brra_support_items() as $item ) : ?>
					<div class="brra-sup__panel" data-label="<?php echo esc_attr( $item['short'] ); ?>">
						<h3><?php echo brra_support_icon_svg( $item['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed SVG from brra_support_icons(). ?><?php echo esc_html( $item['title'] ); ?></h3>
						<?php foreach ( (array) $item['text'] as $para ) : ?>
							<p><?php echo esc_html( $para ); ?></p>
						<?php endforeach; ?>
						<?php if ( ! empty( $item['link'] ) ) : ?>
							<p><a href="<?php echo esc_url( $item['link'][1] ); ?>"><?php echo esc_html( $item['link'][0] ); ?></a></p>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

/**
 * The block markup that goes on the About Us page in place of the old card grid.
 */
function brra_support_block_markup() {
	return "<!-- wp:group {\"align\":\"full\",\"className\":\"brra-sup-wrap\",\"style\":{\"spacing\":{\"padding\":{\"top\":\"0\",\"bottom\":\"0\",\"left\":\"0\",\"right\":\"0\"},\"margin\":{\"top\":\"0\",\"bottom\":\"0\"}}},\"layout\":{\"type\":\"default\"}} -->\n<div class=\"wp-block-group alignfull brra-sup-wrap\" style=\"margin-top:0;margin-bottom:0;padding-top:0;padding-right:0;padding-bottom:0;padding-left:0\"><!-- wp:shortcode -->\n[brra_support]\n<!-- /wp:shortcode --></div>\n<!-- /wp:group -->\n\n";
}

/**
 * One-off upgrade for a site that was set up before this section existed: on the About Us page,
 * swap the old "What we do" card grid for [brra_support]. Only touches the page when the old grid
 * is still there, saves a revision first (WordPress does that on update), and runs once.
 */
add_action(
	'admin_init',
	function () {
		if ( get_option( 'brra_support_swapped' ) || ! current_user_can( 'edit_pages' ) ) {
			return;
		}
		update_option( 'brra_support_swapped', 1, false );
		$page = get_page_by_path( 'about-us' );
		if ( ! $page || false !== strpos( $page->post_content, '[brra_support' ) ) {
			return;
		}
		$content = $page->post_content;
		$start   = strpos( $content, '<!-- wp:group {"anchor":"what-we-do"' );
		$end     = strpos( $content, '<!-- wp:group {"anchor":"committee"' );
		if ( false === $start || false === $end || $end < $start ) {
			return;
		}
		$new = substr( $content, 0, $start ) . brra_support_block_markup() . substr( $content, $end );
		wp_update_post(
			array(
				'ID'           => $page->ID,
				'post_content' => wp_slash( $new ),
			)
		);
	}
);
