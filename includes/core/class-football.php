<?php
/** Native team posts and user relationships. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Football {
	private const DAYS = array( 'Mandag', 'Tirsdag', 'Onsdag', 'Torsdag', 'Fredag', 'Lørdag', 'Søndag' );

	public static function register(): void {
		self::register_matches();
		foreach ( array( 'phone', 'position', 'photo', 'public_contact' ) as $field ) {
			register_meta(
				'user',
				'bil_' . $field,
				array(
					'type'              => 'photo' === $field ? 'integer' : ( 'public_contact' === $field ? 'boolean' : 'string' ),
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => 'photo' === $field ? 'absint' : ( 'public_contact' === $field ? 'rest_sanitize_boolean' : 'sanitize_text_field' ),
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
				'rewrite'      => array( 'slug' => 'lag' ),
				'supports'     => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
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
			}
		);
		add_action( 'save_post_bil_team', array( self::class, 'save' ) );
		add_action( 'show_user_profile', array( self::class, 'profile' ) );
		add_action( 'edit_user_profile', array( self::class, 'profile' ) );
		add_action( 'personal_options_update', array( self::class, 'save_profile' ) );
		add_action( 'edit_user_profile_update', array( self::class, 'save_profile' ) );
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
				'rewrite'      => array( 'slug' => 'kamp' ),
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
	}

	public static function save_match( int $id ): void {
		if ( ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ! isset( $_POST['bil_match_nonce'] ) || ! is_string( $_POST['bil_match_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bil_match_nonce'] ) ), 'bil_match_save' ) ) {
			return;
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
		$users = get_users( array( 'orderby' => 'display_name' ) );
		foreach ( array(
			'coaches'  => 'Trenere',
			'managers' => 'Lagledere',
		) as $key => $label ) {
			$ids = (array) get_post_meta( $post->ID, 'bil_team_' . $key, true );
			echo '<fieldset><legend><strong>' . esc_html( $label ) . '</strong></legend>';
			foreach ( $users as $user ) {
				echo '<label style="display:block"><input type="checkbox" name="bil_' . esc_attr( $key ) . '[]" value="' . esc_attr( $user->ID ) . '"' . checked( in_array( (int) $user->ID, array_map( 'intval', $ids ), true ), true, false ) . '> ' . esc_html( $user->display_name ) . '</label>';
			}
			echo '</fieldset>';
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
			const rows = document.getElementById('bil-training');
			let index = rows.children.length;
			document.getElementById('bil-add-training').addEventListener('click', function () {
				rows.insertAdjacentHTML('beforeend', document.getElementById('bil-training-template').innerHTML.replaceAll('__INDEX__', String(index++)));
			});
			rows.addEventListener('click', function (event) {
				if (event.target.matches('.bil-remove-training')) event.target.closest('.bil-training-row').remove();
			});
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
		foreach ( array( 'coaches', 'managers', 'training' ) as $key ) {
			$value = wp_unslash( $_POST[ 'bil_' . $key ] ?? array() );
			if ( 'training' === $key && is_array( $value ) && count( self::training( $value ) ) !== count( $value ) ) {
				add_filter( 'redirect_post_location', static fn( $url ) => add_query_arg( 'bil_training_invalid', '1', $url ) );
				continue;
			}
			update_post_meta( $id, 'bil_team_' . $key, $value );
		}
	}

	public static function profile( WP_User $user ): void {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		wp_nonce_field( 'bil_profile_save', 'bil_profile_nonce' );
		echo '<h2>Klubbopplysninger</h2><table class="form-table">';
		foreach ( array(
			'phone'    => 'Telefon',
			'position' => 'Verv i klubben',
			'photo'    => 'Profilbilde (medie-ID)',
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
	}

	public static function save_profile( int $id ): void {
		if ( ! current_user_can( 'edit_user', $id ) || ! isset( $_POST['bil_profile_nonce'] ) || ! is_string( $_POST['bil_profile_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bil_profile_nonce'] ) ), 'bil_profile_save' ) ) {
			return;
		}
		foreach ( array( 'phone', 'position', 'photo' ) as $key ) {
			$value = sanitize_text_field( wp_unslash( $_POST[ 'bil_' . $key ] ?? '' ) );
			update_user_meta( $id, 'bil_' . $key, 'photo' === $key ? absint( $value ) : $value );
		}
		update_user_meta( $id, 'bil_public_contact', isset( $_POST['bil_public_contact'] ) ? '1' : '0' );
	}
}
