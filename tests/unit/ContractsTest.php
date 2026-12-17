<?php
use PHPUnit\Framework\TestCase;

final class ContractsTest extends TestCase {
    public function test_synthetic_public_fixtures_are_bounded_and_private_fields_absent(): void {
        $directory = dirname(__DIR__) . '/fixtures';
        $fixtures = glob($directory . '/*.json');
        self::assertCount(4, $fixtures);
        $fixtures = array_diff($fixtures, [$directory . '/scanner-qr.json']);
        self::assertCount(3, $fixtures);
        foreach ($fixtures as $file) {
            $data = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            self::assertTrue($data['synthetic']);
            self::assertLessThanOrEqual(100, count($data['items']));
            self::assertNotEmpty($data['items']);
            array_walk_recursive($data, static function ($value, $key) {
                self::assertNotContains($key, ['token', 'order_id', 'holder_name', 'private_email', 'private_phone', 'spond_credentials']);
            });
        }
    }

    public function test_scanner_fixture_is_synthetic_and_bounded(): void {
        $data = json_decode(file_get_contents(dirname(__DIR__) . '/fixtures/scanner-qr.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['synthetic', 'credential', 'modules'], array_keys($data));
        self::assertTrue($data['synthetic']);
        self::assertSame('Synthetic-Scanner-Ticket_0123456789ABCDEFGH', $data['credential']);
        self::assertCount(33, $data['modules']);
        foreach ($data['modules'] as $row) {
            self::assertCount(33, $row);
            foreach ($row as $module) {
                self::assertContains($module, [0, 1]);
            }
        }
    }

    public function test_release_version_and_schema_are_separate_contracts(): void {
        $source = file_get_contents(dirname(__DIR__, 2) . '/bjornevatn-il-wp-plugin.php');
        self::assertSame(1, preg_match('/Version: (\d+\.\d+\.\d+)/', $source, $version));
        self::assertStringContainsString("define( 'BIL_WP_VERSION', '{$version[1]}' )", $source);
    }
}
