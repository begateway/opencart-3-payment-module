<?php
// Minimal OpenCart service doubles; the payment controller and SDK are real.
error_reporting(E_ALL & ~E_DEPRECATED);
define('DIR_SYSTEM', dirname(__DIR__) . '/upload/system/');
define('DB_PREFIX', 'oc_');
class Controller {
  public $config, $currency, $session, $request, $url, $language, $load, $log, $model_checkout_order, $response, $db;
}
class TestConfig {
  public $values = array();
  public function get($key) {
    $defaults = array('payment_begateway_companyid' => '361',
      'payment_begateway_encyptionkey' => 'b8647b68898b084b836474ed8d61ffe117c9a01168d867f24953b776ddcb134d',
      'payment_begateway_domain_payment_page' => 'checkout.begateway.com',
      'payment_begateway_test_mode' => 1, 'payment_begateway_payment_type' => array('card' => 1),
      'payment_begateway_completed_status_id' => 5, 'payment_begateway_failed_status_id' => 10);
    return $this->values[$key] ?? $defaults[$key] ?? null;
  }
}
class TestCurrency {
  public function format($value, $code, $rate, $format) { return round($value * $rate, $this->getDecimalPlace($code)); }
  public function getDecimalPlace($code) { return $code === 'JPY' ? 0 : ($code === 'BHD' ? 3 : 2); }
}
class TestUrl {
  public function link($route, $args = '', $ssl = '') { return (getenv('BEGATEWAY_TEST_BASE_URL') ?: 'http://127.0.0.1:8099') . '/?route=' . $route; }
}
class TestLanguage {
  public function get($key) { return $key === 'text_order' ? 'Order' : $key; }
  public function load($name) {}
}
class TestLoader {
  public function model($name) {}
  public function view($name, $data) { return $data; }
}
class TestLog {
  public function write($line) { file_put_contents(testStateDir() . '/webhook.log', $line . "\n", FILE_APPEND); }
}
class TestResponse {
  private $headers = array();
  private $body;
  public function addHeader($header) { $this->headers[] = $header; }
  public function setOutput($body) { $this->body = $body; }
  // Same rule as OpenCart 3 system/library/response.php: headers are sent only together with a non-empty body.
  public function output() {
    if ($this->body) {
      foreach ($this->headers as $header) header($header, true);
      echo $this->body;
    }
  }
  public function redirect($url) { header('Location: ' . $url); }
}
function testStateDir() {
  $dir = getenv('BEGATEWAY_TEST_STATE') ?: sys_get_temp_dir() . '/begateway-module-tests';
  if (!is_dir($dir)) mkdir($dir, 0700, true);
  return $dir;
}
function testOrder() {
  return array('order_id' => 731001, 'total' => 1.23, 'currency_code' => 'EUR', 'currency_value' => 1,
    'payment_address_1' => 'Test street 1', 'payment_firstname' => 'John', 'payment_lastname' => 'Doe',
    'payment_iso_code_2' => 'GB', 'payment_city' => 'London', 'telephone' => '123456789',
    'email' => 'john@example.com', 'payment_postcode' => 'N1 1AA', 'payment_zone_code' => '');
}
class TestOrderModel {
  public function getOrder($id) {
    $path = testStateDir() . '/order-' . (int)$id . '.json';
    return file_exists($path) ? json_decode(file_get_contents($path), true) : false;
  }
  public function addOrderHistory($id, $status, $comment = '', $notify = false) {
    $history = json_decode(@file_get_contents(testStateDir() . '/history.json'), true) ?: array();
    $history[] = array('order_id' => $id, 'status' => $status, 'comment' => $comment, 'notify' => $notify);
    file_put_contents(testStateDir() . '/history.json', json_encode($history));
  }
}
class TestDb {
  public function escape($text) { return addslashes($text); }
  public function query($sql) {
    $history = json_decode(@file_get_contents(testStateDir() . '/history.json'), true) ?: array();
    $found = false;
    foreach ($history as $row) {
      if (strpos($sql, "order_id = '" . $row['order_id'] . "'") !== false
        && strpos($sql, "comment = '" . addslashes($row['comment']) . "'") !== false) $found = true;
    }
    return (object)array('num_rows' => (int)$found);
  }
}
require dirname(__DIR__) . '/upload/catalog/controller/extension/payment/begateway.php';
function testController($id = 731001) {
  $c = new ControllerExtensionPaymentBeGateway();
  $c->config = new TestConfig(); $c->currency = new TestCurrency();
  $c->session = (object)array('data' => array('order_id' => $id, 'language' => 'en-gb'));
  $c->request = (object)array('server' => array('REMOTE_ADDR' => '127.0.0.1'));
  $c->url = new TestUrl(); $c->language = new TestLanguage(); $c->load = new TestLoader();
  $c->log = new TestLog(); $c->response = new TestResponse();
  $c->model_checkout_order = new TestOrderModel(); $c->db = new TestDb();
  return $c;
}
