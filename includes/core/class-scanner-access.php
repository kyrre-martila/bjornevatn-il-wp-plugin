<?php
/** Match-scoped, temporary scanner authorization. No public scanner hooks yet. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Scanner_Access {
	public const SEED_META      = '_bil_scanner_seed';
	private const ATTEMPTS      = 'bil_scan_attempts';
	private const ALPHABET      = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
	private const GLOBAL_LIMIT  = 120;
	private const ADDRESS_LIMIT = 20;

	public static function new_seed(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	private static function seed( int $sale_id ): ?string {
		$values = get_post_meta( $sale_id, self::SEED_META, false );
		return 1 === count( $values ) && is_string( $values[0] ) && preg_match( '/^[a-f0-9]{32}$/D', $values[0] ) ? $values[0] : null;
	}

	/** Uniform 30-bit code, derived using the server secret rather than stored in plaintext. */
	private static function code( string $seed ): string {
		$digest = hash_hmac( 'sha256', 'bil-scanner-code:' . $seed, wp_salt( 'auth' ), true );
		$code   = '';
		for ( $i = 0; $i < 6; ++$i ) {
			$code .= self::ALPHABET[ ord( $digest[ $i ] ) & 31 ];
		}
		return $code;
	}

	private static function generation( string $seed ): string {
		return hash_hmac( 'sha256', 'bil-scanner-generation:' . $seed, wp_salt( 'auth' ) );
	}

	public static function normalize_code( $value ): ?string {
		if ( ! is_string( $value ) || strlen( $value ) > 16 ) {
			return null;
		}
		$value = strtoupper( trim( $value ) );
		return preg_match( '/^[2-9A-HJ-NP-Z]{6}$/D', $value ) ? $value : null;
	}

	private static function admin_allowed( int $sale_id ): bool {
		return $sale_id > 0 && BIL_WP_Installer::ready() && BIL_WP_Match_Sales::TYPE === get_post_type( $sale_id ) &&
			current_user_can( 'bil_manage_settings' ) && current_user_can( 'edit_post', $sale_id ) &&
			BIL_WP_Capabilities::can_edit( (int) get_post_field( 'post_parent', $sale_id ), 'bil_match' );
	}

	private static function denied(): WP_Error {
		return new WP_Error( 'bil_scanner_denied', __( 'Koden er ugyldig, eller billettkontrollen er ikke åpen. Kontroller koden og prøv igjen.', 'bjornevatn-il' ) );
	}

	/** Only staff may read the display code; no public match projection. */
	public static function admin_code( int $sale_id ): ?string {
		if ( ! self::admin_allowed( $sale_id ) ) {
			return null;
		}
		$seed = self::seed( $sale_id );
		return null === $seed ? null : self::code( $seed );
	}

	/** Regeneration and closing invalidate all previous device sessions. */
	public static function admin_change( int $sale_id, string $operation ) {
		if ( ! self::admin_allowed( $sale_id ) || ! in_array( $operation, array( 'rotate', 'close' ), true ) ) {
			return self::denied();
		}
		return BIL_WP_Installer::locked(
			static function () use ( $sale_id, $operation ) {
				if ( ! self::admin_allowed( $sale_id ) ) {
					return self::denied();
				}
				if ( 'close' === $operation ) {
					delete_post_meta( $sale_id, self::SEED_META );
					return ! metadata_exists( 'post', $sale_id, self::SEED_META ) ? true : self::denied();
				}
				$previous = self::seed( $sale_id );
				$seed     = self::new_seed();
				if ( null !== $previous && self::code( $seed ) === self::code( $previous ) ) {
					return self::denied();
				}
				update_post_meta( $sale_id, self::SEED_META, $seed );
				return $seed === self::seed( $sale_id ) ? true : self::denied();
			}
		);
	}

	/** Scanner opening is deliberately independent of the ticket sales opening date. */
	public static function scan_window( int $kickoff ): ?array {
		if ( $kickoff <= 2 * HOUR_IN_SECONDS || $kickoff > PHP_INT_MAX - 3 * HOUR_IN_SECONDS ) {
			return null;
		}
		return array(
			'start' => $kickoff - 2 * HOUR_IN_SECONDS,
			'end'   => $kickoff + 3 * HOUR_IN_SECONDS,
		);
	}

	private static function context( int $sale_id, int $now ): ?array {
		if ( ! BIL_WP_Installer::ready() ) {
			return null;
		}
		$sale = BIL_WP_Match_Sales::window( $sale_id );
		$seed = self::seed( $sale_id );
		$span = null === $sale ? null : self::scan_window( $sale['end'] );
		if ( null === $seed || null === $span || $now < $span['start'] || $now >= $span['end'] ) {
			return null;
		}
		return array(
			'sale_id'    => $sale_id,
			'match_id'   => (int) get_post_field( 'post_parent', $sale_id ),
			'kickoff'    => $sale['end'],
			'expires_at' => $span['end'],
			'generation' => self::generation( $seed ),
		);
	}

	/** Fixed five-minute bucket, bounded persistent option; caller holds installer DB lock. */
	private static function consume_attempt( string $address, int $now ): bool {
		if ( false === filter_var( $address, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		$bucket = intdiv( $now, 300 );
		$state  = get_option( self::ATTEMPTS, null );
		if ( null === $state || ( is_array( $state ) && is_int( $state['bucket'] ?? null ) && $state['bucket'] < $bucket ) ) {
			$state = array(
				'bucket'    => $bucket,
				'total'     => 0,
				'addresses' => array(),
			);
		}
		if ( ! is_array( $state ) || $bucket !== ( $state['bucket'] ?? null ) || ! is_int( $state['total'] ?? null ) ||
			$state['total'] < 0 || $state['total'] >= self::GLOBAL_LIMIT || ! is_array( $state['addresses'] ?? null ) || count( $state['addresses'] ) > self::GLOBAL_LIMIT ) {
			return false;
		}
		// Do not persist the actual network address. REMOTE_ADDR only, no forwarded headers.
		$key   = hash_hmac( 'sha256', 'bil-scanner-ip:' . $bucket . ':' . $address, wp_salt( 'auth' ) );
		$count = $state['addresses'][ $key ] ?? 0;
		if ( ! is_int( $count ) || $count < 0 || $count >= self::ADDRESS_LIMIT ) {
			return false;
		}
		++$state['total'];
		$state['addresses'][ $key ] = $count + 1;
		return update_option( self::ATTEMPTS, $state, false );
	}

	/**
	 * Internal login service for the future HTTPS scanner POST, not a registered endpoint.
	 * Return an opaque random token once; never include it in a URL or browser storage.
	 */
	public static function start_session( $raw_code, string $address ) {
		if ( ! BIL_WP_Installer::ready() ) {
			return self::denied();
		}
		return BIL_WP_Installer::locked(
			static function () use ( $raw_code, $address ) {
				$now = time();
				if ( ! BIL_WP_Installer::ready() || ! self::consume_attempt( $address, $now ) ) {
					return self::denied();
				}
				$code = self::normalize_code( $raw_code );
				if ( null === $code ) {
					return self::denied();
				}
				global $wpdb;
				// Only matches inside the scanner interval; a conflict or database error denies access.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Private, current login candidates.
				$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT sale.ID FROM %i sale JOIN %i source ON source.ID = sale.post_parent JOIN %i kickoff ON kickoff.post_id = source.ID AND kickoff.meta_key = %s WHERE sale.post_type = %s AND sale.post_status = %s AND source.post_type = %s AND source.post_status = %s AND CAST(kickoff.meta_value AS UNSIGNED) > %d AND CAST(kickoff.meta_value AS UNSIGNED) <= %d LIMIT 101', $wpdb->posts, $wpdb->posts, $wpdb->postmeta, 'bil_match_start', BIL_WP_Match_Sales::TYPE, 'publish', 'bil_match', 'publish', $now - 3 * HOUR_IN_SECONDS, $now + 2 * HOUR_IN_SECONDS ) );
				if ( '' !== $wpdb->last_error || ! is_array( $ids ) || count( $ids ) > 100 ) {
					return self::denied();
				}
				$match = null;
				foreach ( $ids as $id ) {
					$seed = self::seed( (int) $id );
					if ( null === $seed || ! hash_equals( self::code( $seed ), $code ) ) {
						continue;
					}
					$context = self::context( (int) $id, $now );
					if ( null === $context || null !== $match ) {
						return self::denied();
					}
					$match = $context;
				}
				if ( null === $match ) {
					return self::denied();
				}
				$token = bin2hex( random_bytes( 32 ) );
				if ( ! set_transient( self::session_key( $token ), $match, $match['expires_at'] - $now ) ) {
					return self::denied();
				}
				return $token;
			}
		);
	}

	private static function session_key( string $token ): string {
		return 'bil_scan_' . hash( 'sha256', $token );
	}

	/** Every scan must resolve the session again. Never trust client-supplied match IDs. */
	public static function session( $token ): ?array {
		if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{64}$/D', $token ) || ! BIL_WP_Installer::ready() ) {
			return null;
		}
		$stored = get_transient( self::session_key( $token ) );
		if ( ! is_array( $stored ) || ! is_int( $stored['sale_id'] ?? null ) ) {
			return null;
		}
		$fresh = self::context( $stored['sale_id'], time() );
		if ( null === $fresh || $fresh !== $stored ) {
			return null;
		}
		// Distinguish devices in the admission log without storing the bearer token or volunteer identity.
		$fresh['device'] = hash_hmac( 'sha256', 'bil-scanner-device:' . $token, wp_salt( 'auth' ) );
		return $fresh;
	}

	/** End just this device session, without closing the other volunteers' sessions. */
	public static function end_session( $token ): bool {
		if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) {
			return true;
		}
		$key = self::session_key( $token );
		delete_transient( $key );
		return false === get_transient( $key );
	}

	public static function register_admin(): void {
		add_action( 'add_meta_boxes_' . BIL_WP_Match_Sales::TYPE, array( self::class, 'add_box' ) );
		add_action( 'admin_footer-post.php', array( self::class, 'admin_form' ) );
		add_action( 'admin_post_bil_scanner_code', array( self::class, 'admin_handler' ) );
	}

	public static function add_box(): void {
		add_meta_box( 'bil_scanner_code', __( 'Billettkontroll', 'bjornevatn-il' ), array( self::class, 'render_box' ), BIL_WP_Match_Sales::TYPE, 'side' );
	}

	public static function render_box( WP_Post $post ): void {
		if ( ! self::admin_allowed( $post->ID ) ) {
			return;
		}
		$code = self::admin_code( $post->ID );
		if ( null !== $code ) {
			echo '<p><strong style="font-size:24px;letter-spacing:3px">' . esc_html( $code ) . '</strong></p>';
			$sale = BIL_WP_Match_Sales::window( $post->ID );
			$span = null === $sale ? null : self::scan_window( $sale['end'] );
			if ( null !== $span ) {
				echo '<p>' . esc_html( wp_date( 'd.m.Y H:i', $span['start'] ) . ' – ' . wp_date( 'd.m.Y H:i', $span['end'] ) ) . '</p>';
			}
			echo '<p><button type="submit" class="button" form="bil-scanner-code-form" name="operation" value="close">' . esc_html__( 'Steng billettkontroll', 'bjornevatn-il' ) . '</button></p>';
		} else {
			echo '<p>' . esc_html__( 'Ingen aktiv kampkode.', 'bjornevatn-il' ) . '</p>';
		}
		echo '<p><button type="submit" class="button" form="bil-scanner-code-form" name="operation" value="rotate">' . esc_html__( 'Generer ny kampkode', 'bjornevatn-il' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Ny kode eller stenging avslutter alle eksisterende skanneøkter. Den offentlige skannesiden er ikke aktivert ennå.', 'bjornevatn-il' ) . '</p>';
	}

	public static function admin_form(): void {
		global $post;
		if ( ! ( $post instanceof WP_Post ) || ! self::admin_allowed( $post->ID ) ) {
			return;
		}
		echo '<form method="post" id="bil-scanner-code-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="bil_scanner_code"><input type="hidden" name="sale_id" value="' . esc_attr( (string) $post->ID ) . '">';
		wp_nonce_field( 'bil_scanner_code_' . $post->ID );
		echo '</form>';
	}

	public static function admin_handler(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Bruk skjemaet for denne handlingen.', 'bjornevatn-il' ), '', array( 'response' => 405 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict ID validation before object-specific nonce.
		$id = filter_var( wp_unslash( $_POST['sale_id'] ?? '' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( false === $id || ! self::admin_allowed( $id ) ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'bil_scanner_code_' . $id );
		$operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		if ( true !== self::admin_change( $id, $operation ) ) {
			wp_die( esc_html__( 'Kampkoden kunne ikke endres.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
		}
		wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit' ) );
		exit;
	}
}
