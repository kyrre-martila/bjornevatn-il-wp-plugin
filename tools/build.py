#!/usr/bin/env python3
"""Allowlisted, byte reproducible release including the locked ticket runtime."""
from pathlib import Path
import re
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED
import hashlib
import json

ROOT = Path(__file__).resolve().parent.parent
FILES = [
    'bjornevatn-il-wp-plugin.php', 'includes/class-plugin.php', 'includes/templates/account-dashboard.php', 'includes/templates/account-empty-orders.php',
    'includes/core/class-capabilities.php', 'includes/core/class-abilities.php', 'includes/core/class-installer.php', 'includes/core/class-seasons.php', 'includes/core/class-entitlements.php', 'includes/core/class-issuance.php', 'includes/core/class-ticket-sale.php', 'includes/core/class-season-checkout.php', 'includes/core/class-paid-season-orders.php', 'includes/core/class-ticket-pdf.php', 'includes/core/class-ticket-account.php', 'includes/core/class-ticket-email.php', 'includes/core/class-order-documents.php',
    'assets/legal/angreskjema-q-0319b-2023.pdf',
    'assets/css/bil-season-checkout.css', 'assets/js/bil-season-checkout.js',
    'assets/js/bil-rental.js', 'assets/css/bil-scanner.css', 'assets/js/bil-scanner.js',
    'assets/vendor/jsqr/jsQR.js', 'assets/vendor/jsqr/LICENSE', 'assets/vendor/jsqr/README.md',
    'assets/tickets/seasonticket_bg.png', 'assets/tickets/ticket_bg.png',
    'includes/core/class-sponsors.php', 'includes/core/class-positions.php', 'includes/core/class-rental.php',
    'includes/core/class-football.php', 'includes/core/class-match-sales.php', 'includes/core/class-scanner-access.php', 'includes/core/class-admission.php', 'includes/core/class-scanner-page.php', 'includes/admin/class-admin.php', 'includes/admin/class-ordering.php', 'README.md', 'LICENSE',
]
def package_files():
    for path, digest in {
        'assets/vendor/jsqr/jsQR.js': '3325b0888fa4745c4e6940897d8c4f426fbaae76901fcbfe1871a04e90a51655',
        'assets/vendor/jsqr/LICENSE': 'c6596eb7be8581c18be736c846fb9173b69eccf6ef94c5135893ec56bd92ba08',
    }.items():
        if hashlib.sha256((ROOT / path).read_bytes()).hexdigest() != digest:
            raise SystemExit('Scanner dependency differs from reviewed pin: ' + path)
    runtime = ROOT / 'runtime'
    vendor = runtime / 'vendor'
    lock = runtime / 'composer.lock'
    installed = vendor / 'composer/installed.json'
    if not lock.is_file() or not installed.is_file():
        raise SystemExit('Ticket runtime missing: install the committed runtime/composer.lock with Composer --no-dev.')
    packages = {'setasign/tfpdf', 'chillerlan/php-qrcode', 'chillerlan/php-settings-container'}
    locked = {p['name']: p['version'] for p in json.loads(lock.read_text())['packages']}
    actual = {p['name']: p['version'] for p in json.loads(installed.read_text())['packages']}
    if set(locked) != packages or actual != locked:
        raise SystemExit('Installed ticket dependencies differ from the reviewed runtime lock.')
    files = FILES + [
        'runtime/composer.json', 'runtime/composer.lock', 'runtime/LICENSE-tfpdf-LGPL-2.1.txt',
        'runtime/vendor/autoload.php',
    ]
    files += ['runtime/vendor/composer/' + name for name in (
        'ClassLoader.php', 'InstalledVersions.php', 'LICENSE', 'autoload_classmap.php',
        'autoload_namespaces.php', 'autoload_psr4.php', 'autoload_real.php',
        'autoload_static.php', 'installed.json', 'installed.php', 'platform_check.php',
    )]
    files += ['runtime/vendor/setasign/tfpdf/' + name for name in (
        'tfpdf.php', 'README.md', 'font/helvetica.php', 'font/unifont/ttfonts.php',
        'font/unifont/DejaVuSans-BoldOblique.ttf', 'font/unifont/DejaVu_LICENSE.txt',
    )]
    for package, licenses in (
        ('chillerlan/php-qrcode', ('LICENSE-ASL-2.0', 'LICENSE-MIT', 'NOTICE')),
        ('chillerlan/php-settings-container', ('LICENSE',)),
    ):
        directory = vendor / package
        files += [(directory / name).relative_to(ROOT).as_posix() for name in licenses]
        sources = sorted((directory / 'src').rglob('*.php'))
        if not sources:
            raise SystemExit('Missing runtime sources: ' + package)
        files += [path.relative_to(ROOT).as_posix() for path in sources]
    if len(files) != len(set(files)):
        raise SystemExit('Duplicate package paths')
    for name in files:
        path = ROOT / name
        if not path.is_file() or path.is_symlink() or not path.resolve().is_relative_to(ROOT):
            raise SystemExit('Missing or unsafe package file: ' + name)
    return sorted(files)


def main():
    files = package_files()
    version = re.search(r'^ \* Version: ([0-9]+\.[0-9]+\.[0-9]+)$', (ROOT / 'bjornevatn-il-wp-plugin.php').read_text(), re.M).group(1)
    target = ROOT / f'dist/bjornevatn-il-wp-plugin-{version}.zip'
    target.parent.mkdir(exist_ok=True)
    with ZipFile(target, 'w', compression=ZIP_DEFLATED, compresslevel=9) as archive:
        for name in files:
            item = ZipInfo('bjornevatn-il-wp-plugin/' + name, (2026, 1, 1, 0, 0, 0))
            item.compress_type = ZIP_DEFLATED
            item.create_system = 3
            item.external_attr = 0o100644 << 16
            archive.writestr(item, (ROOT / name).read_bytes(), compresslevel=9)
    print(f'{target.name}  sha256:{hashlib.sha256(target.read_bytes()).hexdigest()}')


if __name__ == '__main__':
    main()
