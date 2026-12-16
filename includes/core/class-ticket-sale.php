<?php
/** Shared ticket purchase selection rules, independent of cart or page-builder hooks. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Ticket_Sale {
	public const MAX_HOLDERS = 5;
	public const MAX_HOLDER_NAME_LENGTH = 30;
	public const ORDER_SNAPSHOT_META = '_bil_ticket_snapshot';

	/** Configured product ID is never inferred from its name or SKU. */
	public static function season_product_id(): int {
		$settings = get_option( 'bil_settings', array() );
		$id       = $settings['season_product_id'] ?? 0;
		return is_int( $id ) && $id > 0 ? $id : 0;
	}

	/** Require an existing simple WooCommerce product when choosing a product. */
	public static function is_season_product_candidate( int $id ): bool {
		if ( $id <= 0 || ! function_exists( 'wc_get_product' ) ) {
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
	 * Ordinary voluntary refund cutoff: ten 24-hour days after payment, or the
	 * first ticketed match covered by this season starting at/after payment.
	 * All comparisons use real Unix timestamps, with season dates in site timezone.
	 */
	public static function season_refund_deadline( int $paid_at, int $year, string $valid_until ): ?int {
		if ( $paid_at <= 0 || $year < 2000 || $year > 9999 || ! post_type_exists( 'bil_match' ) ) {
			return null;
		}
		$expiry = DateTimeImmutable::createFromFormat( '!Y-m-d', $valid_until, wp_timezone() );
		if ( ! $expiry || $expiry->format( 'Y-m-d' ) !== $valid_until ) {
			return null;
		}
		$start    = new DateTimeImmutable( $year . '-01-01 00:00:00', wp_timezone() );
		$end      = new DateTimeImmutable( $year . '-12-31 23:59:59', wp_timezone() );
		$deadline = $paid_at + 10 * DAY_IN_SECONDS;
		$from     = max( $paid_at, $start->getTimestamp() );
		$until    = min( $deadline, $end->getTimestamp(), $expiry->setTime( 23, 59, 59 )->getTimestamp() );
		$kickoff  = BIL_WP_Football::first_ticketed_kickoff( $from, $until );
		return null === $kickoff ? $deadline : min( $deadline, $kickoff );
	}

	public static function season_refund_allowed( int $paid_at, int $year, string $valid_until, int $now ): bool {
		$deadline = self::season_refund_deadline( $paid_at, $year, $valid_until );
		return null !== $deadline && $now >= $paid_at && $now < $deadline;
	}
}
