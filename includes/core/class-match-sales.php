<?php
/** Editorial ticket-sale records linked to canonical football matches; no payment hooks. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Match_Sales {
	public const TYPE          = 'bil_ticket_match';
	private const OVERRIDE     = '_bil_ticket_sale_days';
	private const ELAPSED      = '_bil_elapsed_ticket_kickoff';
	private const DEFAULT_DAYS = 5;
	private const MAX_DAYS     = 365;

	public static function register(): void {
		$cap  = 'bil_manage_settings';
		$caps = array_fill_keys( array( 'edit_post', 'read_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'edit_private_posts', 'edit_published_posts' ), $cap );
		foreach ( array( 'create_posts', 'delete_post', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts' ) as $key ) {
			$caps[ $key ] = 'do_not_allow';
		}
		register_post_type(
			self::TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Billettkamper', 'bjornevatn-il' ),
					'singular_name' => __( 'Billettkamp', 'bjornevatn-il' ),
					'edit_item'     => __( 'Rediger billettkamp', 'bjornevatn-il' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'menu_icon'           => 'dashicons-tickets-alt',
				'menu_position'       => 25,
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
		add_action( 'pre_get_posts', array( self::class, 'active_query' ) );
		add_filter( 'get_post_metadata', array( self::class, 'public_sale_meta' ), 10, 3 );
		add_action( 'add_meta_boxes_bil_match', array( self::class, 'source_box' ) );
		add_action( 'admin_footer-post.php', array( self::class, 'source_form' ) );
		add_action( 'admin_post_bil_create_match_sale', array( self::class, 'create_handler' ) );
		add_action( 'add_meta_boxes_' . self::TYPE, array( self::class, 'sale_box' ) );
		add_action( 'save_post_' . self::TYPE, array( self::class, 'save_override' ) );
		add_filter( 'wp_insert_post_data', array( self::class, 'preserve_source' ), 10, 2 );
		add_filter( 'update_post_metadata', array( self::class, 'before_kickoff_change' ), 10, 3 );
		add_filter( 'delete_post_metadata', array( self::class, 'before_kickoff_change' ), 10, 3 );
	}

	/** The original match relationship must not be editable via the native post form. */
	public static function preserve_source( array $data, array $postarr ): array {
		$old = empty( $postarr['ID'] ) ? null : get_post( (int) $postarr['ID'] );
		if ( ! ( $old instanceof WP_Post ) ) {
			return $data;
		}
		if ( self::TYPE === $old->post_type ) {
			$data['post_parent'] = (int) $old->post_parent;
			$data['post_type']   = self::TYPE;
			if ( 'publish' === $old->post_status && 'publish' !== $data['post_status'] && ! self::retain_elapsed( $old ) ) {
				wp_die( esc_html__( 'Kunne ikke bevare kampens refusjonshistorikk.', 'bjornevatn-il' ), '', array( 'response' => 503 ) );
			}
		} elseif ( 'bil_match' === $old->post_type && 'publish' === $old->post_status && ( 'publish' !== $data['post_status'] || 'bil_match' !== $data['post_type'] ) && ! self::retain_source_elapsed( $old->ID ) ) {
			wp_die( esc_html__( 'Kunne ikke bevare kampens refusjonshistorikk.', 'bjornevatn-il' ), '', array( 'response' => 503 ) );
		}
		return $data;
	}


	/** Preserve an elapsed kickoff before a standard WordPress metadata mutation. */
	public static function before_kickoff_change( $check, int $id, string $key ) {
		if ( null !== $check || 'bil_match_start' !== $key || 'bil_match' !== get_post_type( $id ) ) {
			return $check;
		}
		return self::retain_source_elapsed( $id ) ? null : false;
	}

	private static function retain_source_elapsed( int $match_id ): bool {
		$id = self::find( $match_id );
		if ( is_wp_error( $id ) ) {
			return false;
		}
		if ( 0 === $id ) {
			return true;
		}
		$sale = get_post( $id );
		return $sale instanceof WP_Post && self::retain_elapsed( $sale );
	}

	/** Only preserve starts which have actually elapsed while marked for sale. */
	private static function retain_elapsed( WP_Post $sale ): bool {
		if ( 'publish' !== $sale->post_status || 'publish' !== get_post_status( $sale->post_parent ) ) {
			return true;
		}
		$start = filter_var( get_post_meta( $sale->post_parent, 'bil_match_start', true ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( false === $start ) {
			return false;
		}
		if ( $start > time() ) {
			return true;
		}
		// Repeated saves are harmless; never replace earlier elapsed kickoffs.
		$history = get_post_meta( $sale->ID, self::ELAPSED, false );
		if ( in_array( (string) $start, array_map( 'strval', $history ), true ) ) {
			return true;
		}
		return false !== add_post_meta( $sale->ID, self::ELAPSED, $start );
	}

	/**
	 * First ticketed kickoff at or after payment, within the purchased season.
	 * Return null only after a successful query with no eligible match; errors
	 * must never be interpreted as an empty calendar.
	 *
	 * @return int|null|WP_Error
	 */
	public static function first_refund_kickoff( int $paid_at, int $season_year, string $valid_until ) {
		$error = new WP_Error( 'bil_refund_calendar_unavailable', __( 'Kunne ikke kontrollere refusjonsfristen mot billettkampene.', 'bjornevatn-il' ) );
		if ( ! BIL_WP_Installer::ready() || ! post_type_exists( self::TYPE ) || ! post_type_exists( 'bil_match' ) ||
			$paid_at <= 0 || $season_year < 2000 || $season_year > 9999 ||
			! preg_match( '/^([2-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $valid_until, $parts ) ||
			! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return $error;
		}
		global $wpdb;
		// Bounded authoritative lookup, including inactive records with elapsed history.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Refund eligibility must not depend on cached post queries.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ID, post_parent, post_status FROM %i WHERE post_type = %s ORDER BY ID LIMIT 5001', $wpdb->posts, self::TYPE ), ARRAY_A );
		if ( '' !== $wpdb->last_error || ! is_array( $rows ) || count( $rows ) > 5000 ) {
			return $error;
		}
		$first   = null;
		$parents = array();
		foreach ( $rows as $row ) {
			$id     = (int) $row['ID'];
			$parent = (int) $row['post_parent'];
			if ( $parent <= 0 || isset( $parents[ $parent ] ) ) {
				return $error;
			}
			$parents[ $parent ] = true;
			if ( 'bil_match' !== get_post_type( $parent ) ) {
				return $error;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read retained history even if the sale was unpublished.
			$starts = $wpdb->get_col( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE post_id = %d AND meta_key = %s', $wpdb->postmeta, $id, self::ELAPSED ) );
			if ( '' !== $wpdb->last_error || ! is_array( $starts ) ) {
				return $error;
			}
			if ( 'publish' === $row['post_status'] ) {
				$source = self::source( $parent );
				if ( null === $source || '' !== $wpdb->last_error ) {
					return $error;
				}
				$starts[] = $source['start'];
			}
			foreach ( $starts as $value ) {
				$kickoff = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
				if ( false === $kickoff ) {
					return $error;
				}
				if ( $kickoff < $paid_at || (int) wp_date( 'Y', $kickoff ) !== $season_year || wp_date( 'Y-m-d', $kickoff ) > $valid_until ) {
					continue;
				}
				$first = null === $first ? $kickoff : min( $first, $kickoff );
			}
		}
		return $first;
	}

	/** Zero means midnight on match day; 1–365 count local calendar days. */
	public static function normalize_days( $value ): ?int {
		if ( ! is_int( $value ) && ! is_string( $value ) ) {
			return null;
		}
		if ( ! preg_match( '/^(?:0|[1-9][0-9]{0,2})$/D', (string) $value ) || (int) $value > self::MAX_DAYS ) {
			return null;
		}
		return (int) $value;
	}

	public static function default_days(): ?int {
		$settings = get_option( 'bil_settings', array() );
		return is_array( $settings ) ? self::normalize_days( $settings['match_sale_days'] ?? self::DEFAULT_DAYS ) : null;
	}

	public static function days_for( int $sale_id ): ?int {
		if ( $sale_id <= 0 || self::TYPE !== get_post_type( $sale_id ) ) {
			return null;
		}
		if ( ! metadata_exists( 'post', $sale_id, self::OVERRIDE ) ) {
			return self::default_days();
		}
		return self::normalize_days( get_post_meta( $sale_id, self::OVERRIDE, true ) );
	}

	/** Midnight in site timezone, never an offset Unix timestamp. */
	public static function starts_at( int $kickoff, int $days ): ?int {
		if ( $kickoff <= 0 || null === self::normalize_days( $days ) ) {
			return null;
		}
		$date = ( new DateTimeImmutable( '@' . $kickoff ) )->setTimezone( wp_timezone() );
		return $date->setTime( 0, 0 )->modify( '-' . $days . ' days' )->getTimestamp();
	}

	/** The current source, rather than copied mutable metadata, controls the window. */
	public static function source( int $match_id ): ?array {
		if ( $match_id <= 0 ) {
			return null;
		}
		$post = get_post( $match_id );
		if ( ! ( $post instanceof WP_Post ) || 'bil_match' !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		$fields = array();
		foreach ( array( 'home', 'away', 'start', 'venue', 'competition', 'team' ) as $key ) {
			$value = get_post_meta( $match_id, 'bil_match_' . $key, true );
			if ( in_array( $key, array( 'start', 'team' ), true ) ) {
				$number         = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
				$fields[ $key ] = false === $number ? 0 : $number;
			} else {
				$fields[ $key ] = is_string( $value ) ? sanitize_text_field( $value ) : '';
			}
		}
		if ( '' === $fields['home'] || '' === $fields['away'] || $fields['start'] <= 0 ) {
			return null;
		}
		return $fields;
	}

	public static function window( int $sale_id ): ?array {
		if ( $sale_id <= 0 ) {
			return null;
		}
		$sale = get_post( $sale_id );
		if ( ! ( $sale instanceof WP_Post ) || self::TYPE !== $sale->post_type || 'publish' !== $sale->post_status || self::find( (int) $sale->post_parent ) !== $sale_id ) {
			return null;
		}
		$source = self::source( (int) $sale->post_parent );
		$days   = self::days_for( $sale_id );
		if ( null === $source || null === $days ) {
			return null;
		}
		return array(
			'start' => self::starts_at( $source['start'], $days ),
			'end'   => $source['start'],
		);
	}

	/** Sale ID is public; the entitlement always references the canonical source ID. */
	public static function active_match( int $sale_id, ?int $now = null ): ?int {
		$window = self::window( $sale_id );
		$now    = $now ?? time();
		if ( null === $window || null === $window['start'] || $now < $window['start'] || $now >= $window['end'] ) {
			return null;
		}
		return (int) get_post_field( 'post_parent', $sale_id );
	}

	public static function active_sale( int $match_id ): ?int {
		$id = self::find( $match_id );
		return is_int( $id ) && self::active_match( $id ) === $match_id ? $id : null;
	}

	/** The opt-in shop query uses a safe empty post__in fallback on older releases. */
	public static function active_query( WP_Query $query ): void {
		if ( self::TYPE !== $query->get( 'post_type' ) || ! $query->get( 'bil_active_ticket_sales' ) ) {
			return;
		}
		$query->set( 'post__in', array( 0 ) );
		if ( ! function_exists( 'wc_get_product' ) || ! BIL_WP_Installer::ready() ) {
			return;
		}
		$product_id = BIL_WP_Ticket_Sale::match_product_id();
		$product    = $product_id > 0 ? wc_get_product( $product_id ) : false;
		if ( ! $product instanceof WC_Product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return;
		}
		// Query only future canonical kickoffs; the final eligibility check uses the same sale window as checkout.
		global $wpdb;
		$ids    = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT sale.ID FROM %i sale INNER JOIN %i source ON source.ID = sale.post_parent INNER JOIN %i kickoff ON kickoff.post_id = source.ID AND kickoff.meta_key = %s WHERE sale.post_type = %s AND sale.post_status = %s AND source.post_type = %s AND source.post_status = %s AND CAST(kickoff.meta_value AS UNSIGNED) > %d ORDER BY sale.ID DESC LIMIT 500',
				$wpdb->posts,
				$wpdb->posts,
				$wpdb->postmeta,
				'bil_match_start',
				self::TYPE,
				'publish',
				'bil_match',
				'publish',
				time()
			)
		);
		$active = array();
		foreach ( $ids as $id ) {
			$match = self::active_match( (int) $id );
			if ( null !== $match ) {
				$source = self::source( $match );
				if ( null !== $source ) {
					$active[ (int) $id ] = $source['start'];
				}
			}
		}
		asort( $active, SORT_NUMERIC );
		$query->set( 'post__in', $active ? array_keys( $active ) : array( 0 ) );
		$query->set( 'orderby', 'post__in' );
		$query->set( 'post_status', 'publish' );
	}

	/** Read-only public projection; source fields are never copied into the sale record. */
	public static function public_sale_meta( $value, int $id, string $key ) {
		if ( null !== $value || ( '' !== $key && ! str_starts_with( $key, 'bil_match_' ) && 'bil_ticket_purchase_url' !== $key ) || self::TYPE !== get_post_type( $id ) ) {
			return $value;
		}
		$match  = self::active_match( $id );
		$source = null !== $match ? self::source( $match ) : null;
		if ( null === $source ) {
			return $value;
		}
		$data = array();
		foreach ( $source as $field => $item ) {
			$data[ 'bil_match_' . $field ] = array( $item );
		}
		$product_id = BIL_WP_Ticket_Sale::match_product_id();
		$product    = $product_id > 0 && function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : false;
		if ( $product instanceof WC_Product && $product->is_purchasable() && $product->is_in_stock() ) {
			$data['bil_ticket_purchase_url'] = array( add_query_arg( 'bil_ticket_sale_id', $id, $product->get_permalink() ) );
		}
		if ( '' === $key ) {
			$cache = wp_cache_get( $id, 'post_meta' );
			if ( false === $cache ) {
				$cache = update_meta_cache( 'post', array( $id ) )[ $id ] ?? array();
			}
			return array_merge( is_array( $cache ) ? $cache : array(), $data );
		}
		return isset( $data[ $key ] ) ? $data[ $key ] : $value;
	}

	/** Includes drafts/trash, so an existing record cannot be recreated accidentally. */
	private static function find( int $match_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Must read current database state while holding the creation lock.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s AND post_parent = %d ORDER BY ID LIMIT 2', $wpdb->posts, self::TYPE, $match_id ) );
		if ( '' !== $wpdb->last_error || ! is_array( $ids ) || count( $ids ) > 1 ) {
			return new WP_Error( 'bil_match_sale_conflict', __( 'Fant ikke en entydig billettkamp. Kontroller eksisterende poster.', 'bjornevatn-il' ) );
		}
		return $ids ? (int) $ids[0] : 0;
	}

	private static function allowed( int $match_id ): bool {
		return BIL_WP_Installer::ready() && current_user_can( 'bil_manage_settings' ) && BIL_WP_Capabilities::can_edit( $match_id, 'bil_match' );
	}

	/** One serialized create operation per source; no generic REST/Add New entry point. */
	public static function create( int $match_id ) {
		if ( ! self::allowed( $match_id ) ) {
			return new WP_Error( 'bil_match_sale_denied', __( 'Du har ikke tilgang.', 'bjornevatn-il' ) );
		}
		return BIL_WP_Installer::locked(
			static function () use ( $match_id ) {
				if ( ! self::allowed( $match_id ) || ! post_type_exists( self::TYPE ) ) {
					return new WP_Error( 'bil_match_sale_denied', __( 'Du har ikke tilgang.', 'bjornevatn-il' ) );
				}
				$existing = self::find( $match_id );
				if ( 0 !== $existing ) {
					return $existing;
				}
				$source = self::source( $match_id );
				if ( null === $source || $source['start'] <= time() ) {
					return new WP_Error( 'bil_match_sale_invalid', __( 'Kampen må være publisert og ha en fremtidig kampstart samt hjemme- og bortelag.', 'bjornevatn-il' ) );
				}
				$meta = array();
				foreach ( $source as $key => $value ) {
					$meta[ 'bil_match_' . $key ] = $value;
				}
				$meta[ BIL_WP_Scanner_Access::SEED_META ] = BIL_WP_Scanner_Access::new_seed();
				return wp_insert_post(
					array(
						'post_type'   => self::TYPE,
						'post_status' => 'publish',
						'post_title'  => wp_slash( $source['home'] . ' – ' . $source['away'] ),
						'post_parent' => $match_id,
						'meta_input'  => wp_slash( $meta ),
					),
					true
				);
			}
		);
	}

	public static function source_box(): void {
		add_meta_box( 'bil_create_match_sale', __( 'Billettsalg', 'bjornevatn-il' ), array( self::class, 'render_source' ), 'bil_match', 'side' );
	}

	public static function render_source( WP_Post $post ): void {
		if ( ! self::allowed( $post->ID ) ) {
			return;
		}
		$existing = self::find( $post->ID );
		if ( is_wp_error( $existing ) ) {
			echo '<p>' . esc_html( $existing->get_error_message() ) . '</p>';
			return;
		}
		if ( $existing > 0 ) {
			$link = get_edit_post_link( $existing, 'raw' );
			if ( $link ) {
				echo '<p><a class="button" href="' . esc_url( $link ) . '">' . esc_html__( 'Åpne billettkamp', 'bjornevatn-il' ) . '</a></p>';
			} else {
				echo '<p>' . esc_html__( 'Billettkampen finnes allerede, men kan ikke åpnes.', 'bjornevatn-il' ) . '</p>';
			}
			return;
		}
		$source = self::source( $post->ID );
		if ( null === $source || $source['start'] <= time() ) {
			echo '<p>' . esc_html__( 'Lagre og publiser kampen med gyldig fremtidig kampstart først.', 'bjornevatn-il' ) . '</p>';
			return;
		}
		echo '<button type="submit" form="bil-create-match-sale-form" class="button button-primary">' . esc_html__( 'Selg billetter', 'bjornevatn-il' ) . '</button>';
	}

	/** Separate form outside the WordPress post editor form (no nested forms). */
	public static function source_form(): void {
		global $post;
		if ( ! $post instanceof WP_Post || 'bil_match' !== $post->post_type || ! self::allowed( $post->ID ) ) {
			return;
		}
		echo '<form id="bil-create-match-sale-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="bil_create_match_sale"><input type="hidden" name="match_id" value="' . esc_attr( (string) $post->ID ) . '">';
		wp_nonce_field( 'bil_create_match_sale_' . $post->ID );
		echo '</form>';
	}

	public static function create_handler(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Bruk skjemaet for denne handlingen.', 'bjornevatn-il' ), '', array( 'response' => 405 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict integer validation before object-specific nonce.
		$id = filter_var( wp_unslash( $_POST['match_id'] ?? '' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( false === $id || ! self::allowed( $id ) ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'bil_create_match_sale_' . $id );
		$sale = self::create( $id );
		if ( is_wp_error( $sale ) || ! $sale ) {
			wp_die( esc_html__( 'Billettkampen kunne ikke opprettes. Kontroller kampopplysningene og prøv igjen.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
		}
		wp_safe_redirect( admin_url( 'post.php?post=' . $sale . '&action=edit' ) );
		exit;
	}

	public static function sale_box(): void {
		add_meta_box( 'bil_match_sale_details', __( 'Billettsalg', 'bjornevatn-il' ), array( self::class, 'render_sale' ), self::TYPE, 'normal', 'high' );
	}

	public static function render_sale( WP_Post $post ): void {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		$source = self::source( (int) $post->post_parent );
		if ( null !== $source ) {
			echo '<p><strong>' . esc_html( $source['home'] . ' – ' . $source['away'] ) . '</strong></p>';
			echo '<p>' . esc_html( wp_date( 'd.m.Y H:i', $source['start'] ) . ' · ' . $source['venue'] . ' · ' . $source['competition'] ) . '</p>';
			$link = get_edit_post_link( $post->post_parent, 'raw' );
			if ( $link ) {
				echo '<p><a href="' . esc_url( $link ) . '">' . esc_html__( 'Åpne originalkamp', 'bjornevatn-il' ) . '</a></p>';
			}
		} else {
			echo '<p>' . esc_html__( 'Originalkampen er ikke tilgjengelig. Salg er sperret.', 'bjornevatn-il' ) . '</p>';
		}
		wp_nonce_field( 'bil_match_sale_override_' . $post->ID, 'bil_match_sale_nonce' );
		echo '<p><label for="bil-sale-days">' . esc_html__( 'Dager før kampstart', 'bjornevatn-il' ) . '</label> <input type="number" id="bil-sale-days" name="bil_sale_days" min="0" max="365" step="1" placeholder="' . esc_attr( (string) self::default_days() ) . '" value="' . esc_attr( (string) get_post_meta( $post->ID, self::OVERRIDE, true ) ) . '"></p>';
		echo '<p class="description">' . esc_html__( 'Tomt felt bruker standardinnstillingen. Salget åpner ved midnatt og stenger ved kampstart.', 'bjornevatn-il' ) . '</p>';
		if ( null === self::default_days() ) {
			echo '<p>' . esc_html__( 'Standardinnstillingen er ugyldig. Kontroller Billettinnstillinger.', 'bjornevatn-il' ) . '</p>';
		}
		$window = self::window( $post->ID );
		if ( null !== $window ) {
			echo '<p>' . esc_html( wp_date( 'd.m.Y H:i', $window['start'] ) . ' – ' . wp_date( 'd.m.Y H:i', $window['end'] ) ) . '</p>';
		}
		echo '<p>' . esc_html__( 'Billettkjøp og betaling aktiveres i et senere steg.', 'bjornevatn-il' ) . '</p>';
	}

	public static function save_override( int $id ): void {
		if ( ! BIL_WP_Installer::ready() || self::TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ||
			! isset( $_POST['bil_match_sale_nonce'] ) || ! is_string( $_POST['bil_match_sale_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bil_match_sale_nonce'] ) ), 'bil_match_sale_override_' . $id ) ) {
			return;
		}
		if ( ! isset( $_POST['bil_sale_days'] ) || ! is_string( $_POST['bil_sale_days'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact bounded integer validation below; blank removes override.
		$value  = wp_unslash( $_POST['bil_sale_days'] );
		$result = self::set_override( $id, $value );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400 ) );
		}
	}

	public static function set_status( int $id, string $status ) {
		if ( $id <= 0 || ! BIL_WP_Installer::ready() || self::TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'bil_forbidden', 'Forbidden' );
		}
		$record = get_post( $id );
		if ( ! in_array( $status, array( 'draft', 'publish', 'pending', 'private' ), true ) || 'trash' === $record->post_status || ( 'publish' === $status && null === self::source( $record->post_parent ) ) || ! self::retain_elapsed( $record ) ) {
			return new WP_Error( 'bil_invalid_status', 'Invalid ticket match status' );
		}
		return wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => $status,
			),
			true
		);
	}

	public static function set_override( int $id, $value ) {
		if ( $id <= 0 || ! BIL_WP_Installer::ready() || self::TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'bil_forbidden', 'Forbidden' );
		}
		if ( '' === $value ) {
			delete_post_meta( $id, self::OVERRIDE );
			return ! metadata_exists( 'post', $id, self::OVERRIDE );
		}
		$days = self::normalize_days( $value );
		if ( null === $days ) {
			return new WP_Error( 'bil_invalid_days', __( 'Velg et heltall mellom 0 og 365 dager.', 'bjornevatn-il' ) );
		}
		update_post_meta( $id, self::OVERRIDE, $days );
		return (string) $days === (string) get_post_meta( $id, self::OVERRIDE, true );
	}
}
