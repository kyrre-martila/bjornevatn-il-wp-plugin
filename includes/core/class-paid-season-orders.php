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
		// Manual completion (for example COD) does not call payment_complete().
		add_action( 'woocommerce_order_status_completed', array( self::class, 'payment_complete' ) );
		add_action( 'woocommerce_order_status_cancelled', array( self::class, 'invalidation_event' ) );
		add_action( 'woocommerce_order_status_refunded', array( self::class, 'invalidation_event' ) );
		add_action( 'woocommerce_order_refunded', array( self::class, 'invalidation_event' ) );
	}

	public static function payment_complete( int $order_id ): void {
		$result = self::fulfill( $order_id );
		if ( is_wp_error( $result ) ) {
			$order = wc_get_order( $order_id );
			if ( $order instanceof WC_Order ) {
				// Private order note only, no holder names or QR credentials.
				$order->add_order_note( __( 'BIL: Billetter kunne ikke utstedes automatisk. Kontroller ordren før ny utstedelse.', 'bjornevatn-il' ) );
			}
		} elseif ( $result ) {
			BIL_WP_Ticket_Email::queue( $order_id );
		}
	}

	private static function error(): WP_Error {
		return new WP_Error( 'bil_paid_order_invalid', __( 'Ordren kan ikke brukes til utstedelse av billetter.', 'bjornevatn-il' ) );
	}

	public static function eligible( WC_Order $order ): bool {
		// COD may enter processing before the merchant has collected payment.
		return ( 'cod' !== $order->get_payment_method() || $order->has_status( 'completed' ) ) &&
			$order->has_status( array( 'processing', 'completed' ) ) && $order->is_paid() && null !== $order->get_date_paid() && ! $order->get_refunds();
	}

	/**
	 * Consume exclusively the persisted order-line snapshot, not current sale dates,
	 * a customer request or product name. Supports repeat calls without duplicate slots.
	 * @return array|WP_Error Entitlement IDs, or an empty array for non-ticket orders.
	 */
	public static function fulfill( int $order_id ) {
		return self::with_order_lock(
			$order_id,
			static function () use ( $order_id ) {
				return self::fulfill_locked( $order_id );
			}
		);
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
				if ( in_array( $item->get_product_id(), array( BIL_WP_Ticket_Sale::season_product_id(), BIL_WP_Ticket_Sale::match_product_id() ), true ) && $item->get_product_id() > 0 ) {
					return self::error();
				}
				continue;
			}
			$snapshot = $item->get_meta( $meta, true, 'edit' );
			if ( ! is_array( $snapshot ) || array_key_exists( 'order_id', $snapshot ) || array_key_exists( 'order_item_id', $snapshot ) ||
				! is_int( $snapshot['quantity'] ?? null ) ||
				(string) $snapshot['quantity'] !== (string) $item->get_quantity() || $item->get_order_id() !== $order_id ) {
				return self::error();
			}
			$snapshot['order_id']      = $order_id;
			$snapshot['order_item_id'] = $item->get_id();
			$line                      = BIL_WP_Issuance::normalize( $snapshot );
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
	public static function with_order_lock( int $order_id, callable $callback ) {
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
	 * Only explicitly allocated and validated refund slots identify individual
	 * holders. Unallocated or inconsistent partial refunds retain the review hold.
	 * @param array $quantities Original purchased quantities by order item ID.
	 * @param array $refunds Normalized refund records, with optional explicit slots.
	 */
	public static function refund_plan( array $quantities, array $refunds ): array {
		$all       = '';
		$totals    = array();
		$states    = array();
		$slots     = array();
		$ambiguous = array();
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
				$selected           = $refund['slots'][ $item_id ] ?? null;
				$original           = $quantities[ $item_id ];
				$previous           = $slots[ $item_id ] ?? array();
				if ( $refund['unallocated'] || ! is_array( $selected ) || ! array_is_list( $selected ) ||
					$quantity < 1 || count( $selected ) !== $quantity || $original < 1 ) {
					$ambiguous[ $item_id ] = true;
					continue;
				}
				$valid = true;
				foreach ( $selected as $slot ) {
					if ( ! is_int( $slot ) || $slot < 1 || $slot > $original || in_array( $slot, $previous, true ) ) {
						$valid = false;
						break;
					}
					$previous[] = $slot;
				}
				if ( ! $valid ) {
					$ambiguous[ $item_id ] = true;
					continue;
				}
				$slots[ $item_id ] = $previous;
			}
		}
		foreach ( $totals as $item_id => $quantity ) {
			$original = $quantities[ $item_id ];
			if ( $original > 0 && $quantity === $original ) {
				$states[ $item_id ] = 'revoked';
			} elseif ( $quantity <= 0 || $quantity > $original || isset( $ambiguous[ $item_id ] ) || count( $slots[ $item_id ] ?? array() ) !== $quantity ) {
				$states[ $item_id ] = 'review';
			}
		}
		return array(
			'all'   => $all,
			'lines' => $states,
			'slots' => $slots,
		);
	}

	/** Compare an allocated refund line against the paid net and per-rate tax amounts. */
	private static function slot_amounts_match( WC_Order_Item_Product $original, WC_Order_Item_Product $refunded, array $slots, int $quantity ): bool {
		if ( ! array_is_list( $slots ) || ! $slots || count( $slots ) !== count( array_unique( $slots, SORT_REGULAR ) ) ) {
			return false;
		}
		$paid_taxes   = $original->get_taxes()['total'];
		$refund_taxes = $refunded->get_taxes()['total'];
		$components   = array( array( $original->get_total(), $refunded->get_total() ) );
		foreach ( array_unique( array_merge( array_keys( $paid_taxes ), array_keys( $refund_taxes ) ) ) as $rate ) {
			$components[] = array( $paid_taxes[ $rate ] ?? 0, $refund_taxes[ $rate ] ?? 0 );
		}
		foreach ( $components as list( $paid, $refund ) ) {
			if ( ! is_numeric( $paid ) || ! is_numeric( $refund ) || (float) $paid < 0 || (float) $refund > 0 ) {
				return false;
			}
			$total    = (int) round( wc_add_number_precision( (float) $paid ) );
			$expected = 0;
			foreach ( $slots as $slot ) {
				if ( ! is_int( $slot ) ) {
					return false;
				}
				$part = BIL_WP_Ticket_Sale::slot_refund_minor( $total, $quantity, $slot );
				if ( null === $part ) {
					return false;
				}
				$expected += $part;
			}
			if ( $expected !== (int) round( wc_add_number_precision( - (float) $refund ) ) ) {
				return false;
			}
		}
		return true;
	}

	/** Shared authoritative WooCommerce refund allocation for issuance and customer downloads. */
	public static function order_refund_plan( WC_Order $order ): array {
		if ( $order->has_status( array( 'cancelled', 'refunded' ) ) ||
			( (float) $order->get_total() > 0 && (float) $order->get_remaining_refund_amount() <= 0 && $order->get_refunds() ) ) {
			return array(
				'all'   => 'revoked',
				'lines' => array(),
				'slots' => array(),
			);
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
			// Only an explicit private allocation on a confirmed gateway refund identifies slots.
			$metadata = $refund->get_refunded_payment() ? $refund->get_meta( BIL_WP_Ticket_Sale::REFUND_SLOT_META, true, 'edit' ) : null;
			$slots    = array();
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
				$selected = is_array( $metadata ) ? ( $metadata[ $item_id ] ?? null ) : null;
				if ( array_key_exists( $item_id, $items ) ) {
					// Duplicate refund lines are not a reliable explicit allocation.
					unset( $slots[ $item_id ] );
				} elseif ( is_array( $selected ) && count( $selected ) === $quantity &&
					$item instanceof WC_Order_Item_Product && $original[ $item_id ] instanceof WC_Order_Item_Product &&
					self::slot_amounts_match( $original[ $item_id ], $item, $selected, $quantities[ $item_id ] ) ) {
					$slots[ $item_id ] = $selected;
				}
				$items[ $item_id ] = ( $items[ $item_id ] ?? 0 ) + $quantity;
				$allocated        += - ( (float) $item->get_total() + (float) $item->get_total_tax() );
			}
			// Amount-only or partially unallocated monetary refunds are ambiguous.
			if ( 0.0 !== (float) wc_add_number_precision( (float) $refund->get_amount() - $allocated ) ) {
				$unallocated = true;
			}
			$refunds[] = array(
				'unallocated' => $unallocated,
				'items'       => $items,
				'slots'       => $slots,
			);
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
				$plan   = self::order_refund_plan( $order );
				$result = BIL_WP_Issuance::invalidate_order( $order_id, $plan['all'], $plan['lines'], $plan['slots'] );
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
}
