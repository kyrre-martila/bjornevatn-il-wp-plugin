<?php
/** Atomic admission service; no public HTTP or scanner hooks registered. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Admission {
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bil_admissions';
	}

	/** Nullable acceptance marker permits rejected attempts without weakening the unique accepted key. */
	public static function install(): void {
		global $wpdb;
		$collate = $wpdb->get_charset_collate();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = $wpdb->prepare(
			"CREATE TABLE IF NOT EXISTS %i (
				id bigint unsigned NOT NULL AUTO_INCREMENT,
				entitlement_id bigint unsigned DEFAULT NULL,
				match_id bigint unsigned NOT NULL,
				device_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				outcome varchar(20) NOT NULL,
				accepted tinyint unsigned DEFAULT NULL,
				scanned_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY accepted_once (entitlement_id, match_id, accepted),
				KEY match_lookup (match_id, accepted),
				CHECK ((accepted IS NULL AND outcome <> 'accepted') OR (accepted IS NOT NULL AND accepted = 1 AND entitlement_id IS NOT NULL AND outcome = 'accepted'))
			) ENGINE=InnoDB $collate",
			self::table()
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared identifier and trusted WordPress charset clause.
		if ( false === $wpdb->query( $sql ) || ! self::schema_valid() ) {
			throw new RuntimeException( 'admission_schema_failed' );
		}
	}

	public static function schema_valid(): bool {
		global $wpdb;
		$status  = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', self::table() ), ARRAY_A );
		$columns = $wpdb->get_results( $wpdb->prepare( 'SHOW FULL COLUMNS FROM %i', self::table() ), ARRAY_A );
		$indexes = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', self::table() ), ARRAY_A );
		if ( ! is_array( $status ) || 'innodb' !== strtolower( $status['Engine'] ?? '' ) || ! is_array( $columns ) || ! is_array( $indexes ) ) {
			return false;
		}
		$required = array(
			'id'             => 'bigint unsigned',
			'entitlement_id' => 'bigint unsigned',
			'match_id'       => 'bigint unsigned',
			'device_hash'    => 'char(64)',
			'outcome'        => 'varchar(20)',
			'accepted'       => 'tinyint unsigned',
			'scanned_at'     => 'datetime',
		);
		$by_name  = array_column( $columns, null, 'Field' );
		foreach ( $required as $name => $type ) {
			if ( ! isset( $by_name[ $name ] ) ) {
				return false;
			}
			$actual   = preg_replace( '/^(bigint|tinyint)\([0-9]+\)/', '$1', strtolower( $by_name[ $name ]['Type'] ) );
			$nullable = in_array( $name, array( 'entitlement_id', 'accepted' ), true );
			if ( $type !== $actual || ( $nullable ? 'YES' : 'NO' ) !== $by_name[ $name ]['Null'] ) {
				return false;
			}
		}
		if ( 'auto_increment' !== $by_name['id']['Extra'] || 'ascii_bin' !== $by_name['device_hash']['Collation'] ) {
			return false;
		}
		$expected = array(
			'PRIMARY'       => array( 'id' ),
			'accepted_once' => array( 'entitlement_id', 'match_id', 'accepted' ),
			'match_lookup'  => array( 'match_id', 'accepted' ),
		);
		$actual   = array();
		foreach ( $indexes as $index ) {
			$key = $index['Key_name'];
			if ( ! isset( $expected[ $key ] ) ) {
				continue;
			}
			if ( ( 'match_lookup' === $key ? 1 : 0 ) !== (int) $index['Non_unique'] || null !== $index['Sub_part'] ) {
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

	private static function unavailable(): WP_Error {
		return new WP_Error( 'bil_admission_unavailable', __( 'Billetten kunne ikke kontrolleres. Prøv igjen.', 'bjornevatn-il' ) );
	}

	/** A season follows the kickoff's local date; a match ticket binds to its canonical match ID. */
	public static function eligible( array $ticket, int $match_id, int $kickoff ): bool {
		if ( $match_id <= 0 || $kickoff <= 0 || 'active' !== ( $ticket['state'] ?? null ) ) {
			return false;
		}
		if ( 'match' === ( $ticket['ticket_type'] ?? null ) ) {
			return (int) ( $ticket['match_id'] ?? 0 ) === $match_id && null === ( $ticket['season_year'] ?? null ) && null === ( $ticket['valid_until'] ?? null );
		}
		if ( 'season' !== ( $ticket['ticket_type'] ?? null ) || null !== ( $ticket['match_id'] ?? null ) || ! is_string( $ticket['valid_until'] ?? null ) ) {
			return false;
		}
		$date = wp_date( 'Y-m-d', $kickoff );
		return (int) ( $ticket['season_year'] ?? 0 ) === (int) wp_date( 'Y', $kickoff ) && $date <= $ticket['valid_until'];
	}

	/** Used by the refund policy while the same order lock serializes refund execution and admission. */
	public static function has_used( int $id ) {
		if ( $id <= 0 || ! BIL_WP_Installer::ready() ) {
			return self::unavailable();
		}
		global $wpdb;
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entitlement_id = %d AND accepted = 1', self::table(), $id ) );
		return '' !== $wpdb->last_error || null === $count ? self::unavailable() : (int) $count > 0;
	}

	/** Only fixed outcomes and a pseudonymous device hash; never record scanned QR content. */
	private static function record( array $session, ?int $id, string $outcome, int $now ): bool {
		global $wpdb;
		return 1 === $wpdb->insert(
			self::table(),
			array(
				'entitlement_id' => $id,
				'match_id'       => $session['match_id'],
				'device_hash'    => $session['device'],
				'outcome'        => $outcome,
				'accepted'       => 'accepted' === $outcome ? 1 : null,
				'scanned_at'     => gmdate( 'Y-m-d H:i:s', $now ),
			),
			array( '%d', '%d', '%s', '%s', '%d', '%s' )
		);
	}

	/** Public transport will call this service only with the opaque HttpOnly session cookie. */
	public static function scan( $token, $credential ) {
		$session = BIL_WP_Scanner_Access::session( $token );
		if ( null === $session ) {
			return new WP_Error( 'bil_admission_denied', __( 'Billettkontrollen er ikke åpen. Oppgi kampkoden på nytt.', 'bjornevatn-il' ) );
		}
		if ( ! BIL_WP_Installer::ready() || ! function_exists( 'wc_get_order' ) ) {
			return self::unavailable();
		}
		if ( ! is_string( $credential ) || ! preg_match( '/^[A-Za-z0-9_-]{43}$/D', $credential ) ) {
			return self::record( $session, null, 'invalid', time() ) ? array( 'outcome' => 'invalid' ) : self::unavailable();
		}
		global $wpdb;
		$hash = hash( 'sha256', $credential );
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT id, order_id FROM %i WHERE token_hash = %s', BIL_WP_Entitlements::table(), $hash ), ARRAY_A );
		if ( '' !== $wpdb->last_error ) {
			return self::unavailable();
		}
		if ( null === $row ) {
			return self::record( $session, null, 'invalid', time() ) ? array( 'outcome' => 'invalid' ) : self::unavailable();
		}
		$result = BIL_WP_Paid_Season_Orders::with_order_lock(
			(int) $row['order_id'],
			static function () use ( $session, $token, $hash, $row ) {
				try {
					return self::scan_locked( $session, $token, $hash, (int) $row['order_id'], (int) $row['id'] );
				} catch ( Throwable $exception ) {
					return self::unavailable();
				}
			}
		);
		return is_wp_error( $result ) ? self::unavailable() : $result;
	}

	/** Lock order before entitlement row; other payment/refund code uses this same order lock. */
	private static function scan_locked( array $session, string $token, string $hash, int $order_id, int $id ) {
		global $wpdb;
		if ( $session !== BIL_WP_Scanner_Access::session( $token ) ) {
			return self::unavailable();
		}
		$order = wc_get_order( $order_id );
		if ( ! ( $order instanceof WC_Order ) || (int) $order->get_id() !== $order_id ) {
			return self::unavailable();
		}
		$plan    = BIL_WP_Paid_Season_Orders::order_refund_plan( $order );
		$started = false;
		$quiet   = $wpdb->suppress_errors( true );
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				return self::unavailable();
			}
			$started = true;
			$ticket  = $wpdb->get_row( $wpdb->prepare( 'SELECT id, order_id, order_item_id, holder_index, holder_name, ticket_type, match_id, season_year, valid_until, state, token_hash FROM %i WHERE id = %d AND order_id = %d FOR UPDATE', BIL_WP_Entitlements::table(), $id, $order_id ), ARRAY_A );
			if ( '' !== $wpdb->last_error || ! is_array( $ticket ) || ! hash_equals( $hash, $ticket['token_hash'] ) ) {
				return self::unavailable();
			}
			// Recheck access after waiting for locks, and use the kickoff date even around midnight.
			if ( $session !== BIL_WP_Scanner_Access::session( $token ) ) {
				return self::unavailable();
			}
			$outcome = array( 'outcome' => 'invalid' );
			$paid_at = $order->get_date_paid();
			if ( self::eligible( $ticket, $session['match_id'], $session['kickoff'] ) && $paid_at && $paid_at->getTimestamp() <= time() &&
				'active' === BIL_WP_Ticket_Account::status_for_order( $ticket, $order, $plan, wp_date( 'Y-m-d', $session['kickoff'] ) ) ) {
				$first = $wpdb->get_var( $wpdb->prepare( 'SELECT scanned_at FROM %i WHERE entitlement_id = %d AND match_id = %d AND accepted = 1', self::table(), $id, $session['match_id'] ) );
				if ( '' !== $wpdb->last_error ) {
					return self::unavailable();
				}
				if ( null !== $first ) {
					$outcome = array(
						'outcome'          => 'duplicate',
						'first_scanned_at' => $first,
					);
				} else {
					$outcome = array(
						'outcome'     => 'accepted',
						'holder_name' => $ticket['holder_name'],
						'ticket_type' => $ticket['ticket_type'],
					);
				}
			}
			// The unique database key is the final protection even if another writer bypasses the check.
			if ( $session !== BIL_WP_Scanner_Access::session( $token ) || ! self::record( $session, $id, $outcome['outcome'], time() ) || false === $wpdb->query( 'COMMIT' ) ) {
				return self::unavailable();
			}
			$started = false;
			return $outcome;
		} finally {
			if ( $started ) {
				$wpdb->query( 'ROLLBACK' );
			}
			$wpdb->suppress_errors( $quiet );
		}
	}
}
