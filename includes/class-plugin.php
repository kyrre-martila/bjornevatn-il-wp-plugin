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
		register_activation_hook( BIL_WP_FILE, array( BIL_WP_Installer::class, 'activate' ) );
		add_action( 'plugins_loaded', array( self::class, 'boot' ) );
	}

	public static function boot(): void {
		// Only implemented modules may register hooks. No automatic discovery.
		BIL_WP_Admin::register();
	}

	public static function modules(): array {
		return array(
			'core'           => true,
			'administration' => true,
			'teams'          => false,
			'matches'        => false,
			'sponsors'       => false,
			'public-data'    => false,
			'ticketing'      => false,
			'woocommerce'    => false,
			'admission'      => false,
			'rental'         => false,
		);
	}
}
