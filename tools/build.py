#!/usr/bin/env python3
"""Allowlisted, byte reproducible release; no runtime third-party code in Phase 1."""
from pathlib import Path
import re
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED
import hashlib

ROOT = Path(__file__).resolve().parent.parent
FILES = [
    'bjornevatn-il-wp-plugin.php', 'includes/class-plugin.php',
    'includes/core/class-capabilities.php', 'includes/core/class-installer.php',
    'includes/core/class-sponsors.php', 'includes/core/class-positions.php',
    'includes/core/class-football.php', 'includes/admin/class-admin.php', 'includes/admin/class-ordering.php', 'README.md', 'LICENSE',
]
version = re.search(r'^ \* Version: ([0-9]+\.[0-9]+\.[0-9]+)
TARGET.parent.mkdir(exist_ok=True)
with ZipFile(TARGET, 'w', compression=ZIP_DEFLATED, compresslevel=9) as archive:
    for name in sorted(FILES):
        item = ZipInfo('bjornevatn-il-wp-plugin/' + name, (2026, 1, 1, 0, 0, 0))
        item.compress_type = ZIP_DEFLATED
        item.create_system = 3
        item.external_attr = 0o100644 << 16
        archive.writestr(item, (ROOT / name).read_bytes(), compresslevel=9)
print(f'{TARGET.name}  sha256:{hashlib.sha256(TARGET.read_bytes()).hexdigest()}')
, (ROOT / 'bjornevatn-il-wp-plugin.php').read_text(), re.M).group(1)
TARGET = ROOT / f'dist/bjornevatn-il-wp-plugin-{version}.zip'
TARGET.parent.mkdir(exist_ok=True)
with ZipFile(TARGET, 'w', compression=ZIP_DEFLATED, compresslevel=9) as archive:
    for name in sorted(FILES):
        item = ZipInfo('bjornevatn-il-wp-plugin/' + name, (2026, 1, 1, 0, 0, 0))
        item.compress_type = ZIP_DEFLATED
        item.create_system = 3
        item.external_attr = 0o100644 << 16
        archive.writestr(item, (ROOT / name).read_bytes(), compresslevel=9)
print(f'{TARGET.name}  sha256:{hashlib.sha256(TARGET.read_bytes()).hexdigest()}')
