<?php
/**
 * Módulo de suscripciones de Cecabank para el framework de pasarelas de
 * GiveWP (>= 3.0). Da soporte a donaciones recurrentes en los formularios v3
 * (bloques) y en los v2 procesados por el nuevo framework.
 *
 * La recurrencia la gestiona la propia pasarela de Cecabank
 * (Tipo_operacion=D + Datos_operaciones); cada cobro periódico llega por la
 * notificación servidor-a-servidor y se registra como renovación en el
 * return_listener.
 *
 * Este archivo solo debe incluirse cuando el framework está disponible.
 */

use Give\Donations\Models\Donation;
use Give\Framework\PaymentGateways\Commands\RedirectOffsite;
use Give\Framework\PaymentGateways\Exceptions\PaymentGatewayException;
use Give\Framework\PaymentGateways\SubscriptionModule;
use Give\Subscriptions\Models\Subscription;
use Give\Subscriptions\ValueObjects\SubscriptionPeriod;
use Give\Subscriptions\ValueObjects\SubscriptionStatus;

if (!defined('ABSPATH')) {
    exit;
}

class Give_Cecabank_Subscription_Module extends SubscriptionModule
{
    /**
     * @inheritDoc
     *
     * @param Donation     $donation
     * @param Subscription $subscription
     * @param array        $gatewayData
     *
     * @return RedirectOffsite
     *
     * @throws PaymentGatewayException
     */
    public function createSubscription(Donation $donation, Subscription $subscription, $gatewayData = [])
    {
        $config = Give_Cecabank_Shared::get_client_config_for_form($donation->formId);

        if (empty($config['MerchantID']) || empty($config['ClaveCifrado'])) {
            throw new PaymentGatewayException(
                __('Cecabank no está configurado. Revisa los ajustes de la pasarela.', 'givewp_cecabank')
            );
        }

        $client = new Cecabank\Client($config);

        /** @var Give_Cecabank_Framework_Gateway $gateway */
        $gateway = $this->gateway;

        $fields = $gateway->buildTransactionFields($client, $donation, $gatewayData);

        $fields['Tipo_operacion']    = 'D';
        $fields['Datos_operaciones'] = $this->buildRecurringData($subscription);

        $client->setFormHiddens($fields);

        return new RedirectOffsite(Give_Cecabank_Shared::build_redirect_url($client));
    }

    /**
     * Bloque Datos_operaciones: fecha del primer pago (Ymd) + número de pagos
     * (10 dígitos) + periodicidad en meses (2 dígitos). Mismo formato que la
     * integración legacy.
     */
    private function buildRecurringData(Subscription $subscription): string
    {
        $firstPaymentDate = $subscription->createdAt
            ? $subscription->createdAt->format('Ymd')
            : date_i18n('Ymd', current_time('timestamp'));

        $ongoingPayments   = apply_filters('cecabank_update_ongoing_payments_count', 9999);
        $numberOfPayments  = $subscription->installments > 0 ? $subscription->installments : $ongoingPayments;
        $frequencyInMonths = $this->getFrequencyInMonths($subscription);

        return $firstPaymentDate . sprintf('%10d', $numberOfPayments) . sprintf('%02d', $frequencyInMonths);
    }

    /**
     * Cecabank define la periodicidad en meses. Equivale al mapeo de la clase
     * legacy Cecabank_Recurring.
     */
    private function getFrequencyInMonths(Subscription $subscription): int
    {
        $frequency = (int) $subscription->frequency ?: 1;

        switch ($subscription->period->getValue()) {
            case SubscriptionPeriod::YEAR:
                return 12 * $frequency;
            case SubscriptionPeriod::QUARTER:
                return 3 * $frequency;
            default:
                return $frequency;
        }
    }

    /**
     * @inheritDoc
     *
     * Cecabank gestiona los cobros recurrentes en su propia plataforma y este
     * módulo no dispone de API para cancelarlos, así que la suscripción se
     * marca como cancelada en GiveWP y deja de registrarse como renovación.
     */
    public function cancelSubscription(Subscription $subscription)
    {
        $subscription->status = SubscriptionStatus::CANCELLED();
        $subscription->save();
    }
}
