<?php
// Test server only. Bind to loopback; a tunnel exposes only payment callbacks/returns.
require __DIR__ . '/harness.php';
$route = $_GET['route'] ?? '';
if ($route === 'extension/payment/begateway/callback1') {
  $c = testController();
  $c->callback1();
  $c->response->output();
} elseif ($route === 'extension/payment/begateway/callback') {
  testController()->callback();
} elseif ($route === 'checkout/success' || $route === 'checkout/checkout') {
  echo 'Test checkout return';
} else {
  http_response_code(404);
}
