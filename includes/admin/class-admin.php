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
