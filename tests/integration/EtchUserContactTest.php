<?php
/** Tests for the native Etch user contact projection. */

final class EtchUserContactTest extends WP_UnitTestCase {
	public function test_contact_projection_requires_explicit_opt_in(): void {
		$id = self::factory()->user->create( array( 'user_email' => 'contact@example.org' ) );
		update_user_meta( $id, 'bil_phone', '+47 12345678' );
		$base = array( 'displayName' => 'Test user' );
		$hidden = array( 'publicContact' => false, 'phone' => '', 'email' => '' );

		$this->assertSame( $base + array( 'bil' => $hidden ), BIL_WP_Plugin::etch_user_contact( $base, $id ) );
		update_user_meta( $id, 'bil_public_contact', '1' );
		$this->assertSame(
			$base + array( 'bil' => array( 'publicContact' => true, 'phone' => '+47 12345678', 'email' => 'contact@example.org' ) ),
			BIL_WP_Plugin::etch_user_contact( $base, $id )
		);
		update_user_meta( $id, 'bil_public_contact', '0' );
		$this->assertSame( $base + array( 'bil' => $hidden ), BIL_WP_Plugin::etch_user_contact( $base, $id ) );
	}
}
