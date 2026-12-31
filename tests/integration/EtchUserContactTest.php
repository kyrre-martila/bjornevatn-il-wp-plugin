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

	public function test_position_projection_only_includes_assigned_people_and_opted_in_contact(): void {
		// The integration bootstrap loads the plugin after WordPress init.
		BIL_WP_Positions::register();
		$this->assertTrue( taxonomy_exists( 'bil_position' ) );
		$group = wp_insert_term( 'Directory group ' . wp_generate_uuid4(), 'bil_position' );
		$this->assertIsArray( $group );
		$group_id = (int) $group['term_id'];
		$term_id  = 0;
		$ids      = array();
		try {
			$term = wp_insert_term( 'Directory test ' . wp_generate_uuid4(), 'bil_position', array( 'parent' => $group_id ) );
			$this->assertIsArray( $term );
			$term_id = (int) $term['term_id'];
			foreach ( array( 'Directory Alpha', 'Directory Beta', 'Unassigned' ) as $name ) {
				$id = wp_insert_user(
					array(
						'user_login'   => 'directory-' . wp_generate_uuid4(),
						'user_pass'    => wp_generate_password(),
						'user_email'   => wp_generate_uuid4() . '@example.invalid',
						'display_name' => $name,
					)
				);
				$this->assertIsInt( $id );
				$ids[] = $id;
			}
			$base = array( 'name' => 'Test position' );
			$this->assertSame( $base + array( 'bil' => array( 'people' => array() ) ), apply_filters( 'etch/dynamic_data/term', $base, $term_id, 'bil_position' ) );
			$this->assertSame( $base, apply_filters( 'etch/dynamic_data/term', $base, $term_id, 'category' ) );
			foreach ( array_slice( $ids, 0, 2 ) as $id ) {
				$this->assertIsArray( wp_add_object_terms( $id, $term_id, 'bil_position' ) );
				update_user_meta( $id, 'bil_phone', '+47 12345678' );
				update_user_meta( $id, 'bil_contact_email', 'hidden@example.org' );
			}
			update_user_meta( $ids[1], 'bil_public_contact', '1' );
			update_user_meta( $ids[1], 'bil_contact_email', 'fake@example.invalid' );
			$expected = array(
				array( 'displayName' => 'Directory Alpha', 'phone' => '', 'email' => '' ),
				array( 'displayName' => 'Directory Beta', 'phone' => '+47 12345678', 'email' => '' ),
			);
			$this->assertSame( $expected, apply_filters( 'etch/dynamic_data/term', $base, $term_id, 'bil_position' )['bil']['people'] );
			update_user_meta( $ids[1], 'bil_contact_email', 'approved@example.org' );
			$expected[1]['email'] = 'approved@example.org';
			$this->assertSame( $expected, apply_filters( 'etch/dynamic_data/term', $base, $term_id, 'bil_position' )['bil']['people'] );
			wp_remove_object_terms( $ids[0], $term_id, 'bil_position' );
			$this->assertSame( array( $expected[1] ), apply_filters( 'etch/dynamic_data/term', $base, $term_id, 'bil_position' )['bil']['people'] );
		} finally {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			foreach ( $ids as $id ) {
				wp_delete_user( $id );
			}
			if ( $term_id > 0 ) {
				wp_delete_term( $term_id, 'bil_position' );
			}
			wp_delete_term( $group_id, 'bil_position' );
		}
	}
}
