<?php
/** Native WordPress Abilities for BIL records. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
	/** Delegate editorial validation and authorization to the native REST controller. */
	private static function editorial_write( string $name, array $input ) {
		$id     = (int) ( $input['id'] ?? 0 );
		$type   = $id ? get_post_type( $id ) : $input['post_type'];
		$object = get_post_type_object( $type );
		$fields = $input['fields'];
		$keys   = array( 'title', 'content', 'excerpt', 'slug', 'status', 'featured_media', 'menu_order' );
		if ( array_diff( array_keys( $fields ), $keys ) || ( isset( $fields['status'] ) && ! in_array( $fields['status'], array( 'draft', 'pending', 'publish', 'private', 'future' ), true ) ) ) {
			return new WP_Error( 'bil_invalid_fields', 'Unsupported editorial fields' );
		}
		$route   = '/' . ( $object->rest_namespace ?: 'wp/v2' ) . '/' . ( $object->rest_base ?: $type );
		$request = new WP_REST_Request( 'POST', $route . ( $id ? '/' . $id : '' ) );
		$request->set_body_params( $fields );
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			return $response->as_error();
		}
		return self::record( get_post( (int) $response->get_data()['id'] ) );
	}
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
			'post-restore' => array( 'id' => $id ),
			'post-delete'  => array( 'id' => $id ),
			'post-update'  => array(
				'id'     => $id,
				'fields' => array( 'type' => 'object' ),
			),
			'post-create'  => array(
				'post_type' => array(
					'type' => 'string',
					'enum' => array( 'bil_team', 'bil_sponsor' ),
				),
				'fields'    => array( 'type' => 'object' ),
			),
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
							'readonly'    => in_array( $name, array( 'posts-query', 'post-get' ), true ),
							'destructive' => in_array( $name, array( 'post-trash', 'post-delete' ), true ),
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
		if ( in_array( $name, array( 'posts-query', 'post-create' ), true ) ) {
			$type = $input['post_type'] ?? '';
			$obj  = in_array( $type, self::TYPES, true ) ? get_post_type_object( $type ) : null;
			return $obj && ( 'post-create' === $name ? in_array( $type, array( 'bil_team', 'bil_sponsor' ), true ) && current_user_can( $obj->cap->create_posts ) : current_user_can( $obj->cap->edit_posts ) );
		}
		$post = get_post( (int) ( $input['id'] ?? 0 ) );
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, self::TYPES, true ) ) {
			return false;
		}
		if ( 'post-update' === $name ) {
			return in_array( $post->post_type, array( 'bil_team', 'bil_sponsor' ), true ) && current_user_can( 'edit_post', $post->ID );
		}
		if ( in_array( $name, array( 'post-restore', 'post-delete' ), true ) ) {
			return 'trash' === $post->post_status && in_array( $post->post_type, array( 'bil_team', 'bil_sponsor' ), true ) && current_user_can( 'delete_post', $post->ID );
		}
		if ( 'post-trash' === $name ) {
			if ( BIL_WP_Rental::TYPE === $post->post_type ) {
				return current_user_can( 'bil_manage_settings' ) && BIL_WP_Rental::can_delete_record( $post );
			}
			return in_array( $post->post_type, array( 'bil_team', 'bil_sponsor' ), true ) && current_user_can( 'delete_post', $post->ID );
		}
		return 'post-get' === $name && current_user_can( 'read_post', $post->ID );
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
		if ( in_array( $name, array( 'post-create', 'post-update' ), true ) ) {
			return self::editorial_write( $name, $input );
		}
		$id = (int) $input['id'];
		if ( 'post-restore' === $name || 'post-delete' === $name ) {
			$result = 'post-restore' === $name ? wp_untrash_post( $id ) : wp_delete_post( $id, true );
			return $result ? array( 'id' => $id ) : new WP_Error( 'bil_post_action_failed', 'Post action failed' );
		}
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
