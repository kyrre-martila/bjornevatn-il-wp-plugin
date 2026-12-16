<?php
/** Authoritative season sale windows, independent of WooCommerce and templates. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Seasons {
	/** Accept up to two configured seasons; blank rows are unused. */
	public static function normalize( $rows ): ?array {
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 2 ) {
			return null;
		}
		$seasons = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || count( $row ) !== 4 ) {
				return null;
			}
			foreach ( array( 'year', 'sale_start', 'sale_end', 'valid_until' ) as $key ) {
				if ( ! isset( $row[ $key ] ) || ! is_string( $row[ $key ] ) ) {
					return null;
				}
			}
			if ( '' === $row['year'] && '' === $row['sale_start'] && '' === $row['sale_end'] && '' === $row['valid_until'] ) {
				continue;
			}
			if ( ! preg_match( '/^[2-9][0-9]{3}$/D', $row['year'] ) || isset( $seasons[ $row['year'] ] ) ) {
				return null;
			}
			if ( ! self::valid_date( $row['sale_start'] ) || ! self::valid_date( $row['sale_end'] ) || ! self::valid_date( $row['valid_until'] )
				|| $row['sale_start'] > $row['sale_end'] || $row['sale_end'] > $row['valid_until'] ) {
				return null;
			}
			$seasons[ $row['year'] ] = array(
				'year'        => $row['year'],
				'sale_start'  => $row['sale_start'],
				'sale_end'    => $row['sale_end'],
				'valid_until' => $row['valid_until'],
			);
		}
		ksort( $seasons, SORT_NUMERIC );
		return array_values( $seasons );
	}

	private static function valid_date( string $date ): bool {
		if ( ! preg_match( '/^([2-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $date, $parts ) ) {
			return false;
		}
		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}

	public static function configured(): array {
		$settings = get_option( 'bil_settings', array() );
		return self::normalize( $settings['seasons'] ?? array() ) ?? array();
	}

	/** Inclusive local calendar dates, with no automatic rollover at New Year. */
	public static function available( ?string $date = null ): array {
		$date = $date ?? current_datetime()->format( 'Y-m-d' );
		if ( ! self::valid_date( $date ) ) {
			return array();
		}
		$available = array();
		foreach ( self::configured() as $season ) {
			if ( $season['sale_start'] <= $date && $date <= $season['sale_end'] ) {
				$available[] = $season;
			}
		}
		return $available;
	}

	public static function available_years( ?string $date = null ): array {
		return array_map( static fn ( array $season ): int => (int) $season['year'], self::available( $date ) );
	}
}
