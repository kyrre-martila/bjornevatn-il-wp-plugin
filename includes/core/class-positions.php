<?php
/** Club positions are independent of WordPress access roles. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Positions {
	public const TAXONOMY = 'bil_position';

	public static function register(): void {
		register_taxonomy(
			self::TAXONOMY,
			'user',
			array(
				'label'                 => 'Verv',
				'hierarchical'          => true,
				'public'                => false,
				'show_ui'               => true,
				'show_in_rest'          => false,
				'show_in_nav_menus'     => false,
				'rewrite'               => false,
				'query_var'             => false,
				'update_count_callback' => '_update_generic_term_count',
				'capabilities'          => array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), 'manage_options' ),
			)
		);
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
		add_action( 'show_user_profile', array( self::class, 'profile' ) );
		add_action( 'edit_user_profile', array( self::class, 'profile' ) );
		add_action( 'personal_options_update', array( self::class, 'save_profile' ) );
		add_action( 'edit_user_profile_update', array( self::class, 'save_profile' ) );
		add_action( 'delete_user', array( self::class, 'remove_user' ) );
	}

	public static function menu(): void {
		add_submenu_page( 'bil', 'Verv', 'Verv', 'manage_options', 'edit-tags.php?taxonomy=' . self::TAXONOMY );
	}

	public static function profile( WP_User $user ): void {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$terms = get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false ) );
		$ids   = wp_get_object_terms( $user->ID, self::TAXONOMY, array( 'fields' => 'ids' ) );
		if ( is_wp_error( $terms ) || is_wp_error( $ids ) ) {
			return;
		}
		wp_nonce_field( 'bil_positions_save_' . $user->ID, 'bil_positions_nonce' );
		echo '<h2>Klubbverv</h2><fieldset>';
		foreach ( $terms as $term ) {
			echo '<label style="display:block"><input type="checkbox" name="bil_positions[]" value="' . esc_attr( $term->term_id ) . '"' . checked( in_array( $term->term_id, $ids, true ), true, false ) . '> ' . esc_html( $term->name ) . '</label>';
		}
		echo '</fieldset>';
	}

	public static function save_profile( int $id ): void {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_user', $id ) || ! isset( $_POST['bil_positions_nonce'] ) || ! is_string( $_POST['bil_positions_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bil_positions_nonce'] ) ), 'bil_positions_save_' . $id ) ) {
			return;
		}
		$raw = wp_unslash( $_POST['bil_positions'] ?? array() );
		if ( ! is_array( $raw ) ) {
			return;
		}
		$ids = array();
		foreach ( $raw as $value ) {
			if ( ! is_string( $value ) || ! ctype_digit( $value ) || ! term_exists( (int) $value, self::TAXONOMY ) ) {
				return;
			}
			$ids[] = (int) $value;
		}
		wp_set_object_terms( $id, $ids, self::TAXONOMY );
	}

	public static function remove_user( int $id ): void {
		wp_delete_object_term_relationships( $id, self::TAXONOMY );
	}
}
