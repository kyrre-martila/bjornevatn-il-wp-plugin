#!/usr/bin/env python3
"""Prove reproducibility and verify the actual ZIP allowlist/content."""
from pathlib import Path
import re
from zipfile import ZipFile
import subprocess

root = Path(__file__).resolve().parent.parent
version = re.search(r'^ \* Version: ([0-9]+\.[0-9]+\.[0-9]+)$', (root / 'bjornevatn-il-wp-plugin.php').read_text(), re.M).group(1)
archive = root / f'dist/bjornevatn-il-wp-plugin-{version}.zip'
first = archive.read_bytes()
subprocess.run(['python3', str(root / 'tools/build.py')], check=True)
assert first == archive.read_bytes(), 'Build is not byte reproducible'
with ZipFile(archive) as package:
    assert package.testzip() is None
    names = package.namelist()
    assert len(names) == 15
    assert 'bjornevatn-il-wp-plugin/includes/core/class-ticket-sale.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-issuance.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-entitlements.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-seasons.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-sponsors.php' in names
    assert 'bjornevatn-il-wp-plugin/includes/core/class-positions.php' in names
    for name in names:
        assert name.startswith('bjornevatn-il-wp-plugin/')
        assert not any(part in name.split('/') for part in ['tests', 'fixtures', 'vendor', 'lib', 'assets', 'tools', '.git'])
    assert b'GNU GENERAL PUBLIC LICENSE' in package.read('bjornevatn-il-wp-plugin/LICENSE')
print('ZIP: 15 allowlisted files, valid license, no dev/legacy files; byte reproducibility passed.')
