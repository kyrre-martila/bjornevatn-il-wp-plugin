<?php
/** Native team and fixture model. No network import or automatic publication. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Football {
	public static function fields(): array {
		return array(
			'bil_team' => array(
				'level' => array( 'Nivå', 'string', true, array( 'senior', 'youth', 'children' ) ),
				'code' => array( 'Lagkode (J13, G7, senior-men-a, senior-men-b, senior-women-a)', 'string', true ),
				'hero' => array( 'Hero-bilde (medie-ID)', 'integer', true ),
				'training' => array( 'Treningstider og sted', 'string', true ),
				'contacts' => array( 'Trenere og lagledere (internt)', 'string', false ),
				'spond' => array( 'Spond-kode og lenke (internt)', 'string', false ),
			),
			'bil_match' => array(
				'home' => array( 'Hjemmelag', 'string', true ),
				'away' => array( 'Bortelag', 'string', true ),
				'start' => array( 'Kampstart (Unix-tid i sekunder)', 'integer', true ),
				'end' => array( 'Kampslutt (Unix-tid i sekunder)', 'integer', true ),
				'competition' => array( 'Turnering', 'string', true ),
				'season' => array( 'Sesong', 'string', true ),
				'round' => array( 'Runde', 'string', true ),
				'venue' => array( 'Bane', 'string', true ),
				'status' => array( 'Kampstatus', 'string', true, array( 'scheduled', 'finished', 'postponed', 'cancelled' ) ),
				'home_score' => array( 'Hjemmemål', 'integer', true ),
				'away_score' => array( 'Bortemål', 'integer', true ),
				'hero' => array( 'Hero-bilde (medie-ID)', 'integer', true ),
				'external_id' => array( 'Ekstern kampidentitet', 'string', false ),
				'source' => array( 'Importkilde', 'string', false ),
			),
		);
	}

	public static function register(): void {
		foreach ( self::fields() as $type => $fields ) {
			$team = 'bil_team' === $type;
			register_post_type( $type, array(
				'labels' => array( 'name' => $team ? 'Lag' : 'Kamper', 'singular_name' => $team ? 'Lag' : 'Kamp' ),
				'public' => true, 'show_in_rest' => true, 'has_archive' => false,
				'rewrite' => array( 'slug' => $team ? 'lag' : 'kamp' ),
				'supports' => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
				'capabilities' => BIL_WP_Capabilities::editorial( $team ? 'team' : 'match', $team ? 'teams' : 'matches' ),
				'map_meta_cap' => true,
			) );
			foreach ( $fields as $name => $field ) {
				$args = array(
					'type' => $field[1], 'single' => true, 'show_in_rest' => $field[2],
					'auth_callback' => static fn( $allowed, $key, $id ) => BIL_WP_Capabilities::can_edit( (int) $id, $type ),
					'sanitize_callback' => static function ( $value ) use ( $field ) {
						if ( isset( $field[3] ) ) {
							return in_array( $value, $field[3], true ) ? $value : '';
						}
						return 'integer' === $field[1] ? max( 0, (int) $value ) : sanitize_textarea_field( $value );
					},
				);
				if ( $field[2] && isset( $field[3] ) ) {
					$args['show_in_rest'] = array( 'schema' => array( 'enum' => $field[3] ) );
				}
				register_post_meta( $type, $type . '_' . $name, $args );
			}
		}
		add_action( 'add_meta_boxes', array( self::class, 'boxes' ) );
		add_action( 'save_post', array( self::class, 'save' ), 10, 2 );
	}

	public static function boxes(): void {
		foreach ( self::fields() as $type => $fields ) {
			add_meta_box( 'bil_football', 'Fotballdata', array( self::class, 'render' ), $type, 'normal', 'high' );
		}
	}

	public static function render( WP_Post $post ): void {
		wp_nonce_field( 'bil_football_save', 'bil_football_nonce' );
		foreach ( self::fields()[ $post->post_type ] as $name => $field ) {
			$key = $post->post_type . '_' . $name;
			$value = get_post_meta( $post->ID, $key, true );
			echo '<p><label for="' . esc_attr( $key ) . '">' . esc_html( $field[0] ) . '</label><br>';
			if ( isset( $field[3] ) ) {
				echo '<select id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '"><option value="">—</option>';
				foreach ( $field[3] as $option ) {
					echo '<option value="' . esc_attr( $option ) . '"' . selected( $value, $option, false ) . '>' . esc_html( $option ) . '</option>';
				}
				echo '</select>';
			} elseif ( in_array( $name, array( 'start', 'end' ), true ) ) {
				echo '<input type="datetime-local" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ? wp_date( 'Y-m-d\TH:i', (int) $value ) : '' ) . '">';
			} elseif ( 'integer' === $field[1] ) {
				echo '<input type="number" min="0" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
			} else {
				echo '<textarea class="widefat" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '">' . esc_textarea( $value ) . '</textarea>';
			}
			echo '</p>';
		}
	}

	public static function save( int $id, WP_Post $post ): void {
		$fields = self::fields()[ $post->post_type ] ?? null;
		if ( ! $fields || ! BIL_WP_Installer::ready() || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ! BIL_WP_Capabilities::can_edit( $id, $post->post_type ) || ! isset( $_POST['bil_football_nonce'] ) || ! is_string( $_POST['bil_football_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bil_football_nonce'] ) ), 'bil_football_save' ) ) {
			return;
		}
		foreach ( $fields as $name => $field ) {
			$key = $post->post_type . '_' . $name;
			if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
				continue;
			}
			$value = trim( wp_unslash( $_POST[ $key ] ) );
			if ( '' === $value ) {
				delete_post_meta( $id, $key );
				continue;
			}
			if ( in_array( $name, array( 'start', 'end' ), true ) ) {
				$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, wp_timezone() );
				if ( ! $date || $date->format( 'Y-m-d\TH:i' ) !== $value ) {
					continue;
				}
				$value = $date->getTimestamp();
			} elseif ( 'integer' === $field[1] && false === filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) ) ) {
				continue;
			} elseif ( isset( $field[3] ) && ! in_array( $value, $field[3], true ) ) {
				continue;
			}
			update_post_meta( $id, $key, $value );
		}
	}

	/** Only recognize explicitly local names; numbered youth squads share one code. */
	public static function team_code( string $name ): string {
		$name = trim( $name );
		if ( preg_match( '/^Bjørnevatn(?:\s+IL)?\s+([GJ]\d{1,2})(?:[\s-]+\d+)?$/iu', $name, $m ) ) {
			return strtoupper( $m[1] );
		}
		if ( preg_match( '/^Bjørnevatn(?:\s+IL)?\s+(Menn|Kvinner)\s+Senior\s+([AB])$/iu', $name, $m ) ) {
			return 'senior-' . ( 'menn' === strtolower( $m[1] ) ? 'men' : 'women' ) . '-' . strtolower( $m[2] );
		}
		return '';
	}

	public static function next_senior_match(): ?WP_Post {
		$teams = get_posts( array( 'post_type' => 'bil_team', 'post_status' => 'publish', 'numberposts' => -1, 'meta_key' => 'bil_team_level', 'meta_value' => 'senior' ) );
		$codes = array_filter( array_map( static fn( $team ) => get_post_meta( $team->ID, 'bil_team_code', true ), $teams ) );
		$matches = get_posts( array(
			'post_type' => 'bil_match', 'post_status' => 'publish', 'numberposts' => -1,
			'meta_key' => 'bil_match_start', 'orderby' => array( 'meta_value_num' => 'ASC', 'ID' => 'ASC' ),
			'meta_query' => array(
				array( 'key' => 'bil_match_start', 'value' => time(), 'compare' => '>', 'type' => 'NUMERIC' ),
				array( 'key' => 'bil_match_status', 'value' => 'scheduled' ),
			),
		) );
		foreach ( $matches as $match ) {
			foreach ( array( 'home', 'away' ) as $side ) {
				$code = self::team_code( get_post_meta( $match->ID, 'bil_match_' . $side, true ) );
				if ( '' !== $code && in_array( $code, $codes, true ) ) {
					return $match;
				}
			}
		}
		return null;
	}
}
