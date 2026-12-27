"""Integration test against a running demo. Creates and reviews one synthetic ticket."""
import json
import os
import time
from pathlib import Path
from urllib.error import HTTPError
from urllib.request import Request, urlopen

env = dict(line.split('=', 1) for line in Path('.env').read_text().splitlines() if '=' in line)
base = 'http://127.0.0.1:' + os.getenv('DESK_PORT', env.get('DESK_PORT', '8080'))


def api(method, path, status, data=None, token=None):
    request = Request(base + path, json.dumps(data).encode() if data else None, {
        'Authorization': 'Bearer ' + (token or env['DESK_TOKEN']),
        'Accept': 'application/json', 'Content-Type': 'application/json',
    }, method=method)
    try:
        response = urlopen(request, timeout=10)
    except HTTPError as error:
        response = error
    with response:
        if response.status != status:
            raise RuntimeError(f'{method} {path} expected {status}, got {response.status}')
        return json.load(response)


api('GET', '/tickets', 401, token='invalid')
if api('GET', '/tickets', 200)['mode'] != 'demo':
    raise SystemExit('Run tests in demo mode only.')
api('POST', '/tickets', 422, {'body': ' '})
ticket = api('POST', '/tickets', 202, {'body': 'Please refund my duplicate invoice.'})['id']
for _ in range(30):
    rows = api('GET', '/tickets?before=' + str(ticket + 1), 200)['tickets']
    if rows and rows[0]['id'] == ticket and rows[0]['suggestion'] == 'billing':
        break
    time.sleep(1)
else:
    raise RuntimeError('No billing suggestion from worker')
path = '/tickets/' + str(ticket)
api('PATCH', path, 422, {'category': 'invalid'})
api('PATCH', path, 200, {'category': 'other'})
api('PATCH', path, 409, {'category': 'billing'})
row = api('GET', '/tickets?state=done&before=' + str(ticket + 1), 200)['tickets'][0]
if (row['id'], row['suggestion'], row['decision']) != (ticket, 'billing', 'other'):
    raise RuntimeError('Decision mismatch')
print('PASS: authentication, validation, queued suggestion, override, duplicate review and history')
