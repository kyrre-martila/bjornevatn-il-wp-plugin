<?php
/** Tests for the native Etch user contact projection. */

final class EtchUserContactTest extends \PHPUnit\Framework\TestCase {
	public function test_contact_projection_requires_explicit_opt_in(): void {
		$id = wp_insert_user( array( 'user_login' => 'etch-contact-' . wp_generate_uuid4(), 'user_pass' => wp_generate_password(), 'user_email' => wp_generate_uuid4() . '@example.org' ) );
		$this->assertIsInt( $id );
		$email = 'public-contact@example.org';
		try {
			update_user_meta( $id, 'bil_phone', '+47 12345678' );
			$base = array( 'displayName' => 'Test user' );
			$hidden = array( 'publicContact' => false, 'phone' => '', 'email' => '' );

			$this->assertSame( $base + array( 'bil' => $hidden ), BIL_WP_Plugin::etch_user_contact( $base, $id ) );
			update_user_meta( $id, 'bil_public_contact', '1' );
			$this->assertSame( '', BIL_WP_Plugin::etch_user_contact( $base, $id )['bil']['email'] );
			update_user_meta( $id, 'bil_contact_email', $email );
			$this->assertSame(
				$base + array( 'bil' => array( 'publicContact' => true, 'phone' => '+47 12345678', 'email' => $email ) ),
				BIL_WP_Plugin::etch_user_contact( $base, $id )
			);
			update_user_meta( $id, 'bil_public_contact', '0' );
			$this->assertSame( $base + array( 'bil' => $hidden ), BIL_WP_Plugin::etch_user_contact( $base, $id ) );
		} finally {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $id );
		}
	}
}
