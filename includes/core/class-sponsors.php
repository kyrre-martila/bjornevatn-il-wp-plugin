<?php
/** Native sponsor editorial data. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Sponsors {
	public static function install_defaults(): void {
		self::register();
		foreach ( array( 'generalsponsor' => 'Generalsponsor', 'hovedsponsor' => 'Hovedsponsor', 'sponsor' => 'Sponsor' ) as $slug => $name ) {
			if ( ! term_exists( $slug, 'bil_sponsor_level' ) ) {
				$result = wp_insert_term( $name, 'bil_sponsor_level', array( 'slug' => $slug ) );
				if ( is_wp_error( $result ) ) {
					throw new RuntimeException( 'sponsor_level_install_failed' );
				}
			}
		}
	}

	public static function register(): void {
		register_post_type(
			'bil_sponsor',
			array(
				'labels'             => array(
					'name'          => 'Sponsorer',
					'singular_name' => 'Sponsor',
					'add_new_item'  => 'Legg til sponsor',
				),
				'public'             => true,
				'publicly_queryable' => false,
				'show_in_rest'       => true,
				'has_archive'        => false,
				'rewrite'            => false,
				'supports'           => array( 'title', 'editor', 'thumbnail', 'custom-fields', 'page-attributes' ),
			)
		);
		register_taxonomy(
			'bil_sponsor_level',
			'bil_sponsor',
			array(
				'label'             => 'Sponsornivå',
				'public'            => true,
				'publicly_queryable' => false,
				'show_in_rest'      => true,
				'hierarchical'      => true,
				'rewrite'           => false,
			)
		);
		register_post_meta(
			'bil_sponsor',
			'bil_sponsor_url',
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => static fn( $value ) => esc_url_raw( $value, array( 'http', 'https' ) ),
				'auth_callback'     => static fn( $allowed, $key, $id ) => current_user_can( 'edit_post', $id ),
			)
		);
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'sort_assets' ) );
		add_action( 'wp_ajax_bil_sort_sponsors', array( self::class, 'save_order' ) );
		add_action( 'add_meta_boxes_bil_sponsor', array( self::class, 'add_box' ) );
		add_action( 'save_post_bil_sponsor', array( self::class, 'save' ) );
	}

	public static function menu(): void {
		add_submenu_page( 'edit.php?post_type=bil_sponsor', 'Rekkefølge', 'Rekkefølge', 'edit_others_posts', 'bil-sponsor-order', array( self::class, 'sort_page' ) );
	}

	private static function sponsors(): array {
		return get_posts( array( 'post_type' => 'bil_sponsor', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'numberposts' => -1, 'orderby' => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ), 'suppress_filters' => false ) );
	}

	public static function sort_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( 'Du har ikke tilgang.' );
		}
		echo '<div class="wrap"><h1>Rekkefølge på sponsorer</h1><p>Dra i håndtaket eller bruk pilene. Endringer lagres automatisk.</p><p id="bil-sort-status" role="status" aria-live="polite"></p><ul class="bil-sort-list" data-parent="0" style="max-width:650px">';
		foreach ( self::sponsors() as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			echo '<li data-id="' . esc_attr( $post->ID ) . '" style="background:white;border:1px solid #ccd0d4;padding:10px;display:flex;align-items:center;gap:8px"><span class="dashicons dashicons-menu bil-sort-handle" style="cursor:move" aria-hidden="true"></span>' . get_the_post_thumbnail( $post, array( 48, 48 ) ) . '<span style="flex:1">' . esc_html( $post->post_title ) . '</span><button type="button" class="button bil-up" aria-label="Flytt opp">↑</button><button type="button" class="button bil-down" aria-label="Flytt ned">↓</button></li>';
		}
		echo '</ul></div>';
	}

	public static function sort_assets( string $hook ): void {
		if ( 'bjornevatn-il_page_bil-sponsor-order' !== $hook && 'bjørnevatn-il_page_bil-sponsor-order' !== $hook && ! str_ends_with( $hook, '_page_bil-sponsor-order' ) ) {
			return;
		}
		wp_enqueue_script( 'jquery-ui-sortable' );
		$config = wp_json_encode( array( 'nonce' => wp_create_nonce( 'bil_sort_sponsors' ), 'url' => admin_url( 'admin-ajax.php' ) ) );
		wp_add_inline_script( 'jquery-ui-sortable', 'jQuery(function($){const config=' . $config . ';' . <<<'JS'
const lists = $('.bil-sort-list'), status = $('#bil-sort-status');
let busy = false;
function save(list, previous) {
	if (busy) return;
	busy = true;
	lists.sortable('disable').find('button').prop('disabled', true);
	status.text('Lagrer …');
	$.post(config.url, {action:'bil_sort_sponsors', nonce:config.nonce, parent:list.data('parent'), ids:list.children().map(function(){return $(this).data('id');}).get()})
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
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'bil_sort_sponsors', 'nonce' );
		$raw = wp_unslash( $_POST['ids'] ?? array() );
		if ( ! is_array( $raw ) || ! $raw ) {
			wp_send_json_error( null, 400 );
		}
		$ids = array();
		foreach ( $raw as $value ) {
			if ( ! is_string( $value ) || ! ctype_digit( $value ) || 'bil_sponsor' !== get_post_type( (int) $value ) || ! current_user_can( 'edit_post', (int) $value ) ) {
				wp_send_json_error( null, 403 );
			}
			$ids[] = (int) $value;
		}
		$current = array();
		foreach ( self::sponsors() as $post ) {
			if ( current_user_can( 'edit_post', $post->ID ) ) {
				$current[] = $post->ID;
			}
		}
		if ( count( $ids ) !== count( $current ) || count( array_unique( $ids ) ) !== count( $ids ) || array_diff( $ids, $current ) ) {
			wp_send_json_error( null, 409 );
		}
		foreach ( $ids as $index => $id ) {
			if ( (int) get_post_field( 'menu_order', $id ) !== $index && is_wp_error( wp_update_post( array( 'ID' => $id, 'menu_order' => $index ), true ) ) ) {
				wp_send_json_error( null, 500 );
			}
		}
		wp_send_json_success();
	}

	public static function add_box(): void {
		add_meta_box( 'bil_sponsor_details', 'Sponsoropplysninger', array( self::class, 'render' ), 'bil_sponsor', 'normal', 'high' );
	}

	public static function render( WP_Post $post ): void {
		wp_nonce_field( 'bil_sponsor_save', 'bil_sponsor_nonce' );
		echo '<p><label for="bil_sponsor_url">Nettside</label><br><input class="regular-text" type="url" id="bil_sponsor_url" name="bil_sponsor_url" value="' . esc_attr( get_post_meta( $post->ID, 'bil_sponsor_url', true ) ) . '"></p>';
	}

	public static function save( int $id ): void {
		if ( ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ! isset( $_POST['bil_sponsor_nonce'], $_POST['bil_sponsor_url'] ) || ! is_string( $_POST['bil_sponsor_nonce'] ) || ! is_string( $_POST['bil_sponsor_url'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bil_sponsor_nonce'] ) ), 'bil_sponsor_save' ) ) {
			return;
		}
		update_post_meta( $id, 'bil_sponsor_url', esc_url_raw( wp_unslash( $_POST['bil_sponsor_url'] ), array( 'http', 'https' ) ) );
	}
}
