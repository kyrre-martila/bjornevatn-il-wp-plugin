<?php
/** Ordered, idempotent foundation migrations. No legacy import. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Installer {
	public const SCHEMA_VERSION  = 7;
	private static bool $running = false;

	public static function lock_name(): string {
		global $wpdb;
		return 'bil_install_' . md5( DB_NAME . ':' . $wpdb->prefix );
	}

	public static function prerequisites(): array {
		global $wpdb, $wp_version;
		$database = $wpdb->db_version();
		$is_maria = str_contains( $wpdb->db_server_info(), 'MariaDB' );
		return array(
			'PHP ≥ 8.3'                              => version_compare( PHP_VERSION, '8.3', '>=' ),
			'WordPress ≥ 7.0'                        => version_compare( $wp_version, '7.0', '>=' ),
			'MySQL ≥ 8.4 / MariaDB ≥ 10.11'          => version_compare( $database, $is_maria ? '10.11' : '8.4', '>=' ),
			__( 'Enkelt nettsted', 'bjornevatn-il' ) => ! is_multisite(),
		);
	}

	public static function ready(): bool {
		return in_array( get_option( 'bil_schema_version', 0 ), array( self::SCHEMA_VERSION, (string) self::SCHEMA_VERSION ), true )
			&& ! get_option( 'bil_migration_error', false )
			&& ! in_array( false, self::prerequisites(), true );
	}

	public static function activate( bool $network_wide = false ): void {
		if ( $network_wide || is_multisite() ) {
			wp_die( esc_html__( 'Nettverksaktivering støttes ikke.', 'bjornevatn-il' ) );
		}
		// Keep administration available on failure so an authorized user can retry.
		if ( true === self::install() ) {
			delete_option( 'rewrite_rules' );
		}
	}

	/** Connection-owned advisory lock: released on process/connection death, no stale lease stealing. */
	public static function locked( callable $operation ) {
		global $wpdb;
		if ( self::$running || '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', self::lock_name() ) ) ) {
			return new WP_Error( 'bil_install_busy', __( 'Installasjonen er opptatt. Prøv igjen.', 'bjornevatn-il' ) );
		}
		self::$running = true;
		try {
			// A competing request may have cached options before waiting for the lock.
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			foreach ( array( 'bil_schema_version', 'bil_migration_error', 'bil_settings', 'bil_ticket_credential_key', 'bil_scan_attempts' ) as $option ) {
				wp_cache_delete( $option, 'options' );
			}
			return $operation();
		} finally {
			self::$running = false;
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) );
		}
	}

	public static function install() {
		return self::locked(
			static function () {
				try {
					if ( in_array( false, self::prerequisites(), true ) ) {
						throw new RuntimeException( 'prerequisites_failed' );
					}
					$stored_version = get_option( 'bil_schema_version', 0 );
					if ( ( ! is_int( $stored_version ) && ! is_string( $stored_version ) ) || false === filter_var( $stored_version, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) ) ) {
						throw new RuntimeException( 'unsupported_schema' );
					}
					$version = (int) $stored_version;
					if ( $version > self::SCHEMA_VERSION || $version < 0 ) {
						throw new RuntimeException( 'unsupported_schema' );
					}
					$migrations = array(
						1 => static function () {
							add_option( 'bil_settings', array( 'club_name' => 'Bjørnevatn IL' ), '', false );
							if ( ! is_array( get_option( 'bil_settings' ) ) ) {
								throw new RuntimeException( 'settings_install_failed' );
							}
						},
						2 => array( BIL_WP_Capabilities::class, 'install' ),
						3 => static function () {
							BIL_WP_Sponsors::install_defaults();
							BIL_WP_Positions::install_defaults();
						},
						4 => array( BIL_WP_Football::class, 'migrate_fotball_links' ),
						5 => array( BIL_WP_Entitlements::class, 'install' ),
						6 => array( BIL_WP_Issuance::class, 'install_key' ),
						7 => array( BIL_WP_Admission::class, 'install' ),
					);
					foreach ( $migrations as $target => $migration ) {
						if ( $target <= $version ) {
							continue;
						}
						$migration();
						update_option( 'bil_schema_version', $target, false );
						if ( $target !== (int) get_option( 'bil_schema_version' ) ) {
							throw new RuntimeException( 'schema_checkpoint_failed' );
						}
					}
					delete_option( 'bil_migration_error' );
					if ( get_option( 'bil_migration_error', false ) ) {
						throw new RuntimeException( 'failure_marker_not_cleared' );
					}
					return true;
				} catch ( Throwable $error ) {
					// Persist a fixed, non-sensitive code; never exception messages or SQL.
					update_option( 'bil_migration_error', 'migration_failed', false );
					return new WP_Error( 'bil_migration_failed', __( 'Installasjonen feilet. Kontroller kravene og prøv igjen.', 'bjornevatn-il' ) );
				}
			}
		);
	}

	/** All implemented settings mutations share the installer lock and schema gate. */
	public static function save_settings( array $settings ) {
		return self::locked(
			static function () use ( $settings ) {
				if ( ! self::ready() ) {
					return new WP_Error( 'bil_schema_unavailable', __( 'Skriving er sperret til installasjonen er fullført.', 'bjornevatn-il' ) );
				}
				$previous = get_option( 'bil_settings' );
				if ( ! is_array( $previous ) ) {
					return new WP_Error( 'bil_settings_failed', __( 'Innstillingene kunne ikke lagres.', 'bjornevatn-il' ) );
				}
				$settings = array_replace( $previous, $settings );
				if ( $previous !== $settings && ! update_option( 'bil_settings', $settings, false ) ) {
					return new WP_Error( 'bil_settings_failed', __( 'Innstillingene kunne ikke lagres.', 'bjornevatn-il' ) );
				}
				return true;
			}
		);
	}
}
