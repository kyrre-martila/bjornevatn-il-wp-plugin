<?php
/** Internal fulfillment service. Call only after validating the paid order snapshot. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Issuance {
	private const KEY_OPTION = 'bil_ticket_credential_key';

	/** Versioned installer step; never silently replace an existing secret. */
	public static function install_key(): void {
		$key = get_option( self::KEY_OPTION, false );
		if ( false === $key ) {
			global $wpdb;
			$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', BIL_WP_Entitlements::table() ) );
			if ( '0' !== (string) $count ) {
				throw new RuntimeException( 'credential_key_missing' );
			}
			add_option( self::KEY_OPTION, bin2hex( random_bytes( 32 ) ), '', false );
		}
		if ( null === self::key() ) {
			throw new RuntimeException( 'credential_key_invalid' );
		}
	}

	private static function key(): ?string {
		$key = get_option( self::KEY_OPTION, false );
		return is_string( $key ) && preg_match( '/^[a-f0-9]{64}$/D', $key ) ? hex2bin( $key ) : null;
	}

	private static function token( string $key, int $item_id, int $slot ): string {
		$raw = hash_hmac( 'sha256', 'bil-ticket:v1:' . $item_id . ':' . $slot, $key, true );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe encoding of random credential bytes, not obfuscation.
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
	}

	/** Reconstruct only for a trusted private artifact consumer; never a public endpoint. */
	public static function credential_for( int $id ): ?string {
		global $wpdb;
		$key = self::key();
		if ( $id <= 0 || null === $key || ! BIL_WP_Installer::ready() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT order_item_id, holder_index, token_hash, state FROM %i WHERE id = %d', BIL_WP_Entitlements::table(), $id ), ARRAY_A );
		if ( ! is_array( $row ) || ! in_array( $row['state'], array( 'pending', 'active' ), true ) ) {
			return null;
		}
		$token = self::token( $key, (int) $row['order_item_id'], (int) $row['holder_index'] );
		return hash_equals( $row['token_hash'], hash( 'sha256', $token ) ) ? $token : null;
	}

	/** Validate a server-owned, immutable order-line snapshot, not request data. */
	public static function normalize( array $snapshot ): ?array {
		$required = array( 'order_id', 'order_item_id', 'quantity', 'holders', 'ticket_type', 'match_id', 'season_year', 'valid_until' );
		if ( count( $snapshot ) !== count( $required ) || array_diff( $required, array_keys( $snapshot ) ) ) {
			return null;
		}
		foreach ( array( 'order_id', 'order_item_id', 'quantity' ) as $key ) {
			if ( ! is_int( $snapshot[ $key ] ) || $snapshot[ $key ] < 1 ) {
				return null;
			}
		}
		$names = BIL_WP_Ticket_Sale::normalize_holders( $snapshot['quantity'], $snapshot['holders'] );
		if ( null === $names ) {
			return null;
		}
		if ( 'season' === $snapshot['ticket_type'] ) {
			$year  = $snapshot['season_year'];
			$until = $snapshot['valid_until'];
			if ( null !== $snapshot['match_id'] || ! is_int( $year ) || $year < 2000 || $year > 9999
				|| ! is_string( $until ) || ! preg_match( '/^([2-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $until, $parts )
				|| ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
				return null;
			}
		} elseif ( 'match' === $snapshot['ticket_type'] ) {
			if ( ! is_int( $snapshot['match_id'] ) || $snapshot['match_id'] <= 0 || null !== $snapshot['season_year'] || null !== $snapshot['valid_until'] ) {
				return null;
			}
		} else {
			return null;
		}
		$snapshot['holders'] = $names;
		return $snapshot;
	}

	/**
	 * Reserve one pending entitlement per holder, atomically per immutable order line.
	 * This owns its transaction; do not call inside another database transaction.
	 * Payment, refunds and activation are deliberately not handled by this service.
	 *
	 * @return array|WP_Error IDs in holder-slot order, or a fixed error.
	 */
	public static function reserve( array $snapshot ) {
		$line = self::normalize( $snapshot );
		if ( null === $line ) {
			return new WP_Error( 'bil_invalid_snapshot', __( 'Ugyldige billettopplysninger.', 'bjornevatn-il' ) );
		}
		$key = self::key();
		if ( null === $key || ! BIL_WP_Installer::ready() ) {
			return new WP_Error( 'bil_issuance_unavailable', __( 'Billettutstedelse er ikke tilgjengelig.', 'bjornevatn-il' ) );
		}

		global $wpdb;
		$table    = BIL_WP_Entitlements::table();
		$previous = $wpdb->suppress_errors( true );
		$started  = false;
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				throw new RuntimeException( 'start_failed' );
			}
			$started = true;
			$now     = gmdate( 'Y-m-d H:i:s' );
			$ids     = array();

			// Lock the existing line range before writing; a replay cannot add or remove paid slots.
			$existing = $wpdb->get_col( $wpdb->prepare( 'SELECT holder_index FROM %i WHERE order_item_id = %d ORDER BY holder_index FOR UPDATE', $table, $line['order_item_id'] ) );
			if ( '' !== $wpdb->last_error || ! is_array( $existing ) || ( $existing && range( 1, $line['quantity'] ) !== array_map( 'intval', $existing ) ) ) {
				throw new RuntimeException( 'slot_conflict' );
			}

			foreach ( $line['holders'] as $index => $name ) {
				$slot = $index + 1;
				$hash = hash( 'sha256', self::token( $key, $line['order_item_id'], $slot ) );
				// Existing slots were locked above. Replays only inspect them; never overwrite a ticket.
				// Native insert validates each column's charset (UTF-8 holder, ASCII credential hash).
				if ( ! $existing && 1 !== $wpdb->insert(
					$table,
					array(
						'order_id'      => $line['order_id'],
						'order_item_id' => $line['order_item_id'],
						'holder_index'  => $slot,
						'holder_name'   => $name,
						'ticket_type'   => $line['ticket_type'],
						'match_id'      => $line['match_id'],
						'season_year'   => $line['season_year'],
						'valid_until'   => $line['valid_until'],
						'state'         => 'pending',
						'token_hash'    => $hash,
						'created_at'    => $now,
						'updated_at'    => $now,
					),
					array( '%d', '%d', '%d', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
				) ) {
					throw new RuntimeException( 'insert_failed' );
				}
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE order_item_id = %d AND holder_index = %d FOR UPDATE', $table, $line['order_item_id'], $slot ), ARRAY_A );
				if ( ! is_array( $row ) || (int) $row['order_id'] !== $line['order_id'] || $row['holder_name'] !== $name
					|| $row['ticket_type'] !== $line['ticket_type'] || (int) $row['match_id'] !== ( $line['match_id'] ?? 0 )
					|| (int) $row['season_year'] !== ( $line['season_year'] ?? 0 ) || $row['valid_until'] !== $line['valid_until']
					|| ! hash_equals( $row['token_hash'], $hash ) ) {
					throw new RuntimeException( 'snapshot_conflict' );
				}
				$ids[] = (int) $row['id'];
			}
			$slots = $wpdb->get_col( $wpdb->prepare( 'SELECT holder_index FROM %i WHERE order_item_id = %d ORDER BY holder_index FOR UPDATE', $table, $line['order_item_id'] ) );
			if ( '' !== $wpdb->last_error || ! is_array( $slots ) || range( 1, $line['quantity'] ) !== array_map( 'intval', $slots ) ) {
				throw new RuntimeException( 'slot_conflict' );
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				throw new RuntimeException( 'commit_failed' );
			}
			$started = false;
			return $ids;
		} catch ( Throwable $error ) {
			return new WP_Error( 'bil_issuance_failed', __( 'Billettene kunne ikke utstedes. Prøv igjen.', 'bjornevatn-il' ) );
		} finally {
			if ( $started ) {
				$wpdb->query( 'ROLLBACK' );
			}
			$wpdb->suppress_errors( $previous );
		}
	}

	/** Stable printable serial; the database ID is unique, not a scan credential. */
	public static function season_number( int $year, int $id ): ?string {
		return $year >= 2000 && $year <= 9999 && $id > 0 ? sprintf( 'BIL-%d-%04d', $year, $id ) : null;
	}

	public static function ticket_number( array $ticket ): ?string {
		$id = (int) $ticket['id'];
		return 'match' === ( $ticket['ticket_type'] ?? 'season' ) ? ( $id > 0 ? sprintf( 'BIL-K-%04d', $id ) : null ) : self::season_number( (int) $ticket['season_year'], $id );
	}

	/**
	 * Activate the complete reserved order, never a partial set or revoked ticket.
	 * Internal paid-order consumer only; refund/cancellation hooks must be completed
	 * before this service is registered for live checkout.
	 */
	public static function activate_order( int $order_id, array $ids ): bool {
		if ( $order_id <= 0 || ! $ids || count( $ids ) > BIL_WP_Ticket_Sale::MAX_HOLDERS || ! BIL_WP_Installer::ready() || null === self::key() ) {
			return false;
		}
		foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || $id <= 0 ) {
				return false;
			}
		}
		sort( $ids, SORT_NUMERIC );
		global $wpdb;
		$table    = BIL_WP_Entitlements::table();
		$previous = $wpdb->suppress_errors( true );
		$started  = false;
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				return false;
			}
			$started = true;
			$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT id, state FROM %i WHERE order_id = %d ORDER BY id FOR UPDATE', $table, $order_id ), ARRAY_A );
			if ( '' !== $wpdb->last_error || ! is_array( $rows ) || $ids !== array_map( 'intval', array_column( $rows, 'id' ) ) ) {
				return false;
			}
			foreach ( $rows as $row ) {
				if ( ! in_array( $row['state'], array( 'pending', 'active' ), true ) ) {
					return false;
				}
			}
			if ( false === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET state = %s, updated_at = %s WHERE order_id = %d AND state = %s', $table, 'active', gmdate( 'Y-m-d H:i:s' ), $order_id, 'pending' ) ) ) {
				return false;
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				return false;
			}
			$started = false;
			return true;
		} finally {
			if ( $started ) {
				$wpdb->query( 'ROLLBACK' );
			}
			$wpdb->suppress_errors( $previous );
		}
	}

	/** Compare-and-set only the selected active season holder before irreversible payment execution. */
	public static function hold_refund_slot( int $id, int $order_id, int $item_id, int $slot ): bool {
		if ( min( $id, $order_id, $item_id, $slot ) < 1 || $slot > BIL_WP_Ticket_Sale::MAX_HOLDERS || ! BIL_WP_Installer::ready() ) {
			return false;
		}
		global $wpdb;
		return 1 === $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET state = %s, updated_at = %s WHERE id = %d AND order_id = %d AND order_item_id = %d AND holder_index = %d AND ticket_type = %s AND state = %s AND NOT EXISTS (SELECT 1 FROM %i WHERE entitlement_id = %d AND accepted = 1)',
				BIL_WP_Entitlements::table(),
				'review',
				gmdate( 'Y-m-d H:i:s' ),
				$id,
				$order_id,
				$item_id,
				$slot,
				'season',
				'active',
				BIL_WP_Admission::table(),
				$id
			)
		);
	}

	/**
	 * Apply only monotonic, order-scoped invalidation. Review blocks credentials
	 * until explicit holder allocation; revoked is terminal.
	 * @return array|WP_Error Counts of changed states, excluding repeated events.
	 */
	public static function invalidate_order( int $order_id, string $all, array $line_states, array $revoked_slots = array() ) {
		$error = new WP_Error( 'bil_invalidation_failed', __( 'Billettstatus kunne ikke oppdateres.', 'bjornevatn-il' ) );
		if ( $order_id <= 0 || ! BIL_WP_Installer::ready() || ! in_array( $all, array( '', 'review', 'revoked' ), true ) ) {
			return $error;
		}
		foreach ( $line_states as $item_id => $state ) {
			if ( ! is_int( $item_id ) || $item_id <= 0 || ! in_array( $state, array( 'review', 'revoked' ), true ) ) {
				return $error;
			}
		}
		foreach ( $revoked_slots as $item_id => $slots ) {
			if ( ! is_int( $item_id ) || $item_id <= 0 || ! is_array( $slots ) || ! array_is_list( $slots ) || ! $slots ) {
				return $error;
			}
			foreach ( $slots as $slot ) {
				if ( ! is_int( $slot ) || $slot < 1 || $slot > BIL_WP_Ticket_Sale::MAX_HOLDERS ) {
					return $error;
				}
			}
		}
		global $wpdb;
		$table    = BIL_WP_Entitlements::table();
		$previous = $wpdb->suppress_errors( true );
		$started  = false;
		$changed  = array(
			'review'  => 0,
			'revoked' => 0,
		);
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				return $error;
			}
			$started = true;
			$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT id, order_item_id, holder_index, state FROM %i WHERE order_id = %d ORDER BY id FOR UPDATE', $table, $order_id ), ARRAY_A );
			if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
				return $error;
			}
			// Reject a slot outside the locked order rather than partially applying a plan.
			$existing_slots = array();
			foreach ( $rows as $row ) {
				$existing_slots[ (int) $row['order_item_id'] ][] = (int) $row['holder_index'];
			}
			foreach ( $revoked_slots as $item_id => $slots ) {
				if ( array_diff( $slots, $existing_slots[ $item_id ] ?? array() ) ) {
					return $error;
				}
			}
			foreach ( $rows as $row ) {
				$item_id = (int) $row['order_item_id'];
				$target  = $line_states[ $item_id ] ?? $all;
				if ( 'revoked' === $all || in_array( (int) $row['holder_index'], $revoked_slots[ $item_id ] ?? array(), true ) ) {
					$target = 'revoked';
				}
				if ( '' === $target || 'revoked' === $row['state'] || $target === $row['state'] ) {
					continue;
				}
				if ( ! in_array( $row['state'], array( 'pending', 'active', 'review' ), true ) ||
					1 !== $wpdb->query( $wpdb->prepare( 'UPDATE %i SET state = %s, updated_at = %s WHERE id = %d AND order_id = %d', $table, $target, gmdate( 'Y-m-d H:i:s' ), (int) $row['id'], $order_id ) ) ) {
					return $error;
				}
				++$changed[ $target ];
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				return $error;
			}
			$started = false;
			return $changed;
		} finally {
			if ( $started ) {
				$wpdb->query( 'ROLLBACK' );
			}
			$wpdb->suppress_errors( $previous );
		}
	}
}
