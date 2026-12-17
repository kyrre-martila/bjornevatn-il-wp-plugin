<?php
/** Private WooCommerce customer account adapter; register only after acceptance testing. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Ticket_Account {
	private const ENDPOINT = 'bil-tickets';
	private const DOWNLOAD = 'bil_download_ticket';

	public static function register(): void {
		add_filter( 'woocommerce_get_query_vars', array( self::class, 'query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( self::class, 'menu_items' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( self::class, 'render' ) );
		add_action( 'template_redirect', array( self::class, 'no_cache' ), 0 );
		add_action( 'admin_post_' . self::DOWNLOAD, array( self::class, 'download' ) );
		add_action( 'admin_post_nopriv_' . self::DOWNLOAD, array( self::class, 'deny_download' ) );
	}

	public static function query_vars( array $vars ): array {
		$vars[ self::ENDPOINT ] = 'billetter';
		return $vars;
	}

	public static function menu_items( array $items ): array {
		$result = array();
		foreach ( $items as $key => $label ) {
			$result[ $key ] = $label;
			if ( 'orders' === $key ) {
				$result[ self::ENDPOINT ] = __( 'Billetter', 'bjornevatn-il' );
			}
		}
		if ( ! isset( $result[ self::ENDPOINT ] ) ) {
			$result[ self::ENDPOINT ] = __( 'Billetter', 'bjornevatn-il' );
		}
		return $result;
	}

	public static function no_cache(): void {
		if ( function_exists( 'is_account_page' ) && is_account_page() && is_wc_endpoint_url( self::ENDPOINT ) ) {
			nocache_headers();
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
		}
	}

	private static function available(): bool {
		return get_current_user_id() > 0 && function_exists( 'wc_get_order' ) && BIL_WP_Installer::ready();
	}

	private static function owned( $order ): bool {
		return $order instanceof WC_Order && get_current_user_id() > 0 && (int) $order->get_customer_id() === get_current_user_id();
	}

	/** Return only display/authorization fields, never the credential digest. */
	private static function ticket( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, order_id, order_item_id, holder_index, holder_name, season_year, valid_until, state FROM %i WHERE id = %d AND ticket_type = %s', BIL_WP_Entitlements::table(), $id, 'season' ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/** Validate the existing persisted line, including the exact holder slot. */
	public static function snapshot_matches( array $ticket, array $snapshot ): bool {
		if ( array_key_exists( 'order_id', $snapshot ) || array_key_exists( 'order_item_id', $snapshot ) ) {
			return false;
		}
		$snapshot['order_id']      = (int) $ticket['order_id'];
		$snapshot['order_item_id'] = (int) $ticket['order_item_id'];
		$line                      = BIL_WP_Issuance::normalize( $snapshot );
		$slot                      = (int) $ticket['holder_index'];
		return null !== $line && 'season' === $line['ticket_type'] && $slot > 0 &&
			(int) $ticket['season_year'] === $line['season_year'] && $ticket['valid_until'] === $line['valid_until'] &&
			isset( $line['holders'][ $slot - 1 ] ) && $line['holders'][ $slot - 1 ] === $ticket['holder_name'];
	}

	/** Shared display and download policy: fail closed on ambiguous refund state. */
	public static function status_for( array $ticket, bool $paid, array $refund_plan, bool $snapshot_valid, string $today ): string {
		$state = $ticket['state'];
		$all   = $refund_plan['all'];
		$line  = $refund_plan['lines'][ (int) $ticket['order_item_id'] ] ?? '';
		if ( 'revoked' === $state || 'revoked' === $all || 'revoked' === $line || in_array( (int) $ticket['holder_index'], $refund_plan['slots'][ (int) $ticket['order_item_id'] ] ?? array(), true ) ) {
			return 'revoked';
		}
		if ( 'review' === $state || 'review' === $all || 'review' === $line ) {
			return 'review';
		}
		if ( 'pending' === $state ) {
			return 'pending';
		}
		if ( 'active' !== $state || ! $paid || ! $snapshot_valid || '' !== $all || '' !== $line || ! is_string( $ticket['valid_until'] ) ) {
			return 'unavailable';
		}
		return $ticket['valid_until'] < $today ? 'expired' : 'active';
	}

	/** Shared lifecycle and item-snapshot policy for authenticated downloads and trusted delivery jobs. */
	public static function status_for_order( array $ticket, WC_Order $order, array $plan ): string {
		$item     = $order->get_item( (int) $ticket['order_item_id'] );
		$snapshot = $item instanceof WC_Order_Item_Product && (int) $item->get_order_id() === (int) $order->get_id() ?
			$item->get_meta( BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META, true, 'edit' ) : null;
		$paid     = $order->is_paid() && $order->has_status( array( 'processing', 'completed' ) ) && null !== $order->get_date_paid();
		$valid    = is_array( $snapshot ) && is_int( $snapshot['quantity'] ?? null ) && (string) $snapshot['quantity'] === (string) $item->get_quantity() && self::snapshot_matches( $ticket, $snapshot );
		return self::status_for( $ticket, $paid, $plan, $valid, current_datetime()->format( 'Y-m-d' ) );
	}

	private static function authorized_ticket( int $id ): ?array {
		if ( $id <= 0 || ! self::available() ) {
			return null;
		}
		$ticket = self::ticket( $id );
		$order  = null !== $ticket ? wc_get_order( (int) $ticket['order_id'] ) : false;
		if ( ! self::owned( $order ) || 'active' !== self::status_for_order( $ticket, $order, BIL_WP_Paid_Season_Orders::order_refund_plan( $order ) ) ) {
			return null;
		}
		return $ticket;
	}

	private static function denied(): WP_Error {
		return new WP_Error( 'bil_ticket_access_denied', __( 'Billetten er ikke tilgjengelig for nedlasting.', 'bjornevatn-il' ) );
	}

	/**
	 * Internal customer eligibility check for a specific holder slot. Not a refund
	 * endpoint: the future executor must repeat this under the payment/order lock,
	 * check admissions and coordinate authoritative gateway execution.
	 *
	 * @return int|WP_Error Exclusive refund cutoff when still eligible.
	 */
	public static function refund_deadline( int $id ) {
		$error  = new WP_Error( 'bil_ticket_refund_denied', __( 'Dette sesongkortet kan ikke refunderes automatisk.', 'bjornevatn-il' ) );
		$ticket = self::authorized_ticket( $id );
		if ( null === $ticket ) {
			return $error;
		}
		$order = wc_get_order( (int) $ticket['order_id'] );
		if ( ! self::owned( $order ) || 'active' !== self::status_for_order( $ticket, $order, BIL_WP_Paid_Season_Orders::order_refund_plan( $order ) ) ) {
			return $error;
		}
		$paid = $order->get_date_paid();
		if ( ! $paid || ! is_string( $ticket['valid_until'] ) ) {
			return $error;
		}
		$paid_at  = $paid->getTimestamp();
		$deadline = BIL_WP_Ticket_Sale::purchased_season_refund_deadline( $paid_at, (int) $ticket['season_year'], $ticket['valid_until'] );
		if ( is_wp_error( $deadline ) ) {
			return $deadline;
		}
		$now = time();
		return $now >= $paid_at && $now < $deadline ? $deadline : $error;
	}

	/** Never accept a supplied customer ID or a bearer/order key as authorization. */
	public static function prepare_download( int $id ) {
		$ticket = self::authorized_ticket( $id );
		if ( null === $ticket ) {
			return self::denied();
		}
		$number = BIL_WP_Issuance::season_number( (int) $ticket['season_year'], $id );
		if ( null === $number ) {
			return self::denied();
		}
		$pdf = BIL_WP_Ticket_PDF::render_season_for_entitlement( $id );
		// Recheck ownership, order lifecycle, holder snapshot and ticket state immediately before serving bytes.
		if ( $ticket !== self::authorized_ticket( $id ) ) {
			return self::denied();
		}
		if ( is_wp_error( $pdf ) ) {
			return $pdf;
		}
		return array(
			'number' => $number,
			'pdf'    => $pdf,
		);
	}

	public static function deny_download(): void {
		nocache_headers();
		wp_die( esc_html__( 'Billetten er ikke tilgjengelig for nedlasting.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
	}

	public static function download(): void {
		nocache_headers();
		if ( ! self::available() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			self::deny_download();
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict integer validation precedes the ticket-specific nonce check.
		$id = filter_var( wp_unslash( $_POST['ticket_id'] ?? '' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( false === $id ) {
			self::deny_download();
			return;
		}
		check_admin_referer( self::DOWNLOAD . '_' . $id );
		$result = self::prepare_download( $id );
		if ( is_wp_error( $result ) ) {
			if ( 'bil_ticket_access_denied' === $result->get_error_code() ) {
				self::deny_download();
				return;
			}
			wp_die( esc_html__( 'Sesongkortet kunne ikke genereres. Prøv igjen senere.', 'bjornevatn-il' ), '', array( 'response' => 503 ) );
		}
		if ( headers_sent() || ob_get_length() > 0 ) {
			wp_die( esc_html__( 'Nedlastingen kunne ikke startes.', 'bjornevatn-il' ), '', array( 'response' => 503 ) );
		}
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Content-Type: application/pdf' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="' . $result['number'] . '.pdf"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF response; HTML escaping would corrupt it.
		echo $result['pdf'];
		exit;
	}

	/** Bounded pages of WooCommerce orders, not joins on legacy/HPOS internals. */
	public static function render(): void {
		if ( ! self::available() || ! function_exists( 'wc_get_orders' ) ) {
			echo '<p>' . esc_html__( 'Billetter er ikke tilgjengelige akkurat nå.', 'bjornevatn-il' ) . '</p>';
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only pagination, validated as a bounded integer below.
		$raw_page = wp_unslash( $_GET['bil_ticket_page'] ?? '1' );
		$page     = filter_var(
			$raw_page,
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => 1,
					'max_range' => 1000,
				),
			)
		);
		$page     = false === $page ? 1 : $page;
		$orders   = wc_get_orders(
			array(
				'customer_id' => get_current_user_id(),
				'type'        => 'shop_order',
				'limit'       => 20,
				'paged'       => $page,
				'paginate'    => true,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
		$entries = array();
		global $wpdb;
		foreach ( $orders->orders as $order ) {
			if ( ! self::owned( $order ) ) {
				continue;
			}
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, order_id, order_item_id, holder_index, holder_name, season_year, valid_until, state FROM %i WHERE order_id = %d AND ticket_type = %s ORDER BY id DESC LIMIT %d', BIL_WP_Entitlements::table(), $order->get_id(), 'season', BIL_WP_Ticket_Sale::MAX_HOLDERS ), ARRAY_A );
			if ( ! $rows ) {
				continue;
			}
			$plan = BIL_WP_Paid_Season_Orders::order_refund_plan( $order );
			foreach ( $rows as $ticket ) {
				$number = BIL_WP_Issuance::season_number( (int) $ticket['season_year'], (int) $ticket['id'] );
				if ( null !== $number ) {
					$entries[] = array(
						'ticket' => $ticket,
						'number' => $number,
						'status' => self::status_for_order( $ticket, $order, $plan ),
					);
				}
			}
		}
		echo '<h2>' . esc_html__( 'Mine billetter', 'bjornevatn-il' ) . '</h2>';
		if ( ! $entries ) {
			echo '<p>' . esc_html__( 'Ingen billetter blant disse kjøpene.', 'bjornevatn-il' ) . '</p>';
		} else {
			self::render_entries( $entries );
		}
		$url = wc_get_account_endpoint_url( self::ENDPOINT );
		if ( $page > 1 ) {
			echo '<p><a href="' . esc_url( add_query_arg( 'bil_ticket_page', $page - 1, $url ) ) . '">' . esc_html__( 'Nyere kjøp', 'bjornevatn-il' ) . '</a></p>';
		}
		if ( $page < (int) $orders->max_num_pages && $page < 1000 ) {
			echo '<p><a href="' . esc_url( add_query_arg( 'bil_ticket_page', $page + 1, $url ) ) . '">' . esc_html__( 'Eldre kjøp', 'bjornevatn-il' ) . '</a></p>';
		}
	}

	private static function render_entries( array $entries ): void {
		$labels = array(
			'active'      => __( 'Aktiv', 'bjornevatn-il' ),
			'expired'     => __( 'Utløpt', 'bjornevatn-il' ),
			'revoked'     => __( 'Ugyldiggjort', 'bjornevatn-il' ),
			'review'      => __( 'Til kontroll', 'bjornevatn-il' ),
			'pending'     => __( 'Venter på utstedelse', 'bjornevatn-il' ),
			'unavailable' => __( 'Ikke tilgjengelig', 'bjornevatn-il' ),
		);
		foreach ( $entries as $entry ) {
			$ticket = $entry['ticket'];
			/* translators: %d: season year. */
			echo '<article class="bil-account-ticket"><h3>' . esc_html( sprintf( __( 'Sesongkort %d', 'bjornevatn-il' ), (int) $ticket['season_year'] ) ) . '</h3>';
			echo '<p>' . esc_html( $ticket['holder_name'] ) . '<br>' . esc_html( $entry['number'] ) . '<br>' . esc_html( $labels[ $entry['status'] ] ) . '</p>';
			if ( 'active' === $entry['status'] ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				echo '<input type="hidden" name="action" value="' . esc_attr( self::DOWNLOAD ) . '">';
				echo '<input type="hidden" name="ticket_id" value="' . esc_attr( (string) $ticket['id'] ) . '">';
				wp_nonce_field( self::DOWNLOAD . '_' . $ticket['id'], '_wpnonce', false );
				echo '<button type="submit" class="woocommerce-button button">' . esc_html__( 'Last ned PDF', 'bjornevatn-il' ) . '</button></form>';
			}
			echo '</article>';
		}
	}
}
