<?php
require __DIR__ . '/harness.php';
require DIR_SYSTEM . 'library/begateway/webhook_log.php';
function check($ok, $message) { if (!$ok) throw new Exception($message); echo "PASS $message\n"; }
$payload = array('transaction' => array('uid' => 'personal@example.com', 'tracking_id' => 'John Doe',
  'status' => 'successful', 'type' => 'payment', 'amount' => 123, 'currency' => 'EUR', 'test' => true,
  'customer' => array('email' => 'personal@example.com', 'ip' => '192.0.2.1'),
  'credit_card' => array('number' => '4200000000000000', 'verification_value' => '123', 'holder' => 'John Doe'),
  'message' => 'personal@example.com', 'additional_data' => array('secret' => 'private'),
  'receipt_url' => 'https://secret', 'token' => 'private'));
$log = BeGatewayWebhookLog::encode($payload);
check(!preg_match('/personal|John|4200000000000000|192\.0\.2\.1|private|secret/', $log), 'PII and unknown nested fields excluded');
check(json_decode($log, true)['amount'] === 123, 'safe operational fields retained');
check(BeGatewayWebhookLog::encode(null) === '{"valid_json":false}', 'malformed JSON never logged raw');
$payload['transaction']['status'] = "successful\npersonal@example.com";
$payload['transaction']['currency'] = 'personal@example.com';
check(strpos(BeGatewayWebhookLog::encode($payload), 'personal') === false, 'allowlisted fields reject injected free text');
require DIR_SYSTEM . 'library/begateway/sdk/vendor/autoload.php';
check(class_exists('BeGateway\\PaymentMethod\\CreditCardHalva') && class_exists('BeGateway\\Webhook'), 'bundled autoloader resolves SDK classes');
// Exercise actual SDK request building without a network call.
$c = testController();
$configure = new ReflectionMethod($c, 'configureSdk'); $configure->setAccessible(true); $configure->invoke($c);
check(\BeGateway\Logger::getInstance() instanceof \BeGateway\Logger, 'SDK configured');
$logger = new ReflectionProperty('BeGateway\\Logger', '_level'); $logger->setAccessible(true);
check($logger->getValue(\BeGateway\Logger::getInstance()) === -1, 'SDK sensitive debug logging disabled');
echo "Regression checks complete\n";
