<?php
defined('ABSPATH') || exit;

class TAP_PayPal {
    private static $client_id = '';
    private static $client_secret = '';
    private static $sandbox = true;

    public static function init() {
        self::$client_id     = get_option('tap_paypal_client_id', '');
        self::$client_secret = get_option('tap_paypal_secret', '');
        self::$sandbox       = get_option('tap_paypal_sandbox', '1') === '1';
    }

    public static function get_client_id() {
        self::init();
        return self::$client_id;
    }

    public static function is_ready() {
        self::init();
        if ('' === trim((string) self::$client_id) || '' === trim((string) self::$client_secret)) {
            return false;
        }
        // Sample installer keys look configured but every API call fails.
        // Treat them as unavailable so checkout never offers a broken gateway.
        return !self::has_placeholder_credentials();
    }

    /**
     * True when the stored keys are missing or still the installer's sample
     * values. Payments look enabled but every call dies at the token step, so
     * the settings screen must say so instead of letting an agency discover it
     * at checkout.
     */
    public static function has_placeholder_credentials() {
        self::init();
        $placeholder = ['', 'test-client', 'test-secret', 'YOUR_CLIENT_ID', 'YOUR_SECRET'];
        return in_array(trim((string) self::$client_id), $placeholder, true)
            || in_array(trim((string) self::$client_secret), $placeholder, true);
    }

    public static function is_sandbox() {
        self::init();
        return self::$sandbox;
    }

    public static function currency_code() {
        return class_exists('TAP_Currency') ? TAP_Currency::checkout_code() : 'USD';
    }

    public static function get_base_url() {
        self::init();
        return self::$sandbox ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
    }

