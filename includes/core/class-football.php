<?php
/** Native team posts and user relationships. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Football {
	private const DAYS = array( 'Mandag', 'Tirsdag', 'Onsdag', 'Torsdag', 'Fredag', 'Lørdag', 'Søndag' );

	public static function register(): void {
		self::register_matches();
		add_action( 'add_meta_boxes', array( self::class, 'hide_raw_meta_box' ), 99 );
		foreach ( array( 'phone', 'photo', 'public_contact', 'contact_email' ) as $field ) {
			register_meta(
				'user',
				'bil_' . $field,
				array(
					'type'              => 'photo' === $field ? 'integer' : ( 'public_contact' === $field ? 'boolean' : 'string' ),
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => 'photo' === $field ? 'absint' : ( 'public_contact' === $field ? 'rest_sanitize_boolean' : ( 'contact_email' === $field ? 'sanitize_email' : 'sanitize_text_field' ) ),
					'auth_callback'     => static fn( $allowed, $key, $id ) => current_user_can( 'edit_user', $id ),
				)
			);
		}
		add_action(
			'admin_enqueue_scripts',
			static function ( $hook ) {
				if ( in_array( $hook, array( 'profile.php', 'user-edit.php' ), true ) ) {
					wp_enqueue_media();
				} }
		);
		register_post_type(
			'bil_team',
			array(
				'labels'       => array(
					'name'          => 'Lag',
					'singular_name' => 'Lag',
					'add_new_item'  => 'Legg til lag',
				),
				'public'       => true,
				'show_in_rest' => true,
				'has_archive'  => false,
				'rewrite'      => array(
					'slug'       => 'lag',
					'with_front' => false,
				),
				'supports'     => array( 'title', 'editor', 'thumbnail', 'custom-fields', 'page-attributes' ),
			)
		);
		register_post_meta(
			'bil_team',
			'bil_team_fotball_links',
			array(
				'type'              => 'array',
				'single'            => true,
				'default'           => array(),
				'show_in_rest'      => array(
					'schema' => array(
						'items' => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'required'             => array( 'name', 'url' ),
							'properties'           => array_fill_keys( array( 'name', 'url' ), array( 'type' => 'string' ) ),
						),
					),
				),
				'sanitize_callback' => array( self::class, 'fotball_links' ),
				'auth_callback'     => static fn( $allowed, $key, $id ) => current_user_can( 'edit_post', $id ),
			)
		);
		$auth = static fn( $allowed, $key, $id ) => current_user_can( 'edit_post', $id );
		foreach ( array( 'level', 'spond' ) as $field ) {
			register_post_meta(
				'bil_team',
				( 'spond' === $field ? '_bil_team_spond' : 'bil_team_level' ),
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => 'level' === $field,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => $auth,
				)
			);
		}
		foreach ( array( 'coaches', 'managers' ) as $field ) {
			register_post_meta(
				'bil_team',
				'bil_team_' . $field,
				array(
					'type'              => 'array',
					'single'            => true,
					'default'           => array(),
					'show_in_rest'      => false,
					'sanitize_callback' => array( self::class, 'users' ),
					'auth_callback'     => $auth,
				)
			);
		}
		register_post_meta(
			'bil_team',
			'bil_team_training',
			array(
				'type'              => 'array',
				'single'            => true,
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'training' ),
				'auth_callback'     => $auth,
				'show_in_rest'      => array(
					'schema' => array(
						'items' => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array_fill_keys( array( 'day', 'from', 'to', 'place', 'map' ), array( 'type' => 'string' ) ),
						),
					),
				),
			)
		);
		add_action(
			'add_meta_boxes_bil_team',
			static function () {
				add_meta_box( 'bil_team_details', 'Lagopplysninger', array( self::class, 'render' ), 'bil_team', 'normal', 'high' );
			}
		);
		add_action(
			'admin_notices',
			static function () {
				// Read-only notice; no state change or user-supplied output.
				if ( isset( $_GET['bil_training_invalid'] ) && '1' === $_GET['bil_training_invalid'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					echo '<div class="notice notice-error"><p>Treningstidene ble ikke lagret. Kontroller dag, klokkeslett og sted.</p></div>';
				}
				if ( isset( $_GET['bil_fotball_invalid'] ) && '1' === $_GET['bil_fotball_invalid'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					echo '<div class="notice notice-error"><p>Fotball-lenkene ble ikke lagret. Kontroller lagnavn og HTTPS-lenker til fotball.no.</p></div>';
				}
			}
		);
		add_action( 'deleted_user', array( self::class, 'remove_deleted_user' ) );
		add_action( 'save_post_bil_team', array( self::class, 'save' ) );
		add_action( 'show_user_profile', array( self::class, 'profile' ) );
		add_action( 'edit_user_profile', array( self::class, 'profile' ) );
		add_action( 'personal_options_update', array( self::class, 'save_profile' ) );
		add_action( 'edit_user_profile_update', array( self::class, 'save_profile' ) );
	}

	public static function fotball_url( $value ): string {
		$url = is_string( $value ) ? esc_url_raw( $value, array( 'https' ) ) : '';
		return 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) && in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), array( 'fotball.no', 'www.fotball.no' ), true ) ? $url : '';
	}

	public static function fotball_links( $value ): array {
		$result = array();
		foreach ( is_array( $value ) ? $value : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name = is_string( $row['name'] ?? null ) ? sanitize_text_field( $row['name'] ) : '';
			$url  = self::fotball_url( $row['url'] ?? '' );
			if ( '' !== $name && '' !== $url ) {
				$result[] = array(
					'name' => $name,
					'url'  => $url,
				);
			}
		}
		return $result;
	}

	public static function migrate_fotball_links(): void {
		foreach ( self::teams() as $team ) {
			$url = self::fotball_url( get_post_meta( $team->ID, 'bil_team_fotball_url', true ) );
			if ( '' === $url || metadata_exists( 'post', $team->ID, 'bil_team_fotball_links' ) ) {
				continue;
			}
			$name = sanitize_text_field( $team->post_title );
			$rows = array(
				array(
					'name' => '' !== $name ? $name : 'Min Fotball',
					'url'  => $url,
				),
			);
			if ( ! update_post_meta( $team->ID, 'bil_team_fotball_links', wp_slash( $rows ) ) ) {
				throw new RuntimeException( 'fotball_links_migration_failed' );
			}
		}
	}

	private static function fotball_row( $index, array $row ): void {
		$name = 'bil_fotball_links[' . $index . ']';
		echo '<div class="bil-fotball-row" style="display:flex;flex-wrap:wrap;gap:8px;margin:8px 0">';
		echo '<label>Lagnavn <input type="text" name="' . esc_attr( $name . '[name]' ) . '" value="' . esc_attr( $row['name'] ?? '' ) . '" required></label>';
		echo '<label>URL <input type="url" class="regular-text" name="' . esc_attr( $name . '[url]' ) . '" value="' . esc_attr( $row['url'] ?? '' ) . '" required></label>';
		echo '<button type="button" class="button bil-remove-fotball">Fjern</button></div>';
	}

	public static function hide_raw_meta_box(): void {
		foreach ( array( 'bil_team', 'bil_match' ) as $type ) {
			remove_meta_box( 'postcustom', $type, 'normal' );
		}
	}

	private static function register_matches(): void {
		register_post_type(
			'bil_match',
			array(
				'labels'       => array(
					'name'          => 'Kamper',
					'singular_name' => 'Kamp',
					'add_new_item'  => 'Legg til kamp',
				),
				'public'       => true,
				'show_in_rest' => true,
				'has_archive'  => false,
				'rewrite'      => array(
					'slug'       => 'kamp',
					'with_front' => false,
				),
				'supports'     => array( 'title', 'custom-fields' ),
			)
		);
		foreach ( self::match_fields() as $key => $label ) {
			$integer = in_array( $key, array( 'start', 'team' ), true );
			register_post_meta(
				'bil_match',
				'bil_match_' . $key,
				array(
					'type'              => $integer ? 'integer' : 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'team' === $key ? array( self::class, 'match_team' ) : ( $integer ? 'absint' : 'sanitize_text_field' ),
					'auth_callback'     => static fn( $allowed, $key, $id ) => current_user_can( 'edit_post', $id ),
				)
			);
		}
		register_post_meta(
			'bil_match',
			'bil_match_ticketed',
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => false,
				'show_in_rest'      => true,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'auth_callback'     => static fn( $allowed, $key, $id ) => current_user_can( 'edit_post', $id ),
			)
		);
		add_action(
			'add_meta_boxes_bil_match',
			static function () {
				add_meta_box( 'bil_match_details', 'Kampopplysninger', array( self::class, 'render_match' ), 'bil_match', 'normal', 'high' );
			}
		);
		add_action( 'save_post_bil_match', array( self::class, 'save_match' ) );
	}

	private static function match_fields(): array {
		return array(
			'home'        => 'Hjemmelag',
			'away'        => 'Bortelag',
			'start'       => 'Kampstart',
			'venue'       => 'Bane',
			'competition' => 'Serie / cup',
			'team'        => 'BIL-lag',
		);
	}

	public static function match_team( $value ): int {
		$id = absint( $value );
		return 'bil_team' === get_post_type( $id ) && $id ? $id : 0;
	}

	public static function render_match( WP_Post $post ): void {
		wp_nonce_field( 'bil_match_save', 'bil_match_nonce' );
		foreach ( self::match_fields() as $key => $label ) {
			$name  = 'bil_match_' . $key;
			$value = get_post_meta( $post->ID, $name, true );
			echo '<p><label for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label><br>';
			if ( 'team' === $key ) {
				echo '<select id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '"><option value="0">Velg lag</option>';
				foreach ( get_posts(
					array(
						'post_type'   => 'bil_team',
						'post_status' => 'publish',
						'numberposts' => -1,
						'orderby'     => 'title',
						'order'       => 'ASC',
					)
				) as $team ) {
					echo '<option value="' . esc_attr( $team->ID ) . '"' . selected( $value, $team->ID, false ) . '>' . esc_html( $team->post_title ) . '</option>';
				}
				echo '</select>';
			} else {
				$type = 'start' === $key ? 'datetime-local' : 'text';
				if ( 'start' === $key ) {
					$value = $value ? wp_date( 'Y-m-d\TH:i', (int) $value ) : '';
				}
				echo '<input class="regular-text" type="' . esc_attr( $type ) . '" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
			}
			echo '</p>';
		}
		echo '<input type="hidden" name="bil_match_ticketed_present" value="1">';
		echo '<p><label><input type="checkbox" name="bil_match_ticketed" value="1"' . checked( get_post_meta( $post->ID, 'bil_match_ticketed', true ), '1', false ) . '> ' . esc_html__( 'Billettkamp – sesongkort gjelder', 'bjornevatn-il' ) . '</label></p>';
	}

	/** Earliest explicitly ticketed match in an inclusive UTC timestamp window. */
	public static function first_ticketed_kickoff( int $from, int $until ): ?int {
		if ( $from <= 0 || $until < $from ) {
			return null;
		}
		$query = new WP_Query(
			array(
				'post_type'      => 'bil_match',
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'meta_key'       => 'bil_match_start',
				'orderby'        => array( 'meta_value_num' => 'ASC', 'ID' => 'ASC' ),
				'meta_query'     => array(
					array(
						'key'     => 'bil_match_ticketed',
						'value'   => '1',
						'compare' => '=',
					),
					array(
						'key'     => 'bil_match_start',
						'value'   => array( $from, $until ),
						'compare' => 'BETWEEN',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		return $query->posts ? (int) get_post_meta( $query->posts[0], 'bil_match_start', true ) : null;
	}

	public static function save_match( int $id ): void {
		if ( ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ! isset( $_POST['bil_match_nonce'] ) || ! is_string( $_POST['bil_match_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bil_match_nonce'] ) ), 'bil_match_save' ) ) {
			return;
		}
		if ( isset( $_POST['bil_match_ticketed_present'] ) && '1' === $_POST['bil_match_ticketed_present'] ) {
			update_post_meta( $id, 'bil_match_ticketed', isset( $_POST['bil_match_ticketed'] ) && '1' === $_POST['bil_match_ticketed'] ? 1 : 0 );
		}
		foreach ( self::match_fields() as $key => $label ) {
			$name = 'bil_match_' . $key;
			if ( ! isset( $_POST[ $name ] ) || ! is_string( $_POST[ $name ] ) ) {
				continue;
			}
			$value = sanitize_text_field( wp_unslash( $_POST[ $name ] ) );
			if ( '' === $value || ( 'team' === $key && '0' === $value ) ) {
				delete_post_meta( $id, $name );
				continue;
			}
			if ( 'start' === $key ) {
				$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, wp_timezone() );
				if ( ! $date || $date->format( 'Y-m-d\TH:i' ) !== $value ) {
					continue;
				}
				$value = $date->getTimestamp();
			}
			update_post_meta( $id, $name, $value );
		}
	}

	public static function users( $value ): array {
		return array_values( array_unique( array_filter( array_map( 'absint', is_array( $value ) ? $value : array() ), static fn( $id ) => $id && get_userdata( $id ) ) ) );
	}

	public static function training( $value ): array {
		$result = array();
		foreach ( is_array( $value ) ? $value : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$row   = array_map( static fn( $v ) => is_string( $v ) ? sanitize_text_field( $v ) : '', $row );
			$day   = $row['day'] ?? '';
			$from  = $row['from'] ?? '';
			$to    = $row['to'] ?? '';
			$place = $row['place'] ?? '';
			if ( ! in_array( $day, self::DAYS, true ) || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $from ) || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $to ) || $from >= $to || '' === $place ) {
				continue;
			}
			$result[] = array(
				'day'   => $day,
				'from'  => $from,
				'to'    => $to,
				'place' => $place,
				'map'   => esc_url_raw( $row['map'] ?? '', array( 'https', 'http' ) ),
			);
		}
		return $result;
	}

	private static function training_row( $index, array $row ): void {
		$name = 'bil_training[' . $index . ']';
		echo '<div class="bil-training-row" style="display:flex;flex-wrap:wrap;gap:8px;margin:8px 0">';
		echo '<select aria-label="Dag" name="' . esc_attr( $name . '[day]' ) . '">';
		foreach ( self::DAYS as $day ) {
			echo '<option' . selected( $row['day'] ?? '', $day, false ) . '>' . esc_html( $day ) . '</option>';
		}
		echo '</select>';
		foreach ( array(
			'from'  => 'Fra',
			'to'    => 'Til',
			'place' => 'Sted',
			'map'   => 'Google Maps-lenke',
		) as $key => $label ) {
			$type = in_array( $key, array( 'from', 'to' ), true ) ? 'time' : ( 'map' === $key ? 'url' : 'text' );
			echo '<label>' . esc_html( $label ) . ' <input type="' . esc_attr( $type ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '" value="' . esc_attr( $row[ $key ] ?? '' ) . '"></label>';
		}
		echo '<button type="button" class="button bil-remove-training">Fjern</button></div>';
	}

	public static function render( WP_Post $post ): void {
		wp_nonce_field( 'bil_team_save', 'bil_team_nonce' );
		$level = get_post_meta( $post->ID, 'bil_team_level', true );
		echo '<p><label>Nivå <select name="bil_level">';
		foreach ( array(
			'children' => 'Barn',
			'youth'    => 'Ungdom',
			'senior'   => 'Senior',
		) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $level, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></p><p><label>Spond-kode <input name="bil_spond" value="' . esc_attr( get_post_meta( $post->ID, '_bil_team_spond', true ) ) . '"></label></p>';
		echo '<h3>Min Fotball / Fotball.no</h3><input type="hidden" name="bil_fotball_links_present" value="1"><div id="bil-fotball">';
		foreach ( self::fotball_links( get_post_meta( $post->ID, 'bil_team_fotball_links', true ) ) as $index => $row ) {
			self::fotball_row( $index, $row );
		}
		echo '</div><template id="bil-fotball-template">';
		self::fotball_row( '__INDEX__', array() );
		echo '</template><button type="button" class="button" id="bil-add-fotball">Legg til lag</button>';
		$users   = get_users(
			array(
				'orderby' => 'display_name',
				'fields'  => array( 'ID', 'display_name' ),
			)
		);
		$options = array();
		foreach ( $users as $user ) {
			$options[ $user->ID ] = $user->display_name;
		}
		foreach ( array(
			'coaches'  => 'Trenere',
			'managers' => 'Lagadministratorer',
		) as $key => $label ) {
			self::relationship_picker( 'bil_' . $key, $label, $options, (array) get_post_meta( $post->ID, 'bil_team_' . $key, true ) );
		}
		echo '<h3>Treningstider</h3><div id="bil-training">';
		$rows = (array) get_post_meta( $post->ID, 'bil_team_training', true );
		foreach ( $rows as $index => $row ) {
			if ( is_array( $row ) ) {
				self::training_row( $index, $row );
			}
		}
		echo '</div><template id="bil-training-template">';
		self::training_row( '__INDEX__', array() );
		echo '</template><button type="button" class="button" id="bil-add-training">Legg til trening</button>';
		?>
		<script>
		(function () {
			for (const type of ['training', 'fotball']) {
				const rows = document.getElementById('bil-' + type);
				let index = rows.children.length;
				document.getElementById('bil-add-' + type).addEventListener('click', function () {
					rows.insertAdjacentHTML('beforeend', document.getElementById('bil-' + type + '-template').innerHTML.replaceAll('__INDEX__', String(index++)));
				});
				rows.addEventListener('click', function (event) {
					if (event.target.matches('.bil-remove-' + type)) event.target.closest('.bil-' + type + '-row').remove();
				});
			}
		})();
		</script>
		<?php
	}

	public static function save( int $id ): void {
		if ( ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ! isset( $_POST['bil_team_nonce'] ) || ! is_string( $_POST['bil_team_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bil_team_nonce'] ) ), 'bil_team_save' ) ) {
			return;
		}
		$level = sanitize_text_field( wp_unslash( $_POST['bil_level'] ?? '' ) );
		if ( in_array( $level, array( 'children', 'youth', 'senior' ), true ) ) {
			update_post_meta( $id, 'bil_team_level', $level );
		}
		update_post_meta( $id, '_bil_team_spond', sanitize_text_field( wp_unslash( $_POST['bil_spond'] ?? '' ) ) );
		if ( isset( $_POST['bil_fotball_links_present'] ) ) {
			$raw  = wp_unslash( $_POST['bil_fotball_links'] ?? array() );
			$rows = self::fotball_links( $raw );
			if ( is_array( $raw ) && count( $rows ) === count( $raw ) ) {
				update_post_meta( $id, 'bil_team_fotball_links', wp_slash( $rows ) );
			} else {
				add_filter( 'redirect_post_location', static fn( $url ) => add_query_arg( 'bil_fotball_invalid', '1', $url ) );
			}
		}
		foreach ( array( 'coaches', 'managers', 'training' ) as $key ) {
			$value = wp_unslash( $_POST[ 'bil_' . $key ] ?? array() );
			if ( 'training' === $key && is_array( $value ) && count( self::training( $value ) ) !== count( $value ) ) {
				add_filter( 'redirect_post_location', static fn( $url ) => add_query_arg( 'bil_training_invalid', '1', $url ) );
				continue;
			}
			update_post_meta( $id, 'bil_team_' . $key, $value );
		}
	}

	private static function relationship_picker( string $name, string $label, array $options, array $selected ): void {
		echo '<fieldset class="bil-relationship-picker" style="margin:16px 0;min-width:0;max-width:100%"><legend style="font-size:14px;line-height:1.5;margin-bottom:8px"><strong>' . esc_html( $label ) . '</strong></legend>';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '_present" value="1"><div class="bil-selected" style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:10px">';
		foreach ( $options as $id => $title ) {
			if ( in_array( (int) $id, array_map( 'intval', $selected ), true ) ) {
				echo '<label style="display:inline-flex;align-items:center;gap:8px;padding:6px 10px;background:#fff;border:1px solid #c3c4c7;border-radius:4px"><input style="margin:0" type="checkbox" checked name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $id ) . '"> ' . esc_html( $title ) . '</label>';
			}
		}
		echo '</div><input type="search" class="bil-search" style="width:100%;max-width:420px;box-sizing:border-box" placeholder="Søk og legg til …" aria-label="' . esc_attr( $label ) . '"><div class="bil-options" hidden style="max-height:180px;overflow:auto">';
		foreach ( $options as $id => $title ) {
			echo '<button type="button" class="button bil-add-option" data-id="' . esc_attr( $id ) . '" style="display:block;margin:3px 0">' . esc_html( $title ) . '</button>';
		}
		echo '</div></fieldset>';
		?>
		<script>
		(function (root) {
			const search = root.querySelector('.bil-search'), options = root.querySelector('.bil-options'), selected = root.querySelector('.bil-selected');
			const name = <?php echo wp_json_encode( $name . '[]', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;
			function filter() {
				const term = search.value.trim().toLocaleLowerCase();
				options.hidden = !term;
				for (const button of options.children) {
					button.style.display = term && button.textContent.toLocaleLowerCase().includes(term) && !Array.from(selected.querySelectorAll('input')).some(input => input.value === button.dataset.id && input.checked) ? 'block' : 'none';
				}
			}
			search.addEventListener('input', filter);
			selected.addEventListener('change', function (event) {
				if (event.target.type === 'checkbox' && !event.target.checked) event.target.closest('label').remove();
				filter();
			});
			options.addEventListener('click', function (event) {
				const button = event.target.closest('.bil-add-option');
				if (!button) return;
				let input = Array.from(selected.querySelectorAll('input')).find(item => item.value === button.dataset.id);
				if (!input) {
					const label = document.createElement('label');
					label.style.cssText = 'display:inline-flex;align-items:center;gap:8px;padding:6px 10px;background:#fff;border:1px solid #c3c4c7;border-radius:4px';
					input = document.createElement('input');
					input.style.margin = '0'; input.type = 'checkbox'; input.name = name; input.value = button.dataset.id;
					label.append(input, document.createTextNode(' ' + button.textContent));
					selected.append(label);
				}
				input.checked = true; search.value = ''; filter(); search.focus();
			});
		})(document.currentScript.previousElementSibling);
		</script>
		<?php
	}

	private static function teams(): array {
		return get_posts(
			array(
				'post_type'   => 'bil_team',
				'post_status' => array_values( get_post_stati() ),
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
	}

	public static function remove_deleted_user( int $id ): void {
		foreach ( self::teams() as $team ) {
			foreach ( array( 'coaches', 'managers' ) as $key ) {
				$meta = 'bil_team_' . $key;
				$ids  = array_map( 'intval', (array) get_post_meta( $team->ID, $meta, true ) );
				if ( in_array( $id, $ids, true ) ) {
					update_post_meta( $team->ID, $meta, array_values( array_diff( $ids, array( $id ) ) ) );
				}
			}
		}
	}

	public static function profile( WP_User $user ): void {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		wp_nonce_field( 'bil_profile_save', 'bil_profile_nonce' );
		echo '<h2>Klubbopplysninger</h2><table class="form-table">';
		foreach ( array(
			'phone'         => 'Telefon',
			'contact_email' => 'Offentlig kontakt-e-post',
			'photo'         => 'Profilbilde (medie-ID)',
		) as $key => $label ) {
			echo '<tr><th><label for="bil_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input class="regular-text" id="bil_' . esc_attr( $key ) . '" name="bil_' . esc_attr( $key ) . '" value="' . esc_attr( get_user_meta( $user->ID, 'bil_' . $key, true ) ) . '"></td></tr>';
		}
		echo '<tr><th></th><td><button type="button" class="button" id="bil-select-photo">Velg profilbilde</button></td></tr>';
		?>
		<script>
		document.getElementById('bil-select-photo').addEventListener('click', function () {
			const frame = wp.media({title: 'Velg profilbilde', library: {type: 'image'}, multiple: false});
			frame.on('select', function () {
				document.getElementById('bil_photo').value = frame.state().get('selection').first().id;
			});
			frame.open();
		});
		</script>
		<?php
		echo '<tr><th>Offentlig kontaktinformasjon</th><td><label><input type="checkbox" name="bil_public_contact" value="1"' . checked( get_user_meta( $user->ID, 'bil_public_contact', true ), '1', false ) . '> Tillat offentlig visning av telefon og e-post</label></td></tr></table>';
		$options  = array();
		$selected = array(
			'coaches'  => array(),
			'managers' => array(),
		);
		foreach ( self::teams() as $team ) {
			if ( ! current_user_can( 'edit_post', $team->ID ) || in_array( $team->post_status, array( 'trash', 'auto-draft' ), true ) ) {
				continue;
			}
			$options[ $team->ID ] = $team->post_title;
			foreach ( array_keys( $selected ) as $key ) {
				if ( in_array( $user->ID, array_map( 'intval', (array) get_post_meta( $team->ID, 'bil_team_' . $key, true ) ), true ) ) {
					$selected[ $key ][] = $team->ID;
				}
			}
		}
		if ( $options ) {
			echo '<h2>Lagtilknytninger</h2>';
			self::relationship_picker( 'bil_profile_coaches', 'Trener for', $options, $selected['coaches'] );
			self::relationship_picker( 'bil_profile_managers', 'Lagadministrator for', $options, $selected['managers'] );
		}
	}

	public static function save_profile( int $id ): void {
		if ( ! current_user_can( 'edit_user', $id ) || ! isset( $_POST['bil_profile_nonce'] ) || ! is_string( $_POST['bil_profile_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bil_profile_nonce'] ) ), 'bil_profile_save' ) ) {
			return;
		}
		foreach ( array( 'phone', 'photo' ) as $key ) {
			$value = sanitize_text_field( wp_unslash( $_POST[ 'bil_' . $key ] ?? '' ) );
			update_user_meta( $id, 'bil_' . $key, 'photo' === $key ? absint( $value ) : $value );
		}
		if ( isset( $_POST['bil_contact_email'] ) && is_string( $_POST['bil_contact_email'] ) ) {
			update_user_meta( $id, 'bil_contact_email', sanitize_email( wp_unslash( $_POST['bil_contact_email'] ) ) );
		}
		update_user_meta( $id, 'bil_public_contact', isset( $_POST['bil_public_contact'] ) ? '1' : '0' );
		foreach ( array( 'coaches', 'managers' ) as $key ) {
			$name = 'bil_profile_' . $key;
			if ( ! isset( $_POST[ $name . '_present' ] ) ) {
				continue;
			}
			$raw = wp_unslash( $_POST[ $name ] ?? array() );
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$wanted = array_map( 'absint', $raw );
			foreach ( self::teams() as $team ) {
				if ( ! current_user_can( 'edit_post', $team->ID ) || in_array( $team->post_status, array( 'trash', 'auto-draft' ), true ) ) {
					continue;
				}
				$meta = 'bil_team_' . $key;
				$ids  = array_map( 'intval', (array) get_post_meta( $team->ID, $meta, true ) );
				$has  = in_array( $id, $ids, true );
				$want = in_array( $team->ID, $wanted, true );
				if ( $has !== $want ) {
					update_post_meta( $team->ID, $meta, $want ? array_merge( $ids, array( $id ) ) : array_values( array_diff( $ids, array( $id ) ) ) );
				}
			}
		}
	}
}
