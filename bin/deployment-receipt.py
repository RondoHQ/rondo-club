#!/usr/bin/env python3
"""Build a receipt from the outgoing archive, never from the deployment host."""
import hashlib
import json
from pathlib import Path
import re
import sys
import tarfile

TRACKED = re.compile(r'\.(?:php\d*|phtml|phar|pht|inc|htaccess|user\.ini)(?:$|\.)', re.I)


def receipt(release, archive, mu_dir, plugins):
    if not re.fullmatch(r'[0-9a-f]{40}-\d{8}T\d{6}-[A-Za-z0-9]{6}', release):
        raise ValueError('Invalid production release ID')
    entries = {}
    with tarfile.open(archive, 'r|gz') as stream:
        for member in stream:
            path = Path(member.name)
            if member.isdir() or not TRACKED.search(path.name):
                continue
            if not member.isfile() or path.is_absolute() or '..' in path.parts:
                raise ValueError('Invalid tracked file')
            with stream.extractfile(member) as f:
                digest = hashlib.sha256(f.read()).hexdigest()
            entries['theme/' + path.as_posix()] = [member.mode & 0o777, digest]
    if 'theme/functions.php' not in entries or not plugins:
        raise ValueError('Incomplete release')
    for name in plugins:
        digest = hashlib.sha256((mu_dir / name).read_bytes()).hexdigest()
        entries['mu/' + name] = [0o640, digest]
    content = json.dumps(entries, sort_keys=True, separators=(',', ':')).encode()
    return release + '\n' + hashlib.sha256(content).hexdigest() + '\n'


if __name__ == '__main__':
    sys.stdout.write(receipt(sys.argv[1], sys.argv[2], Path(sys.argv[3]), sys.argv[4].splitlines()))
