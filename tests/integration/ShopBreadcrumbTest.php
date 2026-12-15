<?php

use PHPUnit\Framework\TestCase;

final class ShopBreadcrumbTest extends TestCase {
    public function testBreadcrumbFilterIsRegistered(): void {
        $this->assertNotFalse(has_filter('woocommerce_get_breadcrumb', array(BIL_WP_Plugin::class, 'shop_breadcrumb')));
    }

    public function testBreadcrumbIsUnchangedOutsideProductContext(): void {
        $crumbs = array(array('Hjem', home_url('/')), array('Kontakt', ''));
        $this->assertSame($crumbs, BIL_WP_Plugin::shop_breadcrumb($crumbs));
    }
}
