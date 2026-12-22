<?php
/** Private clubhouse rental records. Booking transitions are implemented separately. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Rental {
	public const TYPE = 'bil_rental';

	public static function register(): void {
		// Until the validated booking workflow exists, records cannot be edited in wp-admin.
		$cap = 'bil_manage_settings';
		$caps = array_fill_keys( array( 'read_post', 'edit_posts', 'read_private_posts' ), $cap );
		foreach ( array( 'edit_post', 'create_posts', 'edit_others_posts', 'publish_posts', 'edit_private_posts', 'edit_published_posts', 'delete_post', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts' ) as $key ) {
			$caps[ $key ] = 'do_not_allow';
		}
		register_post_type(
			self::TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Utleie', 'bjornevatn-il' ),
					'singular_name' => __( 'Utleie', 'bjornevatn-il' ),
					'all_items'     => __( 'Alle utleier', 'bjornevatn-il' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'menu_icon'           => 'dashicons-admin-home',
				'menu_position'       => 26,
				'show_in_rest'        => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'rewrite'             => false,
				'query_var'           => false,
				'capabilities'        => $caps,
				'map_meta_cap'        => false,
				'supports'            => false,
			)
		);
		foreach ( self::statuses() as $status => $label ) {
			register_post_status(
				$status,
				array(
					'label'                     => $label,
					'public'                    => false,
					'protected'                 => true,
					'exclude_from_search'       => true,
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
				)
			);
		}
	}

	public static function statuses(): array {
		return array(
			'bil_r_requested' => __( 'Forespurt', 'bjornevatn-il' ),
			'bil_r_unpaid'    => __( 'Avventer betaling', 'bjornevatn-il' ),
			'bil_r_confirmed' => __( 'Bekreftet', 'bjornevatn-il' ),
			'bil_r_completed' => __( 'Gjennomført', 'bjornevatn-il' ),
			'bil_r_blocked'   => __( 'Sperret', 'bjornevatn-il' ),
			'bil_r_rejected'  => __( 'Avvist', 'bjornevatn-il' ),
			'bil_r_cancelled' => __( 'Kansellert', 'bjornevatn-il' ),
			'bil_r_expired'   => __( 'Utløpt', 'bjornevatn-il' ),
		);
	}
}
