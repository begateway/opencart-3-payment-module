"""Assert live success/decline histories and safe logging after browser submissions."""
import hashlib, json, os, pathlib
state = pathlib.Path(os.environ.get('BEGATEWAY_TEST_STATE', '/tmp/begateway-module-tests'))
history = json.loads((state / 'history.json').read_text())
log = (state / 'webhook.log').read_text()
for order, status in [(731101, 5), (731103, 10)]:
    rows = [row for row in history if row['order_id'] == order]
    assert len(rows) == 1 and rows[0]['status'] == status, (order, rows)
    assert hashlib.sha256(str(order).encode()).hexdigest() in log
    assert rows[0]['comment'].endswith('successful' if status == 5 else 'failed')
    print('PASS live gateway webhook persisted order', order, 'status', status)
for value in ['john@example.com', 'John Doe', 'Test street', '4200000000000000', 'b8647b68898b084b836474ed8d61ffe117c9a01168d867f24953b776ddcb134d']:
    assert value not in log, value
print('PASS live logs exclude customer, card and credentials')
