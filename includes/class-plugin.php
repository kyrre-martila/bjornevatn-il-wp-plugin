<?php
/** Explicit foundation module registration. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Plugin {
	public static function register(): void {
		require_once __DIR__ . '/core/class-capabilities.php';
		require_once __DIR__ . '/core/class-installer.php';
		require_once __DIR__ . '/admin/class-admin.php';
		require_once __DIR__ . '/admin/class-ordering.php';
		require_once __DIR__ . '/core/class-football.php';
		require_once __DIR__ . '/core/class-sponsors.php';
		require_once __DIR__ . '/core/class-positions.php';
		register_activation_hook( BIL_WP_FILE, array( BIL_WP_Installer::class, 'activate' ) );
		add_action( 'plugins_loaded', array( self::class, 'boot' ) );
	}

	public static function boot(): void {
		// Only implemented modules may register hooks. No automatic discovery.
		BIL_WP_Admin::register();
		add_action(
			'init',
			static function () {
				if ( BIL_WP_Installer::ready() ) {
					BIL_WP_Football::register();
					BIL_WP_Sponsors::register();
					BIL_WP_Positions::register();
				}
			}
		);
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
			'ticketing'      => false,
			'woocommerce'    => false,
			'admission'      => false,
			'rental'         => false,
		);
	}
}