    private static function get_access_token() {
        self::init();
        $url = self::get_base_url() . '/v1/oauth2/token';

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode(self::$client_id . ':' . self::$client_secret),
                'Content-Type' => 'application/x-www-form-urlencoded',
            ],
            'body' => 'grant_type=client_credentials',
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('paypal_token_error', $response->get_error_message());
        }

        $body = json_decode(wp_remote_retrieve_body($response));
        if (empty($body->access_token)) {
            return new WP_Error('paypal_token_error', __('Could not get PayPal access token', 'travel-agency-platform'));
        }

        return $body->access_token;
    }

    public static function create_order($booking_id, $return_url, $cancel_url) {
        $booking = TAP_Booking::get_booking($booking_id);
        if (!$booking) return new WP_Error('invalid_booking', __('Booking not found', 'travel-agency-platform'));

        // Retry support: charge only the outstanding balance. A fully paid
        // booking is refused before any access token is fetched.
        $paid_flag = 'paid' === $booking->payment_status;
        $remaining = TAP_Booking::remaining_amount($booking);
        if ($paid_flag || $remaining <= 0.005) {
            return new WP_Error('already_paid', __('Esta reserva ya está pagada por completo.', 'travel-agency-platform'));
        }

        $token = self::get_access_token();
        if (is_wp_error($token)) return $token;

        $service = get_post($booking->service_id);
        $service_name = $service ? $service->post_title : __('Travel Service', 'travel-agency-platform');

        // The booking's frozen currency is authoritative: the service's
        // current currency meta may have changed since the booking was made,
        // and charging in it would be auto-refunded as a currency mismatch.
        $currency = !empty($booking->currency) ? (string) $booking->currency : '';
        if ('' === $currency) {
            $prefix = class_exists('TAP_Post_Types') ? TAP_Post_Types::meta_prefix($booking->service_type) : '';
            $currency = $prefix ? (string) get_post_meta($booking->service_id, '_tap_' . $prefix . '_currency', true) : '';
        }
        if ('' === $currency) $currency = 'USD';

        $url = self::get_base_url() . '/v2/checkout/orders';

        $body = [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $booking->booking_code,
                /* translators: 1: código de la reserva, 2: nombre del servicio */
                'description'  => sprintf(__('Booking %s - %s', 'travel-agency-platform'), $booking->booking_code, $service_name),
                'amount' => [
                    'currency_code' => $currency,
                    'value'         => number_format($remaining, 2, '.', ''),
                    'breakdown' => [
                        'item_total' => [
                            'currency_code' => $currency,
                            'value'         => number_format($remaining, 2, '.', ''),
                        ],
                    ],
                ],
                'items' => [[
                    'name'     => $service_name,
                    'unit_amount' => [
                        'currency_code' => $currency,
                        'value'         => number_format($remaining, 2, '.', ''),
                    ],
                    'quantity' => '1',
                    'category' => 'DIGITAL_GOODS',
                ],],
            ],],
            'payment_source' => [
                'paypal' => [
                    'experience_context' => [
                        'return_url' => $return_url,
                        'cancel_url' => $cancel_url,
                        'user_action' => 'PAY_NOW',
                    ],
                ],
            ],
        ];

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode($body),
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('paypal_order_error', $response->get_error_message());
        }

        $result = json_decode(wp_remote_retrieve_body($response));

        if (empty($result->id)) {
            $error = $result->message ?? __('Could not create PayPal order', 'travel-agency-platform');
            return new WP_Error('paypal_order_error', $error);
        }

        TAP_Booking_Meta::update($booking_id, '_tap_paypal_order_id', $result->id);

        // Keep every created order in the payment ledger (not only the latest
        // postmeta reference). Orders from abandoned checkouts must still
        // resolve to their booking so a later capture webhook credits the
        // right reservation instead of being dropped as an orphan.
        if (class_exists('TAP_Payment')) {
            // Record what this order actually charges (the outstanding
            // balance), not the full total: partial-payment retries create
            // orders for less than the booking total.
            TAP_Payment::record_order($result->id, 'booking', (int) $booking_id, (float) $remaining, 'created');
        }

        $approval_url = '';
        foreach ($result->links as $link) {
            if ($link->rel === 'payer-action') {
                $approval_url = $link->href;
                break;
            }
        }

        return [
            'order_id'     => $result->id,
            'approval_url' => $approval_url,
            'status'       => $result->status,
        ];
    }

    /**
     * Create a generic PayPal Checkout v2 order (used for subscription and
     * promotion payments in addition to bookings).
     *
     * @param float  $amount       Total to charge (USD).
     * @param string $description  Line description shown in the checkout.
     * @param string $reference_id Seller reference (e.g. sub/promo code).
     * @param string $object_type  Object kind recorded on payment ('subscription' | 'promotion').
     * @param int    $object_id    Object id recorded on payment.
     *
     * @return array|WP_Error { order_id, approval_url, status }
     */
    public static function create_order_generic($amount, $description, $reference_id, $object_type, $object_id) {
        $token = self::get_access_token();
        if (is_wp_error($token)) return $token;

        $url = self::get_base_url() . '/v2/checkout/orders';

        $body = [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $reference_id,
                'description'  => $description,
                'amount' => [
                    'currency_code' => self::currency_code(),
                    'value'         => number_format((float) $amount, 2, '.', ''),
                    'breakdown' => [
                        'item_total' => [
                            'currency_code' => self::currency_code(),
                            'value'         => number_format((float) $amount, 2, '.', ''),
                        ],
                    ],
                ],
                'items' => [[
                    'name'        => $description,
                    'unit_amount' => [
                        'currency_code' => self::currency_code(),
                        'value'         => number_format((float) $amount, 2, '.', ''),
                    ],
                    'quantity' => '1',
                    'category' => 'DIGITAL_GOODS',
                ],],
            ],],
        ];

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode($body),
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('paypal_order_error', $response->get_error_message());
        }

        $result = json_decode(wp_remote_retrieve_body($response));

        if (empty($result->id)) {
            $error = $result->message ?? __('Could not create PayPal order', 'travel-agency-platform');
            return new WP_Error('paypal_order_error', $error);
        }

        $approval_url = '';
        foreach ($result->links as $link) {
            if ($link->rel === 'payer-action') {
                $approval_url = $link->href;
                break;
            }
        }

        TAP_Payment::record_order($result->id, $object_type, (int) $object_id, $amount, 'created');

        return [
            'order_id'     => $result->id,
            'approval_url' => $approval_url,
            'status'       => $result->status,
        ];
    }

    public static function capture_order($paypal_order_id) {
        $token = self::get_access_token();
        if (is_wp_error($token)) return $token;

        $url = self::get_base_url() . '/v2/checkout/orders/' . $paypal_order_id . '/capture';

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('paypal_capture_error', $response->get_error_message());
        }

        $result = json_decode(wp_remote_retrieve_body($response));

        if (empty($result->id)) {
            return new WP_Error('paypal_capture_error', __('Could not capture PayPal order', 'travel-agency-platform'));
        }

        $capture = $result->purchase_units[0]->payments->captures[0] ?? null;

        return [
            'status'          => $result->status,
            'capture_id'      => $capture->id ?? '',
            'capture_status'  => $capture->status ?? '',
            'seller_receivable' => $capture->seller_receivable_breakdown ?? null,
            'full_response'   => $result,
        ];
    }

    /**
     * Verify a PayPal webhook through the postback endpoint.
     *
     * Two details are non-negotiable: the endpoint requires a Bearer OAuth
     * token (Basic auth is only for the token request itself), and PayPal signs
     * the EXACT bytes of the raw event. Re-encoding the event would invalidate
     * the signature, so the raw JSON object is injected verbatim into the
     * outer payload instead of being passed as a JSON string.
     */
    public static function verify_webhook($headers, $body) {
        self::init();
        $token = self::get_access_token();
        if (is_wp_error($token) || empty($token)) { return false; }

        // Do not trim: PayPal signs the exact bytes, including any trailing
        // whitespace. Trim is used only to detect an empty payload.
        $raw = is_string($body) ? $body : wp_json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ('' === trim((string) $raw) || !is_object(json_decode($raw))) { return false; }

        $fields = [
            'auth_algo'         => $headers['PAYPAL-AUTH-ALGO'] ?? '',
            'cert_url'          => $headers['PAYPAL-CERT-URL'] ?? '',
            'transmission_id'   => $headers['PAYPAL-TRANSMISSION-ID'] ?? '',
            'transmission_sig'  => $headers['PAYPAL-TRANSMISSION-SIG'] ?? '',
            'transmission_time' => $headers['PAYPAL-TRANSMISSION-TIME'] ?? '',
            'webhook_id'        => get_option('tap_paypal_webhook_id', ''),
        ];
        $parts = [];
        foreach ($fields as $key => $value) {
            $parts[] = wp_json_encode((string) $key) . ':' . wp_json_encode((string) $value);
        }
        $payload = '{' . implode(',', $parts) . ',"webhook_event":' . $raw . '}';

        $url = self::get_base_url() . '/v1/notifications/verify-webhook-signature';
        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
            'body' => $payload,
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) { return false; }

        $result = json_decode(wp_remote_retrieve_body($response));
        return ($result->verification_status ?? '') === 'SUCCESS';
    }

    public static function refund_capture($capture_id, $amount = null, $currency = null) {
        $token = self::get_access_token();
        if (is_wp_error($token)) return $token;

        $url = self::get_base_url() . '/v2/payments/captures/' . $capture_id . '/refund';
        // Refunds MUST use the booking currency, never the display currency
        // that changes with ?lang=. Callers for bookings always pass it.
        $currency = strtoupper((string) ($currency ?: self::currency_code()));

        $body = [];
        if ($amount) {
            $body['amount'] = [
                'currency_code' => $currency,
                'value'         => number_format(floatval($amount), 2, '.', ''),
            ];
        }

        // A retry that sends the same id gets the original refund back instead
        // of returning the money to the client twice.
        $idempotency = hash('sha256', $capture_id . '|'
            . number_format((float) ($amount ?? 0), 2, '.', '') . '|' . $currency);
        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization'    => 'Bearer ' . $token,
                'Content-Type'     => 'application/json',
                'PayPal-Request-Id' => substr($idempotency, 0, 36),
            ],
            'body'    => wp_json_encode($body),
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('paypal_refund_error', $response->get_error_message());
        }

        $result = json_decode(wp_remote_retrieve_body($response));

        if (empty($result->id)) {
            return new WP_Error('paypal_refund_error', __('Could not process refund', 'travel-agency-platform'));
        }

        return [
            'refund_id' => $result->id,
            'status'    => $result->status,
            'amount'    => $result->amount->value ?? $amount,
        ];
    }
}
