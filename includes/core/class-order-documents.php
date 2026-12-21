<?php
/** Customer order information and official withdrawal form. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Order_Documents {
	private const META   = '_bil_order_documents';
	private const SENT   = '_bil_withdrawal_form_sent';
	private const FORM   = 'assets/legal/angreskjema-q-0319b-2023.pdf';
	private const EMAILS = array( 'customer_on_hold_order', 'customer_processing_order', 'customer_completed_order', 'customer_invoice' );

	public static function register(): void {
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'capture' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'capture_store_api' ) );
		add_filter( 'woocommerce_email_attachments', array( self::class, 'attachments' ), 10, 3 );
		add_filter( 'woocommerce_mail_callback', array( self::class, 'mail_callback' ), 50, 2 );
		add_filter( 'woocommerce_email_enabled_customer_new_account', array( self::class, 'show_email_login' ), 10, 3 );
		add_action( 'woocommerce_email_customer_details', array( self::class, 'order_information' ), 99, 4 );
		add_filter( 'woocommerce_email_heading_customer_completed_order', array( self::class, 'completed_heading' ) );
		add_filter( 'woocommerce_email_subject_customer_completed_order', array( self::class, 'completed_subject' ), 10, 2 );
	}

	/** A completed order may contain pickup goods, digital tickets, or both. */
	public static function completed_heading(): string {
		return __( 'Ordren din er ferdigbehandlet', 'bjornevatn-il' );
	}

	public static function completed_subject( string $subject, $order ): string {
		if ( ! $order instanceof WC_Order ) {
			return $subject;
		}
		/* translators: %s: order number. */
		return sprintf( __( 'Ordre #%s er ferdigbehandlet – Bjørnevatn IL', 'bjornevatn-il' ), $order->get_order_number() );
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

	/** Preserve only the purchase-time form decision; no duplicate terms text. */
	public static function capture( WC_Order $order ): void {
		if ( $order->meta_exists( self::META ) ) {
			return;
		}
		$order->add_meta_data(
			self::META,
			array( 'form' => self::needs_form( $order ) ? self::FORM : '' ),
			true
		);
	}

	public static function capture_store_api( WC_Order $order ): void {
		self::capture( $order );
		$order->save_meta_data();
	}

	private static function customer_order_email( string $email_id, $order ): bool {
		return in_array( $email_id, self::EMAILS, true ) && $order instanceof WC_Order;
	}

	/** Existing synchronous WooCommerce mail flow; preserve other plugins' attachments. */
	public static function attachments( array $attachments, string $email_id, $order ): array {
		if ( ! self::customer_order_email( $email_id, $order ) || 'yes' === $order->get_meta( self::SENT, true, 'edit' ) ) {
			return $attachments;
		}
		$record = $order->get_meta( self::META, true, 'edit' );
		if ( ( is_array( $record ) && self::FORM === ( $record['form'] ?? null ) ) || self::needs_form( $order ) ) {
			$path = BIL_WP_DIR . self::FORM;
			if ( is_readable( $path ) ) {
				$attachments[] = $path;
			} else {
				wc_get_logger()->error( 'Withdrawal form missing from plugin package.', array( 'source' => 'bil-order-documents' ) );
			}
		}
		return array_unique( $attachments );
	}

	/** Track only successful native deliveries, never simply rendering/previewing an email. */
	public static function mail_callback( $callback, $email ) {
		if ( ! $email instanceof WC_Email || ! self::customer_order_email( $email->id, $email->object ) ) {
			return $callback;
		}
		$order = $email->object;
		return static function ( $to, $subject, $message, $headers, $attachments ) use ( $callback, $order ) {
			$path = BIL_WP_DIR . self::FORM;
			$sent = $callback( $to, $subject, $message, $headers, $attachments );
			if ( $sent && $to === $order->get_billing_email() && in_array( $path, (array) $attachments, true ) ) {
				$order->update_meta_data( self::SENT, 'yes' );
				$order->save_meta_data();
			}
			return $sent;
		};
	}

	/** Present the supported email login without changing the internal WordPress account ID or reset URL. */
	public static function show_email_login( $enabled, $user, $email ) {
		if ( $email instanceof WC_Email_Customer_New_Account && $user instanceof WP_User && is_email( $user->user_email ) ) {
			$email->user_login = $user->user_email;
		}
		return $enabled;
	}

	/** A shared, readable near-footer notice for all customer order confirmations. */
	public static function order_information( $order, bool $sent_to_admin, bool $plain_text, $email ): void {
		if ( $sent_to_admin || ! $email instanceof WC_Email || ! self::customer_order_email( $email->id, $order ) ) {
			return;
		}
		$paragraphs = array(
			__( 'Levering: Fysiske varer hentes på avtalt utleveringssted. Du får beskjed når de er klare. Med mindre annet er avtalt, leveres varer uten unødig opphold og senest innen 30 dager. Billetter og sesongkort leveres digitalt etter betaling.', 'bjornevatn-il' ),
			__( 'Angrerett: For kjøp som omfattes av angrerettloven, har du 14 dagers angrerett fra mottak av varer eller fra avtaleinngåelse for tjenester. Angreskjema følger med ved slike kjøp. Bruk skjemaet eller send en tydelig melding til post@bjornevatn-il.no før fristen utløper. Returner varer til Bjørnevatn Idrettslag, Egne Hjems vei 44, 9910 Bjørnevatn, innen 14 dager etter meldingen. Du dekker direkte returkostnader. Vi tilbakebetaler kjøpesummen og eventuell standard leveringskostnad innen 14 dager etter meldingen, normalt med samme betalingsmåte og uten gebyr. Ved varer kan vi vente til varen er mottatt eller retur er dokumentert. Du kan bli ansvarlig for verdireduksjon ved håndtering utover det som er nødvendig for å undersøke varen.', 'bjornevatn-il' ),
			__( 'Ved billettkjøp: Lovfestet angrerett gjelder ikke for billetter og sesongkort til sportsarrangementer med fastsatt dato eller periode når vilkårene i angrerettloven § 22 er oppfylt. Eventuell avtalt refusjonsrett og lovfestede rettigheter ved avlysning, endring eller mangel gjelder fortsatt. Angreretten kan også være unntatt for varer som er fremstilt etter dine spesifikasjoner.', 'bjornevatn-il' ),
			__( 'Reklamasjon og klager: Kontakt post@bjornevatn-il.no ved feil, mangler eller forsinkelser. For fysiske varer er reklamasjonsfristen normalt to år, eller fem år for varer ment å vare vesentlig lenger. Du må reklamere innen rimelig tid; to måneder fra oppdagelsen er alltid tilstrekkelig. Tvister kan bringes inn til Forbrukertilsynet for mekling (www.forbrukertilsynet.no).', 'bjornevatn-il' ),
		);
		$terms_id   = wc_terms_and_conditions_page_id();
		$links      = array(
			__( 'Salgsbetingelser', 'bjornevatn-il' )    => $terms_id > 0 ? get_permalink( $terms_id ) : false,
			__( 'Personvernerklæring', 'bjornevatn-il' ) => get_privacy_policy_url(),
		);
		if ( $plain_text ) {
			echo "\n" . esc_html( implode( "\n\n", $paragraphs ) ) . "\n";
			foreach ( $links as $label => $url ) {
				if ( $url ) {
					echo esc_html( $label ) . ': ' . esc_url( $url ) . "\n";
				}
			}
			return;
		}
		echo '<div style="font-size:12px;line-height:1.55;color:#646870;margin-top:24px;">';
		foreach ( $paragraphs as $paragraph ) {
			echo '<p style="margin:0 0 10px;">' . esc_html( $paragraph ) . '</p>';
		}
		foreach ( $links as $label => $url ) {
			if ( $url ) {
				echo '<p style="margin:0 0 6px;"><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
			}
		}
		echo '</div>';
	}
}
