<?php
/**
 * Check-in screen for a laptop at the door (kiosk mode).
 *
 * Opened from Events > Attendance. A committee member unlocks it once with their login; the laptop
 * then gets a check-in-only pass for that event until midnight (it is not logged in to the website).
 * Members type their email and tap Check in; guests fill in their details.
 *
 * @package brra-site
 */

defined( 'ABSPATH' ) || exit;

const BRRA_KIOSK_COOKIE = 'brra_kiosk';

/**
 * Secret link to the check-in screen for an event.
 *
 * @param int $event_id Event ID.
 */
function brra_kiosk_url( $event_id ) {
	return add_query_arg( array( 'brra_kiosk' => $event_id, 'k' => brra_checkin_key( $event_id ) ), home_url( '/' ) );
}

/**
 * Can this user unlock the check-in screen? Website editors and the committee.
 *
 * @param WP_User|false $user User.
 */
function brra_kiosk_user_ok( $user ) {
	if ( ! $user || ! $user->exists() ) {
		return false;
	}
	return user_can( $user, 'edit_posts' ) || ( function_exists( 'brra_is_committee' ) && brra_is_committee( $user->ID ) );
}

/**
 * Signature for a kiosk pass.
 *
 * @param int $event_id Event ID.
 * @param int $expires  Unix time.
 * @param int $uid      Who unlocked it.
 */
function brra_kiosk_sign( $event_id, $expires, $uid ) {
	return hash_hmac( 'sha256', 'brra-kiosk|' . $event_id . '|' . $expires . '|' . $uid, wp_salt( 'auth' ) );
}

/**
 * Give this browser a check-in pass for the event, until the end of today.
 *
 * @param int $event_id Event ID.
 * @param int $uid      Who unlocked it.
 */
