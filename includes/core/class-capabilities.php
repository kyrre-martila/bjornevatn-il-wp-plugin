<?php
/** Deliberate, separate role grants. Domain capabilities are dormant in Phase 1. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Capabilities {
	public static function editorial( string $singular, string $plural ): array {
		return array(
			'edit_post'              => "bil_edit_$singular",
			'read_post'              => "bil_read_$singular",
			'delete_post'            => "bil_delete_$singular",
			'edit_posts'             => "bil_edit_$plural",
			'edit_others_posts'      => "bil_edit_others_$plural",
			'publish_posts'          => "bil_publish_$plural",
			'read_private_posts'     => "bil_read_private_$plural",
			'delete_posts'           => "bil_delete_$plural",
			'delete_private_posts'   => "bil_delete_private_$plural",
			'delete_published_posts' => "bil_delete_published_$plural",
			'delete_others_posts'    => "bil_delete_others_$plural",
			'edit_private_posts'     => "bil_edit_private_$plural",
			'edit_published_posts'   => "bil_edit_published_$plural",
			'create_posts'           => "bil_edit_$plural",
		);
	}

	public static function roles(): array {
		$roles = array(
			'bil_club_administrator'   => array( __( 'Klubbadministrator', 'bjornevatn-il' ), array( 'bil_manage_settings', 'bil_sync_matches' ) ),
			'bil_ticket_manager'       => array( __( 'Billettansvarlig', 'bjornevatn-il' ), array( 'bil_manage_tickets' ) ),
			'bil_inspector'            => array( __( 'Billettkontrollør', 'bjornevatn-il' ), array( 'bil_scan_tickets' ) ),
			'bil_admission_supervisor' => array( __( 'Kontrollleder', 'bjornevatn-il' ), array( 'bil_scan_tickets', 'bil_override_admission' ) ),
			'bil_rental_manager'       => array( __( 'Utleieansvarlig', 'bjornevatn-il' ), array( 'bil_manage_rentals' ) ),
		);
		foreach ( array(
			'team'    => __( 'Lagredaktør', 'bjornevatn-il' ),
			'match'   => __( 'Kampredaktør', 'bjornevatn-il' ),
			'sponsor' => __( 'Sponsorredaktør', 'bjornevatn-il' ),
		) as $domain => $label ) {
			$plural = 'match' === $domain ? 'matches' : $domain . 's';
			$caps   = self::editorial( $domain, $plural );
			// Meta capabilities must be mapped against an object, never directly granted.
			unset(
				$caps['edit_post'],
				$caps['read_post'],
				$caps['delete_post'],
				$caps['delete_posts'],
				$caps['delete_private_posts'],
				$caps['delete_published_posts'],
				$caps['delete_others_posts']
			);
			$roles[ 'bil_' . $domain . '_editor' ] = array( $label, array_values( $caps ) );
		}
		return $roles;
	}

	public static function install(): void {
		foreach ( self::roles() as $name => $definition ) {
			$role = get_role( $name );
			if ( ! $role ) {
				$role = add_role( $name, $definition[0], array( 'read' => true ) );
			}
			if ( ! $role ) {
				throw new RuntimeException( 'role_install_failed' );
			}
			foreach ( $definition[1] as $capability ) {
				$role->add_cap( $capability );
			}
		}
		$administrator = get_role( 'administrator' );
		if ( ! $administrator ) {
			throw new RuntimeException( 'administrator_missing' );
		}
		$administrator->add_cap( 'bil_manage_settings' );
		// WP_Role::add_cap has no return value. Verify durable storage before checkpointing.
		global $wpdb;
		$stored = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", wp_roles()->role_key ) ) );
		foreach ( self::roles() as $name => $definition ) {
			foreach ( $definition[1] as $capability ) {
				if ( empty( $stored[ $name ]['capabilities'][ $capability ] ) ) {
					throw new RuntimeException( 'role_persistence_failed' );
				}
			}
		}
		if ( empty( $stored['administrator']['capabilities']['bil_manage_settings'] ) ) {
			throw new RuntimeException( 'role_persistence_failed' );
		}
	}

	public static function install_football(): void {
		foreach ( array( 'administrator', 'bil_club_administrator' ) as $name ) {
			$role = get_role( $name );
			if ( ! $role ) {
				throw new RuntimeException( 'football_role_missing' );
			}
			foreach ( array( 'team' => 'teams', 'match' => 'matches' ) as $singular => $plural ) {
				$caps = self::editorial( $singular, $plural );
				unset( $caps['edit_post'], $caps['read_post'], $caps['delete_post'] );
				foreach ( $caps as $cap ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	/** Standard WP object mapping plus an explicit domain/type boundary. */
	public static function can_edit( int $post_id, string $post_type ): bool {
		if ( $post_id < 1 || ! in_array( $post_type, array( 'bil_team', 'bil_match', 'bil_sponsor' ), true ) ) {
			return false;
		}
		$post = get_post( $post_id );
		return $post && $post_type === $post->post_type && current_user_can( 'edit_post', $post_id );
	}
}
