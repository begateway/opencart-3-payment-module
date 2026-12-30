<?php
class ControllerExtensionPaymentBeGateway extends Controller {
  private function configureSdk() {
    require_once DIR_SYSTEM . 'library/begateway/sdk/vendor/autoload.php';
    \BeGateway\Settings::$shopId = (string)$this->config->get('payment_begateway_companyid');
    \BeGateway\Settings::$shopKey = (string)$this->config->get('payment_begateway_encyptionkey');
    \BeGateway\Settings::$checkoutBase = 'https://' . $this->config->get('payment_begateway_domain_payment_page');
    // SDK debug output includes credentials and personal data. Keep it disabled.
    \BeGateway\Logger::getInstance()->setLogLevel(-1);
  }

  private function orderMoney($order_info) {
    $money = new \BeGateway\Money();
    $money->setCurrency($order_info['currency_code']);
    $money->setAmount($this->currency->format($order_info['total'], $order_info['currency_code'],
      $order_info['currency_value'], false));
    return $money;
  }

  public function index() {
    $this->language->load('extension/payment/begateway');
    $this->load->model('checkout/order');

    $checkout_data = $this->generateToken();

    if ($checkout_data) {
      $data['action'] = strtok($checkout_data['redirect_url'], '?');
      $data['token'] = $checkout_data['token'];
    } else {
      $data['token'] = false;
    }

    $data['button_confirm'] = $this->language->get('button_confirm');
    $data['token_error'] = $this->language->get('token_error');
    $data['order_id'] = $this->session->data['order_id'];

    return $this->load->view('extension/payment/begateway', $data);
  }

  public function generateToken(){

    $this->load->model('checkout/order');
    $order_info = $this->model_checkout_order->getOrder($this->session->data['order_id']);
    if (!$order_info) {
      return false;
    }
    $this->configureSdk();
    $request = new \BeGateway\GetPaymentToken();
    $request->money = $this->orderMoney($order_info);
    $request->setDescription($this->language->get('text_order') . ' ' . $order_info['order_id']);
    $request->setTrackingId((string)$order_info['order_id']);
    $request->setTestMode((int)$this->config->get('payment_begateway_test_mode') === 1);
    $request->setLanguage($this->_language($this->session->data['language']));
    $request->setNotificationUrl($this->url->link('extension/payment/begateway/callback1', '', 'SSL'));
    $request->setSuccessUrl($this->url->link('extension/payment/begateway/callback', '', 'SSL'));
    $request->setDeclineUrl($this->url->link('checkout/checkout', '', 'SSL'));
    $request->setFailUrl($this->url->link('checkout/checkout', '', 'SSL'));
    $request->setCancelUrl($this->url->link('checkout/checkout', '', 'SSL'));

    foreach (array('Address' => 'payment_address_1', 'FirstName' => 'payment_firstname',
      'LastName' => 'payment_lastname', 'Country' => 'payment_iso_code_2',
      'City' => 'payment_city', 'Phone' => 'telephone', 'Email' => 'email',
      'Zip' => 'payment_postcode') as $field => $key) {
      $request->customer->{'set' . $field}($order_info[$key]);
    }
    if (in_array($order_info['payment_iso_code_2'], array('US', 'CA'))) {
      $request->customer->setState($order_info['payment_zone_code']);
    }
    $methods = (array)$this->config->get('payment_begateway_payment_type');
    if (!empty($methods['card'])) {
      $request->addPaymentMethod(new \BeGateway\PaymentMethod\CreditCard());
    }
    if (!empty($methods['halva'])) {
      $request->addPaymentMethod(new \BeGateway\PaymentMethod\CreditCardHalva());
    }
    if (!empty($methods['erip'])) {
      $request->addPaymentMethod(new \BeGateway\PaymentMethod\Erip(array(
        'order_id' => $order_info['order_id'], 'account_number' => (string)$order_info['order_id'],
        'service_no' => $this->config->get('payment_begateway_erip_service_no'),
        'service_info' => array($request->getDescription())
      )));
    }
    try {
      $response = $request->submit();
      if ($response->isSuccess() && !$response->isError()) {
        $checkout = $response->getResponseArray()['checkout'];
        if (!empty($checkout['token']) && !empty($checkout['redirect_url'])) {
          return array('token' => $response->getToken(), 'redirect_url' => $response->getRedirectUrl());
        }
      }
    } catch (\Exception $e) {
      // Do not log SDK exceptions: remote errors can echo customer input.
    }
    $this->log->write('BeGateway: payment token request failed.');
    return false;
  }

