<?php
class ControllerExtensionPaymentBeGateway extends Controller {
  const API_VERSION = 2;

  // Reject webhooks that fail HTTP Basic auth (fail-closed, on by default).
  // bePaid signs notifications with the same Shop ID / Secret Key the module
  // uses to create the payment, so a correctly configured shop always passes.
  // If your web server strips the Authorization header (some FastCGI setups),
  // the log shows "HTTP Basic auth failed": fix the header pass-through, or set
  // this to false temporarily to log failures without rejecting.
  const WEBHOOK_AUTH_ENFORCE = true;

  // Write the full webhook body to the log. Off by default: the body carries
  // cardholder PII — holder name, BIN/last4, bank, IP, e-mail, phone and 3-D
  // Secure data. Enable only for short-term debugging.
  const WEBHOOK_LOG_BODY = false;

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
    $orderAmount = $this->currency->format($order_info['total'], $order_info['currency_code'], $order_info['currency_value'], false);
    $orderAmount = (float)$orderAmount * pow(10,(int)$this->currency->getDecimalPlace($order_info['currency_code']));
    $orderAmount = intval(strval($orderAmount));

    $customer_array =  array (
      'address' => strlen($order_info['payment_address_1']) > 0 ? $order_info['payment_address_1'] : null,
      'first_name' => strlen($order_info['payment_firstname']) > 0 ? $order_info['payment_firstname'] : null,
      'last_name' => strlen($order_info['payment_lastname']) > 0 ? $order_info['payment_lastname'] : null,
      'country' => strlen($order_info['payment_iso_code_2']) > 0 ? $order_info['payment_iso_code_2'] : null,
      'city'=> strlen($order_info['payment_city']) > 0 ? $order_info['payment_city'] : null,
      'phone' => strlen($order_info['telephone']) > 0 ? $order_info['telephone'] : null,
      'email'=> strlen($order_info['email']) > 0 ? $order_info['email'] : null,
      'zip' => strlen($order_info['payment_postcode']) > 0 ? $order_info['payment_postcode'] : null,
      'ip' => $this->request->server['REMOTE_ADDR']
    );

    if (in_array($order_info['payment_iso_code_2'], array('US','CA'))) {
      $customer_array['state'] = $order_info['payment_zone_code'];
    }

    $order_array = array ( 'currency'=> $order_info['currency_code'],
      'amount' => $orderAmount,
      'description' => $this->language->get('text_order'). ' ' .$order_info['order_id'],
      'tracking_id' => $order_info['order_id']);

    $callback_url = $this->url->link('extension/payment/begateway/callback1', '', 'SSL');
    $callback_url = str_replace('carts.local', 'webhook.begateway.com:8443', $callback_url);

    $setting_array = array ( 'success_url'=>$this->url->link('extension/payment/begateway/callback', '', 'SSL'),
      'decline_url'=> $this->url->link('checkout/checkout', '', 'SSL'),
      'cancel_url'=> $this->url->link('checkout/checkout', '', 'SSL'),
      'fail_url'=>$this->url->link('checkout/checkout', '', 'SSL'),
      'language' => $this->_language($this->session->data['language']),
      'notification_url'=> $callback_url);

    $transaction_type='payment';

    $payment_methods_array = array(
      'types' => array(
      )
    );

    $pm_type = $this->config->get('payment_begateway_payment_type');
    if ($pm_type['card'] == 1) {
      $payment_methods_array['types'][] = 'credit_card';
    }

    if ($pm_type['halva'] == 1) {
      $payment_methods_array['types'][] = 'halva';
    }

    if ($pm_type['erip'] == 1) {
      $payment_methods_array['types'][] = 'erip';
      $payment_methods_array['erip'] = array(
        'order_id' => $order_info['order_id'],
        'account_number' => $order_info['order_id'],
        'service_no' => $this->config->get('payment_begateway_erip_service_no'),
        'service_info' => array($order_array['description'])
      );
    }

    $checkout_array = array(
      'version' => '2.1',
      'transaction_type' => $transaction_type,
      'test' => intval($this->config->get('payment_begateway_test_mode')) == 1,
      'settings' =>$setting_array,
      'order' => $order_array,
      'customer' => $customer_array
      );

