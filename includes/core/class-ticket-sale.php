<?php
/** Shared ticket purchase selection rules, independent of cart or page-builder hooks. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Ticket_Sale {
	public const MAX_HOLDERS            = 5;
	public const MAX_HOLDER_NAME_LENGTH = 30;
	public const ORDER_SNAPSHOT_META    = '_bil_ticket_snapshot';
	public const REFUND_SLOT_META       = '_bil_refunded_holder_slots';

	/** Configured product ID is never inferred from its name or SKU. */
	public static function season_product_id(): int {
		$settings = get_option( 'bil_settings', array() );
		$id       = $settings['season_product_id'] ?? 0;
		return is_int( $id ) && $id > 0 ? $id : 0;
	}

	/** Explicit product association; a draft product remains unavailable. */
	public static function match_product_id(): int {
		$settings = get_option( 'bil_settings', array() );
		$id       = $settings['match_product_id'] ?? 0;
		return is_int( $id ) && $id > 0 && $id !== self::season_product_id() ? $id : 0;
	}

	public static function match_snapshot( int $sale_id, int $quantity, $names, ?int $now = null ): ?array {
		$holders = self::normalize_holders( $quantity, $names );
		$match   = BIL_WP_Match_Sales::active_match( $sale_id, $now );
		if ( null === $holders || null === $match ) {
			return null;
		}
		return array(
			'ticket_type' => 'match',
			'quantity'    => $quantity,
			'holders'     => $holders,
			'match_id'    => $match,
			'season_year' => null,
			'valid_until' => null,
		);
	}

	/** Require an existing simple WooCommerce product when choosing a product. */
	public static function is_season_product_candidate( int $id ): bool {
		if ( $id <= 0 || ! function_exists( 'wc_get_product' ) || BIL_WP_Rental::is_rental_product( $id ) ) {
			return false;
		}
		$product = wc_get_product( $id );
		return $product instanceof WC_Product && $product->is_type( 'simple' ) && in_array( $product->get_status(), array( 'publish', 'draft', 'private', 'pending' ), true );
	}

	/** A single selector state for future classic/Store API/builder consumers. */
	public static function season_selection( ?string $date = null ): array {
		$years = BIL_WP_Seasons::available_years( $date );
		return array(
			'years'        => $years,
			'default_year' => $years ? max( $years ) : null,
			'show_picker'  => count( $years ) > 1,
			'in_window'    => ! empty( $years ),
		);
	}

	/** Validate one to five names for the exact selected quantity. */
	public static function normalize_holders( int $quantity, $names ): ?array {
		if ( $quantity < 1 || $quantity > self::MAX_HOLDERS || ! is_array( $names ) || ! array_is_list( $names ) || count( $names ) !== $quantity ) {
			return null;
		}
		foreach ( $names as $index => $name ) {
			if ( ! is_string( $name ) || strlen( $name ) > 4 * self::MAX_HOLDER_NAME_LENGTH ) {
				return null;
			}
			$name = sanitize_text_field( $name );
			if ( '' === $name || mb_strlen( $name, 'UTF-8' ) > self::MAX_HOLDER_NAME_LENGTH ) {
				return null;
			}
			$names[ $index ] = $name;
		}
		return $names;
	}

	/**
	 * Take only server-validated selection data; return an order-line snapshot fragment.
	 * Does not establish product purchasability, payment or order-wide limits.
	 * Adapters must check these independently before order creation.
	 */
	public static function season_snapshot( int $year, int $quantity, $names, ?string $date = null ): ?array {
		$holders = self::normalize_holders( $quantity, $names );
		if ( null === $holders ) {
			return null;
		}
		foreach ( BIL_WP_Seasons::available( $date ) as $season ) {
			if ( $year === (int) $season['year'] ) {
				return array(
					'ticket_type' => 'season',
					'quantity'    => $quantity,
					'holders'     => $holders,
					'match_id'    => null,
					'season_year' => $year,
					'valid_until' => $season['valid_until'],
				);
			}
		}
		return null;
	}

	/**
	 * Deterministically apportion an already-paid line component in minor currency
	 * units (net or each tax rate separately). Lowest slots receive remainder units.
	 * Never use the current product price, and never round each slot independently.
	 */
	public static function slot_refund_minor( int $total, int $quantity, int $slot ): ?int {
		if ( $total < 0 || $quantity < 1 || $quantity > self::MAX_HOLDERS || $slot < 1 || $slot > $quantity ) {
			return null;
		}
		return intdiv( $total, $quantity ) + ( $slot <= $total % $quantity ? 1 : 0 );
	}

	/** Split the net and every tax rate separately, preserving the paid line total. */
	public static function slot_refund_components( int $net, array $taxes, int $quantity, int $slot ): ?array {
		$part = self::slot_refund_minor( $net, $quantity, $slot );
		if ( null === $part ) {
			return null;
		}
		$total = $part;
		$split = array();
		foreach ( $taxes as $rate => $tax ) {
			if ( ! is_int( $tax ) ) {
				return null;
			}
			$value = self::slot_refund_minor( $tax, $quantity, $slot );
			if ( null === $value || $value > PHP_INT_MAX - $total ) {
				return null;
			}
			$split[ $rate ] = $value;
			$total         += $value;
		}
		return array(
			'net'   => $part,
			'taxes' => $split,
			'total' => $total,
		);
	}

	/**
	 * The caller must resolve the first eligible match from the dedicated ticketed
	 * match post type. Null means that the authoritative query found no match,
	 * never that the source was unavailable. The cutoff is an exclusive UTC instant.
	 */
	public static function season_refund_deadline( int $paid_at, ?int $first_ticketed_kickoff ): ?int {
		if ( $paid_at <= 0 || ( null !== $first_ticketed_kickoff && $first_ticketed_kickoff < $paid_at ) ) {
			return null;
		}
		$deadline = $paid_at + 10 * DAY_IN_SECONDS;
		return null === $first_ticketed_kickoff ? $deadline : min( $deadline, $first_ticketed_kickoff );
	}

	/** Resolve the calendar for the purchased season, distinguishing failure from no match. */
	public static function purchased_season_refund_deadline( int $paid_at, int $season_year, string $valid_until ) {
		$first = BIL_WP_Match_Sales::first_refund_kickoff( $paid_at, $season_year, $valid_until );
		if ( is_wp_error( $first ) ) {
			return $first;
		}
		return self::season_refund_deadline( $paid_at, $first ) ?? new WP_Error( 'bil_refund_deadline_invalid', __( 'Ugyldig refusjonsfrist.', 'bjornevatn-il' ) );
	}

	public static function season_refund_allowed( int $paid_at, ?int $first_ticketed_kickoff, int $now ): bool {
		$deadline = self::season_refund_deadline( $paid_at, $first_ticketed_kickoff );
		return null !== $deadline && $now >= $paid_at && $now < $deadline;
	}
}
