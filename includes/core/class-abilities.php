<?php
/** Native WordPress Abilities for BIL record administration. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Abilities {
	private const EDITORIAL = array( 'bil_team', 'bil_sponsor', 'bil_match' );
	private const TYPES     = array( 'bil_team', 'bil_sponsor', 'bil_match', 'bil_ticket_match', 'bil_rental' );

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
		$id           = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$string       = array( 'type' => 'string' );
		$type         = array(
			'type' => 'string',
			'enum' => self::TYPES,
		);
		$fields       = array( 'type' => 'object' );
		$schemas      = array(
			'posts-query'       => array(
				'post_type' => $type,
				'page'      => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 1000,
				),
				'per_page'  => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 100,
				),
				'search'    => array(
					'type'      => 'string',
					'maxLength' => 200,
				),
				'status'    => $string,
			),
			'post-get'          => array( 'id' => $id ),
			'post-trash'        => array( 'id' => $id ),
			'post-restore'      => array( 'id' => $id ),
			'post-delete'       => array( 'id' => $id ),
			'post-update'       => array(
				'id'     => $id,
				'fields' => $fields,
			),
			'post-create'       => array(
				'post_type' => array(
					'type' => 'string',
					'enum' => self::EDITORIAL,
				),
				'fields'    => $fields,
			),
			'rental-create'     => array(
				'kind'          => array(
					'type' => 'string',
					'enum' => array( 'bil_r_blocked', 'bil_r_confirmed', 'bil_r_unpaid' ),
				),
				'title'         => $string,
				'note'          => $string,
				'start'         => $string,
				'end'           => $string,
				'rate_name'     => $string,
				'manual_email'  => $string,
				'manual_phone'  => $string,
				'customer_note' => $string,
				'price_ore'     => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 100000000,
				),
				'paid_external' => array( 'type' => 'boolean' ),
			),
			'rental-update'     => array(
				'id'            => $id,
				'note'          => $string,
				'start'         => $string,
				'end'           => $string,
				'title'         => $string,
				'rate_name'     => $string,
				'manual_email'  => $string,
				'manual_phone'  => $string,
				'customer_note' => $string,
				'price_ore'     => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 100000000,
				),
				'paid_external' => array( 'type' => 'boolean' ),
			),
			'rental-decide'     => array(
				'id'       => $id,
				'decision' => array(
					'type' => 'string',
					'enum' => array( 'approve', 'reject' ),
				),
			),
			'rental-cancel'     => array(
				'id'              => $id,
				'payment_checked' => array( 'type' => 'boolean' ),
			),
			'match-sale-create' => array( 'id' => $id ),
			'match-sale-update' => array(
				'id'     => $id,
				'status' => array(
					'type' => 'string',
					'enum' => array( 'draft', 'publish', 'pending', 'private' ),
				),
				'days'   => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 365,
				),
			),
		);
		$descriptions = array(
			'posts-query'       => 'List BIL administration records with optional status, search and pagination.',
			'post-get'          => 'Read one BIL record and its allowlisted administration fields.',
			'post-create'       => 'Create a team, sponsor or match. Fields are native REST fields including registered public meta; team contact fields are updated separately via post-update.',
			'post-update'       => 'Edit a team, sponsor or match. Use native REST fields including meta; team contact keys _bil_team_spond, bil_team_coaches and bil_team_managers are supported inside meta.',
			'post-trash'        => 'Move a permitted editorial or terminal unlinked rental record to the trash.',
			'post-restore'      => 'Restore a permitted trashed record.',
			'post-delete'       => 'Permanently delete an eligible record already in the trash. Match and ticket history is protected.',
			'rental-create'     => 'Register a manual rental or club block without WooCommerce. Start and end use site-local YYYY-MM-DDTHH:mm; price_ore is NOK minor units. Set paid_external only when payment has actually been received.',
			'rental-update'     => 'Edit an internal note or unlinked, unpaid rental terms. Dates use site-local YYYY-MM-DDTHH:mm; price_ore is NOK minor units. paid_external confirms actual external payment without creating an order. Linked or paid terms are locked.',
			'rental-decide'     => 'Approve or reject a requested rental, including normal customer notifications.',
			'rental-cancel'     => 'Release a manual or verified unpaid rental. For unpaid orders, verify cancellation before setting payment_checked.',
			'match-sale-create' => 'Enable ticket sales for the canonical match ID.',
			'match-sale-update' => 'Set ticket sale days before kickoff, or change publication status. Omit days and status to use the global setting.',
		);
		foreach ( $schemas as $name => $properties ) {
			$required = array_keys( $properties );
			if ( 'posts-query' === $name ) {
				$required = array( 'post_type' );
			} elseif ( 'rental-create' === $name ) {
				$required = array( 'kind', 'title', 'note', 'start', 'end' );
			} elseif ( in_array( $name, array( 'rental-cancel', 'rental-update', 'match-sale-update' ), true ) ) {
				$required = array( 'id' );
			}
			$readonly = in_array( $name, array( 'posts-query', 'post-get' ), true );
			wp_register_ability(
				'bil/' . $name,
				array(
					'label'               => $name,
					'description'         => $descriptions[ $name ],
					'category'            => 'bil',
					'input_schema'        => array(
						'type'                 => 'object',
						'properties'           => $properties,
						'required'             => $required,
						'additionalProperties' => false,
					),
					'output_schema'       => array( 'type' => 'object' ),
					'permission_callback' => static fn( $input ) => self::allowed( $name, $input ),
					'execute_callback'    => static fn( $input ) => self::execute( $name, $input ),
					'meta'                => array(
						'mcp'         => array(
							'public' => true,
							'type'   => 'tool',
						),
						'annotations' => array(
							'readonly'    => $readonly,
							'destructive' => ! $readonly && ! in_array( $name, array( 'post-create', 'rental-create', 'match-sale-create' ), true ),
							'idempotent'  => $readonly,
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
		if ( 'rental-create' === $name ) {
			return current_user_can( 'bil_manage_settings' );
		}
		if ( in_array( $name, array( 'posts-query', 'post-create' ), true ) ) {
			$type = $input['post_type'] ?? '';
			$obj  = in_array( $type, self::TYPES, true ) ? get_post_type_object( $type ) : null;
			return $obj && ( 'post-create' === $name ? in_array( $type, self::EDITORIAL, true ) && current_user_can( $obj->cap->create_posts ) : current_user_can( $obj->cap->edit_posts ) );
		}
		$id   = $input['id'] ?? 0;
		$post = is_int( $id ) && $id > 0 ? get_post( $id ) : null;
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, self::TYPES, true ) ) {
			return false;
		}
		if ( 'post-get' === $name ) {
			return current_user_can( 'edit_post', $id ) || ( BIL_WP_Rental::TYPE === $post->post_type && current_user_can( 'bil_manage_settings' ) );
		}
		if ( 'post-update' === $name ) {
			return in_array( $post->post_type, self::EDITORIAL, true ) && 'trash' !== $post->post_status && current_user_can( 'edit_post', $id );
		}
		if ( 'match-sale-create' === $name ) {
			return 'bil_match' === $post->post_type && current_user_can( 'bil_manage_settings' ) && current_user_can( 'edit_post', $id );
		}
		if ( 'match-sale-update' === $name ) {
			return BIL_WP_Match_Sales::TYPE === $post->post_type && current_user_can( 'edit_post', $id );
		}
		if ( in_array( $name, array( 'rental-decide', 'rental-cancel', 'rental-update' ), true ) ) {
			return BIL_WP_Rental::TYPE === $post->post_type && current_user_can( 'bil_manage_settings' );
		}
		if ( in_array( $name, array( 'post-trash', 'post-restore', 'post-delete' ), true ) ) {
			if ( BIL_WP_Rental::TYPE === $post->post_type ) {
				return current_user_can( 'bil_manage_settings' ) && BIL_WP_Rental::can_record_action( $post, substr( $name, 5 ) );
			}
			if ( ! in_array( $post->post_type, self::EDITORIAL, true ) || ! current_user_can( 'delete_post', $id ) ) {
				return false;
			}
			return 'post-trash' === $name ? 'trash' !== $post->post_status && EMPTY_TRASH_DAYS : 'trash' === $post->post_status && ( 'post-delete' !== $name || 'bil_match' !== $post->post_type );
		}
		return false;
	}

	private static function record( WP_Post $post, bool $detail = true ): array {
		$result = array(
			'id'        => $post->ID,
			'post_type' => $post->post_type,
			'title'     => $post->post_title,
			'status'    => $post->post_status,
		);
		if ( ! $detail ) {
			return $result;
		}
		$id = $post->ID;
		if ( in_array( $post->post_type, self::EDITORIAL, true ) ) {
			$result['content']        = $post->post_content;
			$result['slug']           = $post->post_name;
			$result['menu_order']     = $post->menu_order;
			$result['featured_media'] = (int) get_post_thumbnail_id( $id );
			$result['meta']           = array();
			foreach ( get_registered_meta_keys( 'post', $post->post_type ) as $key => $args ) {
				if ( ( ! empty( $args['show_in_rest'] ) && str_starts_with( $key, 'bil_' ) ) || in_array( $key, array( '_bil_team_spond', 'bil_team_coaches', 'bil_team_managers' ), true ) ) {
					$result['meta'][ $key ] = get_post_meta( $id, $key, true );
				}
			}
			if ( 'bil_sponsor' === $post->post_type ) {
				$result['bil_sponsor_level'] = wp_get_object_terms( $id, 'bil_sponsor_level', array( 'fields' => 'ids' ) );
			}
		} elseif ( BIL_WP_Rental::TYPE === $post->post_type ) {
			foreach ( array( 'start', 'end', 'customer_id', 'order_id', 'payment_deadline', 'price_ore', 'rate_name', 'customer_note', 'internal_note', 'manual_email', 'manual_phone', 'external_payment' ) as $key ) {
				$result[ $key ] = get_post_meta( $id, '_bil_rental_' . $key, true );
			}
		} else {
			$result['match_id'] = $post->post_parent;
			$result['days']     = BIL_WP_Match_Sales::days_for( $id );
		}
		return $result;
	}

	public static function execute( string $name, array $input ) {
		if ( ! self::allowed( $name, $input ) ) {
			return new WP_Error( 'bil_forbidden', 'Forbidden' );
		}
		if ( 'posts-query' === $name ) {
			$page     = max( 1, min( 1000, (int) ( $input['page'] ?? 1 ) ) );
			$per_page = max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) );
			$statuses = BIL_WP_Rental::TYPE === $input['post_type'] ? array_merge( array_keys( BIL_WP_Rental::statuses() ), array( 'trash' ) ) : array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' );
			if ( isset( $input['status'] ) ) {
				if ( ! in_array( $input['status'], $statuses, true ) ) {
					return new WP_Error( 'bil_invalid_status', 'Unsupported status' );
				}
				$statuses = array( $input['status'] );
			}
			$query = new WP_Query(
				array(
					'post_type'      => $input['post_type'],
					'post_status'    => $statuses,
					'posts_per_page' => $per_page,
					'paged'          => $page,
					's'              => sanitize_text_field( $input['search'] ?? '' ),
					'orderby'        => 'ID',
					'order'          => 'DESC',
					'perm'           => 'readable',
				)
			);
			$items = array();
			foreach ( $query->posts as $post ) {
				if ( self::allowed( 'post-get', array( 'id' => $post->ID ) ) ) {
					$items[] = self::record( $post, false );
				}
			}
			return array(
				'items'    => $items,
				'page'     => $page,
				'has_more' => $page < $query->max_num_pages,
			);
		}
		if ( in_array( $name, array( 'post-create', 'post-update' ), true ) ) {
			return self::editorial_write( $input );
		}
		if ( 'rental-create' === $name ) {
			$result = BIL_WP_Rental::create_manual( $input['kind'], $input['title'], $input['note'], BIL_WP_Rental::local_time( $input['start'] ), BIL_WP_Rental::local_time( $input['end'] ), array_diff_key( $input, array_flip( array( 'kind', 'title', 'note', 'start', 'end' ) ) ) );
			return is_wp_error( $result ) ? $result : self::record( get_post( $result ) );
		}
		$id = $input['id'];
		if ( 'post-get' === $name ) {
			return self::record( get_post( $id ) );
		}
		if ( 'rental-update' === $name ) {
			$result = BIL_WP_Rental::update_details( $id, array_diff_key( $input, array( 'id' => true ) ) );
		} elseif ( 'rental-decide' === $name ) {
			$result = BIL_WP_Rental::decide_and_notify( $id, $input['decision'] );
		} elseif ( 'rental-cancel' === $name ) {
			$result = BIL_WP_Rental::cancel_manual( $id, $input['payment_checked'] ?? false );
		} elseif ( 'match-sale-create' === $name ) {
			$result = BIL_WP_Match_Sales::create( $id );
			if ( ! is_wp_error( $result ) && $result ) {
				$id = (int) $result;
			}
		} elseif ( 'match-sale-update' === $name ) {
			$result = true;
			if ( isset( $input['status'] ) ) {
				$result = BIL_WP_Match_Sales::set_status( $id, $input['status'] );
			}
			if ( ! is_wp_error( $result ) && $result && ( isset( $input['days'] ) || ! isset( $input['status'] ) ) ) {
				$result = BIL_WP_Match_Sales::set_override( $id, $input['days'] ?? '' );
			}
		} elseif ( BIL_WP_Rental::TYPE === get_post_type( $id ) ) {
			$result = BIL_WP_Rental::delete_record( $id, substr( $name, 5 ) );
		} elseif ( 'post-trash' === $name ) {
			$result = wp_trash_post( $id );
		} elseif ( 'post-restore' === $name ) {
			$result = wp_untrash_post( $id );
		} else {
			$result = wp_delete_post( $id, true );
		}
		if ( is_wp_error( $result ) || ! $result ) {
			return is_wp_error( $result ) ? $result : new WP_Error( 'bil_post_action_failed', 'Post action failed' );
		}
		return 'post-delete' === $name ? array(
			'id'      => $id,
			'deleted' => true,
		) : self::record( get_post( $id ) );
	}

	/** Delegate native fields and public metadata to the standard REST controller. */
	private static function editorial_write( array $input ) {
		$id     = $input['id'] ?? 0;
		$type   = $id ? get_post_type( $id ) : $input['post_type'];
		$object = get_post_type_object( $type );
		$fields = $input['fields'];
		$keys   = array( 'title', 'content', 'excerpt', 'slug', 'status', 'featured_media', 'menu_order', 'meta' );
		if ( 'bil_sponsor' === $type ) {
			$keys[] = 'bil_sponsor_level';
		}
		if ( ! is_array( $fields ) || array_diff( array_keys( $fields ), $keys ) || ( isset( $fields['status'] ) && ! in_array( $fields['status'], array( 'draft', 'pending', 'publish', 'private', 'future' ), true ) ) ) {
			return new WP_Error( 'bil_invalid_fields', 'Unsupported editorial fields' );
		}
		$private = array();
		if ( isset( $fields['meta'] ) ) {
			if ( ! is_array( $fields['meta'] ) ) {
				return new WP_Error( 'bil_invalid_fields', 'Invalid metadata' );
			}
			$registered = get_registered_meta_keys( 'post', $type );
			foreach ( $fields['meta'] as $key => $value ) {
				if ( 'bil_team' === $type && $id && in_array( $key, array( '_bil_team_spond', 'bil_team_coaches', 'bil_team_managers' ), true ) ) {
					if ( ! current_user_can( 'edit_post_meta', $id, $key ) || ( '_bil_team_spond' === $key ? ! is_string( $value ) : ( ! is_array( $value ) || array_filter( $value, static fn( $user ) => ! is_int( $user ) || $user <= 0 || ! get_userdata( $user ) ) ) ) ) {
						return new WP_Error( 'bil_invalid_fields', 'Invalid team contact metadata' );
					}
					$private[ $key ] = $value;
					unset( $fields['meta'][ $key ] );
				} elseif ( ! is_string( $key ) || ! str_starts_with( $key, 'bil_' ) || empty( $registered[ $key ]['show_in_rest'] ) ) {
					return new WP_Error( 'bil_invalid_fields', 'Unsupported metadata' );
				}
			}
			if ( isset( $fields['meta']['bil_team_level'] ) && ! in_array( $fields['meta']['bil_team_level'], array( 'children', 'youth', 'senior' ), true ) ) {
				return new WP_Error( 'bil_invalid_fields', 'Invalid team level' );
			}
			foreach ( array(
				'bil_team_training'      => 'training',
				'bil_team_fotball_links' => 'fotball_links',
			) as $key => $method ) {
				if ( isset( $fields['meta'][ $key ] ) && ( ! is_array( $fields['meta'][ $key ] ) || count( BIL_WP_Football::$method( $fields['meta'][ $key ] ) ) !== count( $fields['meta'][ $key ] ) ) ) {
					return new WP_Error( 'bil_invalid_fields', 'Invalid team rows' );
				}
			}
		}
		if ( isset( $fields['meta'] ) && ! $fields['meta'] ) {
			unset( $fields['meta'] );
		}
		$route   = '/' . ( $object->rest_namespace ? $object->rest_namespace : 'wp/v2' ) . '/' . ( $object->rest_base ? $object->rest_base : $type );
		$request = new WP_REST_Request( 'POST', $route . ( $id ? '/' . $id : '' ) );
		$request->set_body_params( $fields );
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			return $response->as_error();
		}
		foreach ( $private as $key => $value ) {
			update_post_meta( $id, $key, wp_slash( $value ) );
			$expected = '_bil_team_spond' === $key ? sanitize_text_field( $value ) : BIL_WP_Football::users( $value );
			if ( get_post_meta( $id, $key, true ) !== $expected ) {
				return new WP_Error( 'bil_write_failed', 'Team metadata could not be saved' );
			}
		}
		return self::record( get_post( (int) $response->get_data()['id'] ) );
	}
}
