<?php
/**
 * Pasarela Cecabank sobre el framework de pasarelas de GiveWP (>= 3.0).
 *
 * Una única clase da soporte a los formularios clásicos (v2, shortcodes) a
 * través de getLegacyFormFieldMarkup() y a los formularios del Visual Form
 * Builder (v3, bloques) a través de enqueueScript()/formSettings().
 *
 * Este archivo solo debe incluirse cuando el framework está disponible.
 */

use Give\Donations\Models\Donation;
use Give\Donations\Models\DonationNote;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\Http\Response\Types\RedirectResponse;
use Give\Framework\PaymentGateways\Commands\PaymentRefunded;
use Give\Framework\PaymentGateways\Commands\RedirectOffsite;
use Give\Framework\PaymentGateways\Exceptions\PaymentGatewayException;
use Give\Framework\PaymentGateways\PaymentGateway;

if (!defined('ABSPATH')) {
    exit;
}

class Give_Cecabank_Framework_Gateway extends PaymentGateway
{
    /**
     * Rutas firmadas usadas como URL_OK / URL_NOK en la redirección a Cecabank.
     *
     * @var string[]
     */
    public $secureRouteMethods = [
        'handleSuccessRedirect',
        'handleFailureRedirect',
    ];

    /**
     * @inheritDoc
     */
    public static function id(): string
    {
        return 'cecabank';
    }

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return self::id();
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return $this->getLabel('admin_label');
    }

    /**
     * @inheritDoc
     */
    public function getPaymentMethodLabel(): string
    {
        return $this->getLabel('checkout_label');
    }

    /**
     * Mantiene la compatibilidad con el filtro histórico give_cecabank_label.
     */
    private function getLabel(string $key): string
    {
        $labels = apply_filters('give_cecabank_label', [
            'admin_label'    => __('Cecabank', 'givewp_cecabank'),
            'checkout_label' => __('Tarjeta', 'givewp_cecabank'),
        ]);

        return isset($labels[$key]) ? $labels[$key] : __('Cecabank', 'givewp_cecabank');
    }

    /**
     * Campos para los formularios clásicos (v2). Reproduce el comportamiento
     * del hook give_cecabank_cc_form de la integración legacy.
     */
    public function getLegacyFormFieldMarkup(int $formId, array $args): string
    {
        $customize_option = give_get_meta($formId, 'cecabank_customize_cecabank_donations', true, 'enabled');

        if (!give_is_setting_enabled($customize_option, 'enabled')) {
            return '';
        }

        ob_start();
        give_default_cc_address_fields($formId);

        return (string) ob_get_clean();
    }

    /**
     * Script del método de pago para los formularios v3 (bloques).
     */
    public function enqueueScript(int $formId)
    {
        wp_enqueue_script(
            'give-cecabank-gateway',
            GIVE_CECABANK_PLUGIN_URL . '/assets/js/cecabank-gateway.js',
            ['react'],
            GIVE_CECABANK_VERSION,
            true
        );
    }

    /**
     * Datos disponibles en this.settings dentro del JS del método de pago (v3).
     */
    public function formSettings(int $formId): array
    {
        return [
            'label'   => $this->getPaymentMethodLabel(),
            'heading' => __('Pago seguro con tarjeta a través de Cecabank', 'givewp_cecabank'),
            'message' => __(
                'Serás redirigido a la pasarela segura de Cecabank para completar la donación con tu tarjeta. Al terminar volverás a esta página.',
                'givewp_cecabank'
            ),
        ];
    }

    /**
     * @inheritDoc
     *
     * @param Donation $donation
     * @param array    $gatewayData
     *
     * @throws PaymentGatewayException
     */
    public function createPayment(Donation $donation, $gatewayData = []): RedirectOffsite
    {
        $config = Give_Cecabank_Shared::get_client_config_for_form($donation->formId);

        if (empty($config['MerchantID']) || empty($config['ClaveCifrado'])) {
            throw new PaymentGatewayException(
                __('Cecabank no está configurado. Revisa los ajustes de la pasarela.', 'givewp_cecabank')
            );
        }

        $client = new Cecabank\Client($config);

        $client->setFormHiddens($this->buildTransactionFields($client, $donation, $gatewayData));

        return new RedirectOffsite(Give_Cecabank_Shared::build_redirect_url($client));
    }

    /**
     * Campos comunes de la transacción. El módulo de suscripciones los reutiliza
     * añadiendo los datos de recurrencia.
     *
     * @param \Cecabank\Client $client
     * @param Donation         $donation
     * @param array            $gatewayData
     *
     * @return array
     */
    public function buildTransactionFields($client, Donation $donation, $gatewayData): array
    {
        $successUrl = !empty($gatewayData['successUrl'])
            ? $gatewayData['successUrl']
            : Give_Cecabank_Shared::encode_return_url(give_get_success_page_uri());

        if (!empty($gatewayData['failedUrl'])) {
            $failedUrl = $gatewayData['failedUrl'];
        } elseif (!empty($gatewayData['cancelUrl'])) {
            $failedUrl = $gatewayData['cancelUrl'];
        } else {
            $failedUrl = Give_Cecabank_Shared::encode_return_url(give_get_failed_transaction_uri());
        }

        $return = $this->generateSecureGatewayRouteUrl(
            'handleSuccessRedirect',
            $donation->id,
            [
                'givewp-donation-id' => $donation->id,
                'givewp-return-url'  => Give_Cecabank_Shared::encode_return_url($successUrl),
            ]
        );

        $cancel = $this->generateSecureGatewayRouteUrl(
            'handleFailureRedirect',
            $donation->id,
            [
                'givewp-donation-id' => $donation->id,
                'givewp-return-url'  => Give_Cecabank_Shared::encode_return_url($failedUrl),
            ]
        );

        $billing = $donation->billingAddress;

        $acs = Give_Cecabank_Shared::build_acs_data([
            'name'        => trim($donation->firstName . ' ' . $donation->lastName),
            'email'       => $donation->email,
            'city'        => $billing ? $billing->city : '',
            'country'     => $billing ? $billing->country : '',
            'line1'       => $billing ? $billing->address1 : '',
            'line2'       => $billing ? $billing->address2 : '',
            'postal_code' => $billing ? $billing->zip : '',
            'state'       => $billing ? $billing->state : '',
        ]);

        return [
            'Num_operacion' => $donation->id,
            'Descripcion'   => __('Pago del pedido ', 'givewp_cecabank') . $donation->id,
            'Importe'       => $donation->amount->formatToDecimal(),
            'URL_OK'        => $return,
            'URL_NOK'       => $cancel,
            'TipoMoneda'    => $client->getCurrencyCode($donation->amount->getCurrency()->getCode()),
            'datos_acs_20'  => Give_Cecabank_Shared::encode_acs_data($acs),
        ];
    }

    /**
     * Vuelta del donante desde Cecabank tras un pago correcto. La confirmación
     * real del pago llega por la notificación servidor-a-servidor (return_listener).
     */
    protected function handleSuccessRedirect(array $queryParams): RedirectResponse
    {
        return new RedirectResponse(esc_url_raw($queryParams['givewp-return-url']));
    }

    /**
     * Vuelta del donante desde Cecabank tras un pago fallido o cancelado.
     */
    protected function handleFailureRedirect(array $queryParams): RedirectResponse
    {
        $donation = Donation::find((int) $queryParams['givewp-donation-id']);

        if ($donation && $donation->status->isPending()) {
            $donation->status = DonationStatus::FAILED();
            $donation->save();

            DonationNote::create([
                'donationId' => $donation->id,
                'content'    => __('El pago no se completó en Cecabank.', 'givewp_cecabank'),
            ]);
        }

        return new RedirectResponse(esc_url_raw($queryParams['givewp-return-url']));
    }

    /**
     * Devolución desde el panel de donaciones (checkbox de GiveWP al marcar
     * una donación como reembolsada).
     *
     * @param Donation $donation
     *
     * @return PaymentRefunded
     *
     * @throws PaymentGatewayException
     */
    public function refundDonation(Donation $donation)
    {
        $config = Give_Cecabank_Shared::get_client_config_for_form($donation->formId);
        $client = new Cecabank\Client($config);

        try {
            $refunded = $client->refund([
                'Num_operacion' => $donation->id,
                'Referencia'    => $donation->gatewayTransactionId,
                'TipoMoneda'    => $client->getCurrencyCode($donation->amount->getCurrency()->getCode()),
                'Importe'       => $donation->amount->formatToDecimal(),
            ]);
        } catch (\Exception $exception) {
            throw new PaymentGatewayException(
                sprintf(__('Ha fallado la devolución en Cecabank: %s', 'givewp_cecabank'), $exception->getMessage())
            );
        }

        if (!$refunded) {
            throw new PaymentGatewayException(__('Ha fallado la devolución en Cecabank.', 'givewp_cecabank'));
        }

        DonationNote::create([
            'donationId' => $donation->id,
            'content'    => __('Donación devuelta en Cecabank.', 'givewp_cecabank'),
        ]);

        return new PaymentRefunded();
    }
}
