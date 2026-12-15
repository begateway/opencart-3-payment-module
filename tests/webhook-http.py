"""Run while `php -S 127.0.0.1:8099 tests/router.php` is running."""
import base64, json, os, pathlib, urllib.request, urllib.error
base = os.environ.get('BEGATEWAY_LOCAL_URL', 'http://127.0.0.1:8099')
state = pathlib.Path(os.environ.get('BEGATEWAY_TEST_STATE', '/tmp/begateway-module-tests'))
state.mkdir(exist_ok=True)
order = dict(order_id=731002, total=1.23, currency_code='EUR', currency_value=1)
(state / 'order-731002.json').write_text(json.dumps(order))
(state / 'history.json').write_text('[]')
secret = 'b8647b68898b084b836474ed8d61ffe117c9a01168d867f24953b776ddcb134d'
auth = 'Basic ' + base64.b64encode(('361:' + secret).encode()).decode()
transaction = dict(uid='test-http-uid', tracking_id='731002', status='successful', type='payment',
                   amount=123, currency='EUR', test=True, message='private@example.com',
                   customer=dict(email='private@example.com'), credit_card=dict(number='4200000000000000'))
def post(payload, expected=200, authorized=True):
    body = payload if isinstance(payload, bytes) else json.dumps(payload).encode()
    headers = {'Content-Type': 'application/json'}
    if authorized: headers['Authorization'] = auth
    request = urllib.request.Request(base + '/?route=extension/payment/begateway/callback1', data=body, headers=headers)
    try:
        status = urllib.request.urlopen(request).status
    except urllib.error.HTTPError as error:
        status = error.code
    assert status == expected, (status, expected, payload)
    print('PASS webhook HTTP', expected)
def history(): return json.loads((state / 'history.json').read_text())
post({'transaction': transaction}, 401, False)
assert not history()
post(b'{bad private@example.com', 400)
post({'transaction': transaction})
post({'transaction': transaction})
assert len(history()) == 1 and history()[0]['status'] == 5
for key, value in [('amount', 124), ('currency', 'USD'), ('test', False), ('tracking_id', '../bad')]:
    post({'transaction': dict(transaction, **{key: value})}, 400)
assert len(history()) == 1
post({'transaction': dict(transaction, type='refund')})
post({'transaction': dict(transaction, status='pending')})
assert len(history()) == 1
post({'transaction': dict(transaction, tracking_id='999999')}, 404)
post({'transaction': dict(transaction, uid='test-decline-uid', status='failed')})
assert len(history()) == 2 and history()[1]['status'] == 10
log = (state / 'webhook.log').read_text()
assert 'private@example.com' not in log and '4200000000000000' not in log and secret not in log
assert 'private@example.com' not in json.dumps(history())
print('PASS authentication, malformed input, success, failure, replay, mismatch, irrelevant events and PII exclusion')

# Both checkout and callback must use OpenCart currency precision, including rate conversion.
for index, (code, total, rate, minor) in enumerate([
    ('EUR', 0.29, 1, 29), ('EUR', 19.99, 1, 1999),
    ('EUR', 1.005, 1, 101), ('EUR', 0.145, 1, 15),
    ('EUR', 0.1, 0.3, 3), ('JPY', 1.5, 1, 2),
    ('BHD', 1.2345, 1, 1235), ('BHD', 0.029, 1, 29)
]):
    order_id = 732000 + index
    fixture = dict(order_id=order_id, total=total, currency_code=code, currency_value=rate)
    (state / f'order-{order_id}.json').write_text(json.dumps(fixture))
    event = dict(transaction, tracking_id=str(order_id), uid=f'precision-{index}', currency=code, amount=minor)
    before = len(history())
    for delta in (-1, 1):
        post({'transaction': dict(event, amount=minor + delta)}, 400)
        assert len(history()) == before, 'One-minor-unit mismatch must not update history'
    post({'transaction': event})
    assert len(history()) == before + 1 and history()[-1]['order_id'] == order_id
    print('PASS exact minor-unit webhook amount', code, total, rate, minor)
