<?php
/** Season ticket sale policy and immutable order item data. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Season_Tickets {
	public const HOLDERS_META = '_bil_ticket_holders';
	public const SEASON_META  = '_bil_ticket_season';

	/** A configured deadline is inclusive in the WordPress site timezone. */
	public static function sale_open( array $settings, DateTimeImmutable $now ): bool {
		$deadline = $settings['season_ticket_deadline'] ?? '';
		if ( empty( $settings['season_ticket_enabled'] ) || empty( $settings['season_ticket_product'] ) || ! is_string( $deadline ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $deadline ) ) {
			return false;
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $deadline, $now->getTimezone() );
		return false !== $date && $date->format( 'Y-m-d' ) === $deadline && $now < $date->modify( '+1 day' );
	}

	/** Validate one nonempty holder name for every purchased ticket. */
	public static function validate_holders( array $holders, int $quantity ): array|WP_Error {
		if ( $quantity < 1 || count( $holders ) !== $quantity ) {
			return new WP_Error( 'bil_ticket_quantity', __( 'Oppgi ett navn per sesongkort.', 'bjornevatn-il' ) );
		}
		$names = array();
		foreach ( $holders as $holder ) {
			if ( ! is_string( $holder ) ) {
				return new WP_Error( 'bil_ticket_holder', __( 'Ugyldig navn på kortinnehaver.', 'bjornevatn-il' ) );
			}
			$name = trim( sanitize_text_field( $holder ) );
			if ( '' === $name || strlen( $name ) > 200 ) {
				return new WP_Error( 'bil_ticket_holder', __( 'Oppgi et gyldig navn på kortinnehaver.', 'bjornevatn-il' ) );
			}
			$names[] = $name;
		}
		return $names;
	}
}
