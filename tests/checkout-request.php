<?php
namespace BeGateway {
  // Replace only network transport; exercise controller and SDK request serialization.
  class GatewayTransport {
    public static $request;
    public static function submit($url, $request, $headers, $read, $connect) {
      self::$request = $request;
      if ($GLOBALS['test_response'] === 'throw') throw new \Exception('secret personal@example.com');
      return $GLOBALS['test_response'];
    }
  }
}
namespace {
  require __DIR__ . '/harness.php';
  function check($ok, $message) { if (!$ok) throw new Exception($message); echo "PASS $message\n"; }
  $GLOBALS['test_response'] = '{"checkout":{"token":"test","redirect_url":"https://checkout.begateway.com/test"}}';
  foreach (array('EUR' => array(1.23, 123), 'JPY' => array(123, 123), 'BHD' => array(1.234, 1234)) as $code => $amount) {
    $order = testOrder(); $order['currency_code'] = $code; $order['total'] = $amount[0];
    file_put_contents(testStateDir() . '/order-731001.json', json_encode($order));
    $c = testController();
    $c->config->values['payment_begateway_payment_type'] = array('card' => 1, 'halva' => 1, 'erip' => 1);
    $c->config->values['payment_begateway_erip_service_no'] = '99999999';
    check($c->generateToken()['token'] === 'test', "$code checkout response uses SDK");
    $r = \BeGateway\GatewayTransport::$request['checkout'];
    check($r['order']['amount'] === $amount[1] && $r['order']['currency'] === $code, "$code amount conversion");
    check($r['payment_method']['types'] === array('credit_card', 'halva', 'erip'), 'card, Halva and ERIP SDK mapping');
    check($r['payment_method']['erip']['service_no'] === '99999999', 'ERIP configuration retained');
    check($r['customer']['email'] === 'john@example.com' && $r['test'] === true && $r['order']['tracking_id'] === '731001', 'customer, test mode and tracking retained');
    check(strpos($r['settings']['notification_url'], 'callback1') !== false, 'notification URL retained');
  }
  // Currency::format(false) rounds converted totals before minor-unit conversion.
  foreach (array(
    array('EUR', 0.29, 1, 29), array('EUR', 19.99, 1, 1999),
    array('EUR', 1.005, 1, 101), array('EUR', 0.145, 1, 15),
    array('EUR', 0.1, 0.3, 3), array('JPY', 1.5, 1, 2),
    array('BHD', 1.2345, 1, 1235), array('BHD', 0.029, 1, 29),
    array('EUR', 0, 1, 0)
  ) as $case) {
    list($code, $total, $rate, $expected) = $case;
    $order = testOrder();
    $order['currency_code'] = $code; $order['total'] = $total; $order['currency_value'] = $rate;
    file_put_contents(testStateDir() . '/order-731001.json', json_encode($order));
    check(testController()->generateToken()['token'] === 'test', 'fractional checkout created');
    check(\BeGateway\GatewayTransport::$request['checkout']['order']['amount'] === $expected,
      "$code $total at rate $rate preserves $expected minor units");
  }
  foreach (array('not json', '{"checkout":{"status":"error"}}', '{"checkout":{}}', '{"errors":{"email":["personal@example.com"]}}', 'throw') as $bad) {
    $GLOBALS['test_response'] = $bad;
    check(testController()->generateToken() === false, 'invalid/failed token request returns false');
  }
  check(strpos(file_get_contents(testStateDir() . '/webhook.log'), 'personal@example.com') === false, 'remote errors never log PII');
}
