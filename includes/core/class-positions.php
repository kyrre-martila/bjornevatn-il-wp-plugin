<?php
/** Club positions are independent of WordPress access roles. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Positions {
	public const TAXONOMY = 'bil_position';

	public static function install_defaults(): void {
		self::register();
		$groups = array(
			'board' => array( 'Styret', array(
				'chairperson'                 => 'Styreleder',
				'secretary'                   => 'Sekretær',
				'sporting-leader-senior'       => 'Sportslig leder senior',
				'administrative-leader-senior' => 'Administrativ leder senior',
				'sporting-leader-youth'        => 'Sportslig leder aldersbestemt',
				'administrative-leader-youth'  => 'Administrativ leder aldersbestemt',
				'facilities-manager'          => 'Anleggsansvarlig',
			) ),
			'other' => array( 'Andre verv', array() ),
		);
		foreach ( $groups as $slug => $group ) {
			$parent = self::ensure_term( $slug, $group[0], 0 );
			$order  = 0;
			foreach ( $group[1] as $child_slug => $name ) {
				$id = self::ensure_term( $child_slug, $name, $parent );
				if ( ! metadata_exists( 'term', $id, 'bil_position_order' ) ) {
					$result = add_term_meta( $id, 'bil_position_order', ++$order, true );
					if ( ! $result || is_wp_error( $result ) ) {
						throw new RuntimeException( 'position_order_install_failed' );
					}
				} else {
					++$order;
				}
			}
		}
	}

	private static function ensure_term( string $slug, string $name, int $parent ): int {
		$result = term_exists( $slug, self::TAXONOMY, $parent );
		if ( ! $result ) {
			$result = wp_insert_term( $name, self::TAXONOMY, array( 'slug' => $slug, 'parent' => $parent ) );
		}
		if ( is_wp_error( $result ) || empty( $result['term_id'] ) ) {
			throw new RuntimeException( 'position_install_failed' );
		}
		return (int) $result['term_id'];
	}

	public static function register(): void {
		register_taxonomy(
			self::TAXONOMY,
			'user',
			array(
				'label'                 => 'Verv',
				'hierarchical'          => true,
				'public'                => false,
				'show_ui'               => true,
				'show_in_rest'          => false,
				'show_in_nav_menus'     => false,
				'rewrite'               => false,
				'query_var'             => false,
				'update_count_callback' => '_update_generic_term_count',
				'capabilities'          => array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), 'manage_options' ),
			)
		);
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'sort_assets' ) );
		add_action( 'wp_ajax_bil_sort_positions', array( self::class, 'save_order' ) );
		add_action( 'show_user_profile', array( self::class, 'profile' ) );
		add_action( 'edit_user_profile', array( self::class, 'profile' ) );
		add_action( 'personal_options_update', array( self::class, 'save_profile' ) );
		add_action( 'edit_user_profile_update', array( self::class, 'save_profile' ) );
		add_action( 'delete_user', array( self::class, 'remove_user' ) );
		add_filter( 'manage_edit-bil_position_columns', array( self::class, 'columns' ) );
		add_filter( 'manage_bil_position_custom_column', array( self::class, 'column' ), 10, 3 );
		add_action( 'bil_position_edit_form_fields', array( self::class, 'edit_fields' ) );
		add_action( 'edited_bil_position', array( self::class, 'save_term' ) );
	}

	public static function columns( array $columns ): array {
		unset( $columns['posts'] );
		$columns['bil_holders'] = 'Personer';
		$columns['bil_order']   = 'Rekkefølge';
		return $columns;
	}

	public static function column( string $output, string $column, int $id ): string {
		if ( 'bil_order' === $column ) {
			return esc_html( (string) get_term_meta( $id, 'bil_position_order', true ) );
		}
		if ( 'bil_holders' !== $column ) {
			return $output;
		}
		$ids = get_objects_in_term( $id, self::TAXONOMY );
		if ( is_wp_error( $ids ) ) {
			return '';
		}
		$names = array();
		foreach ( $ids as $user_id ) {
			$user = get_userdata( (int) $user_id );
			if ( $user && current_user_can( 'edit_user', $user->ID ) ) {
				$names[] = esc_html( $user->display_name );
			}
		}
		return implode( ', ', $names );
	}

	public static function edit_fields( WP_Term $term ): void {
		$ids = get_objects_in_term( $term->term_id, self::TAXONOMY );
		if ( is_wp_error( $ids ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<tr class="form-field">
			<th scope="row">Personer</th>
			<td>
				<?php wp_nonce_field( 'bil_position_edit_' . $term->term_id, 'bil_position_edit_nonce' ); ?>
				<fieldset>
				<?php
				foreach ( get_users( array( 'orderby' => 'display_name', 'fields' => array( 'ID', 'display_name' ) ) ) as $user ) {
					if ( current_user_can( 'edit_user', $user->ID ) ) {
						echo '<label style="display:block"><input type="checkbox" name="bil_position_users[]" value="' . esc_attr( $user->ID ) . '"' . checked( in_array( (int) $user->ID, array_map( 'intval', $ids ), true ), true, false ) . '> ' . esc_html( $user->display_name ) . '</label>';
					}
				}
				?>
				</fieldset>
			</td>
		</tr>
		<?php
	}

	public static function save_term( int $id ): void {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['bil_position_edit_nonce'] ) || ! is_string( $_POST['bil_position_edit_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bil_position_edit_nonce'] ) ), 'bil_position_edit_' . $id ) ) {
			return;
		}
		$raw   = wp_unslash( $_POST['bil_position_users'] ?? array() );
		if ( ! is_array( $raw ) ) {
			return;
		}
		$wanted = array();
		foreach ( $raw as $value ) {
			if ( ! is_string( $value ) || ! ctype_digit( $value ) || ! get_userdata( (int) $value ) || ! current_user_can( 'edit_user', (int) $value ) ) {
				return;
			}
			$wanted[] = (int) $value;
		}
		$current = get_objects_in_term( $id, self::TAXONOMY );
		if ( is_wp_error( $current ) ) {
			return;
		}
		$current = array_map( 'intval', $current );
		foreach ( array_diff( $wanted, $current ) as $user_id ) {
			wp_add_object_terms( $user_id, $id, self::TAXONOMY );
		}
		foreach ( array_diff( $current, $wanted ) as $user_id ) {
			if ( current_user_can( 'edit_user', $user_id ) ) {
				wp_remove_object_terms( $user_id, $id, self::TAXONOMY );
			}
		}
	}

	public static function sort_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Du har ikke tilgang.' );
		}
		$terms = get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false ) );
		if ( is_wp_error( $terms ) ) {
			wp_die( 'Kunne ikke hente verv.' );
		}
		$groups = array();
		foreach ( $terms as $term ) {
			$groups[ $term->parent ][] = $term;
		}
		echo '<div class="wrap"><h1>Rekkefølge på verv</h1><p>Dra i håndtaket eller bruk pilene. Endringer lagres automatisk.</p><p id="bil-sort-status" role="status" aria-live="polite"></p>';
		foreach ( $groups as $parent => $items ) {
			usort( $items, static fn( $a, $b ) => ( (int) get_term_meta( $a->term_id, 'bil_position_order', true ) <=> (int) get_term_meta( $b->term_id, 'bil_position_order', true ) ) ?: ( $a->term_id <=> $b->term_id ) );
			$group = $parent ? get_term( $parent, self::TAXONOMY ) : null;
			echo '<h2>' . esc_html( $group instanceof WP_Term ? $group->name : 'Grupper' ) . '</h2><ul class="bil-sort-list" data-parent="' . esc_attr( $parent ) . '" style="max-width:650px">';
			foreach ( $items as $term ) {
				echo '<li data-id="' . esc_attr( $term->term_id ) . '" style="background:white;border:1px solid #ccd0d4;padding:10px;display:flex;align-items:center;gap:8px"><span class="dashicons dashicons-menu bil-sort-handle" style="cursor:move" aria-hidden="true"></span><span style="flex:1">' . esc_html( $term->name ) . '</span><button type="button" class="button bil-up" aria-label="Flytt opp">↑</button><button type="button" class="button bil-down" aria-label="Flytt ned">↓</button></li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	public static function sort_assets( string $hook ): void {
		if ( 'bjornevatn-il_page_bil-position-order' !== $hook && 'bjørnevatn-il_page_bil-position-order' !== $hook && ! str_ends_with( $hook, '_page_bil-position-order' ) ) {
			return;
		}
		wp_enqueue_script( 'jquery-ui-sortable' );
		$config = wp_json_encode( array( 'nonce' => wp_create_nonce( 'bil_sort_positions' ), 'url' => admin_url( 'admin-ajax.php' ) ) );
		wp_add_inline_script( 'jquery-ui-sortable', 'jQuery(function($){const config=' . $config . ';' . <<<'JS'
const lists = $('.bil-sort-list'), status = $('#bil-sort-status');
let busy = false;
function save(list, previous) {
	if (busy) return;
	busy = true;
	lists.sortable('disable').find('button').prop('disabled', true);
	status.text('Lagrer …');
	$.post(config.url, {action:'bil_sort_positions', nonce:config.nonce, parent:list.data('parent'), ids:list.children().map(function(){return $(this).data('id');}).get()})
	.done(function(result){if(result.success){status.text('Rekkefølgen er lagret.');}else{restore();}})
	.fail(restore).always(function(){busy=false;lists.sortable('enable').find('button').prop('disabled',false);});
	function restore(){list.append(previous);status.text('Kunne ikke lagre. Last siden på nytt før du prøver igjen.');}
}
lists.sortable({handle:'.bil-sort-handle',axis:'y',start:function(){ $(this).data('previous',$(this).children().not('.ui-sortable-placeholder').get()); },update:function(){save($(this),$(this).data('previous'));}});
lists.on('click','.bil-up,.bil-down',function(){
	if(busy)return;
	const item=$(this).closest('li'), list=item.parent(), previous=list.children().get();
	const sibling=$(this).hasClass('bil-up')?item.prev():item.next();
	if(!sibling.length)return;
	if($(this).hasClass('bil-up'))item.insertBefore(sibling);else item.insertAfter(sibling);
	save(list,previous);
});
});
JS
		);
	}

	public static function save_order(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'bil_sort_positions', 'nonce' );
		$parent = wp_unslash( $_POST['parent'] ?? '' );
		$raw    = wp_unslash( $_POST['ids'] ?? array() );
		if ( ! is_string( $parent ) || ! ctype_digit( $parent ) || ! is_array( $raw ) || ! $raw ) {
			wp_send_json_error( null, 400 );
		}
		$ids = array();
		foreach ( $raw as $value ) {
			if ( ! is_string( $value ) || ! ctype_digit( $value ) || (int) $value < 1 ) {
				wp_send_json_error( null, 400 );
			}
			$ids[] = (int) $value;
		}
		$current = get_terms( array( 'taxonomy' => self::TAXONOMY, 'parent' => (int) $parent, 'hide_empty' => false, 'fields' => 'ids' ) );
		if ( is_wp_error( $current ) || count( $ids ) !== count( $current ) || count( array_unique( $ids ) ) !== count( $ids ) || array_diff( $ids, $current ) ) {
			wp_send_json_error( null, 409 );
		}
		foreach ( $ids as $index => $id ) {
			$order = $index + 1;
			if ( (string) $order !== (string) get_term_meta( $id, 'bil_position_order', true ) && ! update_term_meta( $id, 'bil_position_order', $order ) ) {
				wp_send_json_error( null, 500 );
			}
		}
		wp_send_json_success();
	}

	public static function menu(): void {
		add_submenu_page( 'bil', 'Verv', 'Verv', 'manage_options', 'edit-tags.php?taxonomy=' . self::TAXONOMY );
		add_submenu_page( 'bil', 'Rekkefølge på verv', 'Rekkefølge på verv', 'manage_options', 'bil-position-order', array( self::class, 'sort_page' ) );
	}

	public static function profile( WP_User $user ): void {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$terms = get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false ) );
		$ids   = wp_get_object_terms( $user->ID, self::TAXONOMY, array( 'fields' => 'ids' ) );
		if ( is_wp_error( $terms ) || is_wp_error( $ids ) ) {
			return;
		}
		wp_nonce_field( 'bil_positions_save_' . $user->ID, 'bil_positions_nonce' );
		echo '<h2>Klubbverv</h2><fieldset>';
		foreach ( $terms as $term ) {
			echo '<label style="display:block"><input type="checkbox" name="bil_positions[]" value="' . esc_attr( $term->term_id ) . '"' . checked( in_array( $term->term_id, $ids, true ), true, false ) . '> ' . esc_html( $term->name ) . '</label>';
		}
		echo '</fieldset>';
	}

	public static function save_profile( int $id ): void {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_user', $id ) || ! isset( $_POST['bil_positions_nonce'] ) || ! is_string( $_POST['bil_positions_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bil_positions_nonce'] ) ), 'bil_positions_save_' . $id ) ) {
			return;
		}
		$raw = wp_unslash( $_POST['bil_positions'] ?? array() );
		if ( ! is_array( $raw ) ) {
			return;
		}
		$ids = array();
		foreach ( $raw as $value ) {
			if ( ! is_string( $value ) || ! ctype_digit( $value ) || ! term_exists( (int) $value, self::TAXONOMY ) ) {
				return;
			}
			$ids[] = (int) $value;
		}
		wp_set_object_terms( $id, $ids, self::TAXONOMY );
	}

	public static function remove_user( int $id ): void {
		wp_delete_object_term_relationships( $id, self::TAXONOMY );
	}
}