  public function callback() {

    if (isset($this->session->data['order_id'])) {
      $order_id = $this->session->data['order_id'];
    } else {
      $order_id = 0;
    }

    $this->load->model('checkout/order');
    $order_info = $this->model_checkout_order->getOrder($order_id);

    $this->response->redirect($this->url->link('checkout/success', '', 'SSL'));
  }

  public function callback1() {

    $this->configureSdk();
    require_once DIR_SYSTEM . 'library/begateway/webhook_log.php';
    $webhook = new \BeGateway\Webhook();
    $payload = $webhook->getResponseArray();
    $this->log->write('BeGateway webhook received: ' . BeGatewayWebhookLog::encode($payload));

    // Every error status needs a body: OpenCart sends headers only with non-empty output, otherwise bePaid gets 200.
    if (!\BeGateway\Settings::$shopId || !\BeGateway\Settings::$shopKey || !$webhook->isAuthorized()) {
      $this->response->addHeader('HTTP/1.1 401 Unauthorized');
      $this->response->setOutput('Unauthorized');
      return;
    }
    $transaction = isset($payload['transaction']) ? $payload['transaction'] : null;
    if (!is_array($transaction) || !isset($transaction['tracking_id'], $transaction['uid'], $transaction['status'])
      || (!is_string($transaction['tracking_id']) && !is_int($transaction['tracking_id']))
      || !preg_match('/^[1-9][0-9]*$/D', (string)$transaction['tracking_id'])
      || !is_string($transaction['uid']) || !preg_match('/^[a-zA-Z0-9-]{1,128}$/D', $transaction['uid'])) {
      $this->response->addHeader('HTTP/1.1 400 Bad Request');
      $this->response->setOutput('Bad Request');
      return;
    }
    if (!in_array($transaction['type'] ?? '', array('payment', 'authorization'), true)
      || (!$webhook->isSuccess() && !$webhook->isFailed())) {
      return;
    }
    $order_id = (int)$webhook->getTrackingId();
    $this->load->model('checkout/order');
    $order_info = $this->model_checkout_order->getOrder($order_id);
    if (!$order_info) {
      $this->response->addHeader('HTTP/1.1 404 Not Found');
      $this->response->setOutput('Not Found');
      return;
    }
    $expected = $this->orderMoney($order_info)->getCents();
    if (($transaction['currency'] ?? null) !== $order_info['currency_code']
      || ($transaction['amount'] ?? null) !== $expected
      || ($transaction['test'] ?? null) !== ((int)$this->config->get('payment_begateway_test_mode') === 1)) {
      $this->response->addHeader('HTTP/1.1 400 Bad Request');
      $this->response->setOutput('Bad Request');
      return;
    }
    $status_id = $this->config->get($webhook->isSuccess()
      ? 'payment_begateway_completed_status_id' : 'payment_begateway_failed_status_id');
    $comment = 'UID: ' . $webhook->getUid() . '. Status: ' . $webhook->getStatus();
    $duplicate = $this->db->query("SELECT order_history_id FROM " . DB_PREFIX . "order_history WHERE order_id = '" . $order_id
      . "' AND comment = '" . $this->db->escape($comment) . "' LIMIT 1");
    if (!$duplicate->num_rows) {
      $this->model_checkout_order->addOrderHistory($order_id, $status_id, $comment, true);
    }
  }

  private function _language($lang_id) {
    $lang = substr($lang_id, 0, 2);
    $lang = strtolower($lang);
    return $lang;
  }
}
