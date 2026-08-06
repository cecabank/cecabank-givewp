<?php

/**
 * 
 * 1. Init payment: process_payment function
 *    - create_payment function
 *    - get_cecabank function
 *    - redirect to cecabank_payment_pg page
 * 
 * 2. Verify payment: return_listener function
 *    - verify all the payment & order data
 *    - publish_payment function
 *    - redirect
 * 
 */


if (!defined('ABSPATH')) {
    exit;
}

$autoloader_param = __DIR__ . '/../lib/Cecabank/Client.php';
try {
    require_once $autoloader_param;
} catch (\Exception $e) {
    throw new \Exception('Error en el plugin de Cecabank al cargar la librería.');
}

class Give_Cecabank_Gateway
{
    private static $instance;

    private function __construct()
    {
        // Hooks comunes a ambos modos: notificación servidor-a-servidor de
        // Cecabank, visibilidad por formulario y página de confirmación legacy.
        add_action('init', array($this, 'return_listener'));
        add_filter('give_enabled_payment_gateways', array($this, 'give_filter_cecabank_gateway'), 10, 2);
        add_filter('give_payment_confirm_cecabank', array($this, 'give_cecabank_success_page_content'));

        // Con GiveWP >= 3.0 el procesado del pago y los campos del formulario
        // los gestiona la clase del framework (Give_Cecabank_Framework_Gateway).
        if (!GiveWP_Gateway_Cecabank::supports_gateway_framework()) {
            add_action('give_gateway_cecabank', array($this, 'process_payment'));
            add_action('give_cecabank_cc_form', array($this, 'give_cecabank_cc_form'));
        }
    }

    public static function get_instance()
    {
        if (null === static::$instance) {
            static::$instance = new static();
        }

        return static::$instance;
    }

    public function give_filter_cecabank_gateway($gateway_list, $form_id)
    {
        if ((false === strpos($_SERVER['REQUEST_URI'], '/wp-admin/post-new.php?post_type=give_forms'))
            && $form_id
            && !give_is_setting_enabled(give_get_meta($form_id, 'cecabank_customize_cecabank_donations', true, 'enabled'), array('enabled'))
        ) {
            unset($gateway_list['cecabank']);
        }
        return $gateway_list;
    }

    private function create_payment($purchase_data)
    {
        $form_id = intval($purchase_data['post_data']['give-form-id']);
        $price_id = isset($purchase_data['post_data']['give-price-id']) ? $purchase_data['post_data']['give-price-id'] : '';

        // Collect payment data.
        $insert_payment_data = array(
            'price' => $purchase_data['price'],
            'give_form_title' => $purchase_data['post_data']['give-form-title'],
            'give_form_id' => $form_id,
            'give_price_id' => $price_id,
            'date' => $purchase_data['date'],
            'user_email' => $purchase_data['user_email'],
            'purchase_key' => $purchase_data['purchase_key'],
            'currency' => give_get_currency($form_id, $purchase_data),
            'user_info' => $purchase_data['user_info'],
            'status' => 'pending',
            'gateway' => 'cecabank',
        );

        /**
         * Filter the payment params.
         *
         * @since 0.0.1
         *
         * @param array $insert_payment_data
         */
        $insert_payment_data = apply_filters('give_create_payment', $insert_payment_data);

        // Record the pending payment.
        return give_insert_payment($insert_payment_data);
    }

    function get_client_config($form_id) {
        return Give_Cecabank_Shared::get_client_config($form_id);
    }

    private function get_cecabank($purchase_data)
    {
        //ob_start();
        $form_id = intval($purchase_data['post_data']['give-form-id']);

        $custom_donation = give_get_meta($form_id, 'cecabank_customize_cecabank_donations', true, 'enabled');
        $status = give_is_setting_enabled($custom_donation, 'enabled');

        if ($status) {
            return $this->get_client_config($form_id);
        }
        return $this->get_client_config(null);
    }

    public function process_regular_payment( $cecabank_client, $purchase_data, $payment_id ) {

        $user = $purchase_data['user_info'];

        $acs = Give_Cecabank_Shared::build_acs_data(array(
            'name'        => $user['first_name'] . ' ' . $user['last_name'],
            'email'       => $purchase_data['user_email'],
            'city'        => $user['address']['city'],
            'country'     => $user['address']['country'],
            'line1'       => $user['address']['line1'],
            'line2'       => $user['address']['line2'],
            'postal_code' => $user['address']['zip'],
            'state'       => $user['address']['state'],
        ));

        $return = add_query_arg(array(
            'payment-confirmation' => 'cecabank',
            'payment-id' => $payment_id,
        ), get_permalink(give_get_option('success_page')));
        $cancel = give_get_failed_transaction_uri('?payment-id=' . $payment_id . '&error_message=error&is_recurring=false');

        // Create transaction
        $cecabank_client->setFormHiddens(array(
            'Num_operacion' => $payment_id,
            'Descripcion' => __('Pago del pedido ', 'givewp_cecabank').$payment_id,
            'Importe' => $purchase_data['price'],
            'URL_OK' => $return,
            'URL_NOK' => $cancel,
            'TipoMoneda' => $cecabank_client->getCurrencyCode(give_get_currency(intval($purchase_data['post_data']['give-form-id']), $purchase_data)),
            'datos_acs_20' => Give_Cecabank_Shared::encode_acs_data($acs)
        ));

        $payment_url = Give_Cecabank_Shared::build_redirect_url($cecabank_client);

        $payment_page = '<script type="text/javascript">
            window.onload = function(){
                window.parent.location = ' . wp_json_encode($payment_url) . ';
              }
            </script>';

        echo $payment_page;
    }

