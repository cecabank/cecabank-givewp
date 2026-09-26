<?php
/**
 * Lógica compartida entre la integración legacy (GiveWP 2.x) y la integración
 * con el framework de pasarelas (GiveWP >= 3.0, formularios v2 y v3).
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once GIVE_CECABANK_PLUGIN_DIR . '/lib/Cecabank/Client.php';

class Give_Cecabank_Shared
{
    /**
     * Longitud de la clave secreta antigua de Cecabank (firma SHA2). Cualquier
     * otra longitud se trata como clave HMAC (normalmente 32 caracteres).
     *
     * Es el único sitio donde vive esta regla: get_client_config() la usa para
     * elegir el cifrado de la firma y Give_Cecabank_Security_Notice para avisar
     * en el admin a los comercios que aún tienen la clave antigua.
     */
    const SHA2_SECRET_KEY_LENGTH = 8;

    /**
     * Si una clave secreta es la clave antigua de 8 caracteres (firma SHA2).
     *
     * @param mixed $secret_key
     *
     * @return bool
     */
    public static function is_sha2_secret_key($secret_key)
    {
        return strlen((string) $secret_key) === self::SHA2_SECRET_KEY_LENGTH;
    }

    /**
     * Código de idioma de Cecabank a partir del locale de WordPress.
     *
     * @return string
     */
    public static function get_locale_lang()
    {
        $locale = get_locale();
        if ($locale) {
            $locale = substr($locale, 0, 2);
        }

        switch ($locale) {
            case 'en':
                return '6';
            case 'fr':
                return '7';
            case 'de':
                return '8';
            case 'pt':
                return '9';
            case 'it':
                return '10';
            case 'ru':
                return '14';
            case 'no':
                return '15';
            case 'ca':
                return '2';
            case 'eu':
                return '3';
            case 'gl':
                return '4';
            default:
                return '1';
        }
    }

    /**
     * Configuración del cliente de Cecabank. Con $form_id usa los ajustes del
     * formulario; sin él, los ajustes globales de la pasarela.
     *
     * @param int|null $form_id
     *
     * @return array
     */
    public static function get_client_config($form_id = null)
    {
        if ($form_id) {
            $secret_key  = give_get_meta($form_id, 'cecabank_secret_key', true);
            $environment = give_get_meta($form_id, 'cecabank_environment', true);
            $merchant    = give_get_meta($form_id, 'cecabank_merchant', true);
            $acquirer    = give_get_meta($form_id, 'cecabank_acquirer', true);
            $terminal    = give_get_meta($form_id, 'cecabank_terminal', true);
        } else {
            $secret_key  = give_get_option('cecabank_secret_key');
            $environment = give_get_option('cecabank_environment');
            $merchant    = give_get_option('cecabank_merchant');
            $acquirer    = give_get_option('cecabank_acquirer');
            $terminal    = give_get_option('cecabank_terminal');
        }

        $cifrado = self::is_sha2_secret_key($secret_key) ? 'SHA2' : 'HMAC';

        return array(
            'Environment'    => $environment,
            'MerchantID'     => $merchant,
            'AcquirerBIN'    => $acquirer,
            'TerminalID'     => $terminal,
            'ClaveCifrado'   => $secret_key,
            'Exponente'      => '2',
            'Cifrado'        => $cifrado,
            'Idioma'         => self::get_locale_lang(),
            'Pago_soportado' => 'SSL',
            'versionMod'     => 'G-' . GIVE_CECABANK_VERSION,
        );
    }

    /**
     * Configuración para un formulario concreto: usa las credenciales del
     * formulario solo si tiene la personalización habilitada; si no, las globales.
     *
     * @param int $form_id
     *
     * @return array
     */
    public static function get_client_config_for_form($form_id)
    {
        $custom_donation = give_get_meta($form_id, 'cecabank_customize_cecabank_donations', true, 'disabled');

        if (give_is_setting_enabled($custom_donation, 'enabled') && give_get_meta($form_id, 'cecabank_merchant', true)) {
            return self::get_client_config($form_id);
        }

        return self::get_client_config(null);
    }

    /**
     * Construye el bloque de datos ACS 2.0 (3-D Secure) a partir de los datos
     * del donante.
     *
     * @param array $args {name, email, city, country, line1, line2, postal_code, state, phone}
     *
     * @return array
     */
    public static function build_acs_data(array $args)
    {
        $defaults = array(
            'name'        => '',
            'email'       => '',
            'city'        => '',
            'country'     => '',
            'line1'       => '',
            'line2'       => '',
            'postal_code' => '',
            'state'       => '',
            'phone'       => '',
        );
        $args = array_merge($defaults, $args);

        $acs = array();

        // Cardholder
        $cardholder = array();

        $bill_address = array_filter(array(
            'CITY'      => $args['city'],
            'COUNTRY'   => $args['country'],
            'LINE1'     => $args['line1'],
            'LINE2'     => $args['line2'],
            'POST_CODE' => $args['postal_code'],
            'STATE'     => $args['state'],
        ));
        if ($bill_address) {
            $cardholder['BILL_ADDRESS'] = $bill_address;
        }
        if (trim($args['name'])) {
            $cardholder['NAME'] = trim($args['name']);
        }
        if ($args['email']) {
            $cardholder['EMAIL'] = $args['email'];
        }
        if ($cardholder) {
            $acs['CARDHOLDER'] = $cardholder;
        }

        // Purchase (donación digital: la dirección de envío replica la de facturación)
        $purchase = array();

        $ship_address = array_filter(array(
            'CITY'      => $args['city'],
            'COUNTRY'   => $args['country'],
            'LINE1'     => $args['line1'],
            'LINE2'     => $args['line2'],
            'POST_CODE' => $args['postal_code'],
            'STATE'     => $args['state'],
        ));
        if ($ship_address) {
            $purchase['SHIP_ADDRESS'] = $ship_address;
        }
        if ($args['phone']) {
            $purchase['MOBILE_PHONE'] = array(
                'SUBSCRIBER' => $args['phone'],
            );
        }
        $acs['PURCHASE'] = $purchase;

        // Merchant risk
        $acs['MERCHANT_RISK_IND'] = array(
            'PRE_ORDER_PURCHASE_IND' => 'AVAILABLE',
            'SHIP_INDICATOR'         => 'DIGITAL_GOODS',
            'DELIVERY_TIMEFRAME'     => 'ELECTRONIC_DELIVERY',
            'DELIVERY_EMAIL_ADDRESS' => $args['email'],
            'REORDER_ITEMS_IND'      => 'FIRST_TIME_ORDERED',
        );
        if (!$args['email']) {
            unset($acs['MERCHANT_RISK_IND']['DELIVERY_EMAIL_ADDRESS']);
        }

        // Account info
        $acs['ACCOUNT_INFO'] = array(
            'SUSPICIOUS_ACC_ACTIVITY' => 'NO_SUSPICIOUS',
            'CH_ACC_AGE_IND'          => 'JUST_CHANGED',
            'PAYMENT_ACC_IND'         => 'JUST_CHANGED',
            'CH_ACC_CHANGE_IND'       => 'JUST_CHANGED',
            'SHIP_NAME_INDICATOR'     => 'IDENTICAL',
        );

        return $acs;
    }

    /**
     * Codifica el bloque ACS como lo espera Cecabank.
     *
     * @param array $acs
     *
     * @return string
     */
    public static function encode_acs_data(array $acs)
    {
        return base64_encode(str_replace('[]', '{}', json_encode($acs)));
    }

    /**
     * Guarda los campos del formulario de pago en un transient y devuelve la
     * URL de la página intermedia que redirige a Cecabank.
     *
     * @param \Cecabank\Client $cecabank_client Cliente con los hiddens ya generados.
     *
     * @return string
     */
    public static function build_redirect_url($cecabank_client)
    {
        $token = wp_generate_password(64, false, false);

        set_transient(
            'give_cecabank_pg_' . $token,
            array(
                'action' => $cecabank_client->getPath(),
                'fields' => $cecabank_client->hidden,
            ),
            10 * MINUTE_IN_SECONDS
        );

        return add_query_arg(
            array(
                'cecabank-payment-pg' => '1',
                'token'               => $token,
            ),
            site_url('/cecabank_payment_pg')
        );
    }

    /**
     * Normaliza una URL de retorno para pasarla como argumento de query en las
     * rutas seguras de la pasarela. Los formularios v3 la entregan ya codificada
     * (rawurlencode); los v2 la entregan en claro.
     *
     * @param string $url
     *
     * @return string URL codificada una sola vez.
     */
    public static function encode_return_url($url)
    {
        if (false !== strpos($url, '://')) {
            return rawurlencode($url);
        }

        return $url;
    }
}
