<?php
/** Shared administrative ordering behavior. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BIL_WP_Ordering {
	public static function enqueue( string $hook, string $page, string $action ): void {
		if ( ! str_ends_with( $hook, '_page_' . $page ) ) {
			return;
		}
		wp_enqueue_script( 'jquery-ui-sortable' );
		$config = wp_json_encode(
			array(
				'nonce'  => wp_create_nonce( $action ),
				'action' => $action,
				'url'    => admin_url( 'admin-ajax.php' ),
			)
		);
		wp_add_inline_script(
			'jquery-ui-sortable',
			'jQuery(function($){const config=' . $config . ';' . <<<'JS'
const lists = $('.bil-sort-list'), status = $('#bil-sort-status');
let busy = false, failed = false;
function save(list, previous) {
	if (busy || failed) return;
	busy = true;
	lists.sortable('disable').find('button').prop('disabled', true);
	status.text('Lagrer …');
	$.post(config.url, {action:config.action, nonce:config.nonce, parent:list.data('parent'), ids:list.children().map(function(){return $(this).data('id');}).get()})
	.done(function(result){if(result.success){status.text('Rekkefølgen er lagret.');}else{restore();}})
	.fail(restore).always(function(){busy=false;if(!failed)lists.sortable('enable').find('button').prop('disabled',false);});
	function restore(){failed=true;list.append(previous);status.text('Kunne ikke lagre. Last siden på nytt før du prøver igjen.');}
}
lists.sortable({handle:'.bil-sort-handle',axis:'y',start:function(){ $(this).data('previous',$(this).children().not('.ui-sortable-placeholder').get()); },update:function(){save($(this),$(this).data('previous'));}});
lists.on('click','.bil-up,.bil-down',function(){
	if(busy||failed)return;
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
}
