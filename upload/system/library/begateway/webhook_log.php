<?php
/** Fail-closed log projection: unknown fields and free text never enter logs. */
class BeGatewayWebhookLog {
  public static function encode($payload) {
    $safe = array('valid_json' => is_array($payload));
    $t = is_array($payload) && isset($payload['transaction']) && is_array($payload['transaction'])
      ? $payload['transaction'] : array();
    foreach (array('status' => array('successful', 'failed', 'pending', 'incomplete', 'error', 'expired'),
      'type' => array('payment', 'authorization', 'capture', 'refund', 'void'),
      'currency' => array()) as $key => $allowed) {
      if (isset($t[$key]) && is_string($t[$key]) && ($allowed ? in_array($t[$key], $allowed, true) : preg_match('/^[A-Z]{3}$/D', $t[$key]))) {
        $safe[$key] = $t[$key];
      }
    }
    if (isset($t['amount']) && is_int($t['amount'])) $safe['amount'] = $t['amount'];
    if (isset($t['test']) && is_bool($t['test'])) $safe['test'] = $t['test'];
    // Hash identifiers to retain correlation without storing user-controlled strings.
    foreach (array('uid', 'tracking_id') as $key) {
      if (isset($t[$key]) && (is_string($t[$key]) || is_int($t[$key]))) {
        $safe[$key . '_sha256'] = hash('sha256', (string)$t[$key]);
      }
    }
    return json_encode($safe);
  }
}
