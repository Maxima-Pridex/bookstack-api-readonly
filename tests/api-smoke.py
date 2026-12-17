#!/usr/bin/env python3
"""Check native API methods using a temporary token; no valid mutation payloads."""
import argparse
import getpass
import sys
import urllib.error
import urllib.parse
import urllib.request

MESSAGE = 'BookStack API Read-only: This API token is read-only.'


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('base_url', help='BookStack base URL, including any installation subpath')
    parser.add_argument('mode', choices=['readonly', 'unrestricted'])
    args = parser.parse_args()
    base = args.base_url.rstrip('/')
    parsed = urllib.parse.urlsplit(base)
    if parsed.scheme not in ('http', 'https') or not parsed.hostname or parsed.username or parsed.password or parsed.query or parsed.fragment:
        parser.error('Use a BookStack base URL without credentials, query or fragment')
    if parsed.scheme == 'http' and parsed.hostname not in ('localhost', '127.0.0.1', '::1'):
        parser.error('Use HTTPS except for a local disposable instance')
    token_id = input('Temporary Token ID: ').strip()
    secret = getpass.getpass('Token Secret: ')
    if not token_id or not secret or any(c in token_id + secret for c in '\r\n:'):
        parser.error('Invalid credentials format')
    opener = urllib.request.build_opener(NoRedirect())
    restricted = args.mode == 'readonly'
    failures = 0

    def run(method, path, expected, body=None, override=None, marker=False):
        nonlocal failures
        headers = {'Authorization': f'Token {token_id}:{secret}', 'Accept': 'application/json'}
        if body is not None:
            headers['Content-Type'] = 'application/json'
        if override:
            headers['X-HTTP-Method-Override'] = override
        req = urllib.request.Request(base + path, data=body, headers=headers, method=method)
        try:
            with opener.open(req, timeout=30) as resp:
                status, result = resp.status, resp.read(65536)
        except urllib.error.HTTPError as error:
            status, result = error.code, error.read(65536)
        except urllib.error.URLError:
            print('ERROR: HTTP connection failed; check URL and TLS.')
            sys.exit(1)
        module = MESSAGE.encode() in result
        ok = status in expected and (not marker or module)
        failures += not ok
        print(f'{method:6} {path:33} {status} {"OK" if ok else "FAIL"}' + (' | BLOCKED BY MODULE' if module else ''))
        return ok

    # Do not attempt write checks if permission or the nonexistent-user safeguard fails.
    for path in ('/api/users?count=1', '/api/roles?count=1', '/api/books?count=1', '/api/users/-1'):
        if not run('GET', path, [404] if path.endswith('/-1') else [200]):
            sys.exit('STOP: Read permissions or nonexistent-user safeguard failed.')
    run('HEAD', '/api/books?count=1', [200])
    run('POST', '/api/users', [403] if restricted else [422], b'{}', marker=restricted)
    run('PUT', '/api/users/-1', [403] if restricted else [404], b'{}', marker=restricted)
    run('DELETE', '/api/users/-1', [403] if restricted else [404], marker=restricted)
    run('PATCH', '/api/users/-1', [405, 404])
    run('POST', '/api/users/-1', [403] if restricted else [404], b'{}', 'DELETE', restricted)
    run('POST', '/api/users?count=1', [403] if restricted else [200], b'{}', 'GET', restricted)
    print(f'{failures} failed checks')
    sys.exit(1 if failures else 0)


if __name__ == '__main__':
    main()
