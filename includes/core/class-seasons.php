<?php
/** Authoritative season sale windows, independent of WooCommerce and templates. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Seasons {
	/** Annual sale boundaries; empty means that sale is not configured. */
	public static function normalize( $date ): ?string {
		if ( ! is_string( $date ) || ( '' !== $date && ! self::valid_date( $date ) ) ) {
			return null;
		}
		return $date;
	}

	private static function valid_date( string $date ): bool {
		return preg_match( '/^([2-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $date, $parts )
			&& checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}

	public static function available( ?string $date = null ): array {
		$date = $date ?? current_datetime()->format( 'Y-m-d' );
		if ( ! self::valid_date( $date ) ) {
			return array();
		}
		$settings   = get_option( 'bil_settings', array() );
		$year       = (int) substr( $date, 0, 4 );
		$available  = array();
		$boundaries = array(
			'season_sale_end'        => $year,
			'next_season_sale_start' => $year + 1,
		);
		foreach ( $boundaries as $key => $season ) {
			$boundary = self::normalize( $settings[ $key ] ?? '' );
			if ( empty( $boundary ) ) {
				continue;
			}
			// Repeat the selected month/day each calendar year.
			$day   = substr( $boundary, 5 );
			$today = substr( $date, 5 );
			if ( ( 'season_sale_end' === $key && $today <= $day ) || ( 'next_season_sale_start' === $key && $today >= $day ) ) {
				$available[] = array(
					'year'        => (string) $season,
					'valid_until' => $season . '-12-31',
				);
			}
		}
		return $available;
	}

	public static function available_years( ?string $date = null ): array {
		return array_map( static fn ( array $season ): int => (int) $season['year'], self::available( $date ) );
	}
}
