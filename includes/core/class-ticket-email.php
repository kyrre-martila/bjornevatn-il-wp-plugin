<?php
/** Deferred season-ticket delivery. Hooks remain unregistered until acceptance testing. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Ticket_Email {
	private const HOOK         = 'bil_send_season_tickets';
	private const GROUP        = 'bil-tickets';
	private const META         = '_bil_season_ticket_email_state';
	private const MAX_ATTEMPTS = 3;

	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run' ), 10, 2 );
	}

	/** Queue only after the complete paid order has been activated. */
	public static function queue( int $order_id ): void {
		if ( $order_id <= 0 || ! has_action( self::HOOK, array( self::class, 'run' ) ) ) {
			return;
		}
		if ( ! self::schedule( $order_id, 1 ) ) {
			self::note( $order_id, __( 'BIL: Kunne ikke legge e-post med sesongkort i kø. Kontroller planlagte handlinger.', 'bjornevatn-il' ) );
		}
	}

	private static function schedule( int $order_id, int $attempt ): bool {
		if ( ! function_exists( 'as_schedule_single_action' ) || ! function_exists( 'as_has_scheduled_action' ) ) {
			return false;
		}
		$args = array( $order_id, $attempt );
		try {
			if ( as_has_scheduled_action( self::HOOK, $args, self::GROUP ) ) {
				return true;
			}
			$delay = 1 === $attempt ? 0 : 300 * ( $attempt - 1 );
			return as_schedule_single_action( time() + $delay, self::HOOK, $args, self::GROUP, true ) > 0 ||
				as_has_scheduled_action( self::HOOK, $args, self::GROUP );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	private static function note( int $order_id, string $message ): void {
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order ) {
			$order->add_order_note( $message );
		}
	}

	/** Sending/unknown outcomes must never be retried automatically. */
	public static function may_attempt( $record, int $attempt ): bool {
		if ( $attempt < 1 || $attempt > self::MAX_ATTEMPTS ) {
			return false;
		}
		if ( '' === $record ) {
			return true;
		}
		return is_array( $record ) && 'failed' === ( $record['state'] ?? null ) &&
			is_int( $record['attempt'] ?? null ) && $record['attempt'] >= 1 && $record['attempt'] < $attempt;
	}

	/** Persist the delivery barrier through Woo CRUD (including HPOS). */
	private static function save_state( WC_Order $order, string $state, int $attempt ): bool {
		$record = array(
			'state'   => $state,
			'attempt' => $attempt,
		);
		$order->update_meta_data( self::META, $record );
		$order->save_meta_data();
		$order->read_meta_data( true );
		return $record === $order->get_meta( self::META, true, 'edit' );
	}

	private static function failed( WC_Order $order, int $attempt ): string {
		if ( ! self::save_state( $order, 'failed', $attempt ) ) {
			$order->add_order_note( __( 'BIL: Kunne ikke lagre status for e-postforsøket. Kontroller ordren før ny utsending.', 'bjornevatn-il' ) );
			return 'skip';
		}
		return 'retry';
	}

	public static function run( int $order_id, int $attempt ): void {
		if ( $order_id <= 0 || $attempt < 1 || $attempt > self::MAX_ATTEMPTS || ! BIL_WP_Installer::ready() || ! function_exists( 'wc_get_order' ) || ! function_exists( 'wc_mail' ) ) {
			return;
		}
		$result = BIL_WP_Paid_Season_Orders::with_order_lock(
			$order_id,
			static fn () => self::deliver_locked( $order_id, $attempt )
		);
		if ( 'retry' === $result || is_wp_error( $result ) ) {
			if ( $attempt >= self::MAX_ATTEMPTS || ! self::schedule( $order_id, $attempt + 1 ) ) {
				self::note( $order_id, __( 'BIL: E-post med sesongkort kunne ikke leveres etter automatiske forsøk. Kontroller ordren.', 'bjornevatn-il' ) );
			}
		}
	}

	/** Read the entire issued set; no new tickets are created by email retries. */
	private static function tickets( WC_Order $order ): ?array {
		if ( $order->get_customer_id() <= 0 || ! $order->get_user() || ! is_email( $order->get_billing_email() ) ) {
			return null;
		}
		$expected = 0;
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item->meta_exists( BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META ) ) {
				continue;
			}
			$snapshot = $item->get_meta( BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META, true, 'edit' );
			if ( ! is_array( $snapshot ) || 'season' !== ( $snapshot['ticket_type'] ?? null ) ||
				! is_int( $snapshot['quantity'] ?? null ) || $snapshot['quantity'] < 1 || $snapshot['quantity'] > BIL_WP_Ticket_Sale::MAX_HOLDERS ) {
				return null;
			}
			$expected += $snapshot['quantity'];
		}
		if ( $expected < 1 || $expected > BIL_WP_Ticket_Sale::MAX_HOLDERS ) {
			return null;
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, order_id, order_item_id, holder_index, holder_name, season_year, valid_until, state FROM %i WHERE order_id = %d AND ticket_type = %s ORDER BY id LIMIT %d', BIL_WP_Entitlements::table(), $order->get_id(), 'season', BIL_WP_Ticket_Sale::MAX_HOLDERS + 1 ), ARRAY_A );
		if ( ! is_array( $rows ) || '' !== $wpdb->last_error || count( $rows ) !== $expected ) {
			return null;
		}
		$plan = BIL_WP_Paid_Season_Orders::order_refund_plan( $order );
		foreach ( $rows as $ticket ) {
			if ( 'active' !== BIL_WP_Ticket_Account::status_for_order( $ticket, $order, $plan ) ) {
				return null;
			}
		}
		return $rows;
	}

	private static function deliver_locked( int $order_id, int $attempt ): string {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || ! self::may_attempt( $order->get_meta( self::META, true, 'edit' ), $attempt ) ) {
			return 'skip';
		}
		$rows = self::tickets( $order );
		if ( null === $rows ) {
			self::save_state( $order, 'blocked', $attempt );
			$order->add_order_note( __( 'BIL: E-post med sesongkort sperret fordi ordren, kortene eller mottakeren ikke kunne valideres.', 'bjornevatn-il' ) );
			return 'skip';
		}
		$directory   = null;
		$attachments = array();
		$sending     = false;
		try {
			$base = realpath( sys_get_temp_dir() );
			if ( false === $base || str_starts_with( $base . DIRECTORY_SEPARATOR, rtrim( ABSPATH, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR ) ||
				str_starts_with( $base . DIRECTORY_SEPARATOR, rtrim( WP_CONTENT_DIR, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR ) ) {
				return self::failed( $order, $attempt );
			}
			$candidate = $base . DIRECTORY_SEPARATOR . 'bil-mail-' . bin2hex( random_bytes( 16 ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Private local directory outside the WordPress tree.
			if ( ! mkdir( $candidate, 0700 ) ) {
				return self::failed( $order, $attempt );
			}
			$directory = $candidate;
			foreach ( $rows as $ticket ) {
				$id     = (int) $ticket['id'];
				$number = BIL_WP_Issuance::season_number( (int) $ticket['season_year'], $id );
				$pdf    = BIL_WP_Ticket_PDF::render_season_for_entitlement( $id );
				if ( null === $number || is_wp_error( $pdf ) ) {
					return self::failed( $order, $attempt );
				}
				$path          = $directory . DIRECTORY_SEPARATOR . $number . '.pdf';
				$attachments[] = $path;
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Private per-send attachment, never WP uploads.
				if ( file_put_contents( $path, $pdf, LOCK_EX ) !== strlen( $pdf ) ) {
					return self::failed( $order, $attempt );
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restrict our private temporary attachment.
				if ( ! chmod( $path, 0600 ) ) {
					return self::failed( $order, $attempt );
				}
			}
			$recipient = $order->get_billing_email();
			$customer  = (int) $order->get_customer_id();
			$fresh     = wc_get_order( $order_id );
			if ( ! $fresh instanceof WC_Order || $recipient !== $fresh->get_billing_email() || $customer !== (int) $fresh->get_customer_id() || $rows !== self::tickets( $fresh ) ) {
				self::save_state( $order, 'blocked', $attempt );
				$order->add_order_note( __( 'BIL: Ordren ble endret før utsending. Kontroller sesongkortene.', 'bjornevatn-il' ) );
				return 'skip';
			}
			$subject  = __( 'Dine sesongkort fra Bjørnevatn IL', 'bjornevatn-il' );
			$url      = wc_get_account_endpoint_url( 'bil-tickets' );
			$message  = '<p>' . esc_html__( 'Takk for at du støtter Bjørnevatn IL! Sesongkortene dine ligger vedlagt som PDF, ett kort per fil.', 'bjornevatn-il' ) . '</p>';
			$message .= '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Se billettene dine på Min konto', 'bjornevatn-il' ) . '</a></p>';
			$message .= '<p>' . esc_html__( 'Ta vare på kortene og ikke del QR-kodene med uvedkommende.', 'bjornevatn-il' ) . '</p>';
			$message  = WC()->mailer()->wrap_message( $subject, $message );
			// Commit the barrier before attempting external transport. A crash after
			// this point has an unknown outcome and must not send a duplicate.
			if ( ! self::save_state( $fresh, 'sending', $attempt ) ) {
				$fresh->add_order_note( __( 'BIL: Kunne ikke lagre utsendingsstatus. Ingen e-post sendt.', 'bjornevatn-il' ) );
				return 'skip';
			}
			$sending = true;
			$sent    = wc_mail( $recipient, $subject, $message, "Content-Type: text/html\r\n", $attachments );
			if ( ! self::save_state( $fresh, $sent ? 'sent' : 'failed', $attempt ) ) {
				$fresh->add_order_note( __( 'BIL: Ukjent status for billettutsending. Kontroller e-post før manuell ny utsending.', 'bjornevatn-il' ) );
				return 'skip';
			}
			if ( $sent ) {
				$fresh->add_order_note( __( 'BIL: E-post med sesongkort er levert til e-postsystemet.', 'bjornevatn-il' ) );
				return 'sent';
			}
			return 'retry';
		} catch ( Throwable $error ) {
			if ( $sending ) {
				$order->add_order_note( __( 'BIL: Ukjent status for billettutsending. Kontroller e-post før manuell ny utsending.', 'bjornevatn-il' ) );
				return 'skip';
			}
			return self::failed( $order, $attempt );
		} finally {
			foreach ( $attachments as $path ) {
				if ( is_file( $path ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only our request-private attachment.
					unlink( $path );
				}
			}
			if ( null !== $directory ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove our request-private directory.
				rmdir( $directory );
			}
		}
	}
}