    if (count($payment_methods_array['types']) > 0) {
      $checkout_array['payment_method'] = $payment_methods_array;
    }

    $token_json =  array('checkout' =>$checkout_array );

    $this->load->model('checkout/order');

    $post_string = json_encode($token_json);

    $username=$this->config->get('payment_begateway_companyid');
    $password=$this->config->get('payment_begateway_encyptionkey');
    $ctp_url = 'https://' . $this->config->get('payment_begateway_domain_payment_page') . '/ctp/api/checkouts';

    $curl = curl_init($ctp_url);
    curl_setopt($curl, CURLOPT_PORT, 443);
    curl_setopt($curl, CURLOPT_HEADER, 0);
    curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, 0);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($curl, CURLOPT_HTTPHEADER, array(
      'X-API-Version: ' . self::API_VERSION,
      'Content-Type: application/json',
      'Content-Length: '.strlen($post_string))) ;
    curl_setopt($curl, CURLOPT_FORBID_REUSE, 1);
    curl_setopt($curl, CURLOPT_FRESH_CONNECT, 1);
    curl_setopt($curl, CURLOPT_POST, 1);
    curl_setopt($curl, CURLOPT_USERPWD, "$username:$password");
    curl_setopt($curl, CURLOPT_POSTFIELDS, $post_string);

    $response = curl_exec($curl);
    $curl_error = curl_error($curl);
    $curl_errno = curl_errno($curl);
    curl_close($curl);

    if (!$response) {
      $this->log->write("Payment token request failed: $curl_error ($curl_errno)");
      return false;
    }

    $token = json_decode($response,true);

    if ($token == NULL) {
      $this->log->write("Payment token response parse error: $response");
      return false;
    }

    if (isset($token['errors'])) {
      $this->log->write("Payment token request validation errors: $response");
      return false;
    }

    if (isset($token['response']) && isset($token['response']['message'])) {
      $this->log->write("Payment token request error: $response");
      return false;
    }

    if (isset($token['checkout']) && isset($token['checkout']['token'])) {
      return $token['checkout'];
    } else {
      $this->log->write("No payment token in response: $response");
      return false;
    }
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

    // Verify the webhook authenticity: bePaid signs notifications with HTTP
    // Basic auth using Shop ID : Secret Key (the same credentials as the API).
    // Without this check any POST could mark an order as paid. Fail-closed: when
    // enforcement is on, a request with missing/mismatched credentials is
    // rejected and the order is left untouched.
    $shop_id = (string)$this->config->get('payment_begateway_companyid');
    $secret_key = (string)$this->config->get('payment_begateway_encyptionkey');

    if (!$this->verifyWebhookBasicAuth($shop_id, $secret_key)) {
      if (self::WEBHOOK_AUTH_ENFORCE) {
        $this->log->write('BeGateway webhook REJECTED: HTTP Basic auth failed');
        $this->response->addHeader('HTTP/1.1 401 Unauthorized');
        // setOutput is required: response->output() only sends headers when the
        // output is non-empty, otherwise the 401 is lost and bePaid treats the
        // webhook as accepted.
        $this->response->setOutput('Unauthorized');
        return;
      }

      // Log-only mode: record the failure but keep processing as before, so an
      // integrator can confirm the credentials reach PHP without breaking
      // payments, then switch WEBHOOK_AUTH_ENFORCE on.
      $this->log->write('BeGateway webhook: HTTP Basic auth failed — log-only mode, processing continued');
    } else {
      $this->log->write('BeGateway webhook: HTTP Basic auth passed');
    }

    $postData =  (string)file_get_contents("php://input");

    $post_array = json_decode($postData, true);

    if (!isset($post_array['transaction'])) {
      // The webhook passed HTTP Basic auth but carries no transaction (or the
      // body is not a JSON object). Log one PII-free line to understand what
      // kind of notification it was; the raw body is never logged.
      $ct = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
      if (is_array($post_array)) {
        $json_state = 'ok';
        $keys = implode(',', array_keys($post_array));
        $enum = array();
        foreach (array('status', 'type', 'kind', 'state', 'amount', 'currency') as $k) {
          if (isset($post_array[$k]) && is_scalar($post_array[$k])) {
            $enum[] = $k . '=' . $post_array[$k];
          }
        }
        $enum = $enum ? ' ' . implode(' ', $enum) : '';
      } else {
        $json_state = 'json error: ' . json_last_error_msg();
        $keys = '';
        $enum = '';
      }
      $this->log->write('BeGateway webhook without transaction: content_type=' . $ct . ' len=' . strlen($postData) . ' json=' . $json_state . ' keys=[' . $keys . ']' . $enum);
      return;
    }

    $order_id = $post_array['transaction']['tracking_id'];

    $order_id = $post_array['transaction']['tracking_id'];
    $status = $post_array['transaction']['status'];

    $transaction_id = $post_array['transaction']['uid'];
    $transaction_message = $post_array['transaction']['message'];

    $three_d = '';

    if (isset($post_array['transaction']['three_d_secure_verification'])) {
      $three_d = $post_array['transaction']['three_d_secure_verification']['pa_status'];
      if (isset($three_d)) {
        $three_d = '3-D Secure: ' . $three_d . '.';
      } 
    }

    // Log only the service fields, never the raw body (it contains cardholder PII).
    $amount = isset($post_array['transaction']['amount']) ? $post_array['transaction']['amount'] : '';
    $currency = isset($post_array['transaction']['currency']) ? $post_array['transaction']['currency'] : '';
    $this->log->write("Webhook received: tracking_id=$order_id status=$status amount=$amount currency=$currency uid=$transaction_id message=$transaction_message");
    if (self::WEBHOOK_LOG_BODY) {
      $this->log->write("Webhook body: $postData");
    }

    $this->load->model('checkout/order');

    $order_info = $this->model_checkout_order->getOrder($order_id);

    if ($order_info) {
      $this->model_checkout_order->addOrderHistory($order_id, $this->config->get('config_order_status_id'));

      if(isset($status) && $status == 'successful'){
        $this->model_checkout_order->addOrderHistory($order_id, $this->config->get('payment_begateway_completed_status_id'), "UID: $transaction_id. $three_d Processor message: $transaction_message", true);
      }
      if(isset($status) && ($status == 'failed')){
        $this->model_checkout_order->addOrderHistory($order_id, $this->config->get('payment_begateway_failed_status_id'), "UID: $transaction_id. Fail reason: $transaction_message", true);
      }
    }
  }

  // Verify HTTP Basic auth of the incoming bePaid webhook. Credentials are read
  // straight from $_SERVER rather than request->server, because the core runs
  // values through htmlspecialchars() which could corrupt the secret. Under
  // FastCGI/alt-php PHP_AUTH_* may be empty, so we also parse the Authorization
  // header ourselves (including REDIRECT_HTTP_AUTHORIZATION).
  private function verifyWebhookBasicAuth($shop_id, $secret_key) {
    if ($shop_id === '' || $secret_key === '') {
      return false;
    }

    $user = null;
    $pass = null;

    if (isset($_SERVER['PHP_AUTH_USER'])) {
      $user = $_SERVER['PHP_AUTH_USER'];
      $pass = isset($_SERVER['PHP_AUTH_PW']) ? $_SERVER['PHP_AUTH_PW'] : '';
    } else {
      $header = '';
      foreach (array('HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION') as $key) {
        if (!empty($_SERVER[$key])) {
          $header = $_SERVER[$key];
          break;
        }
      }

      if (stripos($header, 'Basic ') === 0) {
        $decoded = base64_decode(substr($header, 6), true);
        if ($decoded !== false && strpos($decoded, ':') !== false) {
          list($user, $pass) = explode(':', $decoded, 2);
        }
      }
    }

    if ($user === null) {
      return false;
    }

    return hash_equals($shop_id, (string)$user) && hash_equals($secret_key, (string)$pass);
  }

  private function _language($lang_id) {
    $lang = substr($lang_id, 0, 2);
    $lang = strtolower($lang);
    return $lang;
  }
}
