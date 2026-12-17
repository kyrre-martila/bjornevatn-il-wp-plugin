<?php
/** Norwegian foundation administration, with authorization on every entry point. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Admin {
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_bil_save_settings', array( self::class, 'save' ) );

		add_action( 'admin_post_bil_install', array( self::class, 'install' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/** Recovery before migration 2 must be reachable by the original plugin activator. */
	public static function capability(): string {
		if ( (int) get_option( 'bil_schema_version', 0 ) < 2 && current_user_can( 'activate_plugins' ) ) {
			return 'activate_plugins';
		}
		return 'bil_manage_settings';
	}

	public static function authorize(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bjornevatn-il' ), '', array( 'response' => 403 ) );
		}
	}

	public static function menu(): void {
		add_menu_page( 'Bjørnevatn IL', 'Bjørnevatn IL', self::capability(), 'bil', array( self::class, 'settings' ), 'dashicons-groups' );

		add_submenu_page( 'bil', __( 'Innstillinger', 'bjornevatn-il' ), __( 'Innstillinger', 'bjornevatn-il' ), self::capability(), 'bil', array( self::class, 'settings' ) );

		add_submenu_page( 'bil', __( 'Diagnostikk', 'bjornevatn-il' ), __( 'Diagnostikk', 'bjornevatn-il' ), self::capability(), 'bil-diagnostics', array( self::class, 'diagnostics' ) );
	}

	public static function notice(): void {
		if ( current_user_can( self::capability() ) && ! BIL_WP_Installer::ready() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Bjørnevatn IL: Installasjonen må fullføres. Se Diagnostikk. Skriving er sperret.', 'bjornevatn-il' ) . '</p></div>';
		}
	}


	public static function settings(): void {
		self::authorize();
		$settings = get_option( 'bil_settings', array() );
		echo '<div class="wrap"><h1>' . esc_html__( 'Innstillinger', 'bjornevatn-il' ) . '</h1>';
		if ( BIL_WP_Installer::ready() ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bil_save_settings">';
			wp_nonce_field( 'bil_save_settings' );
			echo '<p><label for="bil-club-name">' . esc_html__( 'Klubbnavn', 'bjornevatn-il' ) . '</label> <input id="bil-club-name" name="club_name" maxlength="120" required value="' . esc_attr( $settings['club_name'] ?? '' ) . '"></p>';
			self::season_fields();
			echo '<h2>' . esc_html__( 'Kampbilletter', 'bjornevatn-il' ) . '</h2>';
			echo '<p><label for="bil-match-sale-days" style="display:block">' . esc_html__( 'Antall dager før kamp billettsalget åpner', 'bjornevatn-il' ) . '</label> <input id="bil-match-sale-days" name="match_sale_days" type="number" min="0" max="365" step="1" required value="' . esc_attr( (string) BIL_WP_Match_Sales::default_days() ) . '"></p>';
			echo '<p class="description">' . esc_html__( 'Standard er fem kalenderdager. Salget åpner ved midnatt og stenger ved kampstart. Verdien 0 åpner på kampdagen. Kan overstyres på hver billettkamp.', 'bjornevatn-il' ) . '</p>';
			submit_button( __( 'Lagre innstillinger', 'bjornevatn-il' ) );
			echo '</form>';
		} else {
			echo '<p>' . esc_html__( 'Fullfør installasjonen under Diagnostikk først.', 'bjornevatn-il' ) . '</p>';
		}
		echo '</div>';
	}


	public static function save(): void {
		self::authorize();
		self::require_post();
		check_admin_referer( 'bil_save_settings' );
		$name = isset( $_POST['club_name'] ) && is_string( $_POST['club_name'] ) ? sanitize_text_field( wp_unslash( $_POST['club_name'] ) ) : '';
		if ( '' === $name || strlen( $name ) > 120 ) {
			wp_die( esc_html__( 'Klubbnavnet må være mellom 1 og 120 byte.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact integer validation in normalize_days.
		$days = BIL_WP_Match_Sales::normalize_days( wp_unslash( $_POST['match_sale_days'] ?? '' ) );
		if ( null === $days ) {
			wp_die( esc_html__( 'Velg et heltall mellom 0 og 365 dager.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
		}
		$settings = array(
			'club_name'       => $name,
			'match_sale_days' => $days,
		);
		foreach ( array( 'season_sale_end', 'next_season_sale_start' ) as $key ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact date validation.
			$value = BIL_WP_Seasons::normalize( wp_unslash( $_POST[ $key ] ?? null ) );
			if ( null === $value ) {
				wp_die( esc_html__( 'Kontroller salgsdatoene.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
			}
			$settings[ $key ] = $value;
		}
		if ( isset( $_POST['season_product_id'] ) ) {
			$raw_id = is_string( $_POST['season_product_id'] ) ? sanitize_text_field( wp_unslash( $_POST['season_product_id'] ) ) : '';
			$id     = filter_var( $raw_id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
			if ( false === $id || ( $id > 0 && ! BIL_WP_Ticket_Sale::is_season_product_candidate( $id ) ) ) {
				wp_die( esc_html__( 'Velg et gyldig enkelt WooCommerce-produkt.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
			}
			$settings['season_product_id'] = $id;
		}
		self::finish( BIL_WP_Installer::save_settings( $settings ), 'bil' );
	}

	private static function require_post(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Bruk skjemaet for denne handlingen.', 'bjornevatn-il' ), '', array( 'response' => 405 ) );
		}
	}

	private static function finish( $result, string $page ): void {
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 503 ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . $page ) );
		exit;
	}
}