    public function process_payment($purchase_data)
    {
        $get_vars = give_clean($_GET);

        // Validate nonce.
        give_validate_nonce($purchase_data['gateway_nonce'], 'give-gateway');

        $config = $this-> get_client_config(null);

        $cecabank_client = new Cecabank\Client($config);

        $payment_id = $this->create_payment($purchase_data);

        // Check payment.
        if (empty($payment_id)) {
            // Record the error.
            give_record_gateway_error(__('Payment Error', 'give_cecabank'), sprintf( /* translators: %s: payment data */
                __('Fallo en la creación del pago. Información: %s', 'give_cecabank'),
                json_encode($purchase_data)
            ), $payment_id);
            // Problems? Send back.
            give_send_back_to_checkout();
        }

        $result = $this->process_regular_payment( $cecabank_client, $purchase_data, $payment_id );

        exit;
    }

    public function refund($payment_id, $reference, $form_id, $amount) {
        $config = $this-> get_client_config(null);

        $cecabank_client = new Cecabank\Client($config);

        $refund_data = array(
            'Num_operacion' => $payment_id,
            'Referencia' => $reference,
            'TipoMoneda' => $cecabank_client->getCurrencyCode(give_get_currency(intval($form_id))),
            'Importe' => $amount
        );

        return $cecabank_client->refund($refund_data);
    }

    public function give_cecabank_cc_form($form_id)
    {
        // ob_start();
        $post_cecabank_customize_option = give_get_meta($form_id, 'cecabank_customize_cecabank_donations', true, 'enabled');

        // Output Address fields if global option is on and user hasn't elected to customize this form's offline donation options
        if (
            (give_is_setting_enabled($post_cecabank_customize_option, 'enabled'))
        ) {
            give_default_cc_address_fields($form_id);
            return true;
        }

        return false;
        // echo ob_get_clean();
    }

    private function publish_payment($payment_id, $transaction_id)
    {
        if ('publish' !== get_post_status($payment_id)) {
            give_set_payment_transaction_id($payment_id, $transaction_id);
            give_update_payment_status($payment_id, 'publish');
            give_insert_payment_note($payment_id, "Payment ID: {$payment_id}, Transaction ID: {$transaction_id}");
        }
    }

    public function return_listener()
    {
        if (empty($_POST['Num_operacion'])) {
            return;
        }
        $config = $this->get_client_config(null);
        $config['Cifrado'] = 'SHA2';

        $cecabank_client = new Cecabank\Client($config);

        $payment_id = $_POST['Num_operacion'];

        // Detección de donación recurrente compatible con ambos flujos
        // (formularios legacy y suscripciones creadas por el framework nuevo):
        // la suscripción se localiza por el pago padre en la tabla de
        // suscripciones del add-on de donaciones recurrentes.
        $is_recurring = false;
        $subscription = false;
        if (function_exists('give_recurring_get_subscription_by')) {
            $subscription = give_recurring_get_subscription_by('payment', $payment_id);
            $is_recurring = !empty($subscription) && !empty($subscription->id);
        }

        try {
            $cecabank_client->checkTransaction($_POST);
        } catch (\Exception $e) {
            give_record_gateway_error(__('Cecabank Error', 'give'), wp_json_encode($_POST), $payment_id);
            status_header(400);
            exit;
        }

        $transaction_id = $_POST['Referencia'];
        $payment_amount = give_donation_amount($payment_id);

        if ($is_recurring) {
            $total_payments = intval($subscription->get_total_payments());
            $bill_times     = intval($subscription->bill_times);
            if (0 === $bill_times || $total_payments < $bill_times) {
                // Look to see if we have set the transaction ID on the parent payment yet.
                if (!$subscription->get_transaction_id()) {
                    // This is the initial transaction payment aka first subscription payment.
                    $subscription->set_transaction_id($transaction_id);
                    $args = [
                        'status'     => 'active',
                        'profile_id' => $transaction_id,
                    ];
                    $subscription->update($args);
                } else {

                    $args = array(
                        'amount'         => $payment_amount,
                        'transaction_id' => $transaction_id,
                        'post_date'      => date_i18n('Y-m-d H:i:s', current_time( 'timestamp' ) ),
                    );
                    // We have a renewal.
                    $subscription->add_payment($args);
                    $subscription->renew();

                    // Update Total Payments as new renewal might have added.
                    $total_payments = $subscription->get_total_payments();

                    // Check if this subscription is complete.
                    if ($total_payments >= $bill_times && 0 !== $bill_times) {
                        $subscription->complete();
                    }
                }
            } else {
                // Check if this subscription is complete.
                if ($total_payments >= $bill_times && 0 !== $bill_times) {
                    $subscription->complete();
                }
            }
        }

        $this->publish_payment($payment_id, $transaction_id);

        die($cecabank_client->successCode());
    }

    public function give_cecabank_success_page_content($content)
    {
        if (!isset($_GET['payment-id']) && !give_get_purchase_session()) {
            return $content;
        }

        $payment_id = isset($_GET['payment-id']) ? absint($_GET['payment-id']) : false;

        if (!$payment_id) {
            $session    = give_get_purchase_session();
            $payment_id = give_get_donation_id_by_key($session['purchase_key']);
        }

        $payment = get_post($payment_id);
        if ($payment && 'pending' === $payment->post_status) {

            // Payment is still pending so show processing indicator to fix the race condition.
            ob_start();

            give_get_template_part('payment', 'processing');

            $content = ob_get_clean();
        }

        return $content;
    }
}
Give_Cecabank_Gateway::get_instance();
