#!/usr/bin/env python3
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
base = Path(__file__).resolve().parent.parent
out = base / 'dist' / 'bookstack-api-readonly.zip'
out.parent.mkdir(exist_ok=True)
paths = [base / name for name in ('functions.php', 'bookstack-module.json', 'LICENSE', 'README.md', 'README.ru.md')]
for directory in ('src', 'views', 'lang', 'assets'):
    paths += [p for p in (base / directory).rglob('*') if p.is_file()]
with ZipFile(out, 'w', compression=ZIP_DEFLATED) as z:
    for path in sorted(paths):
        z.write(path, path.relative_to(base).as_posix())
print(out)
