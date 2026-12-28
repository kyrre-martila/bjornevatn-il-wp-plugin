<?php
/** Private WooCommerce customer account adapter; register only after acceptance testing. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Ticket_Account {
	private const ENDPOINT       = 'bil-tickets';
	private const DOWNLOAD       = 'bil_download_ticket';
	private const REFUND         = 'bil_refund_ticket';
	private const REFUND_PENDING = '_bil_refund_pending_ticket';

	public static function register(): void {
		add_action( 'woocommerce_register_form', array( self::class, 'phone_field' ) );
		add_filter( 'woocommerce_registration_errors', array( self::class, 'validate_registration_phone' ) );
		add_action( 'woocommerce_created_customer', array( self::class, 'save_phone' ) );
		add_action( 'woocommerce_edit_account_form_fields', array( self::class, 'phone_field' ) );
		add_action( 'woocommerce_save_account_details_errors', array( self::class, 'validate_profile_phone' ) );
		add_action( 'woocommerce_save_account_details', array( self::class, 'save_phone' ) );
		add_filter( 'woocommerce_get_query_vars', array( self::class, 'query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( self::class, 'menu_items' ) );
		add_filter( 'woocommerce_account_menu_item_classes', array( self::class, 'menu_classes' ), 10, 2 );
		add_filter( 'wc_get_template', array( self::class, 'account_template' ), 10, 3 );
		add_action( 'woocommerce_before_account_orders', array( self::class, 'orders_heading' ) );
		add_action( 'woocommerce_before_edit_account_form', array( self::class, 'profile_heading' ) );
		add_action( 'woocommerce_edit_account_form_fields', array( self::class, 'password_start' ), PHP_INT_MAX );
		add_action( 'woocommerce_edit_account_form', array( self::class, 'password_end' ), PHP_INT_MIN );
		add_action( 'woocommerce_after_edit_account_form', array( self::class, 'profile_addresses' ) );
		add_action( 'woocommerce_account_content', array( self::class, 'logout_link' ), 99 );
		add_filter( 'gettext_woocommerce', array( self::class, 'account_text' ), 10, 2 );
		add_filter( 'woocommerce_my_account_get_addresses', array( self::class, 'address_titles' ) );
		add_filter( 'woocommerce_my_account_my_address_description', array( self::class, 'address_description' ) );
		add_filter( 'woocommerce_my_account_edit_address_title', array( self::class, 'edit_address_title' ), 10, 2 );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( self::class, 'render' ) );
		add_action( 'template_redirect', array( self::class, 'no_cache' ), 0 );
		add_action( 'admin_post_' . self::DOWNLOAD, array( self::class, 'download' ) );
		add_action( 'admin_post_nopriv_' . self::DOWNLOAD, array( self::class, 'deny_download' ) );
		if ( self::refunds_enabled() ) {
			add_action( 'admin_post_' . self::REFUND, array( self::class, 'refund' ) );
		}
	}

	/** Native WooCommerce form handlers verify the nonce before invoking these hooks. */
	private static function submitted_phone(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called from native WooCommerce form handlers.
		return isset( $_POST['bil_phone'] ) && is_string( $_POST['bil_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['bil_phone'] ) ) : '';
	}

	public static function phone_field(): void {
		$phone = is_user_logged_in() ? (string) get_user_meta( get_current_user_id(), 'billing_phone', true ) : self::submitted_phone();
		woocommerce_form_field(
			'bil_phone',
			array(
				'type'         => 'tel',
				'label'        => __( 'Mobilnummer', 'bjornevatn-il' ),
				'required'     => true,
				'autocomplete' => 'tel',
			),
			$phone
		);
	}

	public static function validate_registration_phone( WP_Error $errors ): WP_Error {
		// Checkout has its own billing fields; this hook also runs outside account registration.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Native registration handler verifies the nonce.
		if ( ! isset( $_POST['register'] ) ) {
			return $errors;
		}
		return self::validate_profile_phone( $errors );
	}

	public static function validate_profile_phone( WP_Error $errors ): WP_Error {
		$phone = self::submitted_phone();
		if ( ! preg_match( '/^\\+?[0-9 ()-]+$/D', $phone ) || ! preg_match( '/^[0-9]{8,15}$/D', preg_replace( '/[^0-9]/', '', $phone ) ) ) {
			$errors->add( 'bil_phone_invalid', __( 'Oppgi et gyldig mobilnummer.', 'bjornevatn-il' ) );
		}
		return $errors;
	}

	public static function save_phone( int $customer_id ): void {
		$phone = self::submitted_phone();
		if ( '' !== $phone && ! self::validate_profile_phone( new WP_Error() )->has_errors() ) {
			update_user_meta( $customer_id, 'billing_phone', $phone );
		}
	}

	public static function query_vars( array $vars ): array {
		$vars[ self::ENDPOINT ] = 'billetter';
		return $vars;
	}

	public static function menu_items( array $items ): array {
		unset( $items[ self::ENDPOINT ], $items['downloads'], $items['customer-logout'] );
		if ( isset( $items['dashboard'] ) ) {
			$items['dashboard'] = __( 'Mine billetter', 'bjornevatn-il' );
		} else {
			$items = array( self::ENDPOINT => __( 'Mine billetter', 'bjornevatn-il' ) ) + $items;
		}
		if ( isset( $items['orders'] ) ) {
			$items['orders'] = __( 'Mine kjøp', 'bjornevatn-il' );
		}
		if ( isset( $items['edit-account'] ) ) {
			$items['edit-account'] = __( 'Min profil', 'bjornevatn-il' );
			unset( $items['edit-address'] );
		}
		return $items;
	}

	/** Keep legacy ticket and native address URLs usable, with their parent menu highlighted. */
	public static function menu_classes( array $classes, string $endpoint ): array {
		if ( ( 'dashboard' === $endpoint && is_wc_endpoint_url( self::ENDPOINT ) ) ||
			( 'edit-account' === $endpoint && is_wc_endpoint_url( 'edit-address' ) ) ) {
			$classes[] = 'is-active';
		}
		return array_unique( $classes );
	}

	/** Replace dashboard and empty purchases only; retain native orders and form templates. */
	public static function account_template( string $template, string $name, array $args = array() ): string {
		if ( ! is_user_logged_in() ) {
			return $template;
		}
		if ( 'myaccount/dashboard.php' === $name ) {
			$custom = BIL_WP_DIR . 'includes/templates/account-dashboard.php';
		} elseif ( 'myaccount/orders.php' === $name && false === ( $args['has_orders'] ?? null ) ) {
			$custom = BIL_WP_DIR . 'includes/templates/account-empty-orders.php';
		} else {
			return $template;
		}
		return is_readable( $custom ) ? $custom : $template;
	}

	public static function orders_heading(): void {
		echo '<h2>' . esc_html__( 'Mine kjøp', 'bjornevatn-il' ) . '</h2>';
	}

	public static function profile_heading(): void {
		echo '<h2>' . esc_html__( 'Min profil', 'bjornevatn-il' ) . '</h2>';
	}

	/** Wrap only the native password fieldset, retaining the original fields and save form. */
	public static function password_start(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Presentation only; open the panel on a submitted profile form, including validation errors.
		$open = isset( $_POST['save_account_details'] );
		echo '<details class="bil-account-password"';
		if ( $open ) {
			echo ' open';
		}
		echo '><summary>' . esc_html__( 'Endre passord', 'bjornevatn-il' ) . '</summary>';
	}

	public static function password_end(): void {
		echo '</details>';
	}

	/** Address overview is part of the profile; native links and forms handle edits. */
	public static function profile_addresses(): void {
		if ( ! is_user_logged_in() || ! function_exists( 'woocommerce_account_edit_address' ) || ! get_option( 'woocommerce_myaccount_edit_address_endpoint', 'edit-address' ) ) {
			return;
		}
		$single = wc_ship_to_billing_address_only() || ! wc_shipping_enabled();
		echo '<section class="' . esc_attr( $single ? 'bil-account-profile-addresses bil-account-addresses--single' : 'bil-account-profile-addresses' ) . '" aria-label="' . esc_attr__( 'Adresse', 'bjornevatn-il' ) . '">';
		if ( $single ) {
			echo '<h2>' . esc_html__( 'Adresse', 'bjornevatn-il' ) . '</h2>';
		}
		woocommerce_account_edit_address( '' );
		echo '</section>';
	}

	/** Keep the native nonce-protected logout URL outside the primary navigation. */
	public static function logout_link(): void {
		if ( ! is_user_logged_in() || ! get_option( 'woocommerce_logout_endpoint', 'customer-logout' ) ) {
			return;
		}
		echo '<p class="bil-account-logout"><a href="' . esc_url( wc_get_account_endpoint_url( 'customer-logout' ) ) . '">' . esc_html__( 'Logg ut', 'bjornevatn-il' ) . '</a></p>';
	}

	/** Scope native string changes to the relevant customer account endpoints. */
	public static function account_text( string $translation, string $text ): string {
		if ( ! in_array( $text, array( 'Current password (leave blank to leave unchanged)', 'New password (leave blank to leave unchanged)', 'You have not set up this type of address yet.', 'Add %s', 'Edit %s' ), true ) || ! is_user_logged_in() || ! is_account_page() ) {
			return $translation;
		}
		if ( is_wc_endpoint_url( 'edit-account' ) ) {
			if ( 'Current password (leave blank to leave unchanged)' === $text ) {
				return __( 'Nåværende passord', 'bjornevatn-il' );
			}
			if ( 'New password (leave blank to leave unchanged)' === $text ) {
				return __( 'Nytt passord', 'bjornevatn-il' );
			}
		}
		if ( ( is_wc_endpoint_url( 'edit-account' ) || is_wc_endpoint_url( 'edit-address' ) ) && ( wc_ship_to_billing_address_only() || ! wc_shipping_enabled() ) ) {
			switch ( $text ) {
				case 'You have not set up this type of address yet.':
					return __( 'Du har ikke registrert en adresse ennå.', 'bjornevatn-il' );
				case 'Add %s':
					return __( 'Legg til adresse', 'bjornevatn-il' );
				case 'Edit %s':
					return __( 'Rediger adresse', 'bjornevatn-il' );
			}
		}
		return $translation;
	}

	public static function address_titles( array $addresses ): array {
		if ( isset( $addresses['billing'] ) && ! isset( $addresses['shipping'] ) ) {
			$addresses['billing'] = __( 'Adresse', 'bjornevatn-il' );
		}
		return $addresses;
	}

	public static function address_description( string $description ): string {
		return wc_ship_to_billing_address_only() || ! wc_shipping_enabled() ? esc_html__( 'Adressen brukes automatisk når du handler.', 'bjornevatn-il' ) : $description;
	}

	public static function edit_address_title( string $title, string $type ): string {
		return 'billing' === $type && ( wc_ship_to_billing_address_only() || ! wc_shipping_enabled() ) ? esc_html__( 'Rediger adresse', 'bjornevatn-il' ) : $title;
	}

	public static function no_cache(): void {
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {
			nocache_headers();
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
		}
	}

	private static function available(): bool {
		return get_current_user_id() > 0 && function_exists( 'wc_get_order' ) && BIL_WP_Installer::ready();
	}

	private static function owned( $order ): bool {
		return $order instanceof WC_Order && get_current_user_id() > 0 && (int) $order->get_customer_id() === get_current_user_id();
	}

	/** Return only display/authorization fields, never the credential digest. */
	private static function ticket( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, order_id, order_item_id, holder_index, holder_name, ticket_type, match_id, season_year, valid_until, state FROM %i WHERE id = %d', BIL_WP_Entitlements::table(), $id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/** Validate the existing persisted line, including the exact holder slot. */
	public static function snapshot_matches( array $ticket, array $snapshot ): bool {
		if ( array_key_exists( 'order_id', $snapshot ) || array_key_exists( 'order_item_id', $snapshot ) ) {
			return false;
		}
		$snapshot['order_id']      = (int) $ticket['order_id'];
		$snapshot['order_item_id'] = (int) $ticket['order_item_id'];
		$line                      = BIL_WP_Issuance::normalize( $snapshot );
		$slot                      = (int) $ticket['holder_index'];
		if ( null === $line || ( $ticket['ticket_type'] ?? 'season' ) !== $line['ticket_type'] || $slot < 1 ||
			! isset( $line['holders'][ $slot - 1 ] ) || $line['holders'][ $slot - 1 ] !== $ticket['holder_name'] ) {
			return false;
		}
		if ( 'match' === $line['ticket_type'] ) {
			return (int) ( $ticket['match_id'] ?? 0 ) === $line['match_id'] && null === ( $ticket['season_year'] ?? null ) && null === ( $ticket['valid_until'] ?? null );
		}
		return null === ( $ticket['match_id'] ?? null ) && (int) $ticket['season_year'] === $line['season_year'] && $ticket['valid_until'] === $line['valid_until'];
	}

	/** Shared display and download policy: fail closed on ambiguous refund state. */
	public static function status_for( array $ticket, bool $paid, array $refund_plan, bool $snapshot_valid, string $today ): string {
		$state = $ticket['state'];
		$all   = $refund_plan['all'];
		$line  = $refund_plan['lines'][ (int) $ticket['order_item_id'] ] ?? '';
		if ( 'revoked' === $state || 'revoked' === $all || 'revoked' === $line || in_array( (int) $ticket['holder_index'], $refund_plan['slots'][ (int) $ticket['order_item_id'] ] ?? array(), true ) ) {
			return 'revoked';
		}
		if ( 'review' === $state || 'review' === $all || 'review' === $line ) {
			return 'review';
		}
		if ( 'pending' === $state ) {
			return 'pending';
		}
		if ( 'active' !== $state || ! $paid || ! $snapshot_valid || '' !== $all || '' !== $line ) {
			return 'unavailable';
		}
		$type = $ticket['ticket_type'] ?? 'season';
		if ( 'match' === $type ) {
			return (int) ( $ticket['match_id'] ?? 0 ) > 0 && null === ( $ticket['valid_until'] ?? null ) ? 'active' : 'unavailable';
		}
		return 'season' !== $type || ! is_string( $ticket['valid_until'] ) ? 'unavailable' : ( $ticket['valid_until'] < $today ? 'expired' : 'active' );
	}

	/** Shared lifecycle and item-snapshot policy for authenticated downloads and trusted delivery jobs. */
	public static function status_for_order( array $ticket, WC_Order $order, array $plan, ?string $date = null ): string {
		$item     = $order->get_item( (int) $ticket['order_item_id'] );
		$snapshot = $item instanceof WC_Order_Item_Product && (int) $item->get_order_id() === (int) $order->get_id() ?
			$item->get_meta( BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META, true, 'edit' ) : null;
		$paid     = $order->is_paid() && $order->has_status( array( 'processing', 'completed' ) ) && null !== $order->get_date_paid();
		$valid    = is_array( $snapshot ) && is_int( $snapshot['quantity'] ?? null ) && (string) $snapshot['quantity'] === (string) $item->get_quantity() && self::snapshot_matches( $ticket, $snapshot );
		return self::status_for( $ticket, $paid, $plan, $valid, $date ?? current_datetime()->format( 'Y-m-d' ) );
	}

	private static function authorized_ticket( int $id ): ?array {
		if ( $id <= 0 || ! self::available() ) {
			return null;
		}
		$ticket = self::ticket( $id );
		$order  = null !== $ticket ? wc_get_order( (int) $ticket['order_id'] ) : false;
		if ( ! self::owned( $order ) || 'active' !== self::status_for_order( $ticket, $order, BIL_WP_Paid_Season_Orders::order_refund_plan( $order ) ) ) {
			return null;
		}
		return $ticket;
	}

	private static function denied(): WP_Error {
		return new WP_Error( 'bil_ticket_access_denied', __( 'Billetten er ikke tilgjengelig for nedlasting.', 'bjornevatn-il' ) );
	}

	/**
	 * Internal customer eligibility check for a specific holder slot. Not a refund
	 * endpoint: the future executor must repeat this under the payment/order lock,
	 * check admissions and coordinate authoritative gateway execution.
	 *
	 * @return int|WP_Error Exclusive refund cutoff when still eligible.
	 */
	public static function refund_deadline( int $id ) {
		$error  = new WP_Error( 'bil_ticket_refund_denied', __( 'Dette sesongkortet kan ikke refunderes automatisk.', 'bjornevatn-il' ) );
		$ticket = self::authorized_ticket( $id );
		if ( null === $ticket ) {
			return $error;
		}
		$used = BIL_WP_Admission::has_used( $id );
		if ( false !== $used ) {
			return is_wp_error( $used ) ? $used : $error;
		}
		$order = wc_get_order( (int) $ticket['order_id'] );
		if ( ! self::owned( $order ) || 'active' !== self::status_for_order( $ticket, $order, BIL_WP_Paid_Season_Orders::order_refund_plan( $order ) ) ) {
			return $error;
		}
		$paid = $order->get_date_paid();
		if ( ! $paid || ! is_string( $ticket['valid_until'] ) ) {
			return $error;
		}
		$paid_at  = $paid->getTimestamp();
		$deadline = BIL_WP_Ticket_Sale::purchased_season_refund_deadline( $paid_at, (int) $ticket['season_year'], $ticket['valid_until'] );
		if ( is_wp_error( $deadline ) ) {
			return $deadline;
		}
		$now = time();
		return $now >= $paid_at && $now < $deadline ? $deadline : $error;
	}


	/**
	 * Explicit release barrier. Admission checks exist, but end-to-end schedule/refund concurrency
	 * and gateway acceptance are not verified; enabling account downloads must not enable money movement.
	 */
	public static function refunds_enabled(): bool {
		return false;
	}

	private static function refund_error(): WP_Error {
		return new WP_Error( 'bil_ticket_refund_denied', __( 'Dette sesongkortet kan ikke refunderes automatisk.', 'bjornevatn-il' ) );
	}

	private static function refund_review(): WP_Error {
		return new WP_Error( 'bil_ticket_refund_review', __( 'Refusjonen må kontrolleres av klubben. Ikke forsøk å refundere kortet på nytt.', 'bjornevatn-il' ) );
	}

	/** Convert an original paid component to the same minor-unit basis as refund validation. */
	private static function paid_minor( $amount ): ?int {
		if ( ! is_numeric( $amount ) || (float) $amount < 0 ) {
			return null;
		}
		$minor = round( wc_add_number_precision( (float) $amount ) );
		return is_finite( $minor ) && $minor >= 0 && $minor < PHP_INT_MAX ? (int) $minor : null;
	}

	/** Quote the original paid slot, never the current product price or a client amount. */
	private static function refund_quote( array $ticket, WC_Order $order ) {
		if ( ! self::owned( $order ) || (int) $ticket['order_id'] !== (int) $order->get_id() ||
			$order->meta_exists( self::REFUND_PENDING ) || 'active' !== self::status_for_order( $ticket, $order, BIL_WP_Paid_Season_Orders::order_refund_plan( $order ) ) ) {
			return self::refund_error();
		}
		$deadline = self::refund_deadline( (int) $ticket['id'] );
		if ( is_wp_error( $deadline ) ) {
			return $deadline;
		}
		$gateways = WC_Payment_Gateways::instance()->payment_gateways();
		$gateway  = $gateways[ $order->get_payment_method() ] ?? null;
		if ( ! ( $gateway instanceof WC_Payment_Gateway ) || ! $gateway->supports( 'refunds' ) ) {
			return self::refund_error();
		}
		$item     = $order->get_item( (int) $ticket['order_item_id'] );
		$snapshot = $item instanceof WC_Order_Item_Product ? $item->get_meta( BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META, true, 'edit' ) : null;
		if ( ! is_array( $snapshot ) || ! self::snapshot_matches( $ticket, $snapshot ) ) {
			return self::refund_error();
		}
		$net   = self::paid_minor( $item->get_total() );
		$taxes = array();
		foreach ( $item->get_taxes()['total'] as $rate => $amount ) {
			$minor = self::paid_minor( $amount );
			if ( null === $minor ) {
				return self::refund_error();
			}
			$taxes[ $rate ] = $minor;
		}
		$parts = null === $net ? null : BIL_WP_Ticket_Sale::slot_refund_components( $net, $taxes, $snapshot['quantity'], (int) $ticket['holder_index'] );
		$left  = self::paid_minor( $order->get_remaining_refund_amount() );
		if ( null === $parts || null === $left || $parts['total'] <= 0 || $parts['total'] > $left ) {
			return self::refund_error();
		}
		// A fully refunded Woo order revokes all its cards. Do not trigger that
		// transition if another non-revoked card (e.g. a free card) would be lost.
		if ( $parts['total'] === $left ) {
			global $wpdb;
			$others = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE order_id = %d AND id <> %d AND state <> %s', BIL_WP_Entitlements::table(), $order->get_id(), $ticket['id'], 'revoked' ) );
			if ( '' !== $wpdb->last_error || '0' !== (string) $others ) {
				return self::refund_error();
			}
		}
		$decimal = static fn ( int $minor ): string => wc_format_decimal( wc_remove_number_precision( $minor ), wc_get_price_decimals() );
		return array(
			'amount'   => $decimal( $parts['total'] ),
			'net'      => $decimal( $parts['net'] ),
			'taxes'    => array_map( $decimal, $parts['taxes'] ),
			'deadline' => $deadline,
		);
	}

	/**
	 * Internal execution entry point. The hard release barrier also protects
	 * direct calls independently of hook registration or UI visibility.
	 */
	public static function execute_refund( int $id ) {
		if ( ! self::refunds_enabled() || ! function_exists( 'wc_create_refund' ) ) {
			return self::refund_error();
		}
		$ticket = self::authorized_ticket( $id );
		if ( null === $ticket ) {
			return self::refund_error();
		}
		return BIL_WP_Paid_Season_Orders::with_order_lock(
			(int) $ticket['order_id'],
			static function () use ( $id, $ticket ) {
				$fresh = self::authorized_ticket( $id );
				$order = wc_get_order( (int) $ticket['order_id'] );
				if ( $fresh !== $ticket || ! self::owned( $order ) ) {
					return self::refund_error();
				}
				return self::refund_locked( $fresh, $order );
			}
		);
	}

	/** Caller holds the order lock. Admission/schedule synchronization is a release prerequisite. */
	private static function refund_locked( array $ticket, WC_Order $order ) {
		$quote = self::refund_quote( $ticket, $order );
		if ( is_wp_error( $quote ) ) {
			return $quote;
		}
		$id       = (int) $ticket['id'];
		$order_id = (int) $order->get_id();
		$item_id  = (int) $ticket['order_item_id'];
		$slot     = (int) $ticket['holder_index'];
		$marker   = array(
			'ticket_id' => $id,
			'item_id'   => $item_id,
			'slot'      => $slot,
			'amount'    => $quote['amount'],
		);
		try {
			// Persist before calling the gateway; never retry an uncertain payment outcome automatically.
			$order->update_meta_data( self::REFUND_PENDING, $marker );
			$order->save_meta_data();
			$order->read_meta_data( true );
			if ( $marker !== $order->get_meta( self::REFUND_PENDING, true, 'edit' ) ) {
				return self::refund_review();
			}
			/* translators: %d: internal ticket ID. */
			$order->add_order_note( sprintf( __( 'BIL: Automatisk refusjon startet for kort-ID %d. Kontroller betalingsstatus hvis refusjonen ikke fullføres.', 'bjornevatn-il' ), $id ) );
			if ( ! BIL_WP_Issuance::hold_refund_slot( $id, $order_id, $item_id, $slot ) ) {
				return self::refund_review();
			}
			if ( time() >= $quote['deadline'] ) {
				// The hold persists for reconciliation rather than reopening a card automatically.
				return self::refund_review();
			}
			$allocation = array( $item_id => array( $slot ) );
			$request    = wp_generate_uuid4();
			$annotate   = static function ( $refund, $args ) use ( $request, $allocation, $order_id ) {
				if ( $request !== ( $args['bil_refund_request'] ?? null ) ) {
					return;
				}
				if ( ! ( $refund instanceof WC_Order_Refund ) || (int) $refund->get_parent_id() !== $order_id ) {
					throw new RuntimeException( 'bil_refund_allocation_failed' );
				}
				$refund->update_meta_data( BIL_WP_Ticket_Sale::REFUND_SLOT_META, $allocation );
			};
			add_action( 'woocommerce_create_refund', $annotate, 10, 2 );
			try {
				$refund = wc_create_refund(
					array(
						'order_id'           => $order_id,
						'amount'             => $quote['amount'],
						'reason'             => __( 'Refusjon av sesongkort', 'bjornevatn-il' ),
						'line_items'         => array(
							$item_id => array(
								'qty'          => 1,
								'refund_total' => $quote['net'],
								'refund_tax'   => $quote['taxes'],
							),
						),
						'refund_payment'     => true,
						'restock_items'      => false,
						'bil_refund_request' => $request,
					)
				);
			} finally {
				remove_action( 'woocommerce_create_refund', $annotate, 10 );
			}
			// Reload persisted refund data. Gateway responses are not safely retryable.
			$confirmed = $refund instanceof WC_Order_Refund ? wc_get_order( $refund->get_id() ) : false;
			if ( ! ( $confirmed instanceof WC_Order_Refund ) || (int) $confirmed->get_parent_id() !== $order_id ||
				! $confirmed->get_refunded_payment() || self::paid_minor( $confirmed->get_amount() ) !== self::paid_minor( $quote['amount'] ) || $allocation !== $confirmed->get_meta( BIL_WP_Ticket_Sale::REFUND_SLOT_META, true, 'edit' ) ) {
				return self::refund_review();
			}
			$refunded_items = array_values( $confirmed->get_items( array( 'line_item', 'shipping', 'fee' ) ) );
			$refunded_item  = $refunded_items[0] ?? null;
			if ( 1 !== count( $refunded_items ) || ! ( $refunded_item instanceof WC_Order_Item_Product ) ||
				-1 !== (int) $refunded_item->get_quantity() || $item_id !== (int) $refunded_item->get_meta( '_refunded_item_id', true, 'edit' ) ) {
				return self::refund_review();
			}
			$fresh_order = wc_get_order( $order_id );
			if ( ! ( $fresh_order instanceof WC_Order ) ) {
				return self::refund_review();
			}
			$plan = BIL_WP_Paid_Season_Orders::order_refund_plan( $fresh_order );
			if ( 'revoked' !== $plan['all'] && 'revoked' !== ( $plan['lines'][ $item_id ] ?? '' ) && ! in_array( $slot, $plan['slots'][ $item_id ] ?? array(), true ) ) {
				return self::refund_review();
			}
			$result = BIL_WP_Issuance::invalidate_order( $order_id, $plan['all'], $plan['lines'], $plan['slots'] );
			if ( is_wp_error( $result ) ) {
				return self::refund_review();
			}
			$fresh_order->delete_meta_data( self::REFUND_PENDING );
			$fresh_order->save_meta_data();
			$fresh_order->read_meta_data( true );
			if ( $fresh_order->meta_exists( self::REFUND_PENDING ) ) {
				return self::refund_review();
			}
			return array(
				'refund_id' => $confirmed->get_id(),
				'amount'    => $quote['amount'],
			);
		} catch ( Throwable $exception ) {
			// The pending marker and slot hold intentionally survive unknown outcomes.
			return self::refund_review();
		}
	}

	public static function refund(): void {
		nocache_headers();
		if ( ! self::refunds_enabled() || ! self::available() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html( self::refund_error()->get_error_message() ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict ticket ID validation before object-specific nonce.
		$id = filter_var( wp_unslash( $_POST['ticket_id'] ?? '' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( false === $id ) {
			wp_die( esc_html( self::refund_error()->get_error_message() ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::REFUND . '_' . $id );
		if ( '1' !== ( $_POST['confirm_refund'] ?? '' ) ) {
			wp_die( esc_html__( 'Bekreft at du vil refundere sesongkortet.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
		}
		$result = self::execute_refund( $id );
		if ( is_wp_error( $result ) ) {
			wc_add_notice( $result->get_error_message(), 'error' );
		} else {
			wc_add_notice( __( 'Refusjonen er registrert hos betalingsløsningen, og sesongkortet er ugyldiggjort.', 'bjornevatn-il' ), 'success' );
		}
		wp_safe_redirect( wc_get_account_endpoint_url( self::ENDPOINT ) );
		exit;
	}

	private static function render_refund( array $ticket ): void {
		if ( ! self::refunds_enabled() ) {
			return;
		}
		$order = wc_get_order( (int) $ticket['order_id'] );
		if ( ! self::owned( $order ) ) {
			return;
		}
		$quote = self::refund_quote( $ticket, $order );
		if ( is_wp_error( $quote ) ) {
			return;
		}
		echo '<details class="bil-ticket-refund"><summary>' . esc_html__( 'Refunder sesongkort', 'bjornevatn-il' ) . '</summary>';
		echo '<p>' . esc_html__( 'Du refunderer kun dette kortet. Kortet blir ugyldig, og pengene tilbakeføres til den opprinnelige betalingsmetoden.', 'bjornevatn-il' ) . '</p>';
		echo '<p>' . wp_kses_post( wc_price( $quote['amount'], array( 'currency' => $order->get_currency() ) ) ) . '</p>';
		/* translators: %s: local refund deadline. */
		echo '<p>' . esc_html( sprintf( __( 'Refusjonsfrist: %s', 'bjornevatn-il' ), wp_date( 'd.m.Y H:i', $quote['deadline'] ) ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::REFUND ) . '"><input type="hidden" name="ticket_id" value="' . esc_attr( (string) $ticket['id'] ) . '">';
		wp_nonce_field( self::REFUND . '_' . $ticket['id'], '_wpnonce', false );
		echo '<p><label><input type="checkbox" name="confirm_refund" value="1" required> ' . esc_html__( 'Jeg bekrefter refusjon av dette sesongkortet.', 'bjornevatn-il' ) . '</label></p>';
		echo '<button type="submit" class="woocommerce-button button">' . esc_html__( 'Bekreft refusjon', 'bjornevatn-il' ) . '</button></form></details>';
	}

	/** Never accept a supplied customer ID or a bearer/order key as authorization. */
	public static function prepare_download( int $id ) {
		$ticket = self::authorized_ticket( $id );
		if ( null === $ticket ) {
			return self::denied();
		}
		$number = BIL_WP_Issuance::ticket_number( $ticket );
		if ( null === $number ) {
			return self::denied();
		}
		$pdf = BIL_WP_Ticket_PDF::render_for_entitlement( $id );
		// Recheck ownership, order lifecycle, holder snapshot and ticket state immediately before serving bytes.
		if ( $ticket !== self::authorized_ticket( $id ) ) {
			return self::denied();
		}
		if ( is_wp_error( $pdf ) ) {
			return $pdf;
		}
		return array(
			'number' => $number,
			'pdf'    => $pdf,
		);
	}

	public static function deny_download(): void {
		nocache_headers();
		wp_die( esc_html__( 'Billetten er ikke tilgjengelig for nedlasting.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
	}

	public static function download(): void {
		nocache_headers();
		if ( ! self::available() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			self::deny_download();
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict integer validation precedes the ticket-specific nonce check.
		$id = filter_var( wp_unslash( $_POST['ticket_id'] ?? '' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( false === $id ) {
			self::deny_download();
			return;
		}
		check_admin_referer( self::DOWNLOAD . '_' . $id );
		$result = self::prepare_download( $id );
		if ( is_wp_error( $result ) ) {
			if ( 'bil_ticket_access_denied' === $result->get_error_code() ) {
				self::deny_download();
				return;
			}
			wp_die( esc_html__( 'Sesongkortet kunne ikke genereres. Prøv igjen senere.', 'bjornevatn-il' ), '', array( 'response' => 503 ) );
		}
		if ( headers_sent() || ob_get_length() > 0 ) {
			wp_die( esc_html__( 'Nedlastingen kunne ikke startes.', 'bjornevatn-il' ), '', array( 'response' => 503 ) );
		}
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Content-Type: application/pdf' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="' . $result['number'] . '.pdf"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF response; HTML escaping would corrupt it.
		echo $result['pdf'];
		exit;
	}

	/** Bounded pages of WooCommerce orders, not joins on legacy/HPOS internals. */
	public static function render(): void {
		if ( ! self::available() || ! function_exists( 'wc_get_orders' ) ) {
			echo '<p>' . esc_html__( 'Billetter er ikke tilgjengelige akkurat nå.', 'bjornevatn-il' ) . '</p>';
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only pagination, validated as a bounded integer below.
		$raw_page = wp_unslash( $_GET['bil_ticket_page'] ?? '1' );
		$page     = filter_var(
			$raw_page,
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => 1,
					'max_range' => 1000,
				),
			)
		);
		$page     = false === $page ? 1 : $page;
		$orders   = wc_get_orders(
			array(
				'customer_id' => get_current_user_id(),
				'type'        => 'shop_order',
				'limit'       => 20,
				'paged'       => $page,
				'paginate'    => true,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
		$entries  = array();
		global $wpdb;
		foreach ( $orders->orders as $order ) {
			if ( ! self::owned( $order ) ) {
				continue;
			}
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, order_id, order_item_id, holder_index, holder_name, ticket_type, match_id, season_year, valid_until, state FROM %i WHERE order_id = %d ORDER BY id DESC LIMIT %d', BIL_WP_Entitlements::table(), $order->get_id(), BIL_WP_Ticket_Sale::MAX_HOLDERS ), ARRAY_A );
			if ( ! $rows ) {
				continue;
			}
			$plan = BIL_WP_Paid_Season_Orders::order_refund_plan( $order );
			foreach ( $rows as $ticket ) {
				$number = BIL_WP_Issuance::ticket_number( $ticket );
				if ( null !== $number ) {
					$entries[] = array(
						'ticket' => $ticket,
						'number' => $number,
						'status' => self::status_for_order( $ticket, $order, $plan ),
					);
				}
			}
		}
		echo '<h2>' . esc_html__( 'Mine billetter', 'bjornevatn-il' ) . '</h2>';
		if ( ! $entries ) {
			echo '<div class="bil-account-empty"><p>' . esc_html( 1 === $page && (int) $orders->max_num_pages <= 1 ? __( 'Du har ingen billetter eller sesongkort ennå.', 'bjornevatn-il' ) : __( 'Du har ingen billetter blant disse kjøpene.', 'bjornevatn-il' ) ) . '</p>';
			echo '<a class="button bil-account-buy" href="' . esc_url( home_url( '/billetter/' ) ) . '">' . esc_html__( 'Kjøp billetter', 'bjornevatn-il' ) . '</a></div>';
		} else {
			self::render_entries( $entries );
		}
		$url = wc_get_account_endpoint_url( 'dashboard' );
		if ( $page > 1 ) {
			echo '<p><a href="' . esc_url( add_query_arg( 'bil_ticket_page', $page - 1, $url ) ) . '">' . esc_html__( 'Nyere kjøp', 'bjornevatn-il' ) . '</a></p>';
		}
		if ( $page < (int) $orders->max_num_pages && $page < 1000 ) {
			echo '<p><a href="' . esc_url( add_query_arg( 'bil_ticket_page', $page + 1, $url ) ) . '">' . esc_html__( 'Eldre kjøp', 'bjornevatn-il' ) . '</a></p>';
		}
	}

	private static function render_entries( array $entries ): void {
		$labels = array(
			'active'      => __( 'Aktiv', 'bjornevatn-il' ),
			'expired'     => __( 'Utløpt', 'bjornevatn-il' ),
			'revoked'     => __( 'Ugyldiggjort', 'bjornevatn-il' ),
			'review'      => __( 'Til kontroll', 'bjornevatn-il' ),
			'pending'     => __( 'Venter på utstedelse', 'bjornevatn-il' ),
			'unavailable' => __( 'Ikke tilgjengelig', 'bjornevatn-il' ),
		);
		foreach ( $entries as $entry ) {
			$ticket = $entry['ticket'];
			$source = 'match' === $ticket['ticket_type'] ? BIL_WP_Match_Sales::source( (int) $ticket['match_id'] ) : null;
			/* translators: %d: season year. */
			$title = 'match' === $ticket['ticket_type'] ? ( null === $source ? __( 'Kampbillett', 'bjornevatn-il' ) : $source['home'] . ' – ' . $source['away'] ) : sprintf( __( 'Sesongkort %d', 'bjornevatn-il' ), (int) $ticket['season_year'] );
			echo '<article class="bil-account-ticket"><h3>' . esc_html( $title ) . '</h3>';
			if ( null !== $source ) {
				echo '<p>' . esc_html( wp_date( 'd.m.Y H:i', $source['start'] ) . ( '' !== $source['venue'] ? ' · ' . $source['venue'] : '' ) ) . '</p>';
			}
			echo '<div class="bil-account-ticket__meta"><p><span class="bil-account-ticket__holder">' . esc_html( $ticket['holder_name'] ) . '</span><span class="bil-account-ticket__number">' . esc_html( $entry['number'] ) . '</span></p>';
			echo '<span class="bil-account-ticket__status bil-account-ticket__status--' . esc_attr( $entry['status'] ) . '">' . esc_html( $labels[ $entry['status'] ] ) . '</span></div>';
			if ( 'active' === $entry['status'] ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				echo '<input type="hidden" name="action" value="' . esc_attr( self::DOWNLOAD ) . '">';
				echo '<input type="hidden" name="ticket_id" value="' . esc_attr( (string) $ticket['id'] ) . '">';
				wp_nonce_field( self::DOWNLOAD . '_' . $ticket['id'], '_wpnonce', false );
				echo '<button type="submit" class="woocommerce-button button">' . esc_html__( 'Last ned billett (PDF)', 'bjornevatn-il' ) . '</button></form>';
				if ( 'season' === $ticket['ticket_type'] ) {
					self::render_refund( $ticket );
				}
			}
			echo '</article>';
		}
	}
}
