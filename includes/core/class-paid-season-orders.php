<?php
/** WooCommerce paid-order adapter. Deliberately not registered by the bootstrap. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Paid_Season_Orders {
	public static function register(): void {
		add_action( 'woocommerce_payment_complete', array( self::class, 'payment_complete' ) );
		// WooCommerce emits these on a repeated payment_complete call for paid orders.
		add_action( 'woocommerce_payment_complete_order_status_processing', array( self::class, 'payment_complete' ) );
		add_action( 'woocommerce_payment_complete_order_status_completed', array( self::class, 'payment_complete' ) );
		add_action( 'woocommerce_order_status_cancelled', array( self::class, 'invalidation_event' ) );
		add_action( 'woocommerce_order_status_refunded', array( self::class, 'invalidation_event' ) );
		add_action( 'woocommerce_order_refunded', array( self::class, 'invalidation_event' ) );
		add_action( 'woocommerce_create_refund', array( self::class, 'guard_refund' ), 10, 2 );
	}

	public static function payment_complete( int $order_id ): void {
		$result = self::fulfill( $order_id );
		if ( is_wp_error( $result ) ) {
			$order = wc_get_order( $order_id );
			if ( $order instanceof WC_Order ) {
				// Private order note only, no holder names or QR credentials.
				$order->add_order_note( __( 'BIL: Sesongkort kunne ikke utstedes automatisk. Kontroller ordren før ny utstedelse.', 'bjornevatn-il' ) );
			}
		}
	}

	private static function error(): WP_Error {
		return new WP_Error( 'bil_paid_order_invalid', __( 'Ordren kan ikke brukes til utstedelse av sesongkort.', 'bjornevatn-il' ) );
	}

	private static function eligible( WC_Order $order ): bool {
		return $order->has_status( array( 'processing', 'completed' ) ) && $order->is_paid() && null !== $order->get_date_paid() && ! $order->get_refunds();
	}

	/**
	 * Consume exclusively the persisted order-line snapshot, not current sale dates,
	 * a customer request or product name. Supports repeat calls without duplicate slots.
	 * @return array|WP_Error Entitlement IDs, or an empty array for non-ticket orders.
	 */
	public static function fulfill( int $order_id ) {
		return self::with_order_lock( $order_id, static function () use ( $order_id ) {
			return self::fulfill_locked( $order_id );
		} );
	}

	private static function fulfill_locked( int $order_id ) {
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return self::error();
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return self::error();
		}
		$lines = array();
		$total = 0;
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$meta = BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META;
			if ( ! $item->meta_exists( $meta ) ) {
				// A configured ticket product must never be fulfilled without its snapshot.
				if ( $item->get_product_id() === BIL_WP_Ticket_Sale::season_product_id() && $item->get_product_id() > 0 ) {
					return self::error();
				}
				continue;
			}
			$snapshot = $item->get_meta( $meta, true, 'edit' );
			if ( ! is_array( $snapshot ) || array_key_exists( 'order_id', $snapshot ) || array_key_exists( 'order_item_id', $snapshot ) ||
				'season' !== ( $snapshot['ticket_type'] ?? null ) || ! is_int( $snapshot['quantity'] ?? null ) ||
				(string) $snapshot['quantity'] !== (string) $item->get_quantity() || $item->get_order_id() !== $order_id ) {
				return self::error();
			}
			$snapshot['order_id']      = $order_id;
			$snapshot['order_item_id'] = $item->get_id();
			$line = BIL_WP_Issuance::normalize( $snapshot );
			if ( null === $line ) {
				return self::error();
			}
			$total  += $line['quantity'];
			$lines[] = $line;
		}
		if ( ! $lines ) {
			return array();
		}
		if ( $total > BIL_WP_Ticket_Sale::MAX_HOLDERS || ! self::eligible( $order ) ) {
			return self::error();
		}
		$ids = array();
		foreach ( $lines as $line ) {
			$reserved = BIL_WP_Issuance::reserve( $line );
			if ( is_wp_error( $reserved ) ) {
				return $reserved;
			}
			$ids = array_merge( $ids, $reserved );
		}
		// A later payment retry can finish a partially reserved order. Never expose
		// any of its pending cards before the complete set has been activated.
		$fresh_order = wc_get_order( $order_id );
		if ( ! $fresh_order instanceof WC_Order || ! self::eligible( $fresh_order ) || ! BIL_WP_Issuance::activate_order( $order_id, $ids ) ) {
			return self::error();
		}
		return $ids;
	}

	/** Serialize our payment/refund consumers for the same order across requests. */
	private static function with_order_lock( int $order_id, callable $callback ) {
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return self::error();
		}
		global $wpdb;
		$lock = 'bil_order_' . substr( hash( 'sha256', DB_NAME . ':' . $wpdb->prefix . ':' . $order_id ), 0, 48 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 5 ) ) ) {
			return self::error();
		}
		try {
			return $callback();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Refunds carry item quantities, not holder-slot identities. Fully refunded
	 * lines can be revoked; partial/amount-only refunds must not pick arbitrary names.
	 * @param array $quantities Original purchased quantity keyed by order item ID.
	 * @param array $refunds Normalized refund records: unallocated flag and item quantities.
	 */
	public static function refund_plan( array $quantities, array $refunds ): array {
		$all     = '';
		$totals  = array();
		$states  = array();
		foreach ( $refunds as $refund ) {
			if ( $refund['unallocated'] ) {
				$all = 'review';
			}
			foreach ( $refund['items'] as $item_id => $quantity ) {
				if ( ! array_key_exists( $item_id, $quantities ) ) {
					$all = 'review';
					continue;
				}
				$totals[ $item_id ] = ( $totals[ $item_id ] ?? 0 ) + $quantity;
			}
		}
		foreach ( $totals as $item_id => $quantity ) {
			$original           = $quantities[ $item_id ];
			$states[ $item_id ] = $original > 0 && $quantity === $original ? 'revoked' : 'review';
		}
		return array( 'all' => $all, 'lines' => $states );
	}

	private static function order_refund_plan( WC_Order $order ): array {
		if ( $order->has_status( array( 'cancelled', 'refunded' ) ) ||
			( (float) $order->get_total() > 0 && (float) $order->get_remaining_refund_amount() <= 0 && $order->get_refunds() ) ) {
			return array( 'all' => 'revoked', 'lines' => array() );
		}
		$quantities = array();
		$original   = $order->get_items( array( 'line_item', 'shipping', 'fee' ) );
		foreach ( $original as $item_id => $item ) {
			$quantity = 0;
			if ( $item instanceof WC_Order_Item_Product ) {
				$snapshot = $item->get_meta( BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META, true, 'edit' );
				// For tickets use the original immutable holder count, not an edited order quantity.
				$quantity = is_array( $snapshot ) && is_int( $snapshot['quantity'] ?? null ) ? $snapshot['quantity'] : 0;
			}
			$quantities[ $item_id ] = $quantity;
		}
		$refunds = array();
		foreach ( $order->get_refunds() as $refund ) {
			$items       = array();
			$allocated   = 0;
			$unallocated = false;
			foreach ( $refund->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
				$item_id = absint( $item->get_meta( '_refunded_item_id', true, 'edit' ) );
				if ( ! $item_id || ! array_key_exists( $item_id, $original ) ) {
					$unallocated = true;
					continue;
				}
				$quantity = 0;
				if ( $item instanceof WC_Order_Item_Product ) {
					$raw = $item->get_quantity();
					if ( ! preg_match( '/^-?[0-9]+$/D', (string) $raw ) || $raw > 0 ) {
						$unallocated = true;
					} else {
						$quantity = absint( $raw );
					}
				}
				$items[ $item_id ] = ( $items[ $item_id ] ?? 0 ) + $quantity;
				$allocated += - ( (float) $item->get_total() + (float) $item->get_total_tax() );
			}
			// Amount-only or partially unallocated monetary refunds are ambiguous.
			if ( 0.0 !== (float) wc_add_number_precision( (float) $refund->get_amount() - $allocated ) ) {
				$unallocated = true;
			}
			$refunds[] = array( 'unallocated' => $unallocated, 'items' => $items );
		}
		return self::refund_plan( $quantities, $refunds );
	}

	public static function invalidation_event( int $order_id ): void {
		$result = self::with_order_lock(
			$order_id,
			static function () use ( $order_id ) {
				$order = wc_get_order( $order_id );
				if ( ! $order instanceof WC_Order ) {
					return self::error();
				}
				$plan = self::order_refund_plan( $order );
				$result = BIL_WP_Issuance::invalidate_order( $order_id, $plan['all'], $plan['lines'] );
				if ( ! is_wp_error( $result ) && ( $result['review'] || $result['revoked'] ) ) {
					// Private order history attributes the change to the WooCommerce lifecycle event.
					/* translators: 1: number of revoked cards, 2: number of cards awaiting holder allocation. */
					$order->add_order_note( sprintf( __( 'BIL: Kansellering/refusjon: %1$d kort ugyldiggjort, %2$d kort midlertidig sperret i påvente av avklaring.', 'bjornevatn-il' ), $result['revoked'], $result['review'] ) );
				}
				return $result;
			}
		);
		if ( is_wp_error( $result ) ) {
			$order = wc_get_order( $order_id );
			if ( $order instanceof WC_Order ) {
				$order->add_order_note( __( 'BIL: Billettstatus kunne ikke oppdateres etter kansellering/refusjon. Ordren må kontrolleres.', 'bjornevatn-il' ) );
			}
		}
	}

	/**
	 * Ordinary WooCommerce refunds must pass policy before gateway payment refund.
	 * Direct gateway refunds already made still need lifecycle invalidation, never
	 * an attempt to undo a completed financial transaction.
	 * An authorized exception workflow is required before enabling this adapter.
	 */
	public static function guard_refund( WC_Order_Refund $refund, array $args ): void {
		$order = wc_get_order( $refund->get_parent_id() );
		if ( ! $order instanceof WC_Order ) {
			throw new Exception( __( 'Ordren kunne ikke kontrolleres før refusjon.', 'bjornevatn-il' ) );
		}
		$tickets = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$snapshot = $item->get_meta( BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META, true, 'edit' );
			if ( 'season' === ( is_array( $snapshot ) ? ( $snapshot['ticket_type'] ?? null ) : null ) ||
				( $item->get_product_id() > 0 && $item->get_product_id() === BIL_WP_Ticket_Sale::season_product_id() ) ) {
				$tickets[ $item->get_id() ] = $snapshot;
			}
		}
		if ( ! $tickets ) {
			return;
		}
		$affected    = array();
		$allocated   = 0;
		$unallocated = false;
		foreach ( $refund->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
			$item_id = absint( $item->get_meta( '_refunded_item_id', true, 'edit' ) );
			if ( ! $item_id ) {
				$unallocated = true;
			}
			if ( array_key_exists( $item_id, $tickets ) ) {
				$affected[ $item_id ] = $tickets[ $item_id ];
			}
			$allocated += - ( (float) $item->get_total() + (float) $item->get_total_tax() );
		}
		if ( $unallocated || 0.0 !== (float) wc_add_number_precision( (float) $refund->get_amount() - $allocated ) ) {
			$affected = $tickets;
		}
		if ( ! $affected ) {
			return; // Refund explicitly allocated to other products.
		}
		$paid = $order->get_date_paid( 'edit' );
		$now  = time();
		foreach ( $affected as $snapshot ) {
			if ( ! $paid || ! is_array( $snapshot ) || ! is_int( $snapshot['season_year'] ?? null ) || ! is_string( $snapshot['valid_until'] ?? null ) ||
				! BIL_WP_Ticket_Sale::season_refund_allowed( $paid->getTimestamp(), $snapshot['season_year'], $snapshot['valid_until'], $now ) ) {
				throw new Exception( __( 'Refusjonsfristen for sesongkortet er utløpt eller kan ikke kontrolleres. Fristen er ti dager etter kjøpet, senest ved første billettkamp etter kjøpet.', 'bjornevatn-il' ) );
			}
		}
	}
}
