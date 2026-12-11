<?php
/** Native sponsor editorial data. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Sponsors {
	public static function install_defaults(): void {
		self::register();
		foreach ( array( 'generalsponsor' => 'Generalsponsor', 'hovedsponsor' => 'Hovedsponsor', 'sponsor' => 'Sponsor' ) as $slug => $name ) {
			if ( ! term_exists( $slug, 'bil_sponsor_level' ) ) {
				$result = wp_insert_term( $name, 'bil_sponsor_level', array( 'slug' => $slug ) );
				if ( is_wp_error( $result ) ) {
					throw new RuntimeException( 'sponsor_level_install_failed' );
				}
			}
		}
	}

	public static function register(): void {
		register_post_type(
			'bil_sponsor',
			array(
				'labels'             => array(
					'name'          => 'Sponsorer',
					'singular_name' => 'Sponsor',
					'add_new_item'  => 'Legg til sponsor',
				),
				'public'             => true,
				'publicly_queryable' => false,
				'show_in_rest'       => true,
				'has_archive'        => false,
				'rewrite'            => false,
				'supports'           => array( 'title', 'editor', 'thumbnail', 'custom-fields', 'page-attributes' ),
			)
		);
		register_taxonomy(
			'bil_sponsor_level',
			'bil_sponsor',
			array(
				'label'             => 'Sponsornivå',
				'public'            => true,
				'publicly_queryable' => false,
				'show_in_rest'      => true,
				'hierarchical'      => true,
				'rewrite'           => false,
			)
		);
		register_post_meta(
			'bil_sponsor',
			'bil_sponsor_url',
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => static fn( $value ) => esc_url_raw( $value, array( 'http', 'https' ) ),
				'auth_callback'     => static fn( $allowed, $key, $id ) => current_user_can( 'edit_post', $id ),
			)
		);
		add_action( 'add_meta_boxes_bil_sponsor', array( self::class, 'add_box' ) );
		add_action( 'save_post_bil_sponsor', array( self::class, 'save' ) );
	}

	public static function add_box(): void {
		add_meta_box( 'bil_sponsor_details', 'Sponsoropplysninger', array( self::class, 'render' ), 'bil_sponsor', 'normal', 'high' );
	}

	public static function render( WP_Post $post ): void {
		wp_nonce_field( 'bil_sponsor_save', 'bil_sponsor_nonce' );
		echo '<p><label for="bil_sponsor_url">Nettside</label><br><input class="regular-text" type="url" id="bil_sponsor_url" name="bil_sponsor_url" value="' . esc_attr( get_post_meta( $post->ID, 'bil_sponsor_url', true ) ) . '"></p>';
	}

	public static function save( int $id ): void {
		if ( ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ! isset( $_POST['bil_sponsor_nonce'], $_POST['bil_sponsor_url'] ) || ! is_string( $_POST['bil_sponsor_nonce'] ) || ! is_string( $_POST['bil_sponsor_url'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bil_sponsor_nonce'] ) ), 'bil_sponsor_save' ) ) {
			return;
		}
		update_post_meta( $id, 'bil_sponsor_url', esc_url_raw( wp_unslash( $_POST['bil_sponsor_url'] ), array( 'http', 'https' ) ) );
	}
}
