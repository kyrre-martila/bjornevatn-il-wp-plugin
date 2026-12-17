<?php
/** Classic WooCommerce season selection adapter. Not enabled until checkout acceptance tests pass. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Season_Checkout {
	private const SNAPSHOT = 'bil_ticket_snapshot';

	public static function register(): void {
		add_filter( 'woocommerce_is_purchasable', array( self::class, 'purchasable' ), 10, 2 );
		add_filter( 'woocommerce_loop_add_to_cart_link', array( self::class, 'loop_link' ), 10, 2 );
		add_filter( 'woocommerce_quantity_input_args', array( self::class, 'quantity_args' ), 10, 2 );
		add_action( 'woocommerce_single_product_summary', array( self::class, 'availability_message' ), 29 );
		add_action( 'woocommerce_before_add_to_cart_button', array( self::class, 'render_fields' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'woocommerce_add_to_cart_validation', array( self::class, 'validate_add' ), 10, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( self::class, 'cart_data' ), 10, 4 );
		add_filter( 'woocommerce_update_cart_validation', array( self::class, 'validate_update' ), 10, 4 );
		add_action( 'woocommerce_check_cart_items', array( self::class, 'validate_cart' ) );
		add_filter( 'woocommerce_get_item_data', array( self::class, 'display_cart_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( self::class, 'order_line' ), 10, 3 );
	}

	private static function is_target( int $id ): bool {
		return $id > 0 && $id === BIL_WP_Ticket_Sale::season_product_id();
	}

	public static function purchasable( bool $allowed, WC_Product $product ): bool {
		return $allowed && ( ! self::is_target( $product->get_id() ) || ( $product->is_type( 'simple' ) && $product->is_virtual() && BIL_WP_Ticket_Sale::season_selection()['in_window'] ) );
	}

	public static function loop_link( string $html, WC_Product $product ): string {
		if ( ! self::is_target( $product->get_id() ) ) {
			return $html;
		}
		return sprintf( '<a class="button" href="%s">%s</a>', esc_url( $product->get_permalink() ), esc_html( $product->is_purchasable() ? __( 'Velg sesongkort', 'bjornevatn-il' ) : __( 'Se sesongkort', 'bjornevatn-il' ) ) );
	}

	public static function quantity_args( array $args, WC_Product $product ): array {
		if ( self::is_target( $product->get_id() ) ) {
			$max               = $args['max_value'] ?? -1;
			$args['max_value'] = $max > 0 ? min( $max, BIL_WP_Ticket_Sale::MAX_HOLDERS ) : BIL_WP_Ticket_Sale::MAX_HOLDERS;
		}
		return $args;
	}

	public static function assets(): void {
		if ( is_product() && self::is_target( get_queried_object_id() ) ) {
			wp_enqueue_style( 'bil-season-checkout', plugins_url( 'assets/css/bil-season-checkout.css', BIL_WP_FILE ), array(), BIL_WP_VERSION );
			wp_enqueue_script( 'bil-season-checkout', plugins_url( 'assets/js/bil-season-checkout.js', BIL_WP_FILE ), array(), BIL_WP_VERSION, true );
		}
	}

	public static function availability_message(): void {
		global $product;
		if ( $product instanceof WC_Product && self::is_target( $product->get_id() ) && ! BIL_WP_Ticket_Sale::season_selection()['in_window'] ) {
			echo '<p class="bil-season-unavailable">' . esc_html__( 'Sesongkort er ikke i salg akkurat nå. Følg med når neste salg åpner.', 'bjornevatn-il' ) . '</p>';
		}
	}

	public static function render_fields(): void {
		global $product;
		if ( ! $product instanceof WC_Product || ! self::is_target( $product->get_id() ) || ! $product->is_purchasable() ) {
			return;
		}
		$selection = BIL_WP_Ticket_Sale::season_selection();
		?>
		<div class="bil-season-fields">
			<?php if ( $selection['show_picker'] ) : ?>
				<fieldset class="bil-season-years">
					<legend><?php esc_html_e( 'Velg sesong', 'bjornevatn-il' ); ?></legend>
					<?php foreach ( $selection['years'] as $year ) : ?>
						<label><input type="radio" name="bil_season_year" value="<?php echo esc_attr( (string) $year ); ?>" <?php checked( $selection['default_year'], $year ); ?> required><span><?php echo esc_html( (string) $year ); ?></span></label>
					<?php endforeach; ?>
				</fieldset>
			<?php else : ?>
				<input type="hidden" name="bil_season_year" value="<?php echo esc_attr( (string) $selection['default_year'] ); ?>">
				<p class="bil-season-year"><?php /* translators: %s: season year. */ printf( esc_html__( 'Sesongkort %s', 'bjornevatn-il' ), esc_html( (string) $selection['default_year'] ) ); ?></p>
			<?php endif; ?>
			<fieldset class="bil-season-holders">
				<legend><?php esc_html_e( 'Kortinnehavere', 'bjornevatn-il' ); ?></legend>
				<?php for ( $slot = 1; $slot <= BIL_WP_Ticket_Sale::MAX_HOLDERS; ++$slot ) : ?>
					<label>
						<?php /* translators: %d: holder slot. */ printf( esc_html__( 'Fullt navn – kort %d', 'bjornevatn-il' ), (int) $slot ); ?>
						<input type="text" name="bil_holders[]" maxlength="<?php echo esc_attr( (string) BIL_WP_Ticket_Sale::MAX_HOLDER_NAME_LENGTH ); ?>" <?php echo 1 === $slot ? 'required' : ''; ?>>
					</label>
				<?php endfor; ?>
			</fieldset>
		</div>
		<?php
	}

	/** No-JS forms may submit unused trailing blank fields; no extra names are accepted. */
	public static function parse_selection( $year, $quantity, $holders, ?string $date = null ): ?array {
		if ( ( ! is_string( $year ) && ! is_int( $year ) ) || ! preg_match( '/^[0-9]{4}$/D', (string) $year ) ||
			( ! is_int( $quantity ) && ! is_string( $quantity ) ) || ! preg_match( '/^[1-5]$/D', (string) $quantity ) ||
			! is_array( $holders ) || ! array_is_list( $holders ) || count( $holders ) > BIL_WP_Ticket_Sale::MAX_HOLDERS ) {
			return null;
		}
		$holder_count = count( $holders );
		while ( $holder_count > (int) $quantity && is_string( end( $holders ) ) && '' === trim( end( $holders ) ) ) {
			array_pop( $holders );
			--$holder_count;
		}
		return BIL_WP_Ticket_Sale::season_snapshot( (int) $year, (int) $quantity, $holders, $date );
	}

	private static function request_snapshot( $quantity ): ?array {
		// WooCommerce owns the cart request. All unslashed fields are validated by parse_selection.
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return self::parse_selection( wp_unslash( $_POST['bil_season_year'] ?? '' ), $quantity, wp_unslash( $_POST['bil_holders'] ?? array() ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}

	private static function is_ticket_line( array $line ): bool {
		return self::is_target( (int) ( $line['product_id'] ?? 0 ) ) || array_key_exists( self::SNAPSHOT, $line );
	}

	private static function count_tickets(): int {
		$count = 0;
		foreach ( WC()->cart->get_cart() as $line ) {
			if ( self::is_ticket_line( $line ) ) {
				$count += (int) $line['quantity'];
			}
		}
		return $count;
	}

	private static function valid_line( array $line ): bool {
		$snapshot = $line[ self::SNAPSHOT ] ?? null;
		if ( ! self::is_target( (int) ( $line['product_id'] ?? 0 ) ) || ! is_array( $snapshot ) ) {
			return false;
		}
		$expected = self::parse_selection( $snapshot['season_year'] ?? null, $line['quantity'] ?? null, $snapshot['holders'] ?? null );
		return null !== $expected && $snapshot === $expected;
	}

	private static function invalid_message(): string {
		return __( 'Kontroller sesong, antall og navn (maks 30 tegn per navn). Du kan kjøpe opptil fem sesongkort per ordre. Legg eventuelt kortene i handlekurven på nytt.', 'bjornevatn-il' );
	}

	public static function validate_add( bool $passed, int $product_id, $quantity ): bool {
		if ( ! $passed || ! self::is_target( $product_id ) ) {
			return $passed;
		}
		if ( null === self::request_snapshot( $quantity ) || self::count_tickets() + (int) $quantity > BIL_WP_Ticket_Sale::MAX_HOLDERS ) {
			wc_add_notice( self::invalid_message(), 'error' );
			return false;
		}
		return true;
	}

	public static function cart_data( array $data, int $product_id, int $variation_id, $quantity ): array {
		if ( self::is_target( $product_id ) ) {
			$snapshot = self::request_snapshot( $quantity );
			if ( null === $snapshot || self::count_tickets() + (int) $quantity > BIL_WP_Ticket_Sale::MAX_HOLDERS ) {
				throw new Exception( esc_html( self::invalid_message() ) );
			}
			$data[ self::SNAPSHOT ] = $snapshot;
			// Keep identical selections separate rather than merging their holder slots.
			$data['bil_ticket_line_id'] = wp_generate_uuid4();
		}
		return $data;
	}

	public static function validate_update( bool $passed, string $key, array $line, $quantity ): bool {
		if ( self::is_ticket_line( $line ) && 0 !== (int) $quantity && (string) $quantity !== (string) $line['quantity'] ) {
			wc_add_notice( __( 'Fjern sesongkortene og legg dem inn på nytt for å endre antall eller navn.', 'bjornevatn-il' ), 'error' );
			return false;
		}
		return $passed;
	}

	private static function cart_valid(): bool {
		if ( self::count_tickets() > BIL_WP_Ticket_Sale::MAX_HOLDERS ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $line ) {
			if ( self::is_ticket_line( $line ) && ! self::valid_line( $line ) ) {
				return false;
			}
		}
		return true;
	}

	public static function validate_cart(): void {
		if ( ! self::cart_valid() ) {
			wc_add_notice( self::invalid_message(), 'error' );
		}
	}

	public static function display_cart_data( array $display, array $line ): array {
		if ( self::valid_line( $line ) ) {
			$snapshot  = $line[ self::SNAPSHOT ];
			$display[] = array(
				'key'   => __( 'Sesong', 'bjornevatn-il' ),
				'value' => (string) $snapshot['season_year'],
			);
			foreach ( $snapshot['holders'] as $index => $holder ) {
				$display[] = array(
					/* translators: %d: holder slot. */
					'key'   => sprintf( __( 'Kortinnehaver %d', 'bjornevatn-il' ), $index + 1 ),
					'value' => $holder,
				);
			}
		}
		return $display;
	}

	public static function order_line( WC_Order_Item_Product $item, string $key, array $line ): void {
		if ( ! self::is_ticket_line( $line ) ) {
			return;
		}
		if ( ! self::valid_line( $line ) || ! self::cart_valid() ) {
			throw new Exception( esc_html( self::invalid_message() ) );
		}
		$item->add_meta_data( BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META, $line[ self::SNAPSHOT ], true );
		$item->add_meta_data( __( 'Sesong', 'bjornevatn-il' ), $line[ self::SNAPSHOT ]['season_year'], true );
	}
}
