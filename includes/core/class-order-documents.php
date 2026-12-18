<?php
/** Durable checkout terms and official withdrawal form on customer confirmation emails. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Order_Documents {
	private const META   = '_bil_order_documents';
	private const FORM   = 'assets/legal/angreskjema-q-0319b-2023.pdf';
	private const EMAILS = array( 'customer_on_hold_order', 'customer_processing_order', 'customer_completed_order', 'customer_invoice' );

	public static function register(): void {
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'capture' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'capture_store_api' ) );
		add_filter( 'woocommerce_email_attachments', array( self::class, 'attachments' ), 10, 3 );
		add_action( 'woocommerce_email_after_order_table', array( self::class, 'withdrawal_notice' ), 10, 4 );
	}

	/** Read the actual static Etch text blocks, or regular WordPress content blocks. */
	private static function block_text( array $block ): string {
		if ( 'etch/text' === $block['blockName'] ) {
			return wp_strip_all_tags( (string) ( $block['attrs']['content'] ?? '' ) );
		}
		if ( ! empty( $block['innerBlocks'] ) ) {
			$parts = array();
			foreach ( $block['innerBlocks'] as $child ) {
				$parts[] = self::block_text( $child );
			}
			return implode( "\n\n", array_filter( $parts ) );
		}
		return wp_strip_all_tags( (string) $block['innerHTML'] );
	}

	private static function terms(): string {
		$page = get_post( wc_terms_and_conditions_page_id() );
		if ( ! $page instanceof WP_Post || 'publish' !== $page->post_status || '' !== $page->post_password ) {
			return '';
		}
		$parts = array();
		foreach ( parse_blocks( $page->post_content ) as $block ) {
			$parts[] = self::block_text( $block );
		}
		return trim( html_entity_decode( implode( "\n\n", array_filter( $parts ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/** Only the existing server-created, dated season entitlement proves an exception.
	 * Unknown, missing, or malformed metadata must not remove a consumer's form.
	 */
	public static function needs_form( WC_Order $order ): bool {
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$snapshot = $item->get_meta( BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META, true, 'edit' );
			$year     = is_array( $snapshot ) ? ( $snapshot['season_year'] ?? null ) : null;
			$until    = is_array( $snapshot ) ? ( $snapshot['valid_until'] ?? null ) : null;
			if ( ! is_array( $snapshot ) || 'season' !== ( $snapshot['ticket_type'] ?? null ) ||
				! is_int( $year ) || $year < 2000 || $year > 9999 ||
				! is_string( $until ) || ! preg_match( '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $until, $date ) ||
				(int) $date[1] !== $year || ! checkdate( (int) $date[2], (int) $date[3], $year ) ||
				$item->get_quantity() <= 0 || (int) $item->get_quantity() !== ( $snapshot['quantity'] ?? null ) ) {
				return true;
			}
		}
		return false;
	}

	/** Capture before payment; never replace terms on a later payment or resend. */
	public static function capture( WC_Order $order ): void {
		if ( $order->meta_exists( self::META ) ) {
			return;
		}
		$terms = self::terms();
		if ( '' === $terms ) {
			self::log( 'Terms page missing or empty at checkout.' );
		}
		$order->add_meta_data(
			self::META,
			array(
				'terms' => $terms,
				'form'  => self::needs_form( $order ) ? self::FORM : '',
			),
			true
		);
	}

	public static function capture_store_api( WC_Order $order ): void {
		self::capture( $order );
		$order->save_meta_data();
	}

	private static function log( string $message ): void {
		wc_get_logger()->error( $message, array( 'source' => 'bil-order-documents' ) );
	}

	private static function record( string $email_id, $order ): ?array {
		if ( ! in_array( $email_id, self::EMAILS, true ) || ! $order instanceof WC_Order ) {
			return null;
		}
		$record = $order->get_meta( self::META, true, 'edit' );
		return is_array( $record ) && is_string( $record['terms'] ?? null ) && is_string( $record['form'] ?? null ) ? $record : null;
	}

	/** Existing synchronous WooCommerce mail flow; preserve other plugins' attachments. */
	public static function attachments( array $attachments, string $email_id, $order ): array {
		$record = self::record( $email_id, $order );
		if ( null === $record ) {
			return $attachments;
		}
		if ( self::FORM === $record['form'] || self::needs_form( $order ) ) {
			$path = BIL_WP_DIR . self::FORM;
			if ( is_readable( $path ) ) {
				$attachments[] = $path;
			} else {
				self::log( 'Withdrawal form missing from plugin package.' );
			}
		}
		if ( '' !== $record['terms'] ) {
			$path = self::terms_attachment( $record['terms'] );
			if ( null !== $path ) {
				$attachments[] = $path;
			}
		}
		return array_unique( $attachments );
	}

	public static function withdrawal_notice( $order, bool $sent_to_admin, bool $plain_text, $email ): void {
		if ( $sent_to_admin || ! $email instanceof WC_Email ) {
			return;
		}
		$record = self::record( $email->id, $order );
		if ( null === $record || ( self::FORM !== $record['form'] && ! self::needs_form( $order ) ) ) {
			return;
		}
		$message = __( 'Angreskjemaet gjelder bare varene og tjenestene som omfattes av lovfestet angrerett. Du kan også sende en tydelig melding direkte til post@bjornevatn-il.no.', 'bjornevatn-il' );
		if ( $plain_text ) {
			echo "\n" . esc_html( $message ) . "\n";
		} else {
			echo '<p>' . esc_html( $message ) . '</p>';
		}
	}

	/** Use the already-reviewed PDF runtime; preserve exact text via UTF-8 fallback. */
	private static function pdf( string $terms ): ?string {
		$encoded = mb_convert_encoding( $terms, 'Windows-1252', 'UTF-8' );
		if ( $terms !== mb_convert_encoding( $encoded, 'UTF-8', 'Windows-1252' ) || ! BIL_WP_Ticket_PDF::load_runtime() ) {
			return null;
		}
		$document = new class() extends tFPDF {
			public function use_bundled_fonts(): void {
				$this->fontpath = BIL_WP_DIR . 'runtime/vendor/setasign/tfpdf/font/';
			}
		};
		$document->use_bundled_fonts();
		$document->SetMargins( 18, 18, 18 );
		$document->SetAutoPageBreak( true, 18 );
		$document->AddPage();
		$document->SetFont( 'Helvetica', '', 11 );
		$document->MultiCell( 0, 5.5, $encoded );
		$pdf = $document->Output( 'S' );
		return is_string( $pdf ) && str_starts_with( $pdf, '%PDF-' ) ? $pdf : null;
	}

	/** Only public legal text goes into request-private files, never customer data. */
	private static function terms_attachment( string $terms ): ?string {
		try {
			$pdf = self::pdf( $terms );
		} catch ( Throwable $error ) {
			// Still deliver the purchase-time terms as a durable UTF-8 text attachment.
			$pdf = null;
		}
		if ( null === $pdf ) {
			self::log( 'Terms PDF unavailable; attaching UTF-8 text instead.' );
		}
		$base = realpath( sys_get_temp_dir() );
		if ( false === $base || str_starts_with( $base . DIRECTORY_SEPARATOR, rtrim( ABSPATH, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR ) ||
			str_starts_with( $base . DIRECTORY_SEPARATOR, rtrim( WP_CONTENT_DIR, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR ) ) {
			self::log( 'Safe temporary directory unavailable.' );
			return null;
		}
		$directory = $base . DIRECTORY_SEPARATOR . 'bil-terms-' . bin2hex( random_bytes( 16 ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Private temporary directory outside the WordPress tree.
		if ( ! mkdir( $directory, 0700 ) ) {
			self::log( 'Could not create temporary terms directory.' );
			return null;
		}
		$path = $directory . DIRECTORY_SEPARATOR . ( null === $pdf ? 'salgsbetingelser.txt' : 'salgsbetingelser.pdf' );
		register_shutdown_function(
			static function () use ( $path, $directory ) {
				if ( is_file( $path ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only our request-private attachment.
					unlink( $path );
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only our request-private directory.
				rmdir( $directory );
			}
		);
		$contents = $pdf ?? $terms;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Private per-send file, not WP uploads.
		if ( file_put_contents( $path, $contents, LOCK_EX ) !== strlen( $contents ) ) {
			self::log( 'Could not write terms attachment.' );
			return null;
		}
		return $path;
	}
}
