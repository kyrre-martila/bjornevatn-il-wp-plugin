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
		self::register_fields();
		add_action( 'admin_menu', array( self::class, 'settings_menu' ) );
		add_action( 'admin_post_bil_save_rental_settings', array( self::class, 'save_settings' ) );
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

	/** Private metadata; all mutations must use the validated booking workflow. */
	private static function register_fields(): void {
		$fields = array(
			'start' => 'integer',
			'end' => 'integer',
			'customer_id' => 'integer',
			'order_id' => 'integer',
			'payment_deadline' => 'integer',
			'price_ore' => 'integer',
			'rate_name' => 'string',
			'customer_note' => 'string',
			'internal_note' => 'string',
		);
		foreach ( $fields as $field => $type ) {
			register_post_meta(
				self::TYPE,
				'_bil_rental_' . $field,
				array(
					'type' => $type,
					'single' => true,
					'show_in_rest' => false,
					'auth_callback' => '__return_false',
				)
			);
		}
	}

	public static function settings(): array {
		$value = get_option( 'bil_rental_settings', array() );
		return is_array( $value ) ? $value : array();
	}

	/** Accept only a distinct, hidden, virtual simple product. Zero unsets the binding. */
	public static function valid_product( int $id ): bool {
		if ( 0 === $id ) {
			return true;
		}
		if ( $id < 0 || ! function_exists( 'wc_get_product' ) ||
			in_array( $id, array( BIL_WP_Ticket_Sale::season_product_id(), BIL_WP_Ticket_Sale::match_product_id() ), true ) ) {
			return false;
		}
		$product = wc_get_product( $id );
		return $product instanceof WC_Product && $product->is_type( 'simple' ) &&
			$product->is_virtual() && ! $product->is_downloadable() &&
			'hidden' === $product->get_catalog_visibility();
	}

	/** Validate integers without accepting fractional or negative values. */
	public static function integer( $value, int $max ): ?int {
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			return null;
		}
		$result = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0, 'max_range' => $max ) ) );
		return false === $result ? null : $result;
	}

	public static function settings_menu(): void {
		add_submenu_page( 'edit.php?post_type=' . self::TYPE, __( 'Utleieinnstillinger', 'bjornevatn-il' ), __( 'Innstillinger', 'bjornevatn-il' ), 'bil_manage_settings', 'bil-rental-settings', array( self::class, 'settings_page' ) );
	}

	public static function settings_page(): void {
		if ( ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		$settings = self::settings();
		echo '<div class="wrap"><h1>' . esc_html__( 'Utleieinnstillinger', 'bjornevatn-il' ) . '</h1>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bil_save_rental_settings">';
		wp_nonce_field( 'bil_save_rental_settings' );
		echo '<p><label for="bil-rental-product">' . esc_html__( 'WooCommerce-produkt', 'bjornevatn-il' ) . '</label> <select id="bil-rental-product" name="product_id"><option value="0">' . esc_html__( 'Ikke valgt', 'bjornevatn-il' ) . '</option>';
		$current = (int) ( $settings['product_id'] ?? 0 );
		$shown = false;
		if ( function_exists( 'wc_get_products' ) ) {
			foreach ( wc_get_products( array( 'type' => 'simple', 'limit' => 100, 'orderby' => 'name', 'order' => 'ASC' ) ) as $product ) {
				$id = $product->get_id();
				if ( self::valid_product( $id ) ) {
					echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( $current, $id, false ) . '>' . esc_html( $product->get_name() . ' (#' . $id . ')' ) . '</option>';
					$shown = $shown || $id === $current;
				}
			}
		}
		if ( $current > 0 && ! $shown ) {
			echo '<option value="' . esc_attr( (string) $current ) . '" selected>' . esc_html( sprintf( __( 'Tidligere valgt produkt (#%d)', 'bjornevatn-il' ), $current ) ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="bil-rental-buffer">' . esc_html__( 'Timer mellom bookinger', 'bjornevatn-il' ) . '</label> <input id="bil-rental-buffer" type="number" name="buffer_hours" min="0" max="168" step="1" required value="' . esc_attr( (string) ( $settings['buffer_hours'] ?? 0 ) ) . '"></p>';
		self::rate_fields( $settings['rates'] ?? array() );
		submit_button();
		echo '</form></div>';
	}

	/** Fixed packages use a duration in hours; hourly rates use whole hours. */
	public static function normalize_rates( $rows ): ?array {
		if ( ! is_array( $rows ) || count( $rows ) > 20 ) {
			return null;
		}
		$rates = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! is_string( $row['name'] ?? null ) ) {
				return null;
			}
			$name = sanitize_text_field( $row['name'] );
			if ( '' === $name ) {
				continue;
			}
			$mode = $row['mode'] ?? '';
			$hours = self::integer( $row['hours'] ?? null, 168 );
			$price = self::integer( $row['price'] ?? null, 1000000 );
			if ( strlen( $name ) > 120 || ! in_array( $mode, array( 'fixed', 'hourly' ), true ) ||
				null === $hours || null === $price || $price <= 0 || ( 'fixed' === $mode && $hours <= 0 ) ) {
				return null;
			}
			$rates[] = array(
				'name' => $name,
				'mode' => $mode,
				'hours' => 'hourly' === $mode ? 1 : $hours,
				'price_ore' => $price * 100,
			);
		}
		return $rates;
	}

	private static function rate_fields( array $rates ): void {
		echo '<h2>' . esc_html__( 'Leietyper og priser', 'bjornevatn-il' ) . '</h2>';
		echo '<p>' . esc_html__( 'Fyll inn navn, prismodell, varighet og pris i hele kroner. Tomt navn fjerner leietypen. Ved timeleie gjelder prisen per time.', 'bjornevatn-il' ) . '</p>';
		echo '<table class="widefat"><thead><tr><th>' . esc_html__( 'Navn', 'bjornevatn-il' ) . '</th><th>' . esc_html__( 'Prismodell', 'bjornevatn-il' ) . '</th><th>' . esc_html__( 'Timer', 'bjornevatn-il' ) . '</th><th>' . esc_html__( 'Pris (kr)', 'bjornevatn-il' ) . '</th></tr></thead><tbody>';
		$count = min( 20, max( 5, count( $rates ) + 1 ) );
		for ( $i = 0; $i < $count; ++$i ) {
			$rate = $rates[ $i ] ?? array();
			$prefix = 'rates[' . $i . ']';
			echo '<tr><td><input aria-label="' . esc_attr__( 'Navn', 'bjornevatn-il' ) . '" name="' . esc_attr( $prefix . '[name]' ) . '" maxlength="120" value="' . esc_attr( $rate['name'] ?? '' ) . '"></td>';
			echo '<td><select aria-label="' . esc_attr__( 'Prismodell', 'bjornevatn-il' ) . '" name="' . esc_attr( $prefix . '[mode]' ) . '"><option value="fixed"' . selected( $rate['mode'] ?? 'fixed', 'fixed', false ) . '>' . esc_html__( 'Fastpris', 'bjornevatn-il' ) . '</option><option value="hourly"' . selected( $rate['mode'] ?? '', 'hourly', false ) . '>' . esc_html__( 'Timepris', 'bjornevatn-il' ) . '</option></select></td>';
			echo '<td><input aria-label="' . esc_attr__( 'Timer', 'bjornevatn-il' ) . '" type="number" min="0" max="168" name="' . esc_attr( $prefix . '[hours]' ) . '" value="' . esc_attr( (string) ( $rate['hours'] ?? 1 ) ) . '"></td>';
			echo '<td><input aria-label="' . esc_attr__( 'Pris i kroner', 'bjornevatn-il' ) . '" type="number" min="0" max="1000000" name="' . esc_attr( $prefix . '[price]' ) . '" value="' . esc_attr( (string) ( ( $rate['price_ore'] ?? 0 ) / 100 ) ) . '"></td></tr>';
		}
		echo '</tbody></table>';
	}

	public static function save_settings(): void {
		if ( ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Bruk skjemaet.', 'bjornevatn-il' ), '', array( 'response' => 405 ) );
		}
		check_admin_referer( 'bil_save_rental_settings' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact integer validation.
		$id = self::integer( wp_unslash( $_POST['product_id'] ?? '' ), PHP_INT_MAX );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact integer validation.
		$buffer = self::integer( wp_unslash( $_POST['buffer_hours'] ?? '' ), 168 );
		if ( null === $id || null === $buffer || ! self::valid_product( $id ) ) {
			wp_die( esc_html__( 'Kontroller produkt og timer mellom bookinger.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
		}
		$settings = self::settings();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated and sanitized by normalize_rates.
		$rates = self::normalize_rates( wp_unslash( $_POST['rates'] ?? null ) );
		if ( null === $rates ) {
			wp_die( esc_html__( 'Kontroller leietyper, varighet og priser.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
		}
		$settings['rates'] = $rates;
		$settings['product_id'] = $id;
		$settings['buffer_hours'] = $buffer;
		update_option( 'bil_rental_settings', $settings, false );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::TYPE . '&page=bil-rental-settings' ) );
		exit;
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
