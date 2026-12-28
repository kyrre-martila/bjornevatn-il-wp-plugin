<?php
/** Native WordPress Abilities for BIL records. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Abilities {
	private const TYPES = array( 'bil_team', 'bil_sponsor', 'bil_match', 'bil_ticket_match', 'bil_rental' );

	public static function category(): void {
		wp_register_ability_category(
			'bil',
			array(
				'label'       => 'Bjørnevatn IL',
				'description' => 'BIL post administration.',
			)
		);
	}

	public static function register(): void {
		$id = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$schemas = array(
			'posts-query' => array(
				'post_type' => array(
					'type' => 'string',
					'enum' => self::TYPES,
				),
			),
			'post-get'    => array( 'id' => $id ),
			'post-trash'  => array( 'id' => $id ),
		);
		foreach ( $schemas as $name => $properties ) {
			wp_register_ability(
				'bil/' . $name,
				array(
					'label'               => $name,
					'description'         => 'Manage BIL records: ' . $name,
					'category'            => 'bil',
					'input_schema'        => array(
						'type'                 => 'object',
						'properties'           => $properties,
						'required'             => array_keys( $properties ),
						'additionalProperties' => false,
					),
					'output_schema'       => array( 'type' => 'object' ),
					'permission_callback' => static fn( $input ) => self::allowed( $name, $input ),
					'execute_callback'    => static fn( $input ) => self::execute( $name, $input ),
					'meta'                => array(
						'mcp'         => array( 'public' => true ),
						'annotations' => array(
							'readonly'    => 'post-trash' !== $name,
							'destructive' => 'post-trash' === $name,
						),
					),
				)
			);
		}
	}

	public static function allowed( string $name, array $input ): bool {
		if ( ! BIL_WP_Installer::ready() || ! is_user_logged_in() ) {
			return false;
		}
		if ( 'posts-query' === $name ) {
			$type = $input['post_type'] ?? '';
			$obj  = in_array( $type, self::TYPES, true ) ? get_post_type_object( $type ) : null;
			return $obj && current_user_can( $obj->cap->edit_posts );
		}
		$post = get_post( (int) ( $input['id'] ?? 0 ) );
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, self::TYPES, true ) ) {
			return false;
		}
		if ( 'post-trash' === $name ) {
			if ( BIL_WP_Rental::TYPE === $post->post_type ) {
				return current_user_can( 'bil_manage_settings' ) && BIL_WP_Rental::can_delete_record( $post );
			}
			return in_array( $post->post_type, array( 'bil_team', 'bil_sponsor' ), true ) && current_user_can( 'delete_post', $post->ID );
		}
		return current_user_can( 'read_post', $post->ID );
	}

	private static function record( WP_Post $post ): array {
		return array(
			'id'        => $post->ID,
			'post_type' => $post->post_type,
			'title'     => $post->post_title,
			'status'    => $post->post_status,
		);
	}

	public static function execute( string $name, array $input ) {
		if ( ! self::allowed( $name, $input ) ) {
			return new WP_Error( 'bil_forbidden', 'Forbidden' );
		}
		if ( 'posts-query' === $name ) {
			$query = new WP_Query(
				array(
					'post_type'      => $input['post_type'],
					'post_status'    => array_keys( get_post_stati() ),
					'posts_per_page' => 100,
					'perm'           => 'readable',
				)
			);
			$items = array();
			foreach ( $query->posts as $post ) {
				if ( current_user_can( 'read_post', $post->ID ) ) {
					$items[] = self::record( $post );
				}
			}
			return array( 'items' => $items );
		}
		$id = (int) $input['id'];
		if ( 'post-get' === $name ) {
			return self::record( get_post( $id ) );
		}
		if ( BIL_WP_Rental::TYPE === get_post_type( $id ) ) {
			$result = BIL_WP_Rental::delete_record( $id );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		} else {
			$result = EMPTY_TRASH_DAYS && wp_trash_post( $id );
		}
		return $result ? array( 'id' => $id ) : new WP_Error( 'bil_trash_failed', 'Trash failed' );
	}
}