function brra_kiosk_set_pass( $event_id, $uid ) {
	$midnight = new DateTime( 'tomorrow', wp_timezone() );
	$expires  = $midnight->getTimestamp();
	$value    = $event_id . '|' . $expires . '|' . $uid . '|' . brra_kiosk_sign( $event_id, $expires, $uid );
	setcookie( BRRA_KIOSK_COOKIE, $value, array( 'expires' => $expires, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Strict' ) );
	$_COOKIE[ BRRA_KIOSK_COOKIE ] = $value;
}

/**
 * Remove the pass.
 */
function brra_kiosk_clear_pass() {
	setcookie( BRRA_KIOSK_COOKIE, '', array( 'expires' => time() - 3600, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Strict' ) );
	unset( $_COOKIE[ BRRA_KIOSK_COOKIE ] );
}

/**
 * Does this browser hold a valid pass for the event?
 *
 * @param int $event_id Event ID.
 */
function brra_kiosk_has_pass( $event_id ) {
	if ( empty( $_COOKIE[ BRRA_KIOSK_COOKIE ] ) ) {
		return false;
	}
	$parts = explode( '|', sanitize_text_field( wp_unslash( $_COOKIE[ BRRA_KIOSK_COOKIE ] ) ) );
	if ( 4 !== count( $parts ) ) {
		return false;
	}
	list( $eid, $expires, $uid, $sig ) = $parts;
	return (int) $eid === (int) $event_id && (int) $expires > time() && hash_equals( brra_kiosk_sign( (int) $eid, (int) $expires, (int) $uid ), $sig );
}

/**
 * Don't let the host's page cache keep any of these screens.
 */
function brra_kiosk_no_cache() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
}

// ---------------------------------------------------------------- The screen.

add_action(
	'template_redirect',
	function () {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( ! isset( $_GET['brra_kiosk'] ) ) {
			return;
		}
		$event_id = absint( $_GET['brra_kiosk'] );
		$key      = isset( $_GET['k'] ) ? sanitize_text_field( wp_unslash( $_GET['k'] ) ) : '';
		$error    = isset( $_GET['kiosk_error'] ) ? sanitize_key( $_GET['kiosk_error'] ) : '';
		// phpcs:enable WordPress.Security.NonceVerification
		brra_kiosk_no_cache();
		if ( ! $event_id || 'brra_event' !== get_post_type( $event_id ) || ! hash_equals( brra_checkin_key( $event_id ), $key ) ) {
			status_header( 404 );
			brra_kiosk_render( 0, 'invalid' );
			exit;
		}
		// A committee member opening it from the dashboard unlocks it straight away.
		if ( ! brra_kiosk_has_pass( $event_id ) && brra_kiosk_user_ok( wp_get_current_user() ) && brra_checkin_open( $event_id ) ) {
			brra_kiosk_set_pass( $event_id, get_current_user_id() );
		}
		if ( ! brra_checkin_open( $event_id ) ) {
			brra_kiosk_render( $event_id, 'closed' );
		} elseif ( brra_kiosk_has_pass( $event_id ) ) {
			brra_kiosk_render( $event_id, 'open' );
		} else {
			brra_kiosk_render( $event_id, 'locked', $error );
		}
		exit;
	},
	1
);

// Unlock with a committee login. The laptop gets a check-in pass only; it is not logged in to the site.
function brra_kiosk_unlock() {
	// phpcs:disable WordPress.Security.NonceVerification -- the event key and the password are the check.
	$event_id = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0;
	$key      = isset( $_POST['k'] ) ? sanitize_text_field( wp_unslash( $_POST['k'] ) ) : '';
	if ( ! $event_id || 'brra_event' !== get_post_type( $event_id ) || ! hash_equals( brra_checkin_key( $event_id ), $key ) ) {
		wp_die( 'This check-in link isn\'t valid.' );
	}
	$back = brra_kiosk_url( $event_id );
	$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$lim  = 'brra_kul_' . md5( $ip );
	$n    = (int) get_transient( $lim );
	if ( $n >= 10 ) {
		wp_safe_redirect( add_query_arg( 'kiosk_error', 'toomany', $back ) );
		exit;
	}
	// Checked directly rather than through wp_authenticate(), whose failure hooks send people to the members' login page.
	$login = isset( $_POST['log'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['log'] ) ) ) : '';
	$pass  = isset( $_POST['pwd'] ) ? wp_unslash( $_POST['pwd'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- passwords are used as typed.
	// phpcs:enable WordPress.Security.NonceVerification
	$user = $login ? get_user_by( is_email( $login ) ? 'email' : 'login', $login ) : false;
	if ( ! $user || '' === $pass || ! wp_check_password( $pass, $user->user_pass, $user->ID ) ) {
		set_transient( $lim, $n + 1, 15 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'kiosk_error', 'login', $back ) );
		exit;
	}
	if ( ! brra_kiosk_user_ok( $user ) ) {
		wp_safe_redirect( add_query_arg( 'kiosk_error', 'notcommittee', $back ) );
		exit;
	}
	if ( brra_checkin_open( $event_id ) ) {
		brra_kiosk_set_pass( $event_id, $user->ID );
	}
	wp_safe_redirect( $back );
	exit;
}
add_action( 'admin_post_brra_kiosk_unlock', 'brra_kiosk_unlock' );
add_action( 'admin_post_nopriv_brra_kiosk_unlock', 'brra_kiosk_unlock' );

/**
 * Exit: lock the screen again.
 */
function brra_kiosk_exit() {
	$event_id = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	brra_kiosk_clear_pass();
	wp_safe_redirect( $event_id ? brra_kiosk_url( $event_id ) : home_url( '/' ) );
	exit;
}
add_action( 'admin_post_brra_kiosk_exit', 'brra_kiosk_exit' );
add_action( 'admin_post_nopriv_brra_kiosk_exit', 'brra_kiosk_exit' );

// ---------------------------------------------------------------- Checking in from the screen.

/**
 * Event for a check-in from the screen, or stop with an error.
 */
function brra_kiosk_ajax_event() {
	$event_id = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $event_id || ! brra_kiosk_has_pass( $event_id ) ) {
		wp_send_json_error( array( 'code' => 'locked', 'message' => 'This screen has been locked. Please ask someone on the committee.' ), 403 );
	}
	if ( ! brra_checkin_open( $event_id ) ) {
		wp_send_json_error( array( 'code' => 'closed', 'message' => 'Check-in has closed for this event.' ), 403 );
	}
	return $event_id;
}

/**
 * First name to greet someone by.
 *
 * @param string $name Full name.
 */
function brra_kiosk_first_name( $name ) {
	$bits = preg_split( '/\s+/', trim( $name ) );
	return $bits ? $bits[0] : '';
}

/**
 * Member types their email.
 */
function brra_kiosk_member() {
	brra_kiosk_no_cache();
	$event_id = brra_kiosk_ajax_event();
	$email    = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$user     = $email ? get_user_by( 'email', $email ) : false;
	if ( ! $user ) {
		wp_send_json_error( array( 'code' => 'notfound' ) );
	}
	$added = brra_attendance_add( $event_id, array( 'user_id' => $user->ID, 'source' => 'screen' ) );
	$first = $user->first_name ? $user->first_name : brra_kiosk_first_name( brra_attendance_person_name( $user ) );
	wp_send_json_success( array( 'name' => $first, 'already' => ! $added ) );
}
add_action( 'wp_ajax_brra_kiosk_member', 'brra_kiosk_member' );
add_action( 'wp_ajax_nopriv_brra_kiosk_member', 'brra_kiosk_member' );

/**
 * Guest fills in their details.
 */
function brra_kiosk_guest() {
	brra_kiosk_no_cache();
	$event_id = brra_kiosk_ajax_event();
	// phpcs:disable WordPress.Security.NonceVerification -- checked by the kiosk pass.
	$name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
	$email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	$referee = isset( $_POST['referee'] ) ? sanitize_text_field( wp_unslash( $_POST['referee'] ) ) : '';
	if ( ! $name || ! is_email( $email ) ) {
		wp_send_json_error( array( 'code' => 'details', 'message' => 'Please enter your name and a valid email address.' ) );
	}
	$added = brra_attendance_add(
		$event_id,
		array(
			'name'       => $name,
			'email'      => $email,
			'phone'      => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
			'referee'    => in_array( $referee, brra_guest_referee_options(), true ) ? $referee : '',
			'contact_ok' => ! empty( $_POST['contact'] ),
			'source'     => 'screen',
		)
	);
	// phpcs:enable WordPress.Security.NonceVerification
	wp_send_json_success( array( 'name' => brra_kiosk_first_name( $name ), 'already' => ! $added ) );
}
add_action( 'wp_ajax_brra_kiosk_guest', 'brra_kiosk_guest' );
add_action( 'wp_ajax_nopriv_brra_kiosk_guest', 'brra_kiosk_guest' );

// ---------------------------------------------------------------- Page.

/**
 * Print the whole check-in screen.
 *
 * @param int    $event_id Event ID (0 when the link is wrong).
 * @param string $state    open, locked, closed or invalid.
 * @param string $error    Unlock error code.
 */
function brra_kiosk_render( $event_id, $state, $error = '' ) {
	$fonts = get_theme_file_uri( 'assets/fonts/' );
	$crest = get_theme_file_uri( 'assets/images/crest-white.png' );
	$title = $event_id ? html_entity_decode( get_the_title( $event_id ), ENT_QUOTES ) : '';
	$start = $event_id ? brra_event_time( $event_id ) : null;
	$date  = $start ? wp_date( 'l j F Y', $start->getTimestamp() ) : '';
	$errs  = array(
		'login'        => 'That username or password isn\'t right. Please try again.',
		'notcommittee' => 'Only committee accounts can open the check-in screen.',
		'toomany'      => 'Too many tries. Please wait 15 minutes and try again.',
	);
	$refs  = '';
	foreach ( brra_guest_referee_options() as $o ) {
		$refs .= '<option>' . esc_html( $o ) . '</option>';
	}
	$cfg = array(
		'ajax'  => admin_url( 'admin-ajax.php' ),
		'event' => $event_id,
	);
	?>
<!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Check in<?php echo $title ? ': ' . esc_html( $title ) : ''; ?></title>
<link rel="icon" href="<?php echo esc_url( $crest ); ?>">
<style>
@font-face{font-family:Montserrat;font-weight:700;src:url(<?php echo esc_url( $fonts . 'montserrat-latin-700-normal.woff2' ); ?>) format('woff2')}
@font-face{font-family:Montserrat;font-weight:800;src:url(<?php echo esc_url( $fonts . 'montserrat-latin-800-normal.woff2' ); ?>) format('woff2')}
@font-face{font-family:'Open Sans';font-weight:400;src:url(<?php echo esc_url( $fonts . 'open-sans-latin-400-normal.woff2' ); ?>) format('woff2')}
@font-face{font-family:'Open Sans';font-weight:600;src:url(<?php echo esc_url( $fonts . 'open-sans-latin-600-normal.woff2' ); ?>) format('woff2')}
:root{--navy:#050F1C;--navy3:#132C47;--line:#24405F;--gold:#D4AF37;--mist:#EEF2F6;--slate:#8A9AB0;--soft:#C9D3DF}
*{box-sizing:border-box}
html,body{margin:0;min-height:100%}
body{font-family:'Open Sans',Arial,sans-serif;color:#fff;background:radial-gradient(1200px 700px at 50% 30%,#10263f 0%,var(--navy) 70%) fixed var(--navy);min-height:100vh;display:flex;flex-direction:column;-webkit-user-select:none;user-select:none}
body::after{content:"";position:fixed;inset:0;background:url(<?php echo esc_url( $crest ); ?>) no-repeat 50% 58%/min(620px,70vw);opacity:.035;pointer-events:none}
input,select,button{font:inherit}
.bar{display:flex;align-items:center;gap:18px;padding:24px 48px;border-bottom:3px solid var(--gold);background:rgba(5,15,28,.6);position:relative;z-index:1}
.bar img{width:58px;height:auto}
.bar .t{font-family:Montserrat;font-weight:800;font-size:22px;letter-spacing:.06em;text-transform:uppercase}
.bar .e{margin-left:auto;text-align:right;font-family:Montserrat;font-weight:700;color:var(--gold);font-size:18px;letter-spacing:.04em}
.bar .e small{display:block;color:var(--soft);font-family:'Open Sans';font-weight:400;font-size:15px;letter-spacing:0;margin-top:2px}
main{flex:1;display:flex;position:relative;z-index:1}
.view{flex:1;display:none;flex-direction:column;align-items:center;justify-content:center;padding:32px 64px;text-align:center}
.view.on{display:flex}
h1{font-family:Montserrat;font-weight:800;font-size:clamp(40px,5vw,64px);margin:0 0 14px;letter-spacing:-.01em}
h2{font-family:Montserrat;font-weight:800;font-size:clamp(32px,3.6vw,46px);margin:0 0 12px}
.lead{font-size:clamp(18px,1.8vw,24px);color:var(--soft);margin:0 0 40px}
.btn{font-family:Montserrat;font-weight:800;border:0;border-radius:18px;background:var(--gold);color:var(--navy);font-size:30px;padding:24px 64px;letter-spacing:.02em;box-shadow:0 10px 30px rgba(212,175,55,.25);cursor:pointer}
.btn:active{transform:scale(.98)}
.btn[disabled]{opacity:.6}
.btn.huge{font-size:clamp(34px,4vw,48px);padding:40px 120px;border-radius:28px;text-transform:uppercase;letter-spacing:.06em}
.btn.ghost{background:transparent;color:#fff;border:2px solid #3A5372;box-shadow:none;font-size:22px;padding:18px 34px}
.foot{position:relative;z-index:1;display:flex;justify-content:space-between;align-items:center;padding:20px 48px;color:var(--slate);font-size:15px;min-height:84px}
.back{font-family:Montserrat;font-weight:700;color:var(--soft);font-size:18px;display:none;align-items:center;gap:10px;background:none;border:0;cursor:pointer;padding:0}
.back b{display:inline-grid;place-items:center;width:42px;height:42px;border-radius:50%;border:2px solid #3A5372;font-size:20px}
.exit{color:var(--slate);opacity:.55;font-size:14px;background:none;border:0;cursor:pointer;padding:8px;position:relative}
.exit.hold{opacity:1;color:var(--gold)}
.choices{display:grid;grid-template-columns:1fr 1fr;gap:40px;width:100%;max-width:1040px}
.card{background:var(--navy3);border:3px solid var(--line);border-radius:28px;padding:50px 36px 44px;color:#fff;cursor:pointer}
.card.m{border-color:var(--gold)}
.card .ic{width:110px;height:110px;margin:0 auto 24px;border-radius:50%;display:grid;place-items:center;background:var(--gold)}
.card.g .ic{background:#fff}
.card h3{font-family:Montserrat;font-weight:800;font-size:40px;margin:0 0 12px}
.card p{font-size:21px;color:var(--soft);margin:0;line-height:1.45}
.field{width:100%;max-width:760px;margin:0 auto;text-align:left}
.field label,.lbl{display:block;font-family:Montserrat;font-weight:700;font-size:16px;letter-spacing:.05em;text-transform:uppercase;color:var(--gold);margin:0 0 10px}
.big{width:100%;background:#fff;color:var(--navy);border-radius:16px;font-size:32px;padding:20px 26px;border:4px solid var(--gold);outline:0;-webkit-user-select:text;user-select:text}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:22px 28px;width:100%;max-width:1000px;text-align:left}
.grid2 .full{grid-column:1/-1}
.grid2 input,.grid2 select{width:100%;background:#fff;color:var(--navy);border-radius:16px;font-size:24px;padding:16px 20px;border:3px solid #fff;outline:0;-webkit-user-select:text;user-select:text}
.grid2 input:focus,.grid2 select:focus{border-color:var(--gold)}
.tick{display:flex;gap:14px;align-items:center;font-size:20px;color:#DCE3EC;cursor:pointer}
.tick input{width:30px;height:30px;accent-color:var(--gold);flex:none}
.note{font-size:16px;color:var(--slate);margin-top:22px}
.warn{background:#3A2A0A;border:2px solid var(--gold);color:#F6E7B4;border-radius:16px;padding:18px 24px;font-size:21px;max-width:760px;width:100%;margin:22px auto 0;line-height:1.45;text-align:left}
.row{display:flex;align-items:center;gap:24px;justify-content:center;margin-top:32px;flex-wrap:wrap}
.ok{width:170px;height:170px;border-radius:50%;background:var(--gold);display:grid;place-items:center;margin:0 auto 34px;box-shadow:0 0 0 18px rgba(212,175,55,.15),0 0 0 40px rgba(212,175,55,.06)}
.count{margin-top:40px;color:var(--slate);font-size:19px;display:flex;align-items:center;gap:14px;justify-content:center}
.count .ring{width:44px;height:44px;border-radius:50%;border:4px solid var(--line);border-top-color:var(--gold);border-right-color:var(--gold);display:grid;place-items:center;font-family:Montserrat;font-weight:800;color:#fff;font-size:17px}
.lock{background:var(--mist);color:var(--navy);border-radius:24px;padding:44px 52px;width:min(560px,100%);box-shadow:0 30px 80px rgba(0,0,0,.4);text-align:left}
.lock h2{color:var(--navy);font-size:34px}
.lock p{color:#44546A;font-size:18px;margin:0 0 24px;line-height:1.5}
.lock .lbl{color:#0B1F33;font-size:14px;margin-bottom:8px}
.lock input{display:block;width:100%;background:#fff;border:2px solid #C5CFDB;border-radius:10px;padding:14px 16px;font-size:20px;margin-bottom:18px;color:var(--navy);-webkit-user-select:text;user-select:text}
.lock .btn{width:100%;font-size:22px;padding:18px;border-radius:12px;box-shadow:none}
.lock .err{background:#FCE8E8;color:#8A1C1C;border-radius:10px;padding:12px 14px;font-size:16px;margin:0 0 18px}
.badge{display:inline-flex;align-items:center;gap:8px;background:var(--navy);color:var(--gold);font-family:Montserrat;font-weight:800;font-size:13px;letter-spacing:.1em;text-transform:uppercase;padding:7px 14px;border-radius:40px;margin-bottom:18px}
@media (max-width:900px){.choices,.grid2{grid-template-columns:1fr}.bar{padding:18px 20px}.bar .t{font-size:16px}.view{padding:24px 16px}.btn.huge{padding:30px 60px}.foot{padding:16px 20px}}
</style></head><body>
<header class="bar"><img src="<?php echo esc_url( $crest ); ?>" alt=""><span class="t">Bury &amp; Rochdale RA</span><?php if ( $title ) : ?><span class="e"><?php echo esc_html( $title ); ?><small><?php echo esc_html( $date ); ?></small></span><?php endif; ?></header>
<main>
	<?php if ( 'invalid' === $state ) : ?>
	<section class="view on"><h2>This check-in link isn't valid</h2><p class="lead">Open the check-in screen from Events &gt; Attendance on the website.</p></section>
	<?php elseif ( 'closed' === $state ) : ?>
	<section class="view on"><h2>Check-in isn't open</h2><p class="lead">The check-in screen works on the day of the event only.</p></section>
	<?php elseif ( 'locked' === $state ) : ?>
	<section class="view on">
		<form class="lock" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<span class="badge">&#128274; Committee only</span>
			<h2>Start the check-in screen</h2>
			<p>Log in with a committee account to open check-in on this laptop. It stays open until you exit it or midnight, and the laptop isn't logged in to the website.</p>
			<?php if ( isset( $errs[ $error ] ) ) : ?><div class="err"><?php echo esc_html( $errs[ $error ] ); ?></div><?php endif; ?>
			<input type="hidden" name="action" value="brra_kiosk_unlock"><input type="hidden" name="event" value="<?php echo esc_attr( $event_id ); ?>"><input type="hidden" name="k" value="<?php echo esc_attr( brra_checkin_key( $event_id ) ); ?>">
			<label class="lbl" for="kl">Username or email</label><input id="kl" name="log" autocomplete="username" required autofocus>
			<label class="lbl" for="kp">Password</label><input id="kp" type="password" name="pwd" autocomplete="current-password" required>
			<button class="btn">Unlock check-in</button>
		</form>
	</section>
	<?php else : ?>
	<section class="view on" id="v-welcome">
		<h1>Welcome! &#128075;</h1>
		<p class="lead">Let us know you're here tonight. It takes ten seconds.</p>
		<button class="btn huge" data-go="choose">Check in</button>
	</section>
	<section class="view" id="v-choose">
		<h2>Are you a member or a guest?</h2>
		<p class="lead">Tap one</p>
		<div class="choices">
			<button class="card m" data-go="member"><span class="ic"><svg width="58" height="58" viewBox="0 0 24 24" fill="none" stroke="#050F1C" stroke-width="2.2"><path d="M12 3 4 6v6c0 4.5 3.4 7.9 8 9 4.6-1.1 8-4.5 8-9V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg></span><h3>I'm a member</h3><p>Just type your email<br>and you're in</p></button>
			<button class="card g" data-go="guest"><span class="ic"><svg width="58" height="58" viewBox="0 0 24 24" fill="none" stroke="#050F1C" stroke-width="2.2"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/></svg></span><h3>I'm a guest</h3><p>First time, visiting,<br>or not a member yet</p></button>
		</div>
	</section>
	<section class="view" id="v-member">
		<h2>Member check-in</h2>
		<p class="lead">Type the email you use with the RA</p>
		<form id="f-member" style="width:100%">
			<div class="field"><label for="m-email">Your email</label><input class="big" id="m-email" type="email" autocomplete="off" autocapitalize="off" spellcheck="false" required></div>
			<div class="warn" id="m-warn" hidden><b>We can't find a member with that email.</b> Check for a typo, try another email, or check in as a guest and we'll sort it out.</div>
			<div class="row"><button class="btn" id="m-go">Check in &#10003;</button><button type="button" class="btn ghost" id="m-guest" hidden data-go="guest">Check in as a guest</button></div>
		</form>
		<p class="note">No password needed. Not sure which email? Ask someone on the committee.</p>
	</section>
	<section class="view" id="v-guest">
		<h2>Welcome, guest!</h2>
		<p class="lead" style="margin-bottom:28px">A few details so we know who came tonight</p>
		<form id="f-guest" class="grid2">
			<div class="field"><label for="g-name">Full name</label><input id="g-name" autocomplete="off" required></div>
			<div class="field"><label for="g-email">Email</label><input id="g-email" type="email" autocomplete="off" autocapitalize="off" spellcheck="false" required></div>
			<div class="field"><label for="g-phone">Phone (optional)</label><input id="g-phone" type="tel" autocomplete="off"></div>
			<div class="field"><label for="g-ref">Do you referee?</label><select id="g-ref"><?php echo $refs; // phpcs:ignore WordPress.Security.EscapeOutput ?></select></div>
			<label class="full tick"><input type="checkbox" id="g-contact"> Yes, the RA can email me about future events and news</label>
			<div class="full warn" id="g-warn" hidden></div>
			<div class="full row" style="margin-top:8px"><button class="btn" id="g-go">Check in &#10003;</button></div>
		</form>
	</section>
	<section class="view" id="v-done">
		<div class="ok"><svg width="96" height="96" viewBox="0 0 24 24" fill="none" stroke="#050F1C" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg></div>
		<h1 id="d-title">Thanks!</h1>
		<p class="lead" id="d-text" style="margin-bottom:0">You're checked in. Enjoy the evening.</p>
		<div class="count"><span class="ring" id="d-count">5</span> Back to the start for the next person…</div>
	</section>
	<?php endif; ?>
</main>
<footer class="foot">
	<span><button class="back" id="back" type="button"><b>&larr;</b> Back</button><span id="site">buryrefs.org.uk</span></span>
	<?php if ( 'open' === $state ) : ?>
	<span id="guestnote" hidden>We use these details to know who came. See our privacy notice at buryrefs.org.uk</span>
	<button class="exit" id="exit" type="button" title="Press and hold to lock this screen">Exit (committee: press and hold)</button>
	<?php elseif ( 'locked' === $state ) : ?>
	<span>Members can't open this page with their own logins</span>
	<?php endif; ?>
</footer>
	<?php if ( 'open' === $state ) : ?>
<script>
(function () {
	var C = <?php echo wp_json_encode( $cfg ); ?>, exitUrl = <?php echo wp_json_encode( add_query_arg( array( 'action' => 'brra_kiosk_exit', 'event' => $event_id ), admin_url( 'admin-post.php' ) ) ); ?>;
	var $ = function (id) { return document.getElementById(id); }, idle, tick;
	var views = ['welcome', 'choose', 'member', 'guest', 'done'], prev = { choose: 'welcome', member: 'choose', guest: 'choose' };
	var current = 'welcome';
	function show(v) {
		current = v;
		views.forEach(function (n) { $('v-' + n).classList.toggle('on', n === v); });
		$('back').style.display = prev[v] ? 'flex' : 'none';
		$('site').style.display = prev[v] ? 'none' : '';
		$('guestnote').hidden = v !== 'guest';
		clearTimeout(idle); clearInterval(tick);
		if (v === 'member') { $('m-warn').hidden = true; $('m-guest').hidden = true; $('f-member').reset(); setTimeout(function () { $('m-email').focus(); }, 50); }
		if (v === 'guest') { $('g-warn').hidden = true; $('f-guest').reset(); setTimeout(function () { $('g-name').focus(); }, 50); }
		if (v !== 'welcome' && v !== 'done') { idle = setTimeout(function () { show('welcome'); }, 90000); }
	}
	function bump() { if (current !== 'welcome' && current !== 'done') { clearTimeout(idle); idle = setTimeout(function () { show('welcome'); }, 90000); } }
	document.addEventListener('input', bump); document.addEventListener('click', bump);
	document.addEventListener('click', function (e) {
		var b = e.target.closest('[data-go]');
		if (!b) { return; }
		if (b.getAttribute('data-go') === 'choose' && document.documentElement.requestFullscreen && !document.fullscreenElement) {
			document.documentElement.requestFullscreen().catch(function () {});
		}
		show(b.getAttribute('data-go'));
	});
	$('back').addEventListener('click', function () { if (prev[current]) { show(prev[current]); } });
	function done(name, already) {
		$('d-title').textContent = name ? 'Thanks, ' + name + '!' : 'Thanks!';
		$('d-text').textContent = already ? 'You were already checked in. Enjoy the evening.' : 'You\'re checked in. Enjoy the evening.';
		show('done');
		var n = 5; $('d-count').textContent = n;
		tick = setInterval(function () { n--; $('d-count').textContent = n; if (n <= 0) { show('welcome'); } }, 1000);
	}
	function post(action, data, btn) {
		var fd = new FormData(); fd.append('action', action); fd.append('event', C.event);
		Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
		btn.disabled = true;
		return fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.catch(function () { return { success: false, data: { message: 'No connection. Please try again, or ask someone on the committee.' } }; })
			.then(function (r) {
				btn.disabled = false;
				if (r && !r.success && r.data && (r.data.code === 'locked' || r.data.code === 'closed')) { location.reload(); }
				return r;
			});
	}
	$('f-member').addEventListener('submit', function (e) {
		e.preventDefault();
		post('brra_kiosk_member', { email: $('m-email').value.trim() }, $('m-go')).then(function (r) {
			if (r.success) { done(r.data.name, r.data.already); return; }
			$('m-warn').hidden = false; $('m-guest').hidden = false;
			if (r.data && r.data.message) { $('m-warn').textContent = r.data.message; }
			$('m-email').select();
		});
	});
	$('f-guest').addEventListener('submit', function (e) {
		e.preventDefault();
		post('brra_kiosk_guest', { name: $('g-name').value.trim(), email: $('g-email').value.trim(), phone: $('g-phone').value.trim(), referee: $('g-ref').value, contact: $('g-contact').checked ? 1 : '' }, $('g-go')).then(function (r) {
			if (r.success) { done(r.data.name, r.data.already); return; }
			$('g-warn').textContent = (r.data && r.data.message) || 'Something went wrong. Please try again.';
			$('g-warn').hidden = false;
		});
	});
	// Exit: press and hold for two seconds, so a tap by accident doesn't lock the screen.
	var hold;
	function startHold(e) { e.preventDefault(); $('exit').classList.add('hold'); hold = setTimeout(function () { location.href = exitUrl; }, 2000); }
	function stopHold() { $('exit').classList.remove('hold'); clearTimeout(hold); }
	['mousedown', 'touchstart'].forEach(function (t) { $('exit').addEventListener(t, startHold); });
	['mouseup', 'mouseleave', 'touchend', 'touchcancel'].forEach(function (t) { $('exit').addEventListener(t, stopHold); });
	show('welcome');
})();
</script>
	<?php endif; ?>
</body></html>
	<?php
}

// ---------------------------------------------------------------- On the Attendance screen.

/**
 * "Check-in screen for the door laptop" box on Events > Attendance.
 *
 * @param int $event_id Event ID.
 */
function brra_kiosk_admin_box( $event_id ) {
	$url  = brra_kiosk_url( $event_id );
	$open = brra_checkin_open( $event_id );
	?>
<div style="display:flex;align-items:center;gap:18px;flex-wrap:wrap;background:#050F1C;color:#fff;border-radius:10px;padding:16px 20px;margin:16px 0 18px;max-width:900px;border-left:6px solid #D4AF37">
	<svg width="46" height="46" viewBox="0 0 24 24" fill="none" stroke="#D4AF37" stroke-width="1.8" aria-hidden="true"><rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M1 19h22M9 16l-1 3m7-3 1 3"/></svg>
	<div style="flex:1;min-width:260px;font-size:14px;color:#C9D3DF;line-height:1.5"><strong style="display:block;color:#fff;font-size:16px;margin-bottom:2px">Check-in screen for the door laptop</strong>
	<?php echo $open ? 'Opens full screen on this computer. Members type their email, guests fill in their details. Only a committee login can open it, and it only works today.' : 'Works on the day of the event only. On the night, open it here on the laptop by the door, or copy the secret link and log in on the laptop with a committee account.'; ?></div>
	<button type="button" class="button" id="brra-kiosk-copy" data-url="<?php echo esc_attr( $url ); ?>" style="background:transparent;color:#C9D3DF;border-color:#3A5372">Copy secret link</button>
	<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( $url ); ?>" style="background:#D4AF37;border-color:#D4AF37;color:#050F1C;font-weight:700">Open check-in screen &#8599;</a>
</div>
<script>
document.getElementById('brra-kiosk-copy').addEventListener('click', function () {
	var b = this, u = b.getAttribute('data-url');
	function ok() { b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy secret link'; }, 2000); }
	if (navigator.clipboard) { navigator.clipboard.writeText(u).then(ok, function () { window.prompt('Copy this link:', u); }); } else { window.prompt('Copy this link:', u); }
});
</script>
	<?php
}
