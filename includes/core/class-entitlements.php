<?php
/** Private ticket entitlement storage; no commerce or admission callbacks. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Entitlements {
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bil_entitlements';
	}

	/** Migration runs under the foundation installer lock, not on page requests. */
	public static function install(): void {
		global $wpdb;
		$table   = self::table();
		$collate = $wpdb->get_charset_collate();
		// WordPress supplies the charset clause; all identifiers are prepared.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = $wpdb->prepare(
			"CREATE TABLE IF NOT EXISTS %i (
				id bigint unsigned NOT NULL AUTO_INCREMENT,
				order_id bigint unsigned NOT NULL,
				order_item_id bigint unsigned NOT NULL,
				holder_index smallint unsigned NOT NULL,
				holder_name varchar(200) NOT NULL,
				ticket_type varchar(16) NOT NULL,
				match_id bigint unsigned DEFAULT NULL,
				season_year smallint unsigned DEFAULT NULL,
				valid_until date DEFAULT NULL,
				state varchar(16) NOT NULL,
				token_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY item_holder (order_item_id, holder_index),
				UNIQUE KEY credential (token_hash),
				KEY order_lookup (order_id)
			) ENGINE=InnoDB $collate",
			$table
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above, with the trusted charset clause.
		if ( false === $wpdb->query( $sql ) || ! self::schema_valid() ) {
			throw new RuntimeException( 'entitlements_schema_failed' );
		}
	}

	/** Refuse to checkpoint an incomplete or nontransactional existing table. */
	public static function schema_valid(): bool {
		global $wpdb;
		$table   = self::table();
		$status  = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $table ), ARRAY_A );
		$columns = $wpdb->get_results( $wpdb->prepare( 'SHOW FULL COLUMNS FROM %i', $table ), ARRAY_A );
		$indexes = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $table ), ARRAY_A );
		if ( ! is_array( $status ) || 'innodb' !== strtolower( $status['Engine'] ?? '' ) || ! is_array( $columns ) || ! is_array( $indexes ) ) {
			return false;
		}
		$required = array(
			'id'            => 'bigint unsigned',
			'order_id'      => 'bigint unsigned',
			'order_item_id' => 'bigint unsigned',
			'holder_index'  => 'smallint unsigned',
			'holder_name'   => 'varchar(200)',
			'ticket_type'   => 'varchar(16)',
			'match_id'      => 'bigint unsigned',
			'season_year'   => 'smallint unsigned',
			'valid_until'   => 'date',
			'state'         => 'varchar(16)',
			'token_hash'    => 'char(64)',
			'created_at'    => 'datetime',
			'updated_at'    => 'datetime',
		);
		$by_name  = array_column( $columns, null, 'Field' );
		foreach ( $required as $name => $type ) {
			if ( ! isset( $by_name[ $name ] ) ) {
				return false;
			}
			// MariaDB may report an integer display width; it does not affect storage.
			$actual_type = preg_replace( '/^(bigint|smallint)\([0-9]+\)/', '$1', strtolower( $by_name[ $name ]['Type'] ) );
			if ( $type !== $actual_type ) {
				return false;
			}
			$nullable = in_array( $name, array( 'match_id', 'season_year', 'valid_until' ), true );
			if ( ( $nullable ? 'YES' : 'NO' ) !== $by_name[ $name ]['Null'] ) {
				return false;
			}
		}
		if ( 'auto_increment' !== $by_name['id']['Extra'] || 'char(64)' !== strtolower( $by_name['token_hash']['Type'] ) || 'ascii_bin' !== $by_name['token_hash']['Collation'] ) {
			return false;
		}
		$expected = array(
			'PRIMARY'      => array( 'id' ),
			'item_holder'  => array( 'order_item_id', 'holder_index' ),
			'credential'   => array( 'token_hash' ),
			'order_lookup' => array( 'order_id' ),
		);
		$actual   = array();
		foreach ( $indexes as $index ) {
			$key = $index['Key_name'];
			if ( ! isset( $expected[ $key ] ) ) {
				continue;
			}
			if ( ( 'order_lookup' === $key ? 1 : 0 ) !== (int) $index['Non_unique'] || null !== $index['Sub_part'] ) {
				return false;
			}
			$actual[ $key ][ (int) $index['Seq_in_index'] ] = $index['Column_name'];
		}
		foreach ( $expected as $key => $fields ) {
			if ( ! isset( $actual[ $key ] ) ) {
				return false;
			}
			ksort( $actual[ $key ], SORT_NUMERIC );
			if ( $fields !== array_values( $actual[ $key ] ) ) {
				return false;
			}
		}
		return true;
	}
}
