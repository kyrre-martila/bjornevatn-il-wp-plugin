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
}
