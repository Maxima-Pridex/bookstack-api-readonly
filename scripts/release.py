#!/usr/bin/env python3
"""Validate version, package and prepare immutable release assets."""
import argparse
import hashlib
import json
from pathlib import Path, PurePosixPath
import re
import subprocess
import sys
from zipfile import ZipFile

ROOT = Path(__file__).resolve().parents[1]
ARCHIVE = 'bookstack-api-readonly.zip'


def release_info(tag):
    if not re.fullmatch(r'v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)', tag):
        raise ValueError('Expected vX.Y.Z')
    manifest = json.loads((ROOT / 'bookstack-module.json').read_text(encoding='utf-8'))
    if manifest['version'] != tag[1:]:
        raise ValueError('Version tag and manifest do not match')
    changelog = (ROOT / 'CHANGELOG.md').read_text(encoding='utf-8')
    headings = list(re.finditer(r'^##[ \t]+([^\n]+)$', changelog, re.MULTILINE))
    matches = [i for i, h in enumerate(headings) if h.group(1).strip() == tag[1:]]
    if len(matches) != 1:
        raise ValueError('Expected exactly one matching changelog section')
    i = matches[0]
    end = headings[i+1].start() if i+1 < len(headings) else len(changelog)
    notes = changelog[headings[i].end():end].strip()
    title = f"{manifest['name']} {tag}"
    first, _, rest = notes.partition('\n')
    if first.startswith('Release title:'):
        title += ' - ' + first.removeprefix('Release title:').strip()
        notes = rest.strip()
    if not notes or len(title) > 200 or any(ord(c) < 32 for c in title):
        raise ValueError('Invalid release title or notes')
    return title, notes + '\n'


def validate_archive(path):
    required = {'functions.php', 'bookstack-module.json', 'LICENSE', 'README.md', 'README.ru.md',
                'src/TokenRestrictions.php', 'src/ReadOnlyMiddleware.php', 'src/TokenController.php',
                'src/Messages.php', 'lang/en/api-readonly.php', 'lang/ru/api-readonly.php',
                'views/api-readonly/field.blade.php', 'views/api-readonly/badges.blade.php', 'assets/badges.js'}
    with ZipFile(path) as archive:
        names = archive.namelist()
        if set(names) != required or len(names) != len(required):
            raise ValueError(f'Unexpected package contents: missing={required-set(names)}, extra={set(names)-required}')
        for entry in archive.infolist():
            parts = PurePosixPath(entry.filename).parts
            if entry.filename.startswith('/') or '\\' in entry.filename or '..' in parts or not entry.file_size:
                raise ValueError(f'Invalid ZIP entry: {entry.filename}')
        if archive.testzip() is not None:
            raise ValueError('ZIP CRC verification failed')
        if archive.read('bookstack-module.json') != (ROOT / 'bookstack-module.json').read_bytes():
            raise ValueError('Manifest differs from source')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('tag')
    parser.add_argument('--check-only', action='store_true')
    args = parser.parse_args()
    title, notes = release_info(args.tag)
    print(title)
    if args.check_only:
        return
    dist = ROOT / 'dist'
    for name in (ARCHIVE, ARCHIVE+'.sha256', 'release-title.txt', 'release-notes.md'):
        (dist / name).unlink(missing_ok=True)
    subprocess.run([sys.executable, str(ROOT / 'scripts/package.py')], check=True, cwd=ROOT)
    path = dist / ARCHIVE
    validate_archive(path)
    digest = hashlib.sha256(path.read_bytes()).hexdigest()
    (dist / (ARCHIVE+'.sha256')).write_text(f'{digest}  {ARCHIVE}\n', encoding='utf-8')
    (dist / 'release-title.txt').write_text(title+'\n', encoding='utf-8')
    (dist / 'release-notes.md').write_text(notes, encoding='utf-8')
    print(f'{digest}  {ARCHIVE}')


if __name__ == '__main__':
    try:
        main()
    except (OSError, ValueError, subprocess.CalledProcessError) as error:
        sys.exit(f'Release preparation failed: {error}')
