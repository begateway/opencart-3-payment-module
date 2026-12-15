<?php
require __DIR__ . '/harness.php';
$id = isset($argv[1]) ? (int)$argv[1] : 731001;
$order = testOrder(); $order['order_id'] = $id;
file_put_contents(testStateDir() . '/order-' . $id . '.json', json_encode($order));
$checkout = testController($id)->generateToken();
if (!$checkout) { fwrite(STDERR, "Live checkout creation failed\n"); exit(1); }
echo json_encode($checkout);
