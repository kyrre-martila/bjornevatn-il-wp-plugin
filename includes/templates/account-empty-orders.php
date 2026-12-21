<?php
/** Empty purchases only: share the ticket empty-state markup and preserve WooCommerce hooks. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_before_account_orders', false );
?>
<div class="bil-account-empty">
	<p><?php esc_html_e( 'Du har ingen kjøp ennå.', 'bjornevatn-il' ); ?></p>
	<a class="button bil-account-buy" href="<?php echo esc_url( apply_filters( 'woocommerce_return_to_shop_redirect', wc_get_page_permalink( 'shop' ) ) ); ?>"><?php esc_html_e( 'Gå til nettbutikken', 'bjornevatn-il' ); ?></a>
</div>
<?php
do_action( 'woocommerce_after_account_orders', false );
