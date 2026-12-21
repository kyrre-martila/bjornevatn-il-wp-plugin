<?php
/** Private season PDF rendering; no web endpoint, upload attachment or public QR file. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Ticket_PDF {
	private const FONT_FILE = 'bil-ticket-font.ttf';

	private static function error( string $code ): WP_Error {
		return new WP_Error( $code, __( 'Billetten kunne ikke genereres.', 'bjornevatn-il' ) );
	}

	/**
	 * Trusted internal consumer only. The future download controller must check
	 * ownership and WooCommerce lifecycle before calling. Never return a public URL.
	 * @return string|WP_Error PDF bytes or a redacted error.
	 */
	public static function render_season_for_entitlement( int $id ) {
		return self::render_for_entitlement( $id, 'season' );
	}

	public static function render_for_entitlement( int $id, ?string $type = null ) {
		if ( $id <= 0 || ! BIL_WP_Installer::ready() ) {
			return self::error( 'bil_pdf_ticket_invalid' );
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, holder_name, ticket_type, match_id, season_year FROM %i WHERE id = %d AND state = %s', BIL_WP_Entitlements::table(), $id, 'active' ), ARRAY_A );
		if ( ! is_array( $row ) || ! in_array( $row['ticket_type'], array( 'season', 'match' ), true ) || ( null !== $type && $type !== $row['ticket_type'] ) ) {
			return self::error( 'bil_pdf_ticket_invalid' );
		}
		$credential = BIL_WP_Issuance::credential_for( $id );
		$number     = BIL_WP_Issuance::ticket_number( $row );
		$is_match   = 'match' === $row['ticket_type'];
		$source     = $is_match ? BIL_WP_Match_Sales::source( (int) $row['match_id'] ) : null;
		if ( $is_match && null === $source ) {
			return self::error( 'bil_pdf_match_invalid' );
		}
		$names = BIL_WP_Ticket_Sale::normalize_holders( 1, array( $row['holder_name'] ) );
		if ( null === $credential || null === $number || null === $names || ! preg_match( '/^[A-Za-z0-9_-]{43}$/D', $credential ) ) {
			return self::error( 'bil_pdf_ticket_invalid' );
		}

		$font_dir = null;
		try {
			if ( ! self::load_runtime() ) {
				return self::error( 'bil_pdf_runtime_missing' );
			}
			$background = BIL_WP_DIR . 'assets/tickets/' . ( $is_match ? 'ticket_bg.png' : 'seasonticket_bg.png' );
			if ( ! is_readable( $background ) ) {
				return self::error( 'bil_pdf_background_missing' );
			}
			// tFPDF generates font metrics on demand. Use a private per-render directory
			// to avoid concurrent writes to the plugin's bundled font/cache files.
			$candidate = rtrim( sys_get_temp_dir(), DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . 'bil-pdf-' . bin2hex( random_bytes( 16 ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Private temporary directory, not WP uploads.
			if ( ! mkdir( $candidate, 0700 ) ) {
				return self::error( 'bil_pdf_font_missing' );
			}
			$font_dir = $candidate;
			if ( ! self::prepare_font( $font_dir ) ) {
				return self::error( 'bil_pdf_font_missing' );
			}
			$document = new class( 'L', 'mm', array( 100, 175 ) ) extends tFPDF {
				public function use_font_directory( string $directory ): void {
					$this->fontpath = $directory . DIRECTORY_SEPARATOR;
				}

				/** tFPDF's subset engine uses a BMP glyph-width table. */
				public function supports_text( string $text ): bool {
					// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Inherited tFPDF property name.
					$widths = $this->CurrentFont['cw'];
					foreach ( mb_str_split( $text, 1, 'UTF-8' ) as $character ) {
						$code = mb_ord( $character, 'UTF-8' );
						if ( false === $code || $code <= 0 || $code > 65535 || ! isset( $widths[ $code * 2 + 1 ] ) ||
							( "\x00" === $widths[ $code * 2 ] && "\x00" === $widths[ $code * 2 + 1 ] ) ) {
							return false;
						}
					}
					return true;
				}
			};
			$document->use_font_directory( $font_dir );
			$document->SetMargins( 0, 0, 0 );
			$document->SetAutoPageBreak( false );
			$document->AddPage();
			$document->AddFont( 'BIL', 'BI', self::FONT_FILE, true );
			$document->SetFont( 'BIL', 'BI', 26 );
			if ( ! $document->supports_text( $names[0] ) ) {
				return self::error( 'bil_pdf_font_character' );
			}
			// Native millimetre coordinates for each approved background, no HTML renderer.
			$document->Image( $background, 0, 0, 175, 100, 'PNG' );
			if ( $is_match ) {
				if ( ! $document->supports_text( $source['home'] . $source['away'] ) ) {
					return self::error( 'bil_pdf_font_character' );
				}
				self::draw_match_team( $document, $source['home'], 46 );
				self::draw_match_team( $document, $source['away'], 62 );
				self::draw_text( $document, wp_date( 'd.m.Y H:i', $source['start'] ), 12, 74, 16, 96, false, array( 255, 236, 4 ) );
				// The match background has a different holder label and white panel.
				self::draw_text( $document, $names[0], 12, 90, 20, 94, false, array( 7, 26, 80 ), 8 );
			} else {
				self::draw_text( $document, (string) $row['season_year'], 39, 64.7, 42, 45, true );
				self::draw_text( $document, $names[0], 12, 87, 26, 96, false );
			}
			self::draw_qr( $document, $credential );
			self::draw_text( $document, $number, 143.5, 72, 15, 43, true );
			$pdf = $document->Output( 'S' );
			if ( ! is_string( $pdf ) || ! str_starts_with( $pdf, '%PDF-' ) || 1 !== $document->PageNo() ) {
				return self::error( 'bil_pdf_render_failed' );
			}
			// Recheck the active state and credential after document generation.
			$state = $wpdb->get_var( $wpdb->prepare( 'SELECT state FROM %i WHERE id = %d', BIL_WP_Entitlements::table(), $id ) );
			$fresh = BIL_WP_Issuance::credential_for( $id );
			return 'active' === $state && null !== $fresh && hash_equals( $credential, $fresh ) ? $pdf : self::error( 'bil_pdf_ticket_invalid' );
		} catch ( Throwable $error ) {
			// Do not log personal names, credentials, generated PDF or library exception text.
			return self::error( 'bil_pdf_render_failed' );
		} finally {
			if ( null !== $font_dir ) {
				self::remove_font_directory( $font_dir );
			}
		}
	}

	/** Local font metrics only; no ticket content or credentials are written here. */
	private static function prepare_font( string $directory ): bool {
		$source = BIL_WP_DIR . 'runtime/vendor/setasign/tfpdf/font/unifont/DejaVuSans-BoldOblique.ttf';
		if ( ! is_readable( $source ) || ( defined( '_SYSTEM_TTFONTS' ) && file_exists( constant( '_SYSTEM_TTFONTS' ) . self::FONT_FILE ) ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Private local temporary data, never WP uploads.
		return mkdir( $directory . '/unifont', 0700 ) && copy( $source, $directory . '/unifont/' . self::FONT_FILE );
	}

	private static function remove_font_directory( string $directory ): void {
		// Only the four known files tFPDF creates inside this request's private directory.
		foreach ( array( self::FONT_FILE, 'bil-ticket-font.mtx.php', 'bil-ticket-font.cw.dat', 'bil-ticket-font.cw127.php' ) as $file ) {
			$path = $directory . '/unifont/' . $file;
			if ( is_file( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only the private request-local font cache.
				unlink( $path );
			}
		}
		if ( is_dir( $directory . '/unifont' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove the private request-local directory.
			rmdir( $directory . '/unifont' );
		}
		if ( is_dir( $directory ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove the private request-local directory.
			rmdir( $directory );
		}
	}

	/** Use only the reviewed runtime, never the quarantined legacy vendor tree. */
	public static function load_runtime(): bool {
		$root = realpath( BIL_WP_DIR . 'runtime/vendor' );
		if ( false === $root || ! is_readable( $root . '/autoload.php' ) || ! is_readable( $root . '/composer/installed.php' ) ) {
			return false;
		}
		$metadata = require $root . '/composer/installed.php';
		$versions = $metadata['versions'] ?? array();
		if ( '1.33' !== ltrim( $versions['setasign/tfpdf']['pretty_version'] ?? '', 'v' ) ||
			'6.0.1' !== ltrim( $versions['chillerlan/php-qrcode']['pretty_version'] ?? '', 'v' ) ) {
			return false;
		}
		require_once $root . '/autoload.php';
		foreach ( array( tFPDF::class, TTFontFile::class, chillerlan\QRCode\QRCode::class, chillerlan\QRCode\QROptions::class ) as $class ) {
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
	private static function draw_text( tFPDF $document, string $text, float $x, float $baseline, float $max_size, float $max_width, bool $center, array $color = array( 7, 26, 80 ), float $min_size = 10 ): void {
		$document->SetFontSize( $max_size );
		$width = $document->GetStringWidth( $text );
		if ( $width <= 0 ) {
			throw new RuntimeException( 'invalid_text_width' );
		}
		$size = min( $max_size, floor( $max_size * $max_width / $width * 4 ) / 4 );
		$document->SetFontSize( $size );
		$width = $document->GetStringWidth( $text );
		if ( $size < $min_size || $width > $max_width ) {
			throw new RuntimeException( 'ticket_text_does_not_fit' );
		}
		$left = $center ? $x - $width / 2 : $x;
		$document->SetTextColor( ...$color );
		$document->Text( $left, $baseline, $text );
	}

	/** Fit long club names into two lines within their own dedicated vertical area. */
	private static function draw_match_team( tFPDF $document, string $name, float $baseline ): void {
		$white = array( 255, 255, 255 );
		$document->SetFontSize( 12 );
		$width = $document->GetStringWidth( $name );
		$words = explode( ' ', $name );
		if ( $width <= 96 || count( $words ) < 2 ) {
			self::draw_text( $document, $name, 12, $baseline, 23, 96, false, $white, 8 );
			return;
		}
		// Break at the word boundary nearest half the measured width.
		$left        = array_shift( $words );
		$space_width = $document->GetStringWidth( ' ' );
		$left_width  = $document->GetStringWidth( $left );
		$remaining   = count( $words );
		while ( $remaining > 1 ) {
			$next_width = $left_width + $space_width + $document->GetStringWidth( $words[0] );
			if ( abs( $next_width - $width / 2 ) >= abs( $left_width - $width / 2 ) ) {
				break;
			}
			$left       = $left . ' ' . array_shift( $words );
			$left_width = $next_width;
			--$remaining;
		}
		// Seven millimetres between baselines leaves room for ascenders and descenders.
		self::draw_text( $document, $left, 12, $baseline - 3, 16, 96, false, $white, 8 );
		self::draw_text( $document, implode( ' ', $words ), 12, $baseline + 4, 16, 96, false, $white, 8 );
	}

	/** Draw a standards-encoded vector QR, including a four-module quiet zone. */
	private static function draw_qr( tFPDF $document, string $credential ): void {
		$options = new chillerlan\QRCode\QROptions(
			array(
				'eccLevel'      => 'M',
				'addQuietzone'  => true,
				'quietzoneSize' => 4,
			)
		);
		$matrix  = ( new chillerlan\QRCode\QRCode( $options ) )->addByteSegment( $credential )->getQRMatrix()->getBooleanMatrix();
		$count   = count( $matrix );
		if ( $count < 29 || $count > 65 ) {
			throw new RuntimeException( 'invalid_qr_matrix' );
		}
		$side = 43;
		$left = 122;
		$top  = 22.5;
		$unit = $side / $count;
		$document->SetFillColor( 255, 255, 255 );
		$document->Rect( $left, $top, $side, $side, 'F' );
		$document->SetFillColor( 0, 0, 0 );
		foreach ( $matrix as $y => $row ) {
			if ( count( $row ) !== $count ) {
				throw new RuntimeException( 'invalid_qr_matrix' );
			}
			foreach ( $row as $x => $dark ) {
				if ( $dark ) {
					$document->Rect( $left + $x * $unit, $top + $y * $unit, $unit, $unit, 'F' );
				}
			}
		}
	}
}
