#!/usr/bin/env python3
"""Prove reproducibility and verify the actual ZIP allowlist/content."""
from pathlib import Path
import re
from zipfile import ZipFile
import subprocess
from build import package_files

root = Path(__file__).resolve().parent.parent
version = re.search(r'^ \* Version: ([0-9]+\.[0-9]+\.[0-9]+)$', (root / 'bjornevatn-il-wp-plugin.php').read_text(), re.M).group(1)
archive = root / f'dist/bjornevatn-il-wp-plugin-{version}.zip'
first = archive.read_bytes()
subprocess.run(['python3', str(root / 'tools/build.py')], check=True)
assert first == archive.read_bytes(), 'Build is not byte reproducible'
with ZipFile(archive) as package:
    assert package.testzip() is None
    names = package.namelist()
    assert names == ['bjornevatn-il-wp-plugin/' + name for name in package_files()]
    for name in names:
        assert package.read(name) == (root / name.split('/', 1)[1]).read_bytes()
    assert 'bjornevatn-il-wp-plugin/includes/core/class-abilities.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-ticket-sale.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-issuance.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-entitlements.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-seasons.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-sponsors.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-positions.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-rental.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-season-checkout.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-paid-season-orders.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-ticket-pdf.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-ticket-account.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/templates/account-dashboard.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/templates/account-empty-orders.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-ticket-email.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-order-documents.php' in names
    assert 'bjornevatn-il-wp-plugin/runtime/vendor/setasign/tfpdf/font/helvetica.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-match-sales.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-scanner-access.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-admission.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-scanner-page.php' in names
    assert 'bjornevatn-il-wp-plugin/assets/js/bil-scanner.js' in names
    assert 'bjornevatn-il-wp-plugin/assets/vendor/jsqr/jsQR.js' in names
    assert 'bjornevatn-il-wp-plugin/assets/vendor/jsqr/LICENSE' in names
    assert {name for name in names if '/assets/' in name} == {
        'bjornevatn-il-wp-plugin/assets/css/bil-season-checkout.css',
        'bjornevatn-il-wp-plugin/assets/js/bil-season-checkout.js',
        'bjornevatn-il-wp-plugin/assets/js/bil-rental.js',
        'bjornevatn-il-wp-plugin/assets/css/bil-scanner.css',
        'bjornevatn-il-wp-plugin/assets/js/bil-scanner.js',
        'bjornevatn-il-wp-plugin/assets/vendor/jsqr/jsQR.js',
        'bjornevatn-il-wp-plugin/assets/vendor/jsqr/LICENSE',
        'bjornevatn-il-wp-plugin/assets/vendor/jsqr/README.md',
        'bjornevatn-il-wp-plugin/assets/tickets/seasonticket_bg.png',
        'bjornevatn-il-wp-plugin/assets/tickets/ticket_bg.png',
        'bjornevatn-il-wp-plugin/assets/legal/angreskjema-q-0319b-2023.pdf',
    }
    for name in names:
        assert name.startswith('bjornevatn-il-wp-plugin/')
        assert not any(part in name.split('/') for part in ['tests', 'fixtures', 'lib', 'tools', '.git'])
        if '/vendor/' in name:
            assert name.startswith('bjornevatn-il-wp-plugin/runtime/vendor/') or name in {
                'bjornevatn-il-wp-plugin/assets/vendor/jsqr/jsQR.js',
                'bjornevatn-il-wp-plugin/assets/vendor/jsqr/LICENSE',
                'bjornevatn-il-wp-plugin/assets/vendor/jsqr/README.md',
            }
    assert b'GNU GENERAL PUBLIC LICENSE' in package.read('bjornevatn-il-wp-plugin/LICENSE')
print('ZIP: allowlisted plugin and locked runtime files, licenses, no dev/legacy files; byte reproducibility passed.')
