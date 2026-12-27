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
		echo '<div class="wrap"><h1>' . esc_html__( 'Innstillinger', 'bjornevatn-il' ) . '</h1>';
		if ( BIL_WP_Installer::ready() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation.
			$tab  = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) && 'rental' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ? 'rental' : 'general';
			$tabs = array(
				'general' => __( 'Generelt', 'bjornevatn-il' ),
				'rental'  => __( 'Utleie', 'bjornevatn-il' ),
			);
			echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Innstillinger', 'bjornevatn-il' ) . '">';
			foreach ( $tabs as $key => $label ) {
				$active = $key === $tab;
				echo '<a class="nav-tab' . ( $active ? ' nav-tab-active' : '' ) . '" href="' . esc_url( add_query_arg( 'tab', $key, admin_url( 'admin.php?page=bil' ) ) ) . '"' . ( $active ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
			}
			echo '</nav>';
			if ( 'rental' === $tab ) {
				BIL_WP_Rental::render_settings();
				echo '</div>';
				return;
			}
			$settings = get_option( 'bil_settings', array() );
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


	private static function season_fields(): void {
		$settings = get_option( 'bil_settings', array() );
		echo '<h2>' . esc_html__( 'Sesongkort', 'bjornevatn-il' ) . '</h2>';
		self::season_product_field( false );
		self::season_product_field( true );
		$fields = array(
			'season_sale_end'        => __( 'Siste salgsdato for årets sesongkort', 'bjornevatn-il' ),
			'next_season_sale_start' => __( 'Salgsstart for neste års sesongkort', 'bjornevatn-il' ),
		);
		foreach ( $fields as $key => $label ) {
			echo '<p><label for="' . esc_attr( $key ) . '" style="display:block">' . esc_html( $label ) . '</label>';
			echo '<input class="regular-text" style="width:100%;max-width:18rem" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" type="date" value="' . esc_attr( $settings[ $key ] ?? '' ) . '"></p>';
		}
		echo '<p class="description">' . esc_html__( 'Dag og måned gjentas hvert år. Tomt felt deaktiverer den aktuelle salgsperioden.', 'bjornevatn-il' ) . '</p>';
		$active = BIL_WP_Seasons::available_years();
		echo '<p><strong>' . esc_html__( 'Sesonger innenfor salgsperioden:', 'bjornevatn-il' ) . '</strong> ' . esc_html( $active ? implode( ', ', $active ) : __( 'Ingen – nye sesongkort kommer snart!', 'bjornevatn-il' ) ) . '</p>';
	}

	private static function season_product_field( bool $is_match ): void {
		if ( ! function_exists( 'wc_get_products' ) ) {
			echo '<p>' . esc_html__( 'Installer WooCommerce for å velge sesongkortprodukt.', 'bjornevatn-il' ) . '</p>';
			return;
		}
		$current  = $is_match ? BIL_WP_Ticket_Sale::match_product_id() : BIL_WP_Ticket_Sale::season_product_id();
		$field    = $is_match ? 'match_product_id' : 'season_product_id';
		$label    = $is_match ? __( 'Kampbillettprodukt', 'bjornevatn-il' ) : __( 'Sesongkortprodukt', 'bjornevatn-il' );
		$products = wc_get_products(
			array(
				'type'    => 'simple',
				'status'  => array( 'publish', 'draft', 'private', 'pending' ),
				'limit'   => 100,
				'orderby' => 'name',
				'order'   => 'ASC',
			)
		);
		$options  = array();
		foreach ( $products as $product ) {
			$options[ $product->get_id() ] = $product->get_name();
		}
		if ( $current && ! isset( $options[ $current ] ) ) {
			$product             = wc_get_product( $current );
			$options[ $current ] = $product instanceof WC_Product ? $product->get_name() : __( 'Tidligere valgt produkt er ikke tilgjengelig', 'bjornevatn-il' );
		}
		echo '<p><label for="' . esc_attr( $field ) . '" style="display:block">' . esc_html( $label ) . '</label> <select id="' . esc_attr( $field ) . '" name="' . esc_attr( $field ) . '" style="width:100%;max-width:28rem">';
		echo '<option value="0">' . esc_html__( 'Ikke valgt', 'bjornevatn-il' ) . '</option>';
		foreach ( $options as $id => $name ) {
			echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( $current, $id, false ) . '>' . esc_html( $name . ' (#' . $id . ')' ) . '</option>';
		}
		echo '</select></p><p class="description">' . esc_html__( 'Velg det eksisterende WooCommerce-produktet. Ingen produktdata eller priser endres her.', 'bjornevatn-il' ) . '</p>';
	}

	public static function diagnostics(): void {
		self::authorize();
		global $wpdb;
		echo '<div class="wrap"><h1>' . esc_html__( 'Diagnostikk', 'bjornevatn-il' ) . '</h1><dl>';
		$rows = array(
			__( 'Pluginversjon', 'bjornevatn-il' ) => BIL_WP_VERSION,
			__( 'Skjemaversjon', 'bjornevatn-il' ) => (string) get_option( 'bil_schema_version', 0 ) . ' / ' . BIL_WP_Installer::SCHEMA_VERSION,
			__( 'Installasjon', 'bjornevatn-il' )  => BIL_WP_Installer::ready() ? __( 'Klar', 'bjornevatn-il' ) : __( 'Krever tiltak', 'bjornevatn-il' ),
			'PHP'                                  => PHP_VERSION,
			__( 'Database', 'bjornevatn-il' )      => $wpdb->db_server_info(),
			'WordPress'                            => get_bloginfo( 'version' ),
			'WooCommerce'                          => class_exists( 'WooCommerce' ) ? __( 'Installert; sesongkortintegrasjon aktiv', 'bjornevatn-il' ) : __( 'Ikke installert; ikke påkrevd', 'bjornevatn-il' ),
		);
		foreach ( $rows as $label => $value ) {
			echo '<dt><strong>' . esc_html( $label ) . '</strong></dt><dd>' . esc_html( $value ) . '</dd>';
		}
		foreach ( BIL_WP_Installer::prerequisites() as $label => $ok ) {
			echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $ok ? __( 'Oppfylt', 'bjornevatn-il' ) : __( 'Ikke oppfylt', 'bjornevatn-il' ) ) . '</dd>';
		}
		echo '</dl><h2>' . esc_html__( 'Moduler', 'bjornevatn-il' ) . '</h2><ul>';
		$labels = array(
			'core'           => __( 'Kjerne', 'bjornevatn-il' ),
			'administration' => __( 'Administrasjon', 'bjornevatn-il' ),
			'teams'          => __( 'Lag', 'bjornevatn-il' ),
			'matches'        => __( 'Kamper', 'bjornevatn-il' ),
			'sponsors'       => __( 'Sponsorer', 'bjornevatn-il' ),
			'positions'      => __( 'Verv', 'bjornevatn-il' ),
			'public-data'    => __( 'Nettsidedata', 'bjornevatn-il' ),
			'ticketing'      => __( 'Billetter', 'bjornevatn-il' ),
			'woocommerce'    => __( 'WooCommerce-integrasjon', 'bjornevatn-il' ),
			'admission'      => __( 'Adgangskontroll', 'bjornevatn-il' ),
			'rental'         => __( 'Utleie', 'bjornevatn-il' ),
		);
		foreach ( BIL_WP_Plugin::modules() as $module => $enabled ) {
			echo '<li>' . esc_html( $labels[ $module ] ) . ': ' . esc_html( $enabled ? __( 'Aktiv', 'bjornevatn-il' ) : __( 'Ikke implementert – deaktivert', 'bjornevatn-il' ) ) . '</li>';
		}
		echo '</ul>';
		if ( ! BIL_WP_Installer::ready() ) {
			echo '<p>' . esc_html__( 'Kontroller runtimekrav og databasetilgang. Gjenforsøk er trygt; fullførte steg kjøres ikke på nytt.', 'bjornevatn-il' ) . '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bil_install">';
			wp_nonce_field( 'bil_install' );
			submit_button( __( 'Fullfør installasjon / prøv igjen', 'bjornevatn-il' ) );
			echo '</form>';
		}
		echo '</div>';
	}

	public static function install(): void {
		self::authorize();
		self::require_post();
		check_admin_referer( 'bil_install' );
		self::finish( BIL_WP_Installer::install(), 'bil-diagnostics' );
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
		foreach ( array( 'season_product_id', 'match_product_id' ) as $field ) {
			if ( ! isset( $_POST[ $field ] ) ) {
				continue;
			}
			$raw_id = is_string( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
			$id     = filter_var( $raw_id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
			if ( false === $id || ( $id > 0 && ! BIL_WP_Ticket_Sale::is_season_product_candidate( $id ) ) ) {
				wp_die( esc_html__( 'Velg et gyldig enkelt WooCommerce-produkt.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
			}
			$settings[ $field ] = $id;
		}
		$season_id = $settings['season_product_id'] ?? BIL_WP_Ticket_Sale::season_product_id();
		$match_id  = $settings['match_product_id'] ?? BIL_WP_Ticket_Sale::match_product_id();
		if ( $match_id > 0 && $match_id === $season_id ) {
			wp_die( esc_html__( 'Velg forskjellige produkter for sesongkort og kampbilletter.', 'bjornevatn-il' ), '', array( 'response' => 400 ) );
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
