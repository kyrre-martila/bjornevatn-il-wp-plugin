<?php
/** Customer dashboard: the existing protected ticket list is the account home. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

BIL_WP_Ticket_Account::render();

do_action( 'woocommerce_account_dashboard' );
do_action( 'woocommerce_before_my_account' );
do_action( 'woocommerce_after_my_account' );
