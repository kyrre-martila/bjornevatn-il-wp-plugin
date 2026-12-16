<?php
/** Private season PDF rendering; no web endpoint, upload attachment or public QR file. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Ticket_PDF {
	private const PT_PER_MM = 72 / 25.4;
	private const NAVY = array( 7 / 255, 26 / 255, 80 / 255 );

	private static function error( string $code ): WP_Error {
		return new WP_Error( $code, __( 'Sesongkortet kunne ikke genereres.', 'bjornevatn-il' ) );
	}

	/**
	 * Trusted internal consumer only. The future download controller must check
	 * ownership and WooCommerce lifecycle before calling. Never return a public URL.
	 * @return string|WP_Error PDF bytes or a redacted error.
	 */
	public static function render_season_for_entitlement( int $id ) {
		if ( $id <= 0 || ! BIL_WP_Installer::ready() ) {
			return self::error( 'bil_pdf_ticket_invalid' );
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT holder_name, season_year FROM %i WHERE id = %d AND ticket_type = %s AND state = %s', BIL_WP_Entitlements::table(), $id, 'season', 'active' ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return self::error( 'bil_pdf_ticket_invalid' );
		}
		$credential = BIL_WP_Issuance::credential_for( $id );
		$number     = BIL_WP_Issuance::season_number( (int) $row['season_year'], $id );
		$names      = BIL_WP_Ticket_Sale::normalize_holders( 1, array( $row['holder_name'] ) );
		if ( null === $credential || null === $number || null === $names || ! preg_match( '/^[A-Za-z0-9_-]{43}$/D', $credential ) ) {
			return self::error( 'bil_pdf_ticket_invalid' );
		}

		try {
			if ( ! self::load_runtime() ) {
				return self::error( 'bil_pdf_runtime_missing' );
			}
			$background = BIL_WP_DIR . 'assets/tickets/seasonticket_bg.png';
			if ( ! is_readable( $background ) ) {
				return self::error( 'bil_pdf_background_missing' );
			}
			$options = new Dompdf\Options();
			$options->setIsRemoteEnabled( false );
			$options->setIsPhpEnabled( false );
			$options->setIsJavascriptEnabled( false );
			$options->setIsFontSubsettingEnabled( true );
			$options->setChroot( array( BIL_WP_DIR . 'assets/tickets', BIL_WP_DIR . 'runtime/vendor' ) );
			$document = new Dompdf\Dompdf( $options );
			$document->setPaper( array( 0, 0, 175 * self::PT_PER_MM, 100 * self::PT_PER_MM ) );
			$canvas = $document->getCanvas();
			$font   = $document->getFontMetrics()->getFont( 'DejaVu Sans', 'bold_italic' );
			if ( ! is_string( $font ) || '' === $font ) {
				return self::error( 'bil_pdf_font_missing' );
			}
			foreach ( mb_str_split( $names[0], 1, 'UTF-8' ) as $character ) {
				if ( ! $canvas->font_supports_char( $font, $character ) ) {
					return self::error( 'bil_pdf_font_character' );
				}
			}
			// Approved 175 x 100 mm background and positions, using point units.
			$canvas->image( $background, 0, 0, 175 * self::PT_PER_MM, 100 * self::PT_PER_MM );
			self::draw_text( $canvas, $font, (string) $row['season_year'], 39, 64.7, 42, 45, true );
			self::draw_text( $canvas, $font, $names[0], 12, 87, 26, 96, false );
			self::draw_qr( $canvas, $credential );
			self::draw_text( $canvas, $font, $number, 143.5, 72, 15, 43, true );
			$pdf = $canvas->output( array( 'compress' => 1 ) );
			if ( ! is_string( $pdf ) || ! str_starts_with( $pdf, '%PDF-' ) || 1 !== $canvas->get_page_count() ) {
				return self::error( 'bil_pdf_render_failed' );
			}
			// Recheck the active state and credential after document generation.
			$state = $wpdb->get_var( $wpdb->prepare( 'SELECT state FROM %i WHERE id = %d', BIL_WP_Entitlements::table(), $id ) );
			$fresh = BIL_WP_Issuance::credential_for( $id );
			return 'active' === $state && null !== $fresh && hash_equals( $credential, $fresh ) ? $pdf : self::error( 'bil_pdf_ticket_invalid' );
		} catch ( Throwable $error ) {
			// Do not log personal names, credentials, generated PDF or library exception text.
			return self::error( 'bil_pdf_render_failed' );
		}
	}

	/** Use only the reviewed runtime, never the quarantined legacy vendor tree. */
	private static function load_runtime(): bool {
		$root = realpath( BIL_WP_DIR . 'runtime/vendor' );
		if ( false === $root || ! is_readable( $root . '/autoload.php' ) || ! is_readable( $root . '/composer/installed.php' ) ) {
			return false;
		}
		$metadata = require $root . '/composer/installed.php';
		$versions = $metadata['versions'] ?? array();
		if ( '3.1.6' !== ltrim( $versions['dompdf/dompdf']['pretty_version'] ?? '', 'v' ) ||
			'6.0.1' !== ltrim( $versions['chillerlan/php-qrcode']['pretty_version'] ?? '', 'v' ) ) {
			return false;
		}
		require_once $root . '/autoload.php';
		foreach ( array( Dompdf\Dompdf::class, Dompdf\Options::class, chillerlan\QRCode\QRCode::class, chillerlan\QRCode\QROptions::class ) as $class ) {
			if ( ! class_exists( $class ) ) {
				return false;
			}
			$file = ( new ReflectionClass( $class ) )->getFileName();
			$path = $file ? realpath( $file ) : false;
			if ( false === $path || ! str_starts_with( $path, $root . DIRECTORY_SEPARATOR ) ) {
				return false;
			}
		}
		return true;
	}

	/** Scale text by actual font width; never clip or silently remove holder names. */
	private static function draw_text( Dompdf\Canvas $canvas, string $font, string $text, float $x, float $baseline, float $max_size, float $max_width, bool $center ): void {
		$limit = $max_width * self::PT_PER_MM;
		$width = $canvas->get_text_width( $text, $font, $max_size );
		if ( $width <= 0 ) {
			throw new RuntimeException( 'invalid_text_width' );
		}
		$size = min( $max_size, floor( $max_size * $limit / $width * 4 ) / 4 );
		if ( $size < 10 || $canvas->get_text_width( $text, $font, $size ) > $limit ) {
			throw new RuntimeException( 'ticket_text_does_not_fit' );
		}
		$left = $x * self::PT_PER_MM;
		if ( $center ) {
			$left -= $canvas->get_text_width( $text, $font, $size ) / 2;
		}
		$top = $baseline * self::PT_PER_MM - $canvas->get_font_baseline( $font, $size );
		$canvas->text( $left, $top, $text, $font, $size, self::NAVY );
	}

	/** Draw a standards-encoded vector QR, including a four-module quiet zone. */
	private static function draw_qr( Dompdf\Canvas $canvas, string $credential ): void {
		$options = new chillerlan\QRCode\QROptions(
			array(
				'eccLevel'      => 'M',
				'addQuietzone'  => true,
				'quietzoneSize' => 4,
			)
		);
		$matrix = ( new chillerlan\QRCode\QRCode( $options ) )->addByteSegment( $credential )->getQRMatrix()->getBooleanMatrix();
		$count  = count( $matrix );
		if ( $count < 29 || $count > 65 ) {
			throw new RuntimeException( 'invalid_qr_matrix' );
		}
		$side = 43 * self::PT_PER_MM;
		$left = 122 * self::PT_PER_MM;
		$top  = 22.5 * self::PT_PER_MM;
		$unit = $side / $count;
		$canvas->filled_rectangle( $left, $top, $side, $side, array( 1, 1, 1 ) );
		foreach ( $matrix as $y => $row ) {
			if ( count( $row ) !== $count ) {
				throw new RuntimeException( 'invalid_qr_matrix' );
			}
			foreach ( $row as $x => $dark ) {
				if ( $dark ) {
					$canvas->filled_rectangle( $left + $x * $unit, $top + $y * $unit, $unit, $unit, array( 0, 0, 0 ) );
				}
			}
		}
	}
}
