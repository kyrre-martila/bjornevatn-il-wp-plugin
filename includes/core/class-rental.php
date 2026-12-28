<?php
/** Private clubhouse rental records. Booking transitions are implemented separately. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Rental {
	public const TYPE = 'bil_rental';

	public static function register(): void {
		// Generic post editing is disabled; use the validated rental detail page.
		$cap  = 'bil_manage_settings';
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
					'search_items'  => __( 'Søk i utleier', 'bjornevatn-il' ),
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
		add_action( 'woocommerce_email_before_order_table', array( self::class, 'payment_email_button' ), 5, 4 );
		add_filter( 'woocommerce_email_heading_customer_invoice', array( self::class, 'payment_email_heading' ), 10, 2 );
		add_filter( 'woocommerce_email_subject_customer_invoice', array( self::class, 'payment_email_heading' ), 10, 2 );
		// Cart and Store API must never sell a rental without an approved booking.
		add_filter( 'woocommerce_is_purchasable', array( self::class, 'cart_purchasable' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', array( self::class, 'validate_cart_add' ), PHP_INT_MAX, 2 );
		add_action( 'woocommerce_check_cart_items', array( self::class, 'validate_cart_items' ), PHP_INT_MAX );
		add_filter( 'woocommerce_account_menu_items', array( self::class, 'account_menu' ), 20 );
		add_action( 'woocommerce_account_bil-rentals_endpoint', array( self::class, 'render_account' ) );
		add_action( 'template_redirect', array( self::class, 'account_no_cache' ), 0 );
		add_action( 'template_redirect', array( self::class, 'booking_no_cache' ), 0 );
		add_filter( 'woocommerce_valid_order_statuses_for_payment', array( self::class, 'payment_statuses' ), 10, 2 );
		add_action( 'woocommerce_payment_complete', array( self::class, 'confirm_paid_order' ) );
		add_action( 'woocommerce_order_status_processing', array( self::class, 'confirm_paid_order' ) );
		add_action( 'woocommerce_order_status_completed', array( self::class, 'confirm_paid_order' ) );
		add_action( 'admin_menu', array( self::class, 'settings_menu' ) );
		add_filter( 'manage_bil_rental_posts_columns', array( self::class, 'admin_columns' ), 10, 0 );
		add_action( 'manage_bil_rental_posts_custom_column', array( self::class, 'admin_column' ), 10, 2 );
		add_filter( 'list_table_primary_column', array( self::class, 'admin_primary_column' ), 10, 2 );
		add_action( 'admin_head-edit.php', array( self::class, 'admin_list_style' ) );
		add_filter( 'bulk_actions-edit-bil_rental', '__return_empty_array' );
		add_action( 'restrict_manage_posts', array( self::class, 'create_link' ), 10, 2 );
		add_action( 'admin_post_bil_update_rental', array( self::class, 'update_handler' ) );
		add_action( 'admin_post_bil_save_rental_settings', array( self::class, 'save_settings' ) );
		add_action( 'admin_post_bil_create_rental', array( self::class, 'create_handler' ) );
		add_action( 'admin_post_bil_cancel_hold', array( self::class, 'cancel_hold_handler' ) );
		add_action( 'admin_post_nopriv_bil_cancel_hold', array( self::class, 'cancel_hold_handler' ) );
		add_filter( 'woocommerce_login_redirect', array( self::class, 'resume_booking' ), 99 );
		add_filter( 'woocommerce_registration_redirect', array( self::class, 'resume_booking' ), 99 );
		add_action( 'admin_post_bil_hold_rental', array( self::class, 'hold_handler' ) );
		add_action( 'admin_post_nopriv_bil_hold_rental', array( self::class, 'hold_handler' ) );
		add_action( 'admin_post_bil_request_rental', array( self::class, 'request_handler' ) );
		add_shortcode( 'bil_rental_calendar', array( self::class, 'calendar_shortcode' ) );
		add_shortcode( 'bil_rental_form', array( self::class, 'form_shortcode' ) );
		add_action( 'admin_post_bil_decide_rental', array( self::class, 'decision_handler' ) );
		add_action( 'admin_post_bil_update_rental_note', array( self::class, 'update_note_handler' ) );
		add_action( 'admin_post_bil_delete_rental', array( self::class, 'delete_handler' ) );
		add_action( 'admin_post_bil_cancel_manual_rental', array( self::class, 'cancel_manual_handler' ) );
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

	public static function account_query_vars( array $vars ): array {
		$vars['bil-rentals'] = 'utleier';
		return $vars;
	}

	public static function account_menu( array $items ): array {
		$result = array();
		foreach ( $items as $key => $label ) {
			$result[ $key ] = $label;
			if ( 'dashboard' === $key ) {
				$result['bil-rentals'] = __( 'Mine utleier', 'bjornevatn-il' );
			}
		}
		if ( ! isset( $result['bil-rentals'] ) ) {
			$result['bil-rentals'] = __( 'Mine utleier', 'bjornevatn-il' );
		}
		return $result;
	}

	public static function account_no_cache(): void {
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {
			nocache_headers();
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
		}
	}

	/** Never accept a customer identifier from the request. */
	public static function render_account(): void {
		$customer_id = get_current_user_id();
		if ( ! $customer_id || ! BIL_WP_Installer::ready() || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only bounded pagination.
		$page   = self::integer( wp_unslash( $_GET['bil_rental_page'] ?? '1' ), 1000 );
		$page   = max( 1, $page ?? 1 );
		$query  = new WP_Query(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => array_keys( self::statuses() ),
				'author'         => $customer_id,
				'posts_per_page' => 20,
				'paged'          => $page,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$labels = self::statuses();
		echo '<h2>' . esc_html__( 'Mine utleier', 'bjornevatn-il' ) . '</h2>';
		$shown = false;
		foreach ( $query->posts as $record ) {
			if ( (int) $record->post_author !== $customer_id || (int) get_post_meta( $record->ID, '_bil_rental_customer_id', true ) !== $customer_id ) {
				continue;
			}
			$shown    = true;
			$id       = $record->ID;
			$start    = (int) get_post_meta( $id, '_bil_rental_start', true );
			$end      = (int) get_post_meta( $id, '_bil_rental_end', true );
			$price    = (int) get_post_meta( $id, '_bil_rental_price_ore', true );
			$order_id = (int) get_post_meta( $id, '_bil_rental_order_id', true );
			echo '<article class="bil-account-rental"><h3>' . esc_html( $record->post_title ) . '</h3>';
			echo '<p class="bil-account-rental__period">' . esc_html( wp_date( 'd.m.Y H:i', $start ) . ' – ' . wp_date( 'd.m.Y H:i', $end ) ) . '</p>';
			echo '<p class="bil-account-rental__status">' . esc_html( $labels[ $record->post_status ] ) . '</p>';
			echo '<p class="bil-account-rental__price">' . esc_html( number_format_i18n( $price / 100, 2 ) . ' kr' ) . '</p>';
			$order = $order_id ? wc_get_order( $order_id ) : false;
			if ( $order instanceof WC_Order && (int) $order->get_customer_id() === $customer_id && (int) $order->get_meta( '_bil_rental_id' ) === $id ) {
				echo '<p><a href="' . esc_url( $order->get_view_order_url() ) . '">' . esc_html__( 'Vis ordre', 'bjornevatn-il' ) . '</a></p>';
				if ( 'bil_r_unpaid' === $record->post_status && $order->needs_payment() && 'NOK' === $order->get_currency() && (int) round( (float) $order->get_total() * 100 ) === $price ) {
					echo '<p><a class="woocommerce-button button bil-account-rental__pay" href="' . esc_url( $order->get_checkout_payment_url() ) . '">' . esc_html__( 'Betal utleie', 'bjornevatn-il' ) . '</a></p>';
				}
			}
			echo '</article>';
		}
		if ( ! $shown ) {
			echo '<p class="bil-account-empty">' . esc_html__( 'Ingen utleier å vise.', 'bjornevatn-il' ) . '</p>';
		}
		$url = wc_get_account_endpoint_url( 'bil-rentals' );
		if ( $page > 1 ) {
			echo '<p><a href="' . esc_url( add_query_arg( 'bil_rental_page', $page - 1, $url ) ) . '">' . esc_html__( 'Nyere utleier', 'bjornevatn-il' ) . '</a></p>';
		}
		if ( $page < (int) $query->max_num_pages && $page < 1000 ) {
			echo '<p><a href="' . esc_url( add_query_arg( 'bil_rental_page', $page + 1, $url ) ) . '">' . esc_html__( 'Eldre utleier', 'bjornevatn-il' ) . '</a></p>';
		}
	}

	/** Private metadata; all mutations must use the validated booking workflow. */
	private static function register_fields(): void {
		$fields = array(
			'start'            => 'integer',
			'end'              => 'integer',
			'customer_id'      => 'integer',
			'order_id'         => 'integer',
			'payment_deadline' => 'integer',
			'price_ore'        => 'integer',
			'rate_name'        => 'string',
			'customer_note'    => 'string',
			'internal_note'    => 'string',
			'manual_email'     => 'string',
			'manual_phone'     => 'string',
			'external_payment' => 'array',
		);
		foreach ( $fields as $field => $type ) {
			register_post_meta(
				self::TYPE,
				'_bil_rental_' . $field,
				array(
					'type'          => $type,
					'single'        => true,
					'show_in_rest'  => false,
					'auth_callback' => '__return_false',
				)
			);
		}
	}

	public static function settings(): array {
		$value = get_option( 'bil_rental_settings', array() );
		return is_array( $value ) ? $value : array();
	}

	/** The reserved product is payable only through a linked WooCommerce order. */
	public static function is_rental_product( int $id ): bool {
		$settings = self::settings();
		return $id > 0 && $id === (int) ( $settings['product_id'] ?? 0 );
	}

	/** WooCommerce applies purchasability to classic carts and Store API carts. */
	public static function cart_purchasable( bool $purchasable, WC_Product $product ): bool {
		return $purchasable && ! self::is_rental_product( $product->get_id() );
	}

	/** Reject direct classic/Store API add-to-cart requests, including custom buttons. */
	public static function validate_cart_add( bool $valid, int $product_id ): bool {
		return $valid && ! self::is_rental_product( $product_id );
	}

	/** Fail checkout if an older cart session still contains the reserved product. */
	public static function validate_cart_items(): void {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( self::is_rental_product( (int) ( $item['product_id'] ?? 0 ) ) ) {
				wc_add_notice( __( 'Utleie må bestilles og godkjennes før betaling.', 'bjornevatn-il' ), 'error' );
				return;
			}
		}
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
			'hidden' === $product->get_catalog_visibility() && $product->is_sold_individually();
	}

	/** Validate integers without accepting fractional or negative values. */
	public static function integer( $value, int $max ): ?int {
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			return null;
		}
		$result = filter_var(
			$value,
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => 0,
					'max_range' => $max,
				),
			)
		);
		return false === $result ? null : $result;
	}

	/** Public output contains only availability, never booking records or customer data. */
	public static function calendar_shortcode(): string {
		wp_enqueue_script( 'bil-rental', plugins_url( 'assets/js/bil-rental.js', BIL_WP_FILE ), array(), BIL_WP_VERSION, true );
		if ( ! BIL_WP_Installer::ready() ) {
			return '';
		}
		$settings = self::settings();
		$rates    = $settings['rates'] ?? array();
		$product  = (int) ( $settings['product_id'] ?? 0 );
		if ( ! $rates || ! $product || ! self::valid_product( $product ) ) {
			return esc_html__( 'Digital booking er ikke åpnet ennå.', 'bjornevatn-il' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only calendar navigation or display notice; no mutation.
		$month   = isset( $_GET['bil_month'] ) && is_string( $_GET['bil_month'] ) ? sanitize_text_field( wp_unslash( $_GET['bil_month'] ) ) : '';
		$first   = DateTimeImmutable::createFromFormat( '!Y-m', $month, wp_timezone() );
		$today   = current_datetime()->setTime( 0, 0 );
		$current = $today->modify( 'first day of this month' );
		if ( false === $first || $first->format( 'Y-m' ) !== $month || $first < $current || $first > $current->modify( '+24 months' ) ) {
			$first = $current;
		}
		$next = $first->modify( '+1 month' );
		// Fetch the occupied intervals once, using the same authoritative availability rules.
		$intervals = self::calendar_intervals( 0, true );
		ob_start();
		echo '<div class="bil-rental-calendar-wrap" id="bil-calendar"><div class="bil-rental-calendar__navigation">';
		if ( $first > $current ) {
			echo '<a aria-label="' . esc_attr__( 'Forrige måned', 'bjornevatn-il' ) . '" href="' . esc_url( add_query_arg( 'bil_month', $first->modify( '-1 month' )->format( 'Y-m' ), get_permalink() ) . '#bil-calendar' ) . '">‹</a>';
		} else {
			echo '<span aria-hidden="true">‹</span>';
		}
		echo '<h3 class="bil-rental-calendar__month">' . esc_html( wp_date( 'F Y', $first->getTimestamp() ) ) . '</h3>';
		if ( $first < $current->modify( '+24 months' ) ) {
			echo '<a aria-label="' . esc_attr__( 'Neste måned', 'bjornevatn-il' ) . '" href="' . esc_url( add_query_arg( 'bil_month', $next->format( 'Y-m' ), get_permalink() ) . '#bil-calendar' ) . '">›</a>';
		} else {
			echo '<span aria-hidden="true">›</span>';
		}
		echo '</div><table class="bil-rental-calendar"><thead><tr>';
		foreach ( array( 'Man', 'Tir', 'Ons', 'Tor', 'Fre', 'Lør', 'Søn' ) as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$offset = (int) $first->format( 'N' ) - 1;
		$total  = (int) $first->format( 't' );
		$cells  = (int) ceil( ( $offset + $total ) / 7 ) * 7;
		for ( $cell = 0; $cell < $cells; ++$cell ) {
			if ( 0 === $cell % 7 ) {
				echo '<tr>';
			}
			$number = $cell - $offset + 1;
			if ( $number >= 1 && $number <= $total ) {
				$day      = $first->modify( '+' . ( $number - 1 ) . ' days' );
				$from     = $day->getTimestamp();
				$to       = $day->modify( '+1 day' )->getTimestamp();
				$occupied = is_wp_error( $intervals );
				if ( ! $occupied ) {
					foreach ( $intervals['rows'] as $row ) {
						if ( self::overlaps( $from, $to, $row[0], $row[1], $intervals['buffer'], true, $row[2] ) ) {
							$occupied = true;
							break;
						}
					}
				}
				$state = $day < $today ? 'past' : ( is_wp_error( $intervals ) ? 'unknown' : ( $occupied ? 'partial' : 'available' ) );
				if ( in_array( $state, array( 'partial', 'available' ), true ) ) {
					$free = false;
					foreach ( $rates as $rate ) {
						for ( $hour = 0; $hour < 24; ++$hour ) {
							$slot = self::local_time( $day->format( 'Y-m-d' ) . sprintf( 'T%02d:00', $hour ) );
							if ( null !== $slot && $slot > time() && self::rate_allows_start( $rate, $slot ) && self::period_free( $slot, $slot + (int) $rate['hours'] * HOUR_IN_SECONDS, $intervals ) ) {
								$free = true;
								break 2;
							}
						}
					}
					$state = $free ? $state : 'occupied';
				}
				$labels = array(
					'past'      => __( 'Passert', 'bjornevatn-il' ),
					'unknown'   => __( 'Ukjent', 'bjornevatn-il' ),
					'partial'   => __( 'Delvis ledig', 'bjornevatn-il' ),
					'available' => __( 'Ledig', 'bjornevatn-il' ),
					'occupied'  => __( 'Opptatt', 'bjornevatn-il' ),
				);
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only selected date.
				$selected = isset( $_GET['bil_day'] ) && is_string( $_GET['bil_day'] ) && $day->format( 'Y-m-d' ) === sanitize_text_field( wp_unslash( $_GET['bil_day'] ) );
				echo '<td class="bil-rental-calendar__day bil-rental-calendar__day--' . esc_attr( $state ) . ( $selected ? ' bil-rental-calendar__day--selected' : '' ) . '">';
				if ( in_array( $state, array( 'available', 'partial' ), true ) ) {
					$url = add_query_arg(
						array(
							'bil_month' => $first->format( 'Y-m' ),
							'bil_day'   => $day->format( 'Y-m-d' ),
						),
						get_permalink()
					);
					echo '<a aria-label="' . esc_attr( wp_date( 'j. F', $from ) . ' – ' . $labels[ $state ] ) . '" href="' . esc_url( $url . '#bil-booking' ) . '">' . esc_html( (string) $number ) . '</a>';
				} else {
					echo '<span aria-label="' . esc_attr( $labels[ $state ] ) . '">' . esc_html( (string) $number ) . '</span>';
				}
			} else {
				echo '<td class="bil-rental-calendar__empty">';
			}
			echo '</td>';
			if ( 6 === $cell % 7 ) {
				echo '</tr>';
			}
		}
		echo '</tbody></table><p class="bil-rental-calendar__legend"><span class="bil-rental-calendar__day--available">' . esc_html__( 'Ledig', 'bjornevatn-il' ) . '</span> · <span class="bil-rental-calendar__day--partial">' . esc_html__( 'Delvis ledig', 'bjornevatn-il' ) . '</span> · <span class="bil-rental-calendar__day--occupied">' . esc_html__( 'Opptatt', 'bjornevatn-il' ) . '</span></p>';
		echo '</div>';
		return (string) ob_get_clean();
	}

	/** Independently placeable form; Etch owns layout and visual styles. */
	public static function booking_no_cache(): void {
		// Booking selections and browser-specific hold state must not be shared by caches.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only cache policy.
		if ( isset( $_GET['bil_month'] ) || isset( $_GET['bil_day'] ) || isset( $_COOKIE['bil_rental_hold'] ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
		}
	}

	public static function form_shortcode(): string {
		wp_enqueue_script( 'bil-rental', plugins_url( 'assets/js/bil-rental.js', BIL_WP_FILE ), array(), BIL_WP_VERSION, true );
		if ( ! BIL_WP_Installer::ready() ) {
			return '';
		}
		$settings = self::settings();
		$rates    = $settings['rates'] ?? array();
		$product  = (int) ( $settings['product_id'] ?? 0 );
		if ( ! $rates || ! $product || ! self::valid_product( $product ) ) {
			return esc_html__( 'Digital booking er ikke åpnet ennå.', 'bjornevatn-il' );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only selection; the request handler validates the final POST.
		if ( isset( $_GET['bil_rental_sent'] ) ) {
			return '<div class="bil-rental-form-wrap" id="bil-booking"><p role="status">' . esc_html__( 'Forespørselen er sendt. Perioden er reservert i påvente av klubbens behandling.', 'bjornevatn-il' ) . '</p></div>';
		}
		$date  = isset( $_GET['bil_day'] ) && is_string( $_GET['bil_day'] ) ? sanitize_text_field( wp_unslash( $_GET['bil_day'] ) ) : '';
		$day   = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		$today = current_datetime()->setTime( 0, 0 );
		if ( ! $day || $day->format( 'Y-m-d' ) !== $date || $day < $today || $day >= $today->modify( 'first day of this month' )->modify( '+25 months' ) ) {
			return '<div class="bil-rental-form-wrap" id="bil-booking">' . self::resume_notice() . '<p>' . esc_html__( 'Velg en dato i kalenderen.', 'bjornevatn-il' ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact integer validation.
		$index = self::integer( wp_unslash( $_GET['bil_rate'] ?? '' ), 19 );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact integer validation.
		$start = self::integer( wp_unslash( $_GET['bil_start'] ?? '' ), PHP_INT_MAX );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact integer validation.
		$end = self::integer( wp_unslash( $_GET['bil_end'] ?? '' ), PHP_INT_MAX );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$intervals = self::calendar_intervals( 0, true );
		if ( is_wp_error( $intervals ) ) {
			return esc_html( $intervals->get_error_message() );
		}
		$base  = add_query_arg(
			array(
				'bil_month' => $day->format( 'Y-m' ),
				'bil_day'   => $date,
			),
			get_permalink()
		);
		$slots = array();
		foreach ( $rates as $key => $rate ) {
			$duration = 'fixed' === $rate['mode'] ? (int) $rate['hours'] : 1;
			for ( $hour = 0; $hour < 24; ++$hour ) {
				$from = self::local_time( $date . sprintf( 'T%02d:00', $hour ) );
				if ( null === $from || $from <= time() || ! self::rate_allows_start( $rate, $from ) ) {
					continue;
				}
				$to = $from + $duration * HOUR_IN_SECONDS;
				if ( self::period_free( $from, $to, $intervals ) ) {
					$slots[ $key ][] = $from;
				}
			}
		}
		$hold   = self::active_holds()[ self::hold_key() ] ?? null;
		$locked = null !== $index && null !== $start && null !== $end && isset( $slots[ $index ] )
			&& in_array( $start, $slots[ $index ], true )
			&& self::rate_allows_period( $rates[ $index ], $start, $end )
			&& self::period_free( $start, $end, $intervals )
			&& self::matches_hold( $hold, $start, $end, $index, self::rate_version( $settings ) );
		ob_start();
		echo '<div class="bil-rental-form-wrap" id="bil-booking">';
		if ( ! $locked ) {
			echo self::resume_notice(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped markup from resume_notice.
			echo '<h3>' . esc_html( wp_date( 'l j. F Y', $day->getTimestamp() ) ) . '</h3>';
			foreach ( $slots as $key => $times ) {
				$rate = $rates[ $key ];
				/* translators: %d: rental duration in hours. */
				$duration = 'hourly' === $rate['mode'] ? __( 'Velg antall timer', 'bjornevatn-il' ) : sprintf( _n( '%d time', '%d timer', $rate['hours'], 'bjornevatn-il' ), $rate['hours'] );
				$price    = number_format_i18n( $rate['price_ore'] / 100, 0 ) . ' kr' . ( 'hourly' === $rate['mode'] ? '/time' : '' );
				$selected = $index === $key;
				echo '<p><a class="bil-rental-rate' . ( $selected ? ' bil-rental-rate--selected' : '' ) . '" ' . ( $selected ? 'aria-current="true" ' : '' ) . 'href="' . esc_url( add_query_arg( 'bil_rate', $key, $base ) . '#bil-booking' ) . '"><span class="bil-rental-rate__details"><span class="bil-rental-rate__name">' . esc_html( $rate['name'] ) . '</span><small class="bil-rental-rate__duration">' . esc_html( $duration ) . '</small></span><span class="bil-rental-rate__price">' . esc_html( $price ) . '</span></a></p>';
			}
			if ( ! $slots ) {
				echo '<p>' . esc_html__( 'Ingen ledige leieperioder denne dagen.', 'bjornevatn-il' ) . '</p>';
			}
		}
		if ( null !== $index && isset( $slots[ $index ] ) ) {
			$rate     = $rates[ $index ];
			$hourly   = 'hourly' === $rate['mode'];
			$rate_url = add_query_arg( 'bil_rate', $index, $base );
			if ( ! $locked ) {
				echo '<h4>' . esc_html( $rate['name'] ) . '</h4><label for="bil-rental-start">' . esc_html__( 'Velg starttid', 'bjornevatn-il' ) . '</label><select id="bil-rental-start" class="bil-rental-time-select"><option value="" disabled' . selected( in_array( $start, $slots[ $index ], true ), false, false ) . '>' . esc_html__( 'Velg tidspunkt', 'bjornevatn-il' ) . '</option>';
				foreach ( $slots[ $index ] as $from ) {
					$args = array( 'bil_start' => $from );
					if ( ! $hourly ) {
						$args['bil_end'] = $from + (int) $rate['hours'] * HOUR_IN_SECONDS;
					}
					echo '<option value="' . esc_url( add_query_arg( $args, $rate_url ) . '#bil-booking' ) . '"' . selected( $start, $from, false ) . '>' . esc_html( wp_date( 'H:i', $from ) ) . '</option>';
				}
				echo '</select>';
			}
			if ( in_array( $start, $slots[ $index ], true ) ) {
				$ends = array();
				if ( $hourly ) {
					if ( ! $locked ) {
						echo '<label for="bil-rental-end">' . esc_html__( 'Velg sluttid', 'bjornevatn-il' ) . '</label><select id="bil-rental-end" class="bil-rental-time-select"><option value="" disabled' . selected( null !== $end && self::rate_allows_period( $rate, $start, $end ) && self::period_free( $start, $end, $intervals ), false, false ) . '>' . esc_html__( 'Velg tidspunkt', 'bjornevatn-il' ) . '</option>';
					}
					$midnight = $day->modify( '+1 day' )->getTimestamp();
					for ( $to = $start + HOUR_IN_SECONDS; $to <= $midnight; $to += HOUR_IN_SECONDS ) {
						if ( ! self::period_free( $start, $to, $intervals ) ) {
							break;
						}
						$ends[] = $to;
						$url    = add_query_arg(
							array(
								'bil_start' => $start,
								'bil_end'   => $to,
							),
							$rate_url
						);
						if ( ! $locked ) {
							echo '<option value="' . esc_url( $url . '#bil-booking' ) . '"' . selected( $end, $to, false ) . '>' . esc_html( wp_date( 'H:i', $to ) . ( $to === $midnight ? ' (' . __( 'neste dag', 'bjornevatn-il' ) . ')' : '' ) ) . '</option>';
						}
					}
					if ( ! $locked ) {
						echo '</select>';
					}
				} else {
					$ends[] = $start + (int) $rate['hours'] * HOUR_IN_SECONDS;
				}
				if ( in_array( $end, $ends, true ) ) {
					$price  = (int) $rate['price_ore'] * ( $hourly ? ( $end - $start ) / HOUR_IN_SECONDS : 1 );
					$return = add_query_arg(
						array(
							'bil_start' => $start,
							'bil_end'   => $end,
						),
						$rate_url
					) . '#bil-booking';
					echo '<section class="bil-rental-summary"><h3>' . esc_html__( 'Din leieperiode', 'bjornevatn-il' ) . '</h3><p>' . esc_html( $rate['name'] ) . '</p><dl><dt>' . esc_html__( 'Fra', 'bjornevatn-il' ) . '</dt><dd>' . esc_html( wp_date( 'l j. F Y H:i', $start ) ) . '</dd><dt>' . esc_html__( 'Til', 'bjornevatn-il' ) . '</dt><dd>' . esc_html( wp_date( 'l j. F Y H:i', $end ) ) . '</dd><dt>' . esc_html__( 'Varighet', 'bjornevatn-il' ) . '</dt><dd>' . esc_html( number_format_i18n( ( $end - $start ) / HOUR_IN_SECONDS ) . ' timer' ) . '</dd><dt>' . esc_html__( 'Totalpris', 'bjornevatn-il' ) . '</dt><dd class="bil-rental-summary__price">' . esc_html( number_format_i18n( $price / 100, 0 ) . ' kr' ) . '</dd></dl></section>';
					if ( $locked ) {
						echo '<p><a href="' . esc_url( $rate_url . '#bil-booking' ) . '">' . esc_html__( 'Endre leieperiode', 'bjornevatn-il' ) . '</a></p>';
						echo '<p class="bil-rental-countdown" data-remaining="' . esc_attr( (string) max( 0, $hold['expires'] - time() ) ) . '">' . esc_html__( 'Tid igjen til å fullføre', 'bjornevatn-il' ) . ' <time>' . esc_html( wp_date( 'H:i', $hold['expires'] ) ) . '</time></p>';
					}
					if ( ! $locked ) {
						echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bil_hold_rental">';
						wp_nonce_field( 'bil_hold_rental' );
						foreach ( array(
							'start'   => $start,
							'end'     => $end,
							'rate'    => $index,
							'version' => self::rate_version( $settings ),
							'return'  => $return,
						) as $key => $value ) {
							echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
						}
						echo '<button class="bil-rental-form__submit" type="submit">' . esc_html__( 'Gå videre', 'bjornevatn-il' ) . '</button></form>';
					} elseif ( ! is_user_logged_in() ) {
						echo '<p><a href="' . esc_url( add_query_arg( 'redirect_to', $return, wc_get_page_permalink( 'myaccount' ) ) ) . '">' . esc_html__( 'Logg inn eller opprett konto', 'bjornevatn-il' ) . '</a></p>';
					} else {
						echo '<form id="bil-rental-request" class="bil-rental-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bil_request_rental">';
						wp_nonce_field( 'bil_request_rental' );
						foreach ( array(
							'rate_version' => self::rate_version( $settings ),
							'rate'         => $index,
							'start'        => $start,
							'end'          => $end,
						) as $key => $value ) {
							echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
						}
						echo '<p class="bil-rental-form__field"><label>' . esc_html__( 'Formål og merknader', 'bjornevatn-il' ) . '<textarea name="note" required maxlength="2000"></textarea></label></p><p>' . esc_html__( 'Dette er en forespørsel, ikke en bekreftet reservasjon.', 'bjornevatn-il' ) . '</p></form>';
					}
					if ( $locked ) {
						echo '<div class="bil-rental-actions">';
						if ( is_user_logged_in() ) {
							echo '<button class="bil-rental-form__submit" type="submit" form="bil-rental-request">' . esc_html__( 'Send leieforespørsel', 'bjornevatn-il' ) . '</button>';
						}
						echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bil_cancel_hold"><input type="hidden" name="return" value="' . esc_attr( $base . '#bil-booking' ) . '">';
						wp_nonce_field( 'bil_cancel_hold' );
						echo '<button type="submit" aria-label="' . esc_attr__( 'Avbryt reservasjon', 'bjornevatn-il' ) . '">' . esc_html__( 'Avbryt', 'bjornevatn-il' ) . '</button></form>';
						echo '</div>';
					}
				}
			}
		}
		echo '</div>';
		return (string) ob_get_clean();
	}

	private static function resume_notice(): string {
		$hold = self::active_holds()[ self::hold_key() ] ?? null;
		if ( ! is_array( $hold ) || empty( $hold['return'] ) ) {
			return '';
		}
		return '<p class="bil-rental-resume"><a href="' . esc_url( $hold['return'] ) . '">' . esc_html__( 'Fortsett aktiv reservasjon', 'bjornevatn-il' ) . '</a> – ' . esc_html( wp_date( 'd.m. H:i', $hold['start'] ) ) . '</p>';
	}

	public static function rate_allows_start( array $rate, int $start ): bool {
		$hour = (int) wp_date( 'G', $start );
		return in_array( (int) wp_date( 'N', $start ), $rate['days'] ?? range( 1, 7 ), true )
			&& $hour >= ( $rate['first_hour'] ?? 0 ) && $hour <= ( $rate['last_hour'] ?? 23 )
			&& '00:00' === wp_date( 'i:s', $start );
	}

	private static function period_free( int $start, int $end, array $intervals ): bool {
		foreach ( $intervals['rows'] as $row ) {
			if ( self::overlaps( $start, $end, $row[0], $row[1], $intervals['buffer'], false, $row[2] ) ) {
				return false;
			}
		}
		return true;
	}

	/** Anonymous browser ownership is independent of WordPress authentication. */
	private static function hold_key(): string {
		$token = isset( $_COOKIE['bil_rental_hold'] ) && is_string( $_COOKIE['bil_rental_hold'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['bil_rental_hold'] ) ) : '';
		return preg_match( '/^[a-f0-9]{64}$/D', $token ) ? hash( 'sha256', $token ) : '';
	}

	public static function resume_booking( $redirect ) {
		$hold = self::active_holds()[ self::hold_key() ] ?? null;
		return is_array( $hold ) && ! empty( $hold['return'] ) ? wp_validate_redirect( $hold['return'], is_string( $redirect ) ? $redirect : home_url( '/' ) ) : $redirect;
	}

	public static function cancel_hold_handler(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Ugyldig forespørsel.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
		}
		check_admin_referer( 'bil_cancel_hold' );
		$result = self::with_calendar_lock(
			static function () {
				$holds = self::active_holds();
				$key   = self::hold_key();
				if ( ! isset( $holds[ $key ] ) ) {
					return true;
				}
				unset( $holds[ $key ] );
				return update_option( 'bil_rental_holds', $holds, false );
			}
		);
		if ( true !== $result ) {
			wp_die( esc_html__( 'Kunne ikke avbryte reservasjonen.', 'bjornevatn-il' ), '', array( 'response' => 409 ) );
		}
		$return = isset( $_POST['return'] ) && is_string( $_POST['return'] ) ? esc_url_raw( wp_unslash( $_POST['return'] ) ) : home_url( '/' );
		wp_safe_redirect( $return );
		exit;
	}

	private static function active_holds(): array {
		// A request may have read the option before acquiring the calendar lock.
		wp_cache_delete( 'bil_rental_holds', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$holds = get_option( 'bil_rental_holds', array() );
		return array_filter(
			is_array( $holds ) ? $holds : array(),
			static function ( $hold ) {
				return $hold['expires'] > time();
			}
		);
	}

	public static function rate_allows_period( array $rate, int $start, int $end ): bool {
		if ( $end <= $start || ! self::rate_allows_start( $rate, $start ) || '00:00' !== wp_date( 'i:s', $end ) ) {
			return false;
		}
		$hours = ( $end - $start ) / HOUR_IN_SECONDS;
		if ( $hours > 168 || floor( $hours ) !== (float) $hours ) {
			return false;
		}
		if ( 'fixed' === $rate['mode'] ) {
			return (float) $hours === (float) $rate['hours'];
		}
		$midnight = ( new DateTimeImmutable( '@' . $start ) )->setTimezone( wp_timezone() )->setTime( 0, 0 )->modify( '+1 day' );
		return $end <= $midnight->getTimestamp();
	}

	private static function matches_hold( $hold, int $start, int $end, int $rate, string $version ): bool {
		return is_array( $hold ) && $hold['expires'] > time() && $hold['start'] === $start && $hold['end'] === $end && $hold['rate'] === $rate && hash_equals( $hold['version'], $version );
	}

	public static function hold_handler(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! BIL_WP_Installer::ready() ) {
			wp_die( esc_html__( 'Ugyldig forespørsel.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
		}
		check_admin_referer( 'bil_hold_rental' );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact integer validation.
		$start = self::integer( wp_unslash( $_POST['start'] ?? '' ), PHP_INT_MAX );
		$end   = self::integer( wp_unslash( $_POST['end'] ?? '' ), PHP_INT_MAX );
		$index = self::integer( wp_unslash( $_POST['rate'] ?? '' ), 19 );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$version = isset( $_POST['version'] ) && is_string( $_POST['version'] ) ? sanitize_text_field( wp_unslash( $_POST['version'] ) ) : '';
		$return  = isset( $_POST['return'] ) && is_string( $_POST['return'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['return'] ) ), home_url( '/' ) ) : home_url( '/' );
		if ( null === $start || null === $end || null === $index || $start <= time() || $end <= $start || $start >= current_datetime()->modify( 'first day of this month' )->setTime( 0, 0 )->modify( '+25 months' )->getTimestamp() ) {
			wp_die( esc_html__( 'Ugyldig leieperiode.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
		}
		$key   = self::hold_key();
		$token = '';
		if ( '' === $key ) {
			$token = bin2hex( random_bytes( 32 ) );
			$key   = hash( 'sha256', $token );
		}
		$result = self::with_calendar_lock(
			static function () use ( $key, $start, $end, $index, $version, $return ) {
				wp_cache_delete( 'bil_rental_settings', 'options' );
				wp_cache_delete( 'alloptions', 'options' );
				$settings = self::settings();
				$rate     = $settings['rates'][ $index ] ?? null;
				if ( $start <= time() || ! is_array( $rate ) || ! self::rate_allows_period( $rate, $start, $end ) || ! hash_equals( self::rate_version( $settings ), $version ) || empty( $settings['product_id'] ) || ! self::valid_product( (int) $settings['product_id'] ) ) {
					return false;
				}
				$holds    = self::active_holds();
				$existing = $holds[ $key ] ?? null;
				if ( self::matches_hold( $existing, $start, $end, $index, $version ) ) {
					return true;
				}
				// Limit anonymous holds from one network without storing raw addresses.
				$address = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
				$network = hash_hmac( 'sha256', $address, wp_salt( 'nonce' ) );
				$count   = 0;
				foreach ( $holds as $hold ) {
					if ( ( $hold['network'] ?? '' ) === $network ) {
						++$count;
					}
				}
				if ( ( ! $existing && ( $count >= 3 || count( $holds ) >= 100 ) ) || true !== self::available( $start, $end, 0, false, true ) ) {
					return false;
				}
				$holds[ $key ] = array(
					'start'   => $start,
					'end'     => $end,
					'rate'    => $index,
					'version' => $version,
					'expires' => $existing['expires'] ?? time() + 30 * MINUTE_IN_SECONDS,
					'return'  => $return,
					'network' => $network,
				);
				return update_option( 'bil_rental_holds', $holds, false );
			}
		);
		if ( true !== $result ) {
			wp_die( esc_html__( 'Perioden er ikke tilgjengelig, eller du har allerede en aktiv reservasjon.', 'bjornevatn-il' ), '', array( 'response' => 409 ) );
		}
		$hold = self::active_holds()[ $key ] ?? null;
		if ( is_array( $hold ) ) {
			$token = '' !== $token ? $token : sanitize_text_field( wp_unslash( $_COOKIE['bil_rental_hold'] ?? '' ) );
			setcookie(
				'bil_rental_hold',
				$token,
				array(
					'expires'  => $hold['expires'],
					'path'     => '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		wp_safe_redirect( $return );
		exit;
	}

	/** Bind the displayed quote to the current product and rate configuration. */
	private static function rate_version( array $settings ): string {
		return hash( 'sha256', (string) wp_json_encode( array( $settings['product_id'] ?? 0, $settings['rates'] ?? array() ) ) );
	}

	public static function request_handler(): void {
		if ( ! is_user_logged_in() || ! BIL_WP_Installer::ready() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'bil_request_rental' );
		$version = isset( $_POST['rate_version'] ) && is_string( $_POST['rate_version'] ) ? sanitize_text_field( wp_unslash( $_POST['rate_version'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact integer validation.
		$index = self::integer( wp_unslash( $_POST['rate'] ?? '' ), 19 );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact integer validation.
		$start = self::integer( wp_unslash( $_POST['start'] ?? '' ), PHP_INT_MAX );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact integer validation.
		$end  = self::integer( wp_unslash( $_POST['end'] ?? '' ), PHP_INT_MAX );
		$note = isset( $_POST['note'] ) && is_string( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		if ( null === $index || null === $start || null === $end || $start <= time() || $end <= $start || '' === $note || strlen( $note ) > 2000 ) {
			wp_die( esc_html__( 'Kontroller leieperioden og formålet.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
		}
		$result = self::with_calendar_lock(
			static function () use ( $index, $start, $end, $note, $version ) {
				wp_cache_delete( 'bil_rental_settings', 'options' );
				wp_cache_delete( 'alloptions', 'options' );
				$settings = self::settings();
				$product  = (int) ( $settings['product_id'] ?? 0 );
				$rate     = $settings['rates'][ $index ] ?? null;
				if ( ! hash_equals( self::rate_version( $settings ), $version ) ) {
					return new WP_Error( 'bil_rental_quote_changed', __( 'Prisene er endret. Last inn skjemaet på nytt.', 'bjornevatn-il' ) );
				}
				$hours = ( $end - $start ) / HOUR_IN_SECONDS;
				if ( $start <= time() || ! $product || ! self::valid_product( $product ) || ! is_array( $rate ) || ! self::rate_allows_period( $rate, $start, $end ) ) {
					return new WP_Error( 'bil_rental_rate', __( 'Velg en gyldig leietype og varighet i hele timer.', 'bjornevatn-il' ) );
				}
				$holds = self::active_holds();
				$key   = self::hold_key();
				if ( ! self::matches_hold( $holds[ $key ] ?? null, $start, $end, $index, $version ) ) {
					return new WP_Error( 'bil_rental_hold_expired', __( 'Reservasjonen er utløpt. Velg perioden på nytt.', 'bjornevatn-il' ) );
				}
				$available = self::available( $start, $end, 0, false, true );
				if ( true !== $available ) {
					return is_wp_error( $available ) ? $available : new WP_Error( 'bil_rental_overlap', __( 'Perioden er ikke ledig.', 'bjornevatn-il' ) );
				}
				$customer = get_current_user_id();
				$price    = (int) $rate['price_ore'] * ( 'hourly' === $rate['mode'] ? (int) $hours : 1 );
				$id       = wp_insert_post(
					array(
						'post_type'   => self::TYPE,
						'post_status' => 'draft',
						'post_title'  => $rate['name'],
						'post_author' => $customer,
					),
					true
				);
				if ( is_wp_error( $id ) || ! $id ) {
					return new WP_Error( 'bil_rental_write', __( 'Kunne ikke lagre forespørselen.', 'bjornevatn-il' ) );
				}
				foreach ( array(
					'start'         => $start,
					'end'           => $end,
					'customer_id'   => $customer,
					'price_ore'     => $price,
					'rate_name'     => $rate['name'],
					'customer_note' => $note,
				) as $key => $value ) {
					if ( false === add_post_meta( $id, '_bil_rental_' . $key, $value, true ) ) {
						wp_delete_post( $id, true );
						return new WP_Error( 'bil_rental_write', __( 'Kunne ikke lagre forespørselen.', 'bjornevatn-il' ) );
					}
				}
				$saved = wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => 'bil_r_requested',
					),
					true
				);
				if ( is_wp_error( $saved ) || ! $saved || 'bil_r_requested' !== get_post_status( $id ) ) {
					wp_delete_post( $id, true );
					return new WP_Error( 'bil_rental_write', __( 'Kunne ikke lagre forespørselen.', 'bjornevatn-il' ) );
				}
				unset( $holds[ self::hold_key() ] );
				update_option( 'bil_rental_holds', $holds, false );
				return $id;
			}
		);
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 409 ) );
		}
		self::notify_customer( (int) $result, 'requested' );
		$referer = wp_get_referer();
		wp_safe_redirect( add_query_arg( 'bil_rental_sent', '1', $referer ? $referer : home_url( '/' ) ) );
		exit;
	}

	public static function settings_menu(): void {
		add_submenu_page( 'edit.php?post_type=' . self::TYPE, __( 'Kalender', 'bjornevatn-il' ), __( 'Kalender', 'bjornevatn-il' ), 'bil_manage_settings', 'bil-rental-calendar', array( self::class, 'calendar_page' ) );
		add_submenu_page( 'edit.php?post_type=' . self::TYPE, __( 'Registrer utleie', 'bjornevatn-il' ), __( 'Registrer utleie', 'bjornevatn-il' ), 'bil_manage_settings', 'bil-rental-create', array( self::class, 'create_page' ) );
		add_submenu_page( '', __( 'Leieforhold', 'bjornevatn-il' ), __( 'Leieforhold', 'bjornevatn-il' ), 'bil_manage_settings', 'bil-rental-detail', array( self::class, 'admin_detail_page' ) );
	}

	/** Keep the native list compact and move mutations to the rental detail page. */
	public static function create_link( string $type, string $which ): void {
		if ( self::TYPE === $type && 'top' === $which && current_user_can( 'bil_manage_settings' ) ) {
			echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=bil-rental-create' ) ) . '">' . esc_html__( 'Registrer utleie', 'bjornevatn-il' ) . '</a>';
		}
	}

	public static function admin_columns(): array {
		return array(
			'bil_rental_name'   => __( 'Navn', 'bjornevatn-il' ),
			'bil_rental_start'  => __( 'Fra', 'bjornevatn-il' ),
			'bil_rental_end'    => __( 'Til', 'bjornevatn-il' ),
			'bil_rental_status' => __( 'Status', 'bjornevatn-il' ),
		);
	}

	public static function admin_primary_column( string $column, string $screen ): string {
		return 'edit-' . self::TYPE === $screen ? 'bil_rental_name' : $column;
	}

	public static function admin_list_style(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . self::TYPE !== $screen->id ) {
			return;
		}
		echo '<style>.post-type-bil_rental .bil-rental-mobile-summary{display:none}@media screen and (max-width:782px){.post-type-bil_rental tr:not(.is-expanded) .bil-rental-mobile-summary{display:block;margin-top:6px;line-height:1.5}}</style>';
	}

	private static function status_badge( string $status, string $label ): string {
		$colors = array(
			'bil_r_requested' => '#174ea6',
			'bil_r_unpaid'    => '#735500',
			'bil_r_confirmed' => '#176b36',
			'bil_r_completed' => '#176b36',
			'bil_r_rejected'  => '#a32424',
			'bil_r_cancelled' => '#a32424',
		);
		return '<strong style="color:' . esc_attr( $colors[ $status ] ?? '#50575e' ) . '">' . esc_html( $label ) . '</strong>';
	}

	private static function detail_url( int $id ): string {
		return add_query_arg( 'rental_id', $id, admin_url( 'admin.php?page=bil-rental-detail' ) );
	}

	private static function customer_name( WP_User $customer ): string {
		$name = trim( get_user_meta( $customer->ID, 'billing_first_name', true ) . ' ' . get_user_meta( $customer->ID, 'billing_last_name', true ) );
		if ( '' === $name ) {
			$name = trim( $customer->first_name . ' ' . $customer->last_name );
		}
		if ( '' === $name && $customer->display_name !== $customer->user_email && ! is_email( $customer->display_name ) ) {
			$name = $customer->display_name;
		}
		return '' !== $name ? $name : __( 'Navn ikke oppgitt', 'bjornevatn-il' );
	}

	private static function rental_date( int $id, string $key ): string {
		$timestamp = (int) get_post_meta( $id, '_bil_rental_' . $key, true );
		return $timestamp > 0 ? wp_date( 'd.m.Y H:i', $timestamp ) : '—';
	}

	public static function admin_column( string $column, int $id ): void {
		if ( ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			return;
		}
		$record = get_post( $id );
		if ( ! $record instanceof WP_Post || self::TYPE !== $record->post_type ) {
			return;
		}
		$statuses = self::statuses();
		$status   = $statuses[ $record->post_status ] ?? ( 'trash' === $record->post_status ? __( 'Papirkurv', 'bjornevatn-il' ) : $record->post_status );
		switch ( $column ) {
			case 'bil_rental_name':
				$customer_id = (int) get_post_meta( $id, '_bil_rental_customer_id', true );
				$customer    = $customer_id ? get_userdata( $customer_id ) : false;
				$name        = $customer ? self::customer_name( $customer ) : ( $customer_id ? __( 'Kundekonto mangler', 'bjornevatn-il' ) : $record->post_title );
				echo '<strong><a class="row-title" href="' . esc_url( self::detail_url( $id ) ) . '">' . esc_html( $name ) . '</a></strong>';
				echo '<div class="bil-rental-mobile-summary">' . esc_html__( 'Fra:', 'bjornevatn-il' ) . ' ' . esc_html( self::rental_date( $id, 'start' ) ) . '<br>' . esc_html__( 'Til:', 'bjornevatn-il' ) . ' ' . esc_html( self::rental_date( $id, 'end' ) ) . '<br>' . self::status_badge( $record->post_status, $status ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped badge HTML.
				break;
			case 'bil_rental_start':
				echo esc_html( self::rental_date( $id, 'start' ) );
				break;
			case 'bil_rental_end':
				echo esc_html( self::rental_date( $id, 'end' ) );
				break;
			case 'bil_rental_status':
				echo self::status_badge( $record->post_status, $status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped badge HTML.
				break;
		}
	}

	/** The detail page is read-only except for explicit, nonce-protected POST forms. */
	public static function admin_detail_page(): void {
		if ( ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only navigation with exact integer validation.
		$id     = self::integer( wp_unslash( $_GET['rental_id'] ?? '' ), PHP_INT_MAX );
		$record = $id ? get_post( $id ) : null;
		if ( ! $record instanceof WP_Post || self::TYPE !== $record->post_type ) {
			wp_die( esc_html__( 'Leieforholdet finnes ikke.', 'bjornevatn-il' ), '', array( 'response' => 404 ) );
		}
		$statuses    = self::statuses();
		$status      = $statuses[ $record->post_status ] ?? ( 'trash' === $record->post_status ? __( 'Papirkurv', 'bjornevatn-il' ) : $record->post_status );
		$customer_id = (int) get_post_meta( $id, '_bil_rental_customer_id', true );
		$customer    = $customer_id ? get_userdata( $customer_id ) : false;
		$note        = (string) get_post_meta( $id, '_bil_rental_internal_note', true );
		$editable    = self::can_edit_terms( $record );
		$external    = get_post_meta( $id, '_bil_rental_external_payment', true );
		echo '<div class="wrap"><h1>' . esc_html( $record->post_title ) . '</h1><p><a href="' . esc_url( admin_url( 'edit.php?post_type=' . self::TYPE ) ) . '">' . esc_html__( 'Tilbake til alle utleier', 'bjornevatn-il' ) . '</a></p>';
		echo '<div class="card"><h2>' . esc_html__( 'Leieforhold', 'bjornevatn-il' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		$fields = array(
			__( 'Status', 'bjornevatn-il' ) => $status,
			__( 'Fra', 'bjornevatn-il' )    => self::rental_date( $id, 'start' ),
			__( 'Til', 'bjornevatn-il' )    => self::rental_date( $id, 'end' ),
		);
		if ( $customer_id ) {
			$fields[ __( 'Navn', 'bjornevatn-il' ) ] = $customer ? self::customer_name( $customer ) : __( 'Kundekonto mangler', 'bjornevatn-il' );
			if ( $customer ) {
				$fields[ __( 'E-post', 'bjornevatn-il' ) ]  = $customer->user_email;
				$phone                                      = trim( (string) get_user_meta( $customer_id, 'billing_phone', true ) );
				$fields[ __( 'Telefon', 'bjornevatn-il' ) ] = '' !== $phone ? $phone : __( 'Ikke oppgitt', 'bjornevatn-il' );
			}
			$fields[ __( 'Formål og merknader', 'bjornevatn-il' ) ] = (string) get_post_meta( $id, '_bil_rental_customer_note', true );
			$fields[ __( 'Pris', 'bjornevatn-il' ) ]                = number_format_i18n( (int) get_post_meta( $id, '_bil_rental_price_ore', true ) / 100, 2 ) . ' kr';
		}
		if ( ! $customer_id && 'bil_r_blocked' !== $record->post_status ) {
			$fields[ __( 'Navn', 'bjornevatn-il' ) ]                = $record->post_title;
			$fields[ __( 'E-post', 'bjornevatn-il' ) ]              = (string) get_post_meta( $id, '_bil_rental_manual_email', true );
			$fields[ __( 'Telefon', 'bjornevatn-il' ) ]             = (string) get_post_meta( $id, '_bil_rental_manual_phone', true );
			$fields[ __( 'Formål og merknader', 'bjornevatn-il' ) ] = (string) get_post_meta( $id, '_bil_rental_customer_note', true );
			$fields[ __( 'Pris', 'bjornevatn-il' ) ]                = number_format_i18n( (int) get_post_meta( $id, '_bil_rental_price_ore', true ) / 100, 2 ) . ' kr';
		}
		if ( is_array( $external ) && isset( $external['at'] ) ) {
			$fields[ __( 'Betaling', 'bjornevatn-il' ) ] = __( 'Betalt utenfor nettbutikken', 'bjornevatn-il' ) . ' – ' . wp_date( 'd.m.Y H:i', (int) $external['at'] );
		}
		if ( $editable ) {
			unset( $fields[ __( 'Fra', 'bjornevatn-il' ) ], $fields[ __( 'Til', 'bjornevatn-il' ) ], $fields[ __( 'Pris', 'bjornevatn-il' ) ], $fields[ __( 'Formål og merknader', 'bjornevatn-il' ) ] );
			if ( ! $customer_id ) {
				unset( $fields[ __( 'Navn', 'bjornevatn-il' ) ], $fields[ __( 'E-post', 'bjornevatn-il' ) ], $fields[ __( 'Telefon', 'bjornevatn-il' ) ] );
			}
		} else {
			$rate_name = (string) get_post_meta( $id, '_bil_rental_rate_name', true );
			if ( '' !== $rate_name ) {
				$fields[ __( 'Leietype', 'bjornevatn-il' ) ] = $rate_name;
			}
		}
		foreach ( $fields as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$order_id = (int) get_post_meta( $id, '_bil_rental_order_id', true );
		if ( $order_id && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
			if ( $order && (int) $order->get_meta( '_bil_rental_id' ) === $id ) {
				echo '<p><a href="' . esc_url( $order->get_edit_order_url() ) . '">' . esc_html__( 'Vis betalingsordre', 'bjornevatn-il' ) . '</a></p>';
			}
		}
		echo '</div><div class="card"><h2>' . esc_html__( 'Rediger leieforhold', 'bjornevatn-il' ) . '</h2>';
		if ( 'trash' !== $record->post_status ) {
			self::detail_form_open( 'bil_update_rental', $id );
			if ( $editable ) {
				self::terms_fields( $record );
				if ( 'bil_r_blocked' !== $record->post_status ) {
					echo '<p><label><input type="checkbox" name="paid_external" value="1"> ' . esc_html__( 'Bekreft at betalingen er mottatt utenfor nettbutikken (ingen WooCommerce-ordre opprettes).', 'bjornevatn-il' ) . '</label></p>';
				}
			} else {
				echo '<p>' . esc_html__( 'Periode og pris er låst for avsluttede, betalte eller ordretilknyttede leieforhold.', 'bjornevatn-il' ) . '</p>';
			}
			echo '<p><label for="bil-rental-note">' . esc_html__( 'Intern merknad', 'bjornevatn-il' ) . '</label><textarea class="large-text" id="bil-rental-note" name="note" maxlength="2000" rows="4">' . esc_textarea( $note ) . '</textarea></p>';
			submit_button( __( 'Lagre endringer', 'bjornevatn-il' ) );
			echo '</form>';
		} else {
			echo '<p>' . esc_html( $note ) . '</p>';
		}
		echo '</div>';
		if ( 'bil_r_requested' === $record->post_status ) {
			echo '<div class="card"><h2>' . esc_html__( 'Behandle forespørsel', 'bjornevatn-il' ) . '</h2>';
			self::detail_form_open( 'bil_decide_rental', $id );
			echo '<p><button type="submit" class="button button-primary" name="decision" value="approve">' . esc_html__( 'Godkjenn', 'bjornevatn-il' ) . '</button> ';
			echo '<button type="submit" class="button" name="decision" value="reject">' . esc_html__( 'Avvis', 'bjornevatn-il' ) . '</button></p></form></div>';
		} elseif ( self::is_manual( $record ) || 'bil_r_unpaid' === $record->post_status || ( 'bil_r_confirmed' === $record->post_status && $external && ! $order_id ) ) {
			echo '<div class="card"><h2>' . esc_html__( 'Frigjør perioden', 'bjornevatn-il' ) . '</h2>';
			self::detail_form_open( 'bil_cancel_manual_rental', $id );
			if ( 'bil_r_unpaid' === $record->post_status || $external ) {
				echo '<p>' . esc_html__( 'Kontroller eventuell betaling og avklar tilbakebetaling før perioden frigjøres. En eventuell WooCommerce-ordre må være kansellert og ubetalt.', 'bjornevatn-il' ) . '</p>';
				echo '<p><label><input type="checkbox" name="payment_checked" value="1" required> ' . esc_html__( 'Betaling og eventuell tilbakebetaling er kontrollert.', 'bjornevatn-il' ) . '</label></p>';
			}
			echo '<p><button type="submit" class="button">' . esc_html__( 'Frigjør perioden', 'bjornevatn-il' ) . '</button></p></form></div>';
		}
		if ( self::can_record_action( $record, 'trash' ) || self::can_record_action( $record, 'restore' ) ) {
			echo '<div class="card"><h2>' . esc_html__( 'Papirkurv', 'bjornevatn-il' ) . '</h2>';
			self::detail_form_open( 'bil_delete_rental', $id );
			echo '<p><label><input type="checkbox" name="confirm_delete" value="1" required> ' . esc_html__( 'Bekreft handlingen.', 'bjornevatn-il' ) . '</label></p>';
			if ( 'trash' === $record->post_status ) {
				echo '<p><button type="submit" name="record_action" value="restore" class="button">' . esc_html__( 'Gjenopprett', 'bjornevatn-il' ) . '</button> ';
				echo '<button type="submit" name="record_action" value="delete" class="button">' . esc_html__( 'Slett permanent', 'bjornevatn-il' ) . '</button></p>';
			} else {
				echo '<p><button type="submit" name="record_action" value="trash" class="button">' . esc_html__( 'Legg i papirkurven', 'bjornevatn-il' ) . '</button></p>';
			}
			echo '</form></div>';
		}
		echo '</div>';
	}

	private static function detail_form_open( string $action, int $id ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="rental_id" value="' . esc_attr( (string) $id ) . '">';
		wp_nonce_field( $action . '_' . $id );
	}

	/** Financial terms are immutable after payment or creation of a payment order. */
	private static function can_edit_terms( WP_Post $record ): bool {
		return self::TYPE === $record->post_type
			&& ! get_post_meta( $record->ID, '_bil_rental_order_id', true )
			&& ! get_post_meta( $record->ID, '_bil_rental_external_payment', true )
			&& ( 'bil_r_requested' === $record->post_status || self::is_manual( $record ) );
	}

	/** The same fields are used by the manual create and edit forms. */
	private static function terms_fields( ?WP_Post $record = null ): void {
		$id      = $record ? $record->ID : 0;
		$manual  = ! $id || ! get_post_meta( $id, '_bil_rental_customer_id', true );
		$blocked = $record && 'bil_r_blocked' === $record->post_status;
		if ( $manual ) {
			echo '<p><label for="bil-title">' . esc_html__( 'Navn eller formål', 'bjornevatn-il' ) . '</label><br><input class="regular-text" required maxlength="120" id="bil-title" name="title" value="' . esc_attr( $record ? $record->post_title : '' ) . '"></p>';
		}
		foreach ( array(
			'start' => __( 'Fra', 'bjornevatn-il' ),
			'end'   => __( 'Til', 'bjornevatn-il' ),
		) as $key => $label ) {
			echo '<p><label for="bil-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><br><input required type="datetime-local" id="bil-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $id ? wp_date( 'Y-m-d\TH:i', (int) get_post_meta( $id, '_bil_rental_' . $key, true ) ) : '' ) . '"></p>';
		}
		if ( $blocked ) {
			return;
		}
		$fields = array(
			'rate_name' => array( __( 'Leietype', 'bjornevatn-il' ), 'text', 120 ),
		);
		if ( $manual ) {
			$fields['manual_email'] = array( __( 'E-post', 'bjornevatn-il' ), 'email', 254 );
			$fields['manual_phone'] = array( __( 'Telefon', 'bjornevatn-il' ), 'tel', 50 );
		}
		foreach ( $fields as $key => $field ) {
			$value = $id ? (string) get_post_meta( $id, '_bil_rental_' . $key, true ) : '';
			if ( 'rate_name' === $key && '' === $value && $id && ! $manual ) {
				$value = $record->post_title;
			}
			echo '<p><label for="bil-' . esc_attr( $key ) . '">' . esc_html( $field[0] ) . '</label><br><input class="regular-text" type="' . esc_attr( $field[1] ) . '" maxlength="' . esc_attr( (string) $field[2] ) . '" id="bil-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '"></p>';
		}
		echo '<p><label for="bil-price">' . esc_html__( 'Pris (kr)', 'bjornevatn-il' ) . '</label><br><input type="number" min="0" max="1000000" step="0.01" required name="price" id="bil-price" value="' . esc_attr( $id ? number_format( (int) get_post_meta( $id, '_bil_rental_price_ore', true ) / 100, 2, '.', '' ) : '0' ) . '"></p>';
		echo '<p><label for="bil-customer-note">' . esc_html__( 'Formål og merknader', 'bjornevatn-il' ) . '</label><br><textarea class="large-text" id="bil-customer-note" name="customer_note" maxlength="2000" rows="3">' . esc_textarea( $id ? (string) get_post_meta( $id, '_bil_rental_customer_note', true ) : '' ) . '</textarea></p>';
	}

	/** Only called after the relevant admin nonce has been checked. */
	private static function posted_terms(): array {
		$fields = array();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Both callers verify a nonce first.
		foreach ( array( 'start', 'end', 'title', 'rate_name', 'manual_email', 'manual_phone', 'customer_note', 'note' ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				$fields[ $key ] = is_string( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : null;
			}
		}
		if ( isset( $_POST['price'] ) ) {
			$price               = is_string( $_POST['price'] ) ? sanitize_text_field( wp_unslash( $_POST['price'] ) ) : '';
			$fields['price_ore'] = preg_match( '/^\d{1,7}(?:[.,]\d{1,2})?$/D', $price ) ? (int) round( (float) str_replace( ',', '.', $price ) * 100 ) : null;
		}
		if ( isset( $_POST['paid_external'] ) ) {
			$fields['paid_external'] = '1' === $_POST['paid_external'];
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return $fields;
	}

	/** Validate the explicit administration contract, not arbitrary post metadata. */
	private static function validate_terms( array $fields ) {
		$result = array();
		$error  = new WP_Error( 'bil_rental_invalid', __( 'Kontroller leieperioden, pris og feltene.', 'bjornevatn-il' ) );
		foreach ( $fields as $key => $value ) {
			switch ( $key ) {
				case 'start':
				case 'end':
					$value = is_string( $value ) ? self::local_time( $value ) : null;
					if ( null === $value || $value <= 0 ) {
						return $error;
					}
					break;
				case 'price_ore':
					$value = self::integer( $value, 100000000 );
					if ( null === $value ) {
						return $error;
					}
					break;
				case 'paid_external':
					if ( ! is_bool( $value ) ) {
						return $error;
					}
					break;
				case 'title':
				case 'rate_name':
				case 'manual_email':
				case 'manual_phone':
				case 'customer_note':
				case 'note':
					if ( ! is_string( $value ) ) {
						return $error;
					}
					$value  = in_array( $key, array( 'customer_note', 'note' ), true ) ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
					$limits = array(
						'title'         => 120,
						'rate_name'     => 120,
						'manual_email'  => 254,
						'manual_phone'  => 50,
						'customer_note' => 2000,
						'note'          => 2000,
					);
					if ( strlen( $value ) > $limits[ $key ] || ( 'title' === $key && '' === $value ) || ( 'manual_email' === $key && '' !== $value && ! is_email( $value ) ) ) {
						return $error;
					}
					if ( 'note' === $key ) {
						$key = 'internal_note';
					}
					break;
				default:
					return $error;
			}
			$result[ $key ] = $value;
		}
		return $result;
	}

	public static function update_details( int $id, array $fields ) {
		if ( $id <= 0 || ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			return new WP_Error( 'bil_forbidden', 'Forbidden' );
		}
		$terms = self::validate_terms( $fields );
		if ( is_wp_error( $terms ) || ! $terms ) {
			return is_wp_error( $terms ) ? $terms : new WP_Error( 'bil_rental_invalid', 'No changes supplied' );
		}
		// Preserve the existing note-only API, including for terminal records.
		if ( array_keys( $terms ) === array( 'internal_note' ) ) {
			return self::update_note( $id, $terms['internal_note'] );
		}
		return self::with_calendar_lock(
			static function () use ( $id, $terms ) {
				global $wpdb;
				clean_post_cache( $id );
				$record = get_post( $id );
				if ( ! $record instanceof WP_Post || ! self::can_edit_terms( $record ) ) {
					return new WP_Error( 'bil_rental_locked', __( 'Leieforholdet kan ikke endres etter betaling eller opprettelse av ordre.', 'bjornevatn-il' ) );
				}
				$manual = ! get_post_meta( $id, '_bil_rental_customer_id', true );
				$block  = 'bil_r_blocked' === $record->post_status;
				$paid   = ! empty( $terms['paid_external'] );
				unset( $terms['paid_external'] );
				if ( ( ! $manual && isset( $terms['rate_name'] ) && '' === $terms['rate_name'] ) || ( ! $manual && array_intersect( array_keys( $terms ), array( 'title', 'manual_email', 'manual_phone' ) ) ) || ( $block && ( $paid || array_intersect( array_keys( $terms ), array( 'price_ore', 'rate_name', 'customer_note', 'manual_email', 'manual_phone' ) ) ) ) ) {
					return new WP_Error( 'bil_rental_invalid', __( 'Feltene kan ikke endres for denne leietypen.', 'bjornevatn-il' ) );
				}
				$start     = $terms['start'] ?? (int) get_post_meta( $id, '_bil_rental_start', true );
				$end       = $terms['end'] ?? (int) get_post_meta( $id, '_bil_rental_end', true );
				$available = self::available( $start, $end, $id, $block );
				if ( true !== $available ) {
					return is_wp_error( $available ) ? $available : new WP_Error( 'bil_rental_overlap', __( 'Perioden er ikke ledig.', 'bjornevatn-il' ) );
				}
				$post = array( 'ID' => $id );
				if ( isset( $terms['title'] ) ) {
					$post['post_title'] = wp_slash( $terms['title'] );
					unset( $terms['title'] );
				} elseif ( ! $manual && ! empty( $terms['rate_name'] ) ) {
					$post['post_title'] = wp_slash( $terms['rate_name'] );
				}
				if ( $paid ) {
					if ( ( $terms['price_ore'] ?? (int) get_post_meta( $id, '_bil_rental_price_ore', true ) ) <= 0 ) {
						return new WP_Error( 'bil_rental_invalid', __( 'Registrer beløpet som er mottatt.', 'bjornevatn-il' ) );
					}
					$terms['external_payment'] = array(
						'at' => time(),
						'by' => get_current_user_id(),
					);
					$post['post_status']       = 'bil_r_confirmed';
				}
				$error = new WP_Error( 'bil_rental_write', __( 'Kunne ikke lagre endringene.', 'bjornevatn-il' ) );
				// Keep the period, price and status consistent even if a metadata write fails.
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic rental edit under the calendar lock.
				if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
					return $error;
				}
				$committed = false;
				try {
					foreach ( $terms as $key => $value ) {
						$meta_key = '_bil_rental_' . $key;
						update_post_meta( $id, $meta_key, wp_slash( $value ) );
						$actual = get_post_meta( $id, $meta_key, true );
						if ( ( is_array( $value ) ? $value : (string) $value ) !== $actual ) {
							return $error;
						}
					}
					if ( count( $post ) > 1 ) {
						$saved = wp_update_post( $post, true );
						if ( is_wp_error( $saved ) || ! $saved ) {
							return $error;
						}
					}
					if ( isset( $post['post_status'] ) && get_post_status( $id ) !== $post['post_status'] ) {
						return $error;
					}
					$committed = false !== $wpdb->query( 'COMMIT' );
					return $committed ? true : $error;
				} finally {
					if ( ! $committed ) {
						$wpdb->query( 'ROLLBACK' );
					}
					clean_post_cache( $id );
				}
				// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			}
		);
	}

	public static function update_handler(): void {
		if ( ! current_user_can( 'bil_manage_settings' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ID validated before record-specific nonce.
		$id = self::integer( wp_unslash( $_POST['rental_id'] ?? '' ), PHP_INT_MAX );
		check_admin_referer( 'bil_update_rental_' . $id );
		$result = self::update_details( $id ?? 0, self::posted_terms() );
		if ( true !== $result ) {
			wp_die( esc_html( is_wp_error( $result ) ? $result->get_error_message() : __( 'Kunne ikke lagre endringene.', 'bjornevatn-il' ) ), '', array( 'response' => 409 ) );
		}
		wp_safe_redirect( self::detail_url( (int) $id ) );
		exit;
	}

	public static function update_note( int $id, string $note ) {
		if ( $id <= 0 || ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			return new WP_Error( 'bil_forbidden', 'Forbidden' );
		}
		$note = sanitize_textarea_field( $note );
		if ( strlen( $note ) > 2000 ) {
			return new WP_Error( 'bil_invalid_note', 'Invalid note' );
		}
		return self::with_calendar_lock(
			static function () use ( $id, $note ) {
				clean_post_cache( $id );
				$record = get_post( $id );
				if ( ! $record instanceof WP_Post || self::TYPE !== $record->post_type || 'trash' === $record->post_status ) {
					return new WP_Error( 'bil_invalid_rental', 'Invalid rental' );
				}
				update_post_meta( $id, '_bil_rental_internal_note', wp_slash( $note ) );
				return $note === get_post_meta( $id, '_bil_rental_internal_note', true );
			}
		);
	}

	public static function update_note_handler(): void {
		if ( ! current_user_can( 'bil_manage_settings' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ID validated before record-specific nonce.
		$id = self::integer( wp_unslash( $_POST['rental_id'] ?? '' ), PHP_INT_MAX );
		check_admin_referer( 'bil_update_rental_note_' . $id );
		$note = isset( $_POST['note'] ) && is_string( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : null;
		if ( null === $note || true !== self::update_note( $id ?? 0, $note ) ) {
			wp_die( esc_html__( 'Kunne ikke lagre merknaden.', 'bjornevatn-il' ), '', array( 'response' => 409 ) );
		}
		wp_safe_redirect( self::detail_url( (int) $id ) );
		exit;
	}

	/** Only unlinked, non-paid records may be removed. */
	public static function can_delete_record( WP_Post $record ): bool {
		return self::TYPE === $record->post_type
			&& in_array( $record->post_status, array( 'bil_r_rejected', 'bil_r_cancelled', 'bil_r_expired' ), true )
			&& ! get_post_meta( $record->ID, '_bil_rental_order_id', true )
			&& ! get_post_meta( $record->ID, '_bil_rental_external_payment', true );
	}

	public static function can_record_action( WP_Post $record, string $action ): bool {
		if ( 'trash' === $action ) {
			return EMPTY_TRASH_DAYS && self::can_delete_record( $record );
		}
		return in_array( $action, array( 'restore', 'delete' ), true )
			&& self::TYPE === $record->post_type && 'trash' === $record->post_status
			&& ! get_post_meta( $record->ID, '_bil_rental_order_id', true )
			&& ! get_post_meta( $record->ID, '_bil_rental_external_payment', true )
			&& in_array( get_post_meta( $record->ID, '_wp_trash_meta_status', true ), array( 'bil_r_rejected', 'bil_r_cancelled', 'bil_r_expired' ), true );
	}

	public static function delete_record( int $id, string $action = 'trash' ) {
		if ( $id <= 0 || ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			return new WP_Error( 'bil_forbidden', 'Forbidden' );
		}
		return self::with_calendar_lock(
			static function () use ( $id, $action ) {
				clean_post_cache( $id );
				$record = get_post( $id );
				if ( ! $record instanceof WP_Post || ! self::can_record_action( $record, $action ) ) {
					return new WP_Error( 'bil_rental_delete_denied', 'Rental cannot be deleted or restored' );
				}
				if ( 'trash' === $action ) {
					$result = wp_trash_post( $id );
				} elseif ( 'delete' === $action ) {
					$result = wp_delete_post( $id, true );
				} else {
					// Restore only a previously terminal status, never an active reservation.
					$restore = static fn( $status, $post_id, $previous ) => $id === $post_id ? $previous : $status;
					add_filter( 'wp_untrash_post_status', $restore, 10, 3 );
					try {
						$result = wp_untrash_post( $id );
					} finally {
						remove_filter( 'wp_untrash_post_status', $restore, 10 );
					}
				}
				return $result ? true : new WP_Error( 'bil_rental_delete_failed', 'Post action failed' );
			}
		);
	}

	public static function delete_handler(): void {
		if ( ! current_user_can( 'bil_manage_settings' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ID validated before record-specific nonce.
		$id = self::integer( wp_unslash( $_POST['rental_id'] ?? '' ), PHP_INT_MAX );
		check_admin_referer( 'bil_delete_rental_' . $id );
		$action = isset( $_POST['record_action'] ) && is_string( $_POST['record_action'] ) ? sanitize_key( wp_unslash( $_POST['record_action'] ) ) : 'trash';
		$result = isset( $_POST['confirm_delete'] ) && '1' === $_POST['confirm_delete'] ? self::delete_record( $id ?? 0, $action ) : false;
		if ( true !== $result ) {
			wp_die( esc_html__( 'Leieforholdet kan ikke slettes.', 'bjornevatn-il' ) );
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::TYPE ) );
		exit;
	}

	/** Admin-only monthly calendar. Dates are displayed in the site timezone. */
	public static function calendar_page(): void {
		if ( ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only calendar navigation or display notice; no mutation.
		$month = isset( $_GET['month'] ) && is_string( $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : '';
		$first = DateTimeImmutable::createFromFormat( '!Y-m', $month, wp_timezone() );
		if ( false === $first || $first->format( 'Y-m' ) !== $month || (int) $first->format( 'Y' ) < 1970 || (int) $first->format( 'Y' ) > 9998 ) {
			$first = current_datetime()->modify( 'first day of this month' )->setTime( 0, 0 );
		}
		$next     = $first->modify( '+1 month' );
		$base     = admin_url( 'edit.php?post_type=' . self::TYPE . '&page=bil-rental-calendar' );
		$statuses = self::statuses();
		$records  = get_posts(
			array(
				'post_type'   => self::TYPE,
				'post_status' => self::blocking_statuses(),
				'numberposts' => -1,
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded calendar interval.
					array(
						'key'     => '_bil_rental_start',
						'value'   => $next->getTimestamp(),
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
					array(
						'key'     => '_bil_rental_end',
						'value'   => $first->getTimestamp(),
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		$days     = array();
		foreach ( $records as $record ) {
			$start = (int) get_post_meta( $record->ID, '_bil_rental_start', true );
			$end   = (int) get_post_meta( $record->ID, '_bil_rental_end', true );
			if ( $start <= 0 || $end <= $start ) {
				continue;
			}
			for ( $day = $first; $day < $next; $day = $day->modify( '+1 day' ) ) {
				if ( $start < $day->modify( '+1 day' )->getTimestamp() && $end > $day->getTimestamp() ) {
					$days[ $day->format( 'j' ) ][] = $record;
				}
			}
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Utleiekalender', 'bjornevatn-il' ) . '</h1><p>';
		echo '<a class="button" href="' . esc_url( add_query_arg( 'month', $first->modify( '-1 month' )->format( 'Y-m' ), $base ) ) . '">' . esc_html__( 'Forrige måned', 'bjornevatn-il' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( $base ) . '">' . esc_html__( 'Denne måneden', 'bjornevatn-il' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( add_query_arg( 'month', $next->format( 'Y-m' ), $base ) ) . '">' . esc_html__( 'Neste måned', 'bjornevatn-il' ) . '</a></p>';
		echo '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=' . self::TYPE ) ) . '">' . esc_html__( 'Alle utleier og forespørsler', 'bjornevatn-il' ) . '</a></p>';
		echo '<h2>' . esc_html( wp_date( 'F Y', $first->getTimestamp() ) ) . '</h2><div style="overflow-x:auto"><table class="widefat fixed" style="min-width:700px"><thead><tr>';
		foreach ( array( __( 'Man', 'bjornevatn-il' ), __( 'Tir', 'bjornevatn-il' ), __( 'Ons', 'bjornevatn-il' ), __( 'Tor', 'bjornevatn-il' ), __( 'Fre', 'bjornevatn-il' ), __( 'Lør', 'bjornevatn-il' ), __( 'Søn', 'bjornevatn-il' ) ) as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$offset = (int) $first->format( 'N' ) - 1;
		$total  = (int) $first->format( 't' );
		$cells  = (int) ceil( ( $offset + $total ) / 7 ) * 7;
		for ( $cell = 0; $cell < $cells; ++$cell ) {
			if ( 0 === $cell % 7 ) {
				echo '<tr>';
			}
			$number = $cell - $offset + 1;
			echo '<td style="height:90px;vertical-align:top;border:1px solid #ddd">';
			if ( $number >= 1 && $number <= $total ) {
				echo '<strong>' . esc_html( (string) $number ) . '</strong>';
				foreach ( $days[ $number ] ?? array() as $record ) {
					echo '<div><a href="' . esc_url( self::detail_url( $record->ID ) ) . '">' . esc_html( $record->post_title ) . '</a><br><small>' . esc_html( $statuses[ $record->post_status ] ) . '</small></div>';
				}
			}
			echo '</td>';
			if ( 6 === $cell % 7 ) {
				echo '</tr>';
			}
		}
		echo '</tbody></table></div><h2>' . esc_html__( 'Perioder denne måneden', 'bjornevatn-il' ) . '</h2>';
		foreach ( $records as $record ) {
			echo '<div class="card" id="bil-rental-' . esc_attr( (string) $record->ID ) . '"><h3>' . esc_html( $record->post_title ) . '</h3><p>' . esc_html( $statuses[ $record->post_status ] ) . '</p><p>';
			echo esc_html( wp_date( 'd.m.Y H:i', (int) get_post_meta( $record->ID, '_bil_rental_start', true ) ) . ' – ' . wp_date( 'd.m.Y H:i', (int) get_post_meta( $record->ID, '_bil_rental_end', true ) ) ) . '</p>';
			echo '<p>' . esc_html( (string) get_post_meta( $record->ID, '_bil_rental_internal_note', true ) ) . '</p>';
			echo '</div>';
		}
		echo '</div>';
	}

	/** Decide a request under the same lock used for all calendar writes. */
	public static function decide_request( int $id, string $decision ) {
		if ( ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			return new WP_Error( 'bil_rental_forbidden', __( 'Du har ikke tilgang.', 'bjornevatn-il' ) );
		}
		return self::with_calendar_lock(
			static function () use ( $id, $decision ) {
				clean_post_cache( $id );
				$record = get_post( $id );
				if ( ! $id || ! $record instanceof WP_Post || self::TYPE !== $record->post_type || 'bil_r_requested' !== $record->post_status || ! in_array( $decision, array( 'approve', 'reject' ), true ) ) {
					return new WP_Error( 'bil_rental_invalid', __( 'Forespørselen kan ikke behandles.', 'bjornevatn-il' ) );
				}
				if ( 'reject' === $decision ) {
					return wp_update_post(
						array(
							'ID'          => $id,
							'post_status' => 'bil_r_rejected',
						),
						true
					);
				}
				$start       = (int) get_post_meta( $id, '_bil_rental_start', true );
				$end         = (int) get_post_meta( $id, '_bil_rental_end', true );
				$customer_id = (int) get_post_meta( $id, '_bil_rental_customer_id', true );
				$price       = (int) get_post_meta( $id, '_bil_rental_price_ore', true );
				$settings    = self::settings();
				$product_id  = (int) ( $settings['product_id'] ?? 0 );
				if ( $start <= time() || $end <= $start || ! $customer_id || ! get_userdata( $customer_id ) || $price <= 0 || ! $product_id || ! self::valid_product( $product_id ) || get_post_meta( $id, '_bil_rental_order_id', true ) ) {
					return new WP_Error( 'bil_rental_invalid', __( 'Kontroller periode, kunde, pris og produkt.', 'bjornevatn-il' ) );
				}
				$available = self::available( $start, $end, $id );
				if ( true !== $available ) {
					return is_wp_error( $available ) ? $available : new WP_Error( 'bil_rental_overlap', __( 'Perioden er ikke lenger ledig.', 'bjornevatn-il' ) );
				}
				return self::create_payment_order( $id, $customer_id, $product_id, $price, $start, $end );
			}
		);
	}

	/** Called only under the calendar lock, after validating the request. */
	private static function create_payment_order( int $id, int $customer_id, int $product_id, int $price, int $start, int $end ) {
		$error = new WP_Error( 'bil_rental_order', __( 'Kunne ikke opprette betalingsordre. Kontroller utleien og WooCommerce før nytt forsøk.', 'bjornevatn-il' ) );
		if ( ! function_exists( 'wc_create_order' ) || 'NOK' !== get_woocommerce_currency() ) {
			return $error;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== $product->get_status() ) {
			return $error;
		}
		// Reserve first. A failed or interrupted order creation must not free a potentially payable period.
		$saved = wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'bil_r_unpaid',
			),
			true
		);
		if ( is_wp_error( $saved ) || ! $saved || 'bil_r_unpaid' !== get_post_status( $id ) ) {
			return $error;
		}
		try {
			$customer = new WC_Customer( $customer_id );
			$order    = new WC_Order();
			$order->set_customer_id( $customer_id );
			$order->set_created_via( 'bil_rental' );
			$order->set_currency( 'NOK' );
			$order->set_status( 'checkout-draft' );
			$order->set_address( $customer->get_billing(), 'billing' );
			if ( ! $order->get_billing_first_name() ) {
				$order->set_billing_first_name( $customer->get_first_name() );
			}
			if ( ! $order->get_billing_last_name() ) {
				$order->set_billing_last_name( $customer->get_last_name() );
			}
			if ( ! $order->get_billing_email() ) {
				$order->set_billing_email( $customer->get_email() );
			}
			$order->update_meta_data( '_bil_rental_id', $id );
			$item = new WC_Order_Item_Product();
			$item->set_product( $product );
			$item->set_quantity( 1 );
			$item->set_subtotal( wc_format_decimal( $price / 100, 2 ) );
			$item->set_total( wc_format_decimal( $price / 100, 2 ) );
			$item->add_meta_data( __( 'Leietype', 'bjornevatn-il' ), (string) get_post_meta( $id, '_bil_rental_rate_name', true ), true );
			$item->add_meta_data( __( 'Fra', 'bjornevatn-il' ), wp_date( 'd.m.Y H:i', $start ), true );
			$item->add_meta_data( __( 'Til', 'bjornevatn-il' ), wp_date( 'd.m.Y H:i', $end ), true );
			$order->add_item( $item );
			$order->calculate_totals();
			// Do not silently add tax or otherwise change the agreed amount.
			if ( (int) round( (float) $order->get_total() * 100 ) !== $price ) {
				return $error;
			}
			$order->save();
			if ( ! $order->get_id() || ! add_post_meta( $id, '_bil_rental_order_id', $order->get_id(), true ) ) {
				return $error;
			}
			$order->update_status( 'pending' );
			if ( ! $order->has_status( 'pending' ) ) {
				return $error;
			}
			return $order;
		} catch ( Throwable $exception ) {
			// Keep the reservation blocked for manual reconciliation; never create a second payable order.
			wc_get_logger()->error( 'Rental order creation failed for rental ' . $id, array( 'source' => 'bil-rental' ) );
			return $error;
		}
	}

	/** Keep native invoice delivery and payment authorization. */
	public static function payment_email_heading( string $heading, $order ): string {
		if ( $order instanceof WC_Order && 'bil_rental' === $order->get_created_via() && $order->needs_payment() ) {
			return __( 'Leieforespørselen er godkjent – betal og bekreft', 'bjornevatn-il' );
		}
		return $heading;
	}

	public static function payment_email_button( $order, bool $sent_to_admin, bool $plain_text, $email ): void {
		if ( $sent_to_admin || ! $order instanceof WC_Order || 'bil_rental' !== $order->get_created_via() || ! $order->needs_payment() || ! $email instanceof WC_Email || 'customer_invoice' !== $email->id ) {
			return;
		}
		$url   = $order->get_checkout_payment_url();
		$label = __( 'Betal og bekreft leie nå', 'bjornevatn-il' );
		$intro = __( 'Leieforespørselen er godkjent. Fullfør betalingen for å bekrefte leien.', 'bjornevatn-il' );
		if ( $plain_text ) {
			echo esc_html( $intro . "\n" . $label . ': ' . $url . "\n\n" );
			return;
		}
		echo '<p>' . esc_html( $intro ) . '</p>';
		echo '<p style="text-align:center;margin:24px 0"><a style="display:block;background:#ffec04;color:#17132d;padding:18px 20px;border-radius:6px;font-size:18px;font-weight:bold;text-decoration:none" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
	}

	/** An incomplete or cancelled reservation must never expose a payable order. */
	public static function payment_statuses( array $statuses, WC_Order $order ): array {
		if ( 'bil_rental' !== $order->get_created_via() && ! $order->get_meta( '_bil_rental_id' ) ) {
			return $statuses;
		}
		$id = self::integer( $order->get_meta( '_bil_rental_id' ), PHP_INT_MAX );
		if ( ! $id || self::TYPE !== get_post_type( $id ) || 'bil_r_unpaid' !== get_post_status( $id ) ||
			$order->get_id() !== (int) get_post_meta( $id, '_bil_rental_order_id', true ) ||
			$order->get_customer_id() !== (int) get_post_meta( $id, '_bil_rental_customer_id', true ) ||
			'NOK' !== $order->get_currency() ||
			(int) round( (float) $order->get_total() * 100 ) !== (int) get_post_meta( $id, '_bil_rental_price_ore', true ) ) {
			return array();
		}
		return $statuses;
	}

	/** Confirm only a paid, mutually linked order with the agreed customer and amount. */
	public static function confirm_paid_order( int $order_id ): void {
		if ( ! BIL_WP_Installer::ready() || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->get_meta( '_bil_rental_id' ) ) {
			return;
		}
		$result = self::with_calendar_lock(
			static function () use ( $order_id ) {
				$order = wc_get_order( $order_id );
				if ( ! $order || ! $order->is_paid() || ! $order->get_date_paid() ) {
					return true;
				}
				$id = self::integer( $order->get_meta( '_bil_rental_id' ), PHP_INT_MAX );
				if ( ! $id ) {
					return new WP_Error( 'bil_rental_payment_link' );
				}
				clean_post_cache( $id );
				$record = get_post( $id );
				if ( ! $record instanceof WP_Post || self::TYPE !== $record->post_type ||
					$order_id !== (int) get_post_meta( $id, '_bil_rental_order_id', true ) ||
					$order->get_customer_id() !== (int) get_post_meta( $id, '_bil_rental_customer_id', true ) ||
					'NOK' !== $order->get_currency() ||
					(int) round( (float) $order->get_total() * 100 ) !== (int) get_post_meta( $id, '_bil_rental_price_ore', true ) ) {
					return new WP_Error( 'bil_rental_payment_link' );
				}
				if ( in_array( $record->post_status, array( 'bil_r_confirmed', 'bil_r_completed' ), true ) ) {
					return true;
				}
				if ( 'bil_r_unpaid' !== $record->post_status ) {
					return new WP_Error( 'bil_rental_payment_status' );
				}
				$saved = wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => 'bil_r_confirmed',
					),
					true
				);
				if ( is_wp_error( $saved ) || ! $saved || 'bil_r_confirmed' !== get_post_status( $id ) ) {
					return new WP_Error( 'bil_rental_payment_write' );
				}
				return $id;
			}
		);
		if ( is_int( $result ) ) {
			self::notify_customer( $result, 'confirmed' );
		}
		if ( is_wp_error( $result ) ) {
			wc_get_logger()->error( 'Rental payment reconciliation required for order ' . $order_id . ': ' . $result->get_error_code(), array( 'source' => 'bil-rental' ) );
		}
	}

	/** Send only after a successful persisted transition, outside the calendar lock. */
	private static function notify_customer( int $id, string $status ): void {
		$customer = get_userdata( (int) get_post_meta( $id, '_bil_rental_customer_id', true ) );
		if ( ! $customer || ! is_email( $customer->user_email ) ) {
			return;
		}
		$messages = array(
			'requested' => __( 'Vi har mottatt leieforespørselen din. Du får beskjed når klubben har behandlet den.', 'bjornevatn-il' ),
			'rejected'  => __( 'Leieforespørselen din er dessverre ikke godkjent.', 'bjornevatn-il' ),
			'confirmed' => __( 'Betalingen er registrert og leien er bekreftet.', 'bjornevatn-il' ),
		);
		if ( ! isset( $messages[ $status ] ) ) {
			return;
		}
		$message  = $messages[ $status ] . "\n\n" . wp_date( 'd.m.Y H:i', (int) get_post_meta( $id, '_bil_rental_start', true ) ) . ' – ' . wp_date( 'd.m.Y H:i', (int) get_post_meta( $id, '_bil_rental_end', true ) );
		$message .= "\n\n" . wc_get_account_endpoint_url( 'bil-rentals' );
		if ( ! wp_mail( $customer->user_email, __( 'Utleie av BIL-huset', 'bjornevatn-il' ), $message ) ) {
			wc_get_logger()->warning( 'Rental notification failed for rental ' . $id, array( 'source' => 'bil-rental' ) );
		}
	}

	public static function decision_handler(): void {
		if ( ! current_user_can( 'bil_manage_settings' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ID is validated before verifying its record-specific nonce.
		$id = self::integer( wp_unslash( $_POST['rental_id'] ?? '' ), PHP_INT_MAX );
		check_admin_referer( 'bil_decide_rental_' . $id );
		$decision = isset( $_POST['decision'] ) && is_string( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		$result   = self::decide_and_notify( $id ?? 0, $decision );
		if ( is_wp_error( $result ) || ! $result ) {
			wp_die( esc_html( is_wp_error( $result ) ? $result->get_error_message() : __( 'Kunne ikke behandle forespørselen.', 'bjornevatn-il' ) ), '', array( 'response' => 409 ) );
		}
		wp_safe_redirect( self::detail_url( (int) $id ) );
		exit;
	}

	public static function decide_and_notify( int $id, string $decision ) {
		$result = self::decide_request( $id, $decision );
		if ( is_wp_error( $result ) || ! $result ) {
			return $result;
		}
		if ( $result instanceof WC_Order ) {
			$emails = WC()->mailer()->get_emails();
			if ( isset( $emails['WC_Email_Customer_Invoice'] ) ) {
				$emails['WC_Email_Customer_Invoice']->trigger( $result->get_id(), $result );
			}
		} elseif ( 'reject' === $decision ) {
			self::notify_customer( (int) $id, 'rejected' );
		}
		return $result;
	}

	private static function is_manual( WP_Post $record ): bool {
		return self::TYPE === $record->post_type &&
			in_array( $record->post_status, array( 'bil_r_blocked', 'bil_r_confirmed', 'bil_r_unpaid' ), true ) &&
			! get_post_meta( $record->ID, '_bil_rental_order_id', true ) &&
			! get_post_meta( $record->ID, '_bil_rental_customer_id', true );
	}

	public static function cancel_manual_handler(): void {
		if ( ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Bruk skjemaet.', 'bjornevatn-il' ), '', array( 'response' => 405 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ID validated before record-specific nonce.
		$id = self::integer( wp_unslash( $_POST['rental_id'] ?? '' ), PHP_INT_MAX );
		check_admin_referer( 'bil_cancel_manual_rental_' . $id );
		$payment_checked = isset( $_POST['payment_checked'] ) && is_string( $_POST['payment_checked'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['payment_checked'] ) );
		$result          = self::cancel_manual( $id ?? 0, $payment_checked );
		if ( is_wp_error( $result ) || ! $result ) {
			wp_die( esc_html( is_wp_error( $result ) ? $result->get_error_message() : __( 'Kunne ikke frigjøre perioden.', 'bjornevatn-il' ) ), '', array( 'response' => 409 ) );
		}
		wp_safe_redirect( self::detail_url( (int) $id ) );
		exit;
	}

	public static function cancel_manual( int $id, bool $payment_checked = false ) {
		if ( ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			return new WP_Error( 'bil_forbidden', 'Forbidden' );
		}
		return self::with_calendar_lock(
			static function () use ( $id, $payment_checked ) {
				if ( ! $id ) {
					return new WP_Error( 'bil_rental_invalid', __( 'Ugyldig utleie.', 'bjornevatn-il' ) );
				}
				clean_post_cache( $id );
				$record = get_post( $id );
				if ( ! $record instanceof WP_Post || self::TYPE !== $record->post_type ) {
					return new WP_Error( 'bil_rental_invalid', __( 'Ugyldig utleie.', 'bjornevatn-il' ) );
				}
				if ( get_post_meta( $id, '_bil_rental_external_payment', true ) && ! $payment_checked ) {
					return new WP_Error( 'bil_rental_payment', __( 'Kontroller tilbakebetaling før perioden frigjøres.', 'bjornevatn-il' ) );
				}
				if ( 'bil_r_unpaid' === $record->post_status && $payment_checked && function_exists( 'wc_get_order' ) ) {
					$order_id = (int) get_post_meta( $id, '_bil_rental_order_id', true );
					$order    = $order_id ? wc_get_order( $order_id ) : false;
					if ( $order_id && ( ! $order || (int) $order->get_meta( '_bil_rental_id' ) !== $id || ! $order->has_status( 'cancelled' ) || $order->get_date_paid() ) ) {
						return new WP_Error( 'bil_rental_payment', __( 'Betalingsordren må være kansellert og ubetalt.', 'bjornevatn-il' ) );
					}
				} elseif ( ! self::is_manual( $record ) && ! ( 'bil_r_confirmed' === $record->post_status && $payment_checked && get_post_meta( $id, '_bil_rental_external_payment', true ) && ! get_post_meta( $id, '_bil_rental_order_id', true ) ) ) {
					return new WP_Error( 'bil_rental_invalid', __( 'Perioden kan ikke frigjøres her.', 'bjornevatn-il' ) );
				}
				return wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => 'bil_r_cancelled',
					),
					true
				);
			}
		);
	}

	/** Parse a local wall-clock time without silently normalizing invalid dates. */
	public static function local_time( string $value ): ?int {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, wp_timezone() );
		if ( false === $date || $date->format( 'Y-m-d\TH:i' ) !== $value ) {
			return null;
		}
		return $date->getTimestamp();
	}

	public static function create_page(): void {
		if ( ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Registrer utleie eller sperring', 'bjornevatn-il' ) . '</h1><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bil_create_rental">';
		wp_nonce_field( 'bil_create_rental' );
		echo '<p><label for="bil-kind">' . esc_html__( 'Type', 'bjornevatn-il' ) . '</label> <select id="bil-kind" name="kind"><option value="bil_r_unpaid">' . esc_html__( 'Manuell utleie – avventer betaling', 'bjornevatn-il' ) . '</option><option value="bil_r_confirmed">' . esc_html__( 'Manuell utleie – bekreftet', 'bjornevatn-il' ) . '</option><option value="bil_r_blocked">' . esc_html__( 'Sperret periode', 'bjornevatn-il' ) . '</option></select></p>';
		self::terms_fields();
		echo '<p><label><input type="checkbox" name="paid_external" value="1"> ' . esc_html__( 'Betalt utenfor nettbutikken (bekrefter utleien).', 'bjornevatn-il' ) . '</label></p>';
		echo '<p><label for="bil-rental-note">' . esc_html__( 'Intern merknad', 'bjornevatn-il' ) . '</label><br><textarea class="large-text" id="bil-rental-note" name="note" maxlength="2000" rows="4"></textarea></p>';
		echo '<p>' . esc_html__( 'Manuell utleie oppretter ingen betalingsordre eller kundekonto.', 'bjornevatn-il' ) . '</p>';
		submit_button();
		echo '</form></div>';
	}

	public static function create_handler(): void {
		if ( ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Bruk skjemaet.', 'bjornevatn-il' ), '', array( 'response' => 405 ) );
		}
		check_admin_referer( 'bil_create_rental' );
		$kind   = isset( $_POST['kind'] ) && is_string( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$title  = isset( $_POST['title'] ) && is_string( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$note   = isset( $_POST['note'] ) && is_string( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		$start  = isset( $_POST['start'] ) && is_string( $_POST['start'] ) ? self::local_time( sanitize_text_field( wp_unslash( $_POST['start'] ) ) ) : null;
		$end    = isset( $_POST['end'] ) && is_string( $_POST['end'] ) ? self::local_time( sanitize_text_field( wp_unslash( $_POST['end'] ) ) ) : null;
		$fields = self::posted_terms();
		$result = self::create_manual( $kind, $title, $note, $start, $end, $fields );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 409 ) );
		}
		wp_safe_redirect( self::detail_url( (int) $result ) );
		exit;
	}

	public static function create_manual( string $kind, string $title, string $note, ?int $start, ?int $end, array $fields = array() ) {
		if ( ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			return new WP_Error( 'bil_forbidden', 'Forbidden' );
		}
		$title = sanitize_text_field( $title );
		$note  = sanitize_textarea_field( $note );
		if ( ! in_array( $kind, array( 'bil_r_blocked', 'bil_r_confirmed', 'bil_r_unpaid' ), true ) || null === $start || null === $end || $start <= 0 || $end <= $start || '' === $title || strlen( $title ) > 120 || strlen( $note ) > 2000 ) {
			return new WP_Error( 'bil_rental_invalid', __( 'Kontroller leieperioden og feltene.', 'bjornevatn-il' ) );
		}
		$terms = self::validate_terms( $fields );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		unset( $terms['start'], $terms['end'], $terms['title'], $terms['internal_note'] );
		$paid = ! empty( $terms['paid_external'] );
		unset( $terms['paid_external'] );
		if ( 'bil_r_blocked' === $kind ) {
			if ( $paid || ! empty( $terms['price_ore'] ) ) {
				return new WP_Error( 'bil_rental_invalid', __( 'En sperring kan ikke ha betaling.', 'bjornevatn-il' ) );
			}
		} elseif ( $paid ) {
			if ( empty( $terms['price_ore'] ) ) {
				return new WP_Error( 'bil_rental_invalid', __( 'Registrer beløpet som er mottatt.', 'bjornevatn-il' ) );
			}
			$kind                      = 'bil_r_confirmed';
			$terms['external_payment'] = array(
				'at' => time(),
				'by' => get_current_user_id(),
			);
		}
		return self::with_calendar_lock(
			static function () use ( $kind, $title, $note, $start, $end, $terms ) {
				$available = self::available( $start, $end, 0, 'bil_r_blocked' === $kind );
				if ( true !== $available ) {
					return is_wp_error( $available ) ? $available : new WP_Error( 'bil_rental_overlap', __( 'Perioden er ikke ledig.', 'bjornevatn-il' ) );
				}
				// Stage as draft until all required metadata has been persisted.
				$id = wp_insert_post(
					array(
						'post_type'   => self::TYPE,
						'post_status' => 'draft',
						'post_title'  => wp_slash( $title ),
					),
					true
				);
				if ( is_wp_error( $id ) || ! $id ) {
					return new WP_Error( 'bil_rental_write', __( 'Kunne ikke registrere utleien.', 'bjornevatn-il' ) );
				}
				foreach ( array_merge(
					$terms,
					array(
						'start'         => $start,
						'end'           => $end,
						'internal_note' => $note,
					)
				) as $key => $value ) {
					if ( false === add_post_meta( $id, '_bil_rental_' . $key, wp_slash( $value ), true ) ) {
						wp_delete_post( $id, true );
						return new WP_Error( 'bil_rental_write', __( 'Kunne ikke lagre utleien.', 'bjornevatn-il' ) );
					}
				}
				$saved = wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => $kind,
					),
					true
				);
				if ( is_wp_error( $saved ) || ! $saved || $kind !== get_post_status( $id ) ) {
					wp_delete_post( $id, true );
					return new WP_Error( 'bil_rental_write', __( 'Kunne ikke bekrefte utleien.', 'bjornevatn-il' ) );
				}
				return $id;
			}
		);
	}

	public static function render_settings(): void {
		if ( ! current_user_can( 'bil_manage_settings' ) || ! BIL_WP_Installer::ready() ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
		$settings = self::settings();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bil_save_rental_settings">';
		wp_nonce_field( 'bil_save_rental_settings' );
		echo '<p><label for="bil-rental-product">' . esc_html__( 'WooCommerce-produkt', 'bjornevatn-il' ) . '</label> <select id="bil-rental-product" name="product_id"><option value="0">' . esc_html__( 'Ikke valgt', 'bjornevatn-il' ) . '</option>';
		$current = (int) ( $settings['product_id'] ?? 0 );
		$shown   = false;
		if ( function_exists( 'wc_get_products' ) ) {
			$products = wc_get_products(
				array(
					'type'    => 'simple',
					'limit'   => 100,
					'orderby' => 'name',
					'order'   => 'ASC',
				)
			);
			foreach ( $products as $product ) {
				$id = $product->get_id();
				if ( self::valid_product( $id ) ) {
					echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( $current, $id, false ) . '>' . esc_html( $product->get_name() . ' (#' . $id . ')' ) . '</option>';
					$shown = $shown || $id === $current;
				}
			}
		}
		if ( $current > 0 && ! $shown ) {
			/* translators: %d: WooCommerce product ID. */
			echo '<option value="' . esc_attr( (string) $current ) . '" selected>' . esc_html( sprintf( __( 'Tidligere valgt produkt (#%d)', 'bjornevatn-il' ), $current ) ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="bil-rental-buffer">' . esc_html__( 'Timer mellom bookinger', 'bjornevatn-il' ) . '</label> <input id="bil-rental-buffer" type="number" name="buffer_hours" min="0" max="168" step="1" required value="' . esc_attr( (string) ( $settings['buffer_hours'] ?? 0 ) ) . '"></p>';
		self::rate_fields( $settings['rates'] ?? array() );
		submit_button();
		echo '</form>';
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
			$mode  = $row['mode'] ?? '';
			$hours = self::integer( $row['hours'] ?? null, 168 );
			$price = self::integer( $row['price'] ?? null, 1000000 );
			if ( strlen( $name ) > 120 || ! in_array( $mode, array( 'fixed', 'hourly' ), true ) ||
				null === $hours || null === $price || $price <= 0 || ( 'fixed' === $mode && $hours <= 0 ) ) {
				return null;
			}
			$days = $row['days'] ?? array( 1, 2, 3, 4, 5, 6, 7 );
			if ( is_array( $days ) ) {
				$days = array_filter(
					$days,
					static function ( $day ) {
						return '' !== $day;
					}
				);
			}
			if ( ! is_array( $days ) || ! $days || count( $days ) > 7 ) {
				return null;
			}
			$normalized_days = array();
			foreach ( $days as $day ) {
				$day = self::integer( $day, 7 );
				if ( null === $day || 0 === $day ) {
					return null;
				}
				$normalized_days[] = $day;
			}
			$first_hour = self::integer( $row['first_hour'] ?? 0, 23 );
			$last_hour  = self::integer( $row['last_hour'] ?? 23, 23 );
			if ( null === $first_hour || null === $last_hour || $first_hour > $last_hour ) {
				return null;
			}
			$rates[] = array(
				'days'       => array_values( array_unique( $normalized_days ) ),
				'first_hour' => $first_hour,
				'last_hour'  => $last_hour,
				'name'       => $name,
				'mode'       => $mode,
				'hours'      => 'hourly' === $mode ? 1 : $hours,
				'price_ore'  => $price * 100,
			);
		}
		return $rates;
	}

	private static function rate_fields( array $rates ): void {
		echo '<h2>' . esc_html__( 'Leietyper og priser', 'bjornevatn-il' ) . '</h2>';
		echo '<p>' . esc_html__( 'Fyll inn navn, prismodell, varighet og pris i hele kroner. Tomt navn fjerner leietypen. Ved timeleie gjelder prisen per time.', 'bjornevatn-il' ) . '</p>';
		echo '<div style="display:grid;gap:12px;max-width:760px">';
		$count = min( 20, max( 5, count( $rates ) + 1 ) );
		for ( $i = 0; $i < $count; ++$i ) {
			$rate   = $rates[ $i ] ?? array();
			$prefix = 'rates[' . $i . ']';
			echo '<fieldset style="background:#fff;border:1px solid #c3c4c7;padding:16px;min-width:0"><legend>' . esc_html( $rate['name'] ?? __( 'Ny leietype', 'bjornevatn-il' ) ) . '</legend><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:12px"><label>' . esc_html__( 'Navn', 'bjornevatn-il' ) . '<br><input style="width:100%" aria-label="' . esc_attr__( 'Navn', 'bjornevatn-il' ) . '" name="' . esc_attr( $prefix . '[name]' ) . '" maxlength="120" value="' . esc_attr( $rate['name'] ?? '' ) . '"></label>';
			echo '<label>' . esc_html__( 'Prismodell', 'bjornevatn-il' ) . '<br><select style="width:100%" aria-label="' . esc_attr__( 'Prismodell', 'bjornevatn-il' ) . '" name="' . esc_attr( $prefix . '[mode]' ) . '"><option value="fixed"' . selected( $rate['mode'] ?? 'fixed', 'fixed', false ) . '>' . esc_html__( 'Fastpris', 'bjornevatn-il' ) . '</option><option value="hourly"' . selected( $rate['mode'] ?? '', 'hourly', false ) . '>' . esc_html__( 'Timepris', 'bjornevatn-il' ) . '</option></select></label>';
			echo '<label>' . esc_html__( 'Timer', 'bjornevatn-il' ) . '<br><input style="width:100%" aria-label="' . esc_attr__( 'Timer', 'bjornevatn-il' ) . '" type="number" min="0" max="168" name="' . esc_attr( $prefix . '[hours]' ) . '" value="' . esc_attr( (string) ( $rate['hours'] ?? 1 ) ) . '"></label>';
			echo '<label>' . esc_html__( 'Pris (kr)', 'bjornevatn-il' ) . '<br><input style="width:100%" aria-label="' . esc_attr__( 'Pris i kroner', 'bjornevatn-il' ) . '" type="number" min="0" max="1000000" name="' . esc_attr( $prefix . '[price]' ) . '" value="' . esc_attr( (string) ( ( $rate['price_ore'] ?? 0 ) / 100 ) ) . '"></label></div><fieldset style="margin-top:16px"><legend>' . esc_html__( 'Tillatte startdager', 'bjornevatn-il' ) . '</legend><div style="display:flex;flex-wrap:wrap;gap:12px">';
			echo '<input type="hidden" name="' . esc_attr( $prefix . '[days][]' ) . '" value="">';
			foreach ( array(
				1 => 'Man',
				'Tir',
				'Ons',
				'Tor',
				'Fre',
				'Lør',
				'Søn',
			) as $day => $label ) {
				echo '<label><input type="checkbox" name="' . esc_attr( $prefix . '[days][]' ) . '" value="' . esc_attr( (string) $day ) . '"' . checked( in_array( $day, $rate['days'] ?? range( 1, 7 ), true ), true, false ) . '>' . esc_html( $label ) . '</label> ';
			}
			echo '</div></fieldset><p style="display:flex;flex-wrap:wrap;gap:12px"><label>' . esc_html__( 'Fra time', 'bjornevatn-il' ) . ' <input type="number" min="0" max="23" name="' . esc_attr( $prefix . '[first_hour]' ) . '" value="' . esc_attr( (string) ( $rate['first_hour'] ?? 0 ) ) . '"></label> <label>' . esc_html__( 'Til og med time', 'bjornevatn-il' ) . ' <input type="number" min="0" max="23" name="' . esc_attr( $prefix . '[last_hour]' ) . '" value="' . esc_attr( (string) ( $rate['last_hour'] ?? 23 ) ) . '"></label></p></fieldset>';
		}
		echo '</div>';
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
		$settings['rates']        = $rates;
		$settings['product_id']   = $id;
		$settings['buffer_hours'] = $buffer;
		$result                   = self::with_calendar_lock(
			static function () use ( $settings ) {
				update_option( 'bil_rental_settings', $settings, false );
				return true;
			}
		);
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 503 ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=bil&tab=rental' ) );
		exit;
	}

	/** All reservation mutations must use this same database lock, including buffer changes. */
	public static function with_calendar_lock( callable $operation ) {
		global $wpdb;
		$key = 'bil_rental_' . md5( DB_NAME . ':' . $wpdb->posts );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Serialize calendar writes across requests.
		$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $key ) );
		if ( '1' !== (string) $locked ) {
			return new WP_Error( 'bil_rental_busy', __( 'Kalenderen er opptatt. Prøv igjen.', 'bjornevatn-il' ) );
		}
		try {
			return $operation();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the connection-scoped lock.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
		}
	}

	public static function blocking_statuses(): array {
		return array( 'bil_r_requested', 'bil_r_unpaid', 'bil_r_confirmed', 'bil_r_blocked', 'bil_r_completed' );
	}

	/** Half-open intervals: touching endpoints are allowed when the buffer is zero. */
	public static function overlaps( int $start, int $end, int $other_start, int $other_end, int $buffer_seconds, bool $club_block = false, bool $other_club_block = false ): bool {
		$before = $other_club_block ? 0 : $buffer_seconds;
		$after  = $club_block ? 0 : $buffer_seconds;
		return $start - $before < $other_end && $other_start < $end + $after;
	}

	/**
	 * Authoritative availability lookup. Call under with_calendar_lock before reserving.
	 * @return bool|WP_Error False means occupied; errors must never mean available.
	 */
	public static function available( int $start, int $end, int $exclude_id = 0, bool $club_block = false, bool $exclude_own_hold = false ) {
		if ( $start <= 0 || $end <= $start || $exclude_id < 0 || ! BIL_WP_Installer::ready() ) {
			return new WP_Error( 'bil_rental_invalid_period', __( 'Ugyldig leieperiode.', 'bjornevatn-il' ) );
		}
		$intervals = self::calendar_intervals( $exclude_id, $exclude_own_hold );
		if ( is_wp_error( $intervals ) ) {
			return $intervals;
		}
		foreach ( $intervals['rows'] as $row ) {
			if ( self::overlaps( $start, $end, $row[0], $row[1], $intervals['buffer'], $club_block, $row[2] ) ) {
				return false;
			}
		}
		return true;
	}

	private static function calendar_intervals( int $exclude_id = 0, bool $exclude_own_hold = false ) {
		global $wpdb;
		// Read settings directly to avoid stale persistent cache after a concurrent save.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Authoritative calendar settings.
		$raw   = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, 'bil_rental_settings' ) );
		$error = new WP_Error( 'bil_rental_calendar_unavailable', __( 'Kunne ikke kontrollere kalenderen.', 'bjornevatn-il' ) );
		if ( '' !== $wpdb->last_error ) {
			return $error;
		}
		$settings = null === $raw ? array() : maybe_unserialize( $raw );
		$buffer   = is_array( $settings ) ? self::integer( $settings['buffer_hours'] ?? 0, 168 ) : null;
		if ( null === $buffer ) {
			return $error;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read uncached reservation intervals and detect malformed records.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT p.ID, p.post_status, s.meta_value AS starts, e.meta_value AS ends FROM %i p LEFT JOIN %i s ON s.post_id = p.ID AND s.meta_key = %s LEFT JOIN %i e ON e.post_id = p.ID AND e.meta_key = %s WHERE p.post_type = %s AND p.post_status IN (%s, %s, %s, %s, %s) AND p.ID <> %d',
				$wpdb->posts,
				$wpdb->postmeta,
				'_bil_rental_start',
				$wpdb->postmeta,
				'_bil_rental_end',
				self::TYPE,
				'bil_r_requested',
				'bil_r_unpaid',
				'bil_r_confirmed',
				'bil_r_blocked',
				'bil_r_completed',
				$exclude_id
			),
			ARRAY_A
		);
		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			return $error;
		}
		$seen      = array();
		$intervals = array();
		foreach ( $rows as $row ) {
			$id   = (int) $row['ID'];
			$from = self::integer( $row['starts'], PHP_INT_MAX );
			$to   = self::integer( $row['ends'], PHP_INT_MAX );
			if ( isset( $seen[ $id ] ) || null === $from || null === $to || $from <= 0 || $to <= $from ) {
				return $error;
			}
			$seen[ $id ] = true;
			$intervals[] = array( $from, $to, 'bil_r_blocked' === $row['post_status'] );
		}
		foreach ( self::active_holds() as $key => $hold ) {
			if ( ! $exclude_own_hold || $key !== self::hold_key() ) {
				$intervals[] = array( $hold['start'], $hold['end'], false );
			}
		}
		return array(
			'rows'   => $intervals,
			'buffer' => $buffer * HOUR_IN_SECONDS,
		);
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
