<?php
/** Standalone scanner page and same-origin JSON transport. Kept dormant until acceptance. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Scanner_Page {
	private const COOKIE = '__Host-bil-scanner';

	/** Do not activate a money/admission endpoint before integration acceptance. */
	public static function enabled(): bool {
		return class_exists( 'WooCommerce' );
	}

	public static function register(): void {
		if ( self::enabled() ) {
			add_action( 'template_redirect', array( self::class, 'dispatch' ), -100 );
		}
	}

	public static function route_matches( string $uri ): bool {
		if ( ! str_starts_with( $uri, '/' ) || str_starts_with( $uri, '//' ) ) {
			return false;
		}
		$expected = wp_parse_url( home_url( '/skann/' ), PHP_URL_PATH );
		$actual   = wp_parse_url( $uri, PHP_URL_PATH );
		return is_string( $expected ) && is_string( $actual ) && in_array( $actual, array( $expected, untrailingslashit( $expected ) ), true );
	}

	/** Require the exact HTTPS site origin, not a referrer or a forwarded header. */
	public static function origin_allowed( string $origin ): bool {
		$site = wp_parse_url( home_url( '/skann/' ) );
		if ( ! is_array( $site ) || 'https' !== ( $site['scheme'] ?? '' ) || empty( $site['host'] ) ) {
			return false;
		}
		$expected = 'https://' . $site['host'];
		if ( isset( $site['port'] ) && 443 !== $site['port'] ) {
			$expected .= ':' . $site['port'];
		}
		return $origin === $expected;
	}

	private static function headers(): void {
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: DENY' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Permissions-Policy: camera=(self), microphone=(), geolocation=()' );
		header( "Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'self' data:; media-src 'self' blob:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'" );
	}

	private static function cookie_token(): ?string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact opaque token validation, never sanitize a credential.
		$token = wp_unslash( $_COOKIE[ self::COOKIE ] ?? '' );
		return is_string( $token ) && preg_match( '/^[a-f0-9]{64}$/D', $token ) ? $token : null;
	}

	private static function set_cookie( string $token, int $expires ): bool {
		return setcookie(
			self::COOKIE,
			$token,
			array(
				'expires'  => $expires,
				'path'     => '/',
				'secure'   => true,
				'httponly' => true,
				'samesite' => 'Strict',
			)
		);
	}

	public static function dispatch(): void {
		if ( ! self::enabled() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact path comparison, not output.
		$uri = wp_unslash( $_SERVER['REQUEST_URI'] ?? '' );
		if ( ! is_string( $uri ) || ! self::route_matches( $uri ) ) {
			return;
		}
		self::headers();
		if ( ! is_ssl() || ! BIL_WP_Installer::ready() || ! function_exists( 'wc_get_order' ) ) {
			wp_die( esc_html__( 'Billettkontrollen er ikke tilgjengelig. Kontakt klubben.', 'bjornevatn-il' ), '', array( 'response' => 503 ) );
		}
		$method = $_SERVER['REQUEST_METHOD'] ?? '';
		if ( 'POST' === $method ) {
			self::handle_post();
			exit;
		}
		if ( 'GET' !== $method ) {
			header( 'Allow: GET, POST' );
			status_header( 405 );
			exit;
		}
		status_header( 200 );
		header( 'Content-Type: text/html; charset=UTF-8' );
		self::render();
		exit;
	}

	/** No form-encoded requests, cross-origin requests, or oversized payloads. */
	private static function handle_post(): void {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compare a browser origin exactly, never echo it.
		$origin = wp_unslash( $_SERVER['HTTP_ORIGIN'] ?? '' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate MIME type before reading the request body.
		$type = wp_unslash( $_SERVER['CONTENT_TYPE'] ?? '' );
		if ( ! is_string( $origin ) || ! self::origin_allowed( $origin ) || ! is_string( $type ) ||
			'application/json' !== strtolower( trim( explode( ';', $type, 2 )[0] ) ) || '1' !== ( $_SERVER['HTTP_X_BIL_SCANNER'] ?? '' ) ) {
			wp_send_json( array( 'error' => 'forbidden' ), 403 );
		}
		$raw  = file_get_contents( 'php://input', false, null, 0, 2049 );
		$body = is_string( $raw ) && strlen( $raw ) <= 2048 ? json_decode( $raw, true, 4 ) : null;
		if ( ! is_array( $body ) || ! is_string( $body['action'] ?? null ) ) {
			wp_send_json( array( 'error' => 'invalid_request' ), 400 );
		}
		$token = self::cookie_token();
		if ( 'login' === $body['action'] ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The service validates and hashes the server-observed IP.
			$address = wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' );
			$new     = BIL_WP_Scanner_Access::start_session( $body['code'] ?? null, is_string( $address ) ? $address : '' );
			if ( is_wp_error( $new ) ) {
				wp_send_json( array( 'error' => 'invalid_code' ), 403 );
			}
			$session = BIL_WP_Scanner_Access::session( $new );
			$match   = null === $session ? null : self::match_label( $session );
			if ( null === $session || null === $match || ! self::set_cookie( $new, $session['expires_at'] ) ) {
				BIL_WP_Scanner_Access::end_session( $new );
				wp_send_json( array( 'error' => 'unavailable' ), 503 );
			}
			if ( null !== $token ) {
				BIL_WP_Scanner_Access::end_session( $token );
			}
			wp_send_json( array( 'match' => $match ) );
		}
		if ( 'logout' === $body['action'] ) {
			$ended = BIL_WP_Scanner_Access::end_session( $token );
			$clear = self::set_cookie( '', time() - HOUR_IN_SECONDS );
			wp_send_json( array( 'ok' => $ended && $clear ), $ended && $clear ? 200 : 503 );
		}
		if ( 'scan' !== $body['action'] ) {
			wp_send_json( array( 'error' => 'invalid_request' ), 400 );
		}
		$result = BIL_WP_Admission::scan( $token, $body['credential'] ?? null );
		if ( is_wp_error( $result ) ) {
			$denied = 'bil_admission_denied' === $result->get_error_code() || null === BIL_WP_Scanner_Access::session( $token );
			wp_send_json( array( 'error' => $denied ? 'session_ended' : 'unavailable' ), $denied ? 401 : 503 );
		}
		if ( 'duplicate' === ( $result['outcome'] ?? null ) ) {
			wp_send_json(
				array(
					'outcome' => 'duplicate',
					'time'    => get_date_from_gmt( $result['first_scanned_at'], 'H:i' ),
				)
			);
		}
		if ( 'accepted' === ( $result['outcome'] ?? null ) ) {
			wp_send_json(
				array(
					'outcome' => 'accepted',
					'name'    => $result['holder_name'],
					'type'    => $result['ticket_type'],
				)
			);
		}
		if ( 'invalid' === ( $result['outcome'] ?? null ) ) {
			wp_send_json( array( 'outcome' => 'invalid' ) );
		}
		wp_send_json( array( 'error' => 'unavailable' ), 503 );
	}

	private static function match_label( array $session ): ?string {
		$match = BIL_WP_Match_Sales::source( $session['match_id'] );
		return null === $match ? null : $match['home'] . ' – ' . $match['away'];
	}

	private static function render(): void {
		$session = BIL_WP_Scanner_Access::session( self::cookie_token() );
		$match   = null === $session ? null : self::match_label( $session );
		$active  = null !== $match;
		wp_enqueue_style( 'bil-scanner', plugins_url( 'assets/css/bil-scanner.css', BIL_WP_FILE ), array(), BIL_WP_VERSION );
		wp_enqueue_script( 'bil-scanner-jsqr', plugins_url( 'assets/vendor/jsqr/jsQR.js', BIL_WP_FILE ), array(), '1.4.0', array( 'strategy' => 'defer' ) );
		wp_enqueue_script( 'bil-scanner', plugins_url( 'assets/js/bil-scanner.js', BIL_WP_FILE ), array( 'bil-scanner-jsqr' ), BIL_WP_VERSION, array( 'strategy' => 'defer' ) );
		?>
<!doctype html>
<html lang="nb">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title><?php esc_html_e( 'Billettkontroll – Bjørnevatn IL', 'bjornevatn-il' ); ?></title>
		<?php
		// Print only scanner assets, not the theme's global queue or wp_head hooks.
		wp_styles()->do_items( array( 'bil-scanner' ) );
		wp_scripts()->do_items( array( 'bil-scanner' ) );
		?>
</head>
<body>
<header class="bil-scan-header">
	<div class="bil-scan-header__club">BJØRNEVATN IL</div>
	<div><?php esc_html_e( 'Billettkontroll', 'bjornevatn-il' ); ?></div>
</header>
<main class="bil-scan">
	<section id="bil-login" <?php echo $active ? 'hidden' : ''; ?>>
		<h1><?php esc_html_e( 'Oppgi kampkode', 'bjornevatn-il' ); ?></h1>
		<p><?php esc_html_e( 'Du får koden av kampansvarlig.', 'bjornevatn-il' ); ?></p>
		<form id="bil-login-form" method="post">
			<label for="bil-code"><?php esc_html_e( 'Kampkode', 'bjornevatn-il' ); ?></label>
			<input id="bil-code" type="text" maxlength="6" minlength="6" pattern="[2-9A-HJ-NP-Za-hj-np-z]{6}" autocapitalize="characters" autocomplete="off" autocorrect="off" spellcheck="false" required>
			<button class="bil-primary" type="submit" id="bil-login-button"><?php esc_html_e( 'Start skanning', 'bjornevatn-il' ); ?></button>
		</form>
		<p id="bil-login-message" role="status" aria-live="polite"></p>
	</section>
	<section id="bil-camera-panel" <?php echo $active ? '' : 'hidden'; ?>>
		<h1 id="bil-match"><?php echo esc_html( $match ?? '' ); ?></h1>
		<div class="bil-viewfinder">
			<video id="bil-video" playsinline muted autoplay aria-label="<?php esc_attr_e( 'Kameravisning', 'bjornevatn-il' ); ?>"></video>
			<canvas id="bil-canvas" hidden></canvas>
			<span class="bil-guide" aria-hidden="true"></span>
		</div>
		<div id="bil-result" class="bil-result" role="status" aria-live="polite" aria-atomic="true">
			<strong id="bil-result-title"><?php esc_html_e( 'Klar til skanning', 'bjornevatn-il' ); ?></strong>
			<span id="bil-result-detail"><?php esc_html_e( 'Trykk på Start kamera.', 'bjornevatn-il' ); ?></span>
		</div>
		<button id="bil-start-camera" type="button" class="bil-primary"><?php esc_html_e( 'Start kamera', 'bjornevatn-il' ); ?></button>
		<button id="bil-next" type="button" class="bil-primary" hidden><?php esc_html_e( 'Skann neste', 'bjornevatn-il' ); ?></button>
		<button id="bil-logout" type="button" class="bil-secondary"><?php esc_html_e( 'Avslutt billettkontroll', 'bjornevatn-il' ); ?></button>
	</section>
	<noscript><p><?php esc_html_e( 'Skanneren krever JavaScript. Åpne siden i nettleseren på telefonen.', 'bjornevatn-il' ); ?></p></noscript>
</main>
</body>
</html>
		<?php
	}
}
