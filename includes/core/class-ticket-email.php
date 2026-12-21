<?php
/** Season-ticket attachments in native paid-order emails, with deferred retry. */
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
		add_filter( 'woocommerce_mail_callback', array( self::class, 'mail_callback' ), 100, 2 );
		add_action( 'woocommerce_email_before_order_table', array( self::class, 'information' ), 10, 4 );
	}

	/** Queue only after the complete paid order has been activated. */
	public static function queue( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || ! has_action( self::HOOK, array( self::class, 'run' ) ) || ! self::may_attempt( $order->get_meta( self::META, true, 'edit' ), self::MAX_ATTEMPTS ) ) {
			return;
		}
		$record  = $order->get_meta( self::META, true, 'edit' );
		$attempt = is_array( $record ) ? $record['attempt'] + 1 : 1;
		if ( ! self::schedule( $order_id, $attempt ) ) {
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
			$delay = 300 * $attempt;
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

	private static function failed( WC_Order $order, int $attempt ): void {
		if ( ! self::save_state( $order, 'failed', $attempt ) ) {
			$order->add_order_note( __( 'BIL: Kunne ikke lagre status for e-postforsøket. Kontroller ordren før ny utsending.', 'bjornevatn-il' ) );
		}
	}

	/** The normal WooCommerce email is sent first; only retry its native notification if unsent. */
	public static function run( int $order_id, int $attempt ): void {
		if ( $order_id <= 0 || $attempt < 1 || $attempt > self::MAX_ATTEMPTS || ! BIL_WP_Installer::ready() || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || ! self::may_attempt( $order->get_meta( self::META, true, 'edit' ), $attempt ) || null === self::tickets( $order ) ) {
			return;
		}
		$type  = $order->has_status( 'completed' ) ? 'WC_Email_Customer_Completed_Order' : 'WC_Email_Customer_Processing_Order';
		$email = WC()->mailer()->get_emails()[ $type ] ?? null;
		if ( ! $email instanceof WC_Email || ! $email->is_enabled() ) {
			self::note( $order_id, __( 'BIL: Ordrebekreftelse er deaktivert. Billetter kan lastes ned på Min side.', 'bjornevatn-il' ) );
			return;
		}
		$email->trigger( $order_id );
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order && self::may_attempt( $order->get_meta( self::META, true, 'edit' ), self::MAX_ATTEMPTS ) ) {
			$record = $order->get_meta( self::META, true, 'edit' );
			$next   = max( $attempt + 1, is_array( $record ) ? $record['attempt'] + 1 : 1 );
			if ( $next > self::MAX_ATTEMPTS || ! self::schedule( $order_id, $next ) ) {
				self::note( $order_id, __( 'BIL: Ordrebekreftelse med sesongkort kunne ikke leveres. Kontroller ordren.', 'bjornevatn-il' ) );
			}
		}
	}

	/** Wrap only native paid customer order mail, keeping the original transport and message. */
	public static function mail_callback( $callback, $email ) {
		if ( ! $email instanceof WC_Email || ! in_array( $email->id, array( 'customer_processing_order', 'customer_completed_order' ), true ) ||
			! $email->object instanceof WC_Order || ! BIL_WP_Installer::ready() ) {
			return $callback;
		}
		$order = $email->object;
		if ( ! BIL_WP_Paid_Season_Orders::eligible( $order ) ) {
			return $callback;
		}
		$record = $order->get_meta( self::META, true, 'edit' );
		if ( ! self::may_attempt( $record, self::MAX_ATTEMPTS ) ) {
			return $callback;
		}
		return static function ( $to, $subject, $message, $headers, $attachments ) use ( $callback, $order ) {
			// Native email recipient filters may redirect/add recipients. Never disclose tickets to them.
			if ( $to !== $order->get_billing_email() ) {
				return $callback( $to, $subject, $message, $headers, $attachments );
			}
			$ids = BIL_WP_Paid_Season_Orders::fulfill( $order->get_id() );
			if ( ! is_array( $ids ) || ! $ids ) {
				return $callback( $to, $subject, $message, $headers, $attachments );
			}
			$result = BIL_WP_Paid_Season_Orders::with_order_lock(
				$order->get_id(),
				static fn () => self::deliver_locked( $order->get_id(), $callback, $to, $subject, $message, $headers, $attachments )
			);
			// Null means no ticket transport was attempted; retain the ordinary order mail.
			return is_bool( $result ) ? $result : $callback( $to, $subject, $message, $headers, $attachments );
		};
	}

	public static function information( $order, bool $sent_to_admin, bool $plain_text, $email ): void {
		if ( $sent_to_admin || ! $order instanceof WC_Order || ! $email instanceof WC_Email ||
			! in_array( $email->id, array( 'customer_processing_order', 'customer_completed_order' ), true ) ) {
			return;
		}
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$snapshot = $item->get_meta( BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META, true, 'edit' );
			if ( is_array( $snapshot ) && in_array( $snapshot['ticket_type'] ?? null, array( 'season', 'match' ), true ) ) {
				$text = __( 'Billetter og sesongkort sendes som PDF-vedlegg etter bekreftet betaling. Du finner dem også på Min side.', 'bjornevatn-il' );
				$url  = wc_get_account_endpoint_url( 'dashboard' );
				if ( $plain_text ) {
					echo "\n" . esc_html( $text ) . ' ' . esc_url( $url ) . "\n";
				} else {
					echo '<p>' . esc_html( $text ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Mine billetter', 'bjornevatn-il' ) . '</a></p>';
				}
				return;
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
			if ( ! is_array( $snapshot ) || ! in_array( $snapshot['ticket_type'] ?? null, array( 'season', 'match' ), true ) ||
				! is_int( $snapshot['quantity'] ?? null ) || $snapshot['quantity'] < 1 || $snapshot['quantity'] > BIL_WP_Ticket_Sale::MAX_HOLDERS ) {
				return null;
			}
			$expected += $snapshot['quantity'];
		}
		if ( $expected < 1 || $expected > BIL_WP_Ticket_Sale::MAX_HOLDERS ) {
			return null;
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, order_id, order_item_id, holder_index, holder_name, ticket_type, match_id, season_year, valid_until, state FROM %i WHERE order_id = %d ORDER BY id LIMIT %d', BIL_WP_Entitlements::table(), $order->get_id(), BIL_WP_Ticket_Sale::MAX_HOLDERS + 1 ), ARRAY_A );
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

	private static function deliver_locked( int $order_id, callable $callback, $to, $subject, $message, $headers, $original_attachments ): ?bool {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || $to !== $order->get_billing_email() || ! BIL_WP_Paid_Season_Orders::eligible( $order ) ) {
			return null;
		}
		$record  = $order->get_meta( self::META, true, 'edit' );
		$attempt = is_array( $record ) ? (int) ( $record['attempt'] ?? 0 ) + 1 : 1;
		if ( ! self::may_attempt( $record, $attempt ) ) {
			return null;
		}
		$rows = self::tickets( $order );
		if ( null === $rows ) {
			self::save_state( $order, 'blocked', $attempt );
			$order->add_order_note( __( 'BIL: E-post med sesongkort sperret fordi ordren, kortene eller mottakeren ikke kunne valideres.', 'bjornevatn-il' ) );
			return null;
		}
		$directory   = null;
		$attachments = array();
		$sending     = false;
		try {
			$base = realpath( sys_get_temp_dir() );
			if ( false === $base || str_starts_with( $base . DIRECTORY_SEPARATOR, rtrim( ABSPATH, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR ) ||
				str_starts_with( $base . DIRECTORY_SEPARATOR, rtrim( WP_CONTENT_DIR, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR ) ) {
				self::failed( $order, $attempt );
				return null;
			}
			$candidate = $base . DIRECTORY_SEPARATOR . 'bil-mail-' . bin2hex( random_bytes( 16 ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Private local directory outside the WordPress tree.
			if ( ! mkdir( $candidate, 0700 ) ) {
				self::failed( $order, $attempt );
				return null;
			}
			$directory = $candidate;
			foreach ( $rows as $ticket ) {
				$id     = (int) $ticket['id'];
				$number = BIL_WP_Issuance::ticket_number( $ticket );
				$pdf    = BIL_WP_Ticket_PDF::render_for_entitlement( $id );
				if ( null === $number || is_wp_error( $pdf ) ) {
					self::failed( $order, $attempt );
					return null;
				}
				$path          = $directory . DIRECTORY_SEPARATOR . $number . '.pdf';
				$attachments[] = $path;
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Private per-send attachment, never WP uploads.
				if ( file_put_contents( $path, $pdf, LOCK_EX ) !== strlen( $pdf ) ) {
					self::failed( $order, $attempt );
					return null;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restrict our private temporary attachment.
				if ( ! chmod( $path, 0600 ) ) {
					self::failed( $order, $attempt );
					return null;
				}
			}
			$recipient = $order->get_billing_email();
			$customer  = (int) $order->get_customer_id();
			$fresh     = wc_get_order( $order_id );
			if ( ! $fresh instanceof WC_Order || $recipient !== $fresh->get_billing_email() || $customer !== (int) $fresh->get_customer_id() || $rows !== self::tickets( $fresh ) ) {
				self::save_state( $order, 'blocked', $attempt );
				$order->add_order_note( __( 'BIL: Ordren ble endret før utsending. Kontroller sesongkortene.', 'bjornevatn-il' ) );
				return null;
			}
			// Commit the barrier before attempting external transport. A crash after
			// this point has an unknown outcome and must not send a duplicate.
			if ( ! self::save_state( $fresh, 'sending', $attempt ) ) {
				$fresh->add_order_note( __( 'BIL: Kunne ikke lagre utsendingsstatus. Ingen e-post sendt.', 'bjornevatn-il' ) );
				return null;
			}
			$sending = true;
			$sent    = (bool) $callback( $to, $subject, $message, $headers, array_merge( (array) $original_attachments, $attachments ) );
			if ( ! self::save_state( $fresh, $sent ? 'sent' : 'failed', $attempt ) ) {
				$fresh->add_order_note( __( 'BIL: Ukjent status for billettutsending. Kontroller e-post før manuell ny utsending.', 'bjornevatn-il' ) );
				return $sent;
			}
			if ( $sent ) {
				$fresh->add_order_note( __( 'BIL: E-post med sesongkort er levert til e-postsystemet.', 'bjornevatn-il' ) );
				return true;
			}
			if ( self::MAX_ATTEMPTS === $attempt ) {
				$fresh->add_order_note( __( 'BIL: Ordrebekreftelse med sesongkort kunne ikke leveres. Kontroller ordren.', 'bjornevatn-il' ) );
			}
			return false;
		} catch ( Throwable $error ) {
			if ( $sending ) {
				$order->add_order_note( __( 'BIL: Ukjent status for billettutsending. Kontroller e-post før manuell ny utsending.', 'bjornevatn-il' ) );
				return false;
			}
			self::failed( $order, $attempt );
			return null;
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
