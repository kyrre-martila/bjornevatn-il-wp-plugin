<?php
/** Explicit foundation module registration. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Plugin {
	public static function register(): void {
		require_once __DIR__ . '/core/class-capabilities.php';
		require_once __DIR__ . '/core/class-abilities.php';
		require_once __DIR__ . '/core/class-installer.php';
		require_once __DIR__ . '/core/class-seasons.php';
		require_once __DIR__ . '/core/class-entitlements.php';
		require_once __DIR__ . '/core/class-issuance.php';
		require_once __DIR__ . '/core/class-ticket-sale.php';
		require_once __DIR__ . '/core/class-season-checkout.php';
		require_once __DIR__ . '/core/class-paid-season-orders.php';
		require_once __DIR__ . '/core/class-ticket-pdf.php';
		require_once __DIR__ . '/core/class-ticket-account.php';
		require_once __DIR__ . '/core/class-ticket-email.php';
		require_once __DIR__ . '/core/class-order-documents.php';
		require_once __DIR__ . '/admin/class-admin.php';
		require_once __DIR__ . '/admin/class-ordering.php';
		require_once __DIR__ . '/core/class-football.php';
		require_once __DIR__ . '/core/class-match-sales.php';
		require_once __DIR__ . '/core/class-scanner-access.php';
		require_once __DIR__ . '/core/class-admission.php';
		require_once __DIR__ . '/core/class-scanner-page.php';
		require_once __DIR__ . '/core/class-sponsors.php';
		require_once __DIR__ . '/core/class-positions.php';
		require_once __DIR__ . '/core/class-rental.php';
		register_activation_hook( BIL_WP_FILE, array( BIL_WP_Installer::class, 'activate' ) );
		add_action( 'plugins_loaded', array( self::class, 'boot' ) );
	}

	public static function boot(): void {
		// Only implemented modules may register hooks. No automatic discovery.
		BIL_WP_Admin::register();
		add_action( 'wp_abilities_api_categories_init', array( BIL_WP_Abilities::class, 'category' ) );
		add_action( 'wp_abilities_api_init', array( BIL_WP_Abilities::class, 'register' ) );
		if ( class_exists( 'WooCommerce' ) ) {
			BIL_WP_Season_Checkout::register();
			BIL_WP_Paid_Season_Orders::register();
			BIL_WP_Ticket_Account::register();
			add_filter( 'woocommerce_get_query_vars', array( BIL_WP_Rental::class, 'account_query_vars' ) );
			BIL_WP_Ticket_Email::register();
			BIL_WP_Order_Documents::register();
			BIL_WP_Scanner_Page::register();
		}
		add_filter( 'etch/dynamic_data/user', array( self::class, 'etch_user_contact' ), 10, 2 );
		add_filter( 'etch/dynamic_data/term', array( self::class, 'etch_position_data' ), 10, 3 );
		add_filter( 'woocommerce_get_breadcrumb', array( self::class, 'shop_breadcrumb' ) );
		add_action(
			'init',
			static function () {
				if ( BIL_WP_Installer::ready() ) {
					BIL_WP_Football::register();
					BIL_WP_Match_Sales::register();
					BIL_WP_Scanner_Access::register_admin();
					BIL_WP_Sponsors::register();
					BIL_WP_Positions::register();
					BIL_WP_Rental::register();
				}
			}
		);
	}

	/** Expose only opted-in contact details to Etch templates. */
	public static function etch_user_contact( array $data, int $user_id ): array {
		$public      = '1' === (string) get_user_meta( $user_id, 'bil_public_contact', true );
		$user        = $public ? get_userdata( $user_id ) : false;
		$data['bil'] = array(
			'publicContact' => $public && false !== $user,
			'phone'         => $user ? (string) get_user_meta( $user_id, 'bil_phone', true ) : '',
			'email'         => $user ? sanitize_email( (string) get_user_meta( $user_id, 'bil_contact_email', true ) ) : '',
		);
		return $data;
	}

	/** Project assigned club position holders without exposing WordPress account details. */
	public static function etch_position_data( array $data, int $term_id, string $taxonomy ): array {
		if ( BIL_WP_Positions::TAXONOMY !== $taxonomy ) {
			return $data;
		}
		$data['bil'] = array( 'people' => array() );
		$term        = get_term( $term_id, $taxonomy );
		if ( ! $term instanceof WP_Term || ! $term->parent ) {
			return $data;
		}

		$ids = get_objects_in_term( $term_id, $taxonomy );
		if ( is_wp_error( $ids ) || ! $ids ) {
			return $data;
		}
		$users = get_users(
			array(
				'include' => array_map( 'intval', $ids ),
				'number'  => 100,
				'orderby' => 'display_name',
				'order'   => 'ASC',
				'fields'  => array( 'ID', 'display_name' ),
			)
		);
		foreach ( $users as $user ) {
			$contact = self::etch_user_contact( array(), (int) $user->ID )['bil'];
			$email   = $contact['email'];
			// Placeholder account/contact addresses must never appear in the directory.
			if ( str_ends_with( strtolower( $email ), '.invalid' ) ) {
				$email = '';
			}
			$data['bil']['people'][] = array(
				'displayName' => sanitize_text_field( $user->display_name ),
				'phone'       => sanitize_text_field( $contact['phone'] ),
				'email'       => $email,
			);
		}
		return $data;
	}

	/** Include the shop in native product and category breadcrumbs. */
	public static function shop_breadcrumb( array $crumbs ): array {
		if ( ! function_exists( 'is_product' ) || ! function_exists( 'is_product_category' ) || ! function_exists( 'wc_get_page_id' ) || ( ! is_product() && ! is_product_category() ) ) {
			return $crumbs;
		}

		$shop_id = wc_get_page_id( 'shop' );
		if ( $shop_id <= 0 ) {
			return $crumbs;
		}

		$url = get_permalink( $shop_id );
		if ( ! $url ) {
			return $crumbs;
		}

		foreach ( $crumbs as $crumb ) {
			if ( isset( $crumb[1] ) && untrailingslashit( $crumb[1] ) === untrailingslashit( $url ) ) {
				return $crumbs;
			}
		}

		$offset = ! empty( $crumbs[0][1] ) && untrailingslashit( $crumbs[0][1] ) === untrailingslashit( home_url( '/' ) ) ? 1 : 0;
		array_splice( $crumbs, $offset, 0, array( array( get_the_title( $shop_id ), $url ) ) );
		return $crumbs;
	}

	public static function modules(): array {
		return array(
			'core'           => true,
			'administration' => true,
			'teams'          => true,
			'matches'        => true,
			'sponsors'       => true,
			'positions'      => true,
			'public-data'    => false,
			'ticketing'      => class_exists( 'WooCommerce' ),
			'woocommerce'    => class_exists( 'WooCommerce' ),
			'admission'      => BIL_WP_Scanner_Page::enabled(),
			'rental'         => true,
		);
	}
}
