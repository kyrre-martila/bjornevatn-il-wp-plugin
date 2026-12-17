<?php
use PHPUnit\Framework\TestCase;

final class SponsorPositionTest extends TestCase {
    public function testUpgradeAndPositionAuthorization(): void {
        $previous = get_option('bil_schema_version', 0);
        $previousUser = get_current_user_id();
        $user = 0;
        $team = 0;
        $sponsor = 0;
        try {
            BIL_WP_Football::register();
            $team = wp_insert_post(['post_type'=>'bil_team','post_title'=>'Upgrade regression team','post_status'=>'publish'], true);
            self::assertIsInt($team);
            self::assertGreaterThan(0, $team);
            update_option('bil_schema_version', 2);
            self::assertTrue(BIL_WP_Installer::install());
            self::assertSame(BIL_WP_Installer::SCHEMA_VERSION, (int) get_option('bil_schema_version'));
            self::assertSame('Upgrade regression team', get_post($team)->post_title);
            self::assertTrue(post_type_exists('bil_sponsor'));
            self::assertTrue(taxonomy_exists('bil_position'));
            self::assertFalse(get_taxonomy('bil_position')->show_in_rest);
            $chair = get_term_by('slug', 'chairperson', 'bil_position');
            self::assertInstanceOf(WP_Term::class, $chair);
            self::assertNotFalse(get_term_by('slug', 'generalsponsor', 'bil_sponsor_level'));
            $sponsor = wp_insert_post(['post_type'=>'bil_sponsor','post_title'=>'Regression sponsor','post_status'=>'publish','menu_order'=>4], true);
            self::assertIsInt($sponsor);
            self::assertGreaterThan(0, $sponsor);
            self::assertSame(4, (int) get_post($sponsor)->menu_order);
            $user = wp_insert_user(['user_login'=>'bil_regression_'.wp_generate_password(12,false),'user_pass'=>wp_generate_password(),'role'=>'subscriber']);
            self::assertIsInt($user);
            wp_set_current_user($user);
            $_POST = ['bil_positions_nonce'=>wp_create_nonce('bil_positions_save_'.$user),'bil_positions'=>[(string)$chair->term_id]];
            BIL_WP_Positions::save_profile($user);
            self::assertSame([], wp_get_object_terms($user,'bil_position',['fields'=>'ids']));
            self::assertTrue(BIL_WP_Installer::install());
            self::assertSame($chair->term_id, get_term_by('slug','chairperson','bil_position')->term_id);
        } finally {
            $_POST = [];
            wp_set_current_user($previousUser);
            if (is_int($user) && $user > 0) {
                require_once ABSPATH.'wp-admin/includes/user.php';
                wp_delete_user($user);
            }
            foreach ([$team,$sponsor] as $id) {
                if (is_int($id) && $id > 0) wp_delete_post($id,true);
            }
            update_option('bil_schema_version',$previous);
        }
    }
}
