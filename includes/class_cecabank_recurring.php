<?php
/**
 * Cecabank for Give | Recurring Support
 *
 */

// Bailout, if accessed directly.
if ( !defined( 'ABSPATH' ) ) {
	exit;
}

class Cecabank_Recurring extends Give_Recurring_Gateway {

	const QUERY_VAR = 'cecabank_givewp_return';
    const LISTENER_PASSPHRASE = 'cecabank_givewp_listener_passphrase';

	/**
	 * Setup gateway ID and possibly load API libraries.
	 *
	 * @access      public
	 * @return      void
	 */
	public function init() {
		$this->id = 'cecabank';

		// Complete recurring donation via backend response by cecabank.
		$this->offsite = true;
	}

	//session key
	public function cecabank_get_session_key() {
		return apply_filters( 'givececabank_get_session_key', uniqid() );
	}

	public function get_listener_url($payment_id)
	{
		$passphrase = get_option(self::LISTENER_PASSPHRASE, false);
		if (!$passphrase) {
			$passphrase = md5(site_url() . time());
			update_option(self::LISTENER_PASSPHRASE, $passphrase);
		}

		$arg = array(
			self::QUERY_VAR => $passphrase,
			'payment-id' => $payment_id,
		);
		return add_query_arg($arg, site_url('/'));
	}

    function get_client_config($form_id) {
        return Give_Cecabank_Shared::get_client_config($form_id);
    }

    public function process_regular_payment( $cecabank_client, $purchase_data, $payment_id, $currency, $data ) {

        $acs = Give_Cecabank_Shared::build_acs_data(array(
            'name'  => $purchase_data->first_name . ' ' . $purchase_data->last_name,
            'email' => $purchase_data->email,
        ));

        $return = add_query_arg(array(
            'payment-confirmation' => 'cecabank',
            'payment-id' => $payment_id,
        ), get_permalink(give_get_option('success_page')));
        $cancel = give_get_failed_transaction_uri('?payment-id=' . $payment_id . '&error_message=error&is_recurring=true');

        // Create transaction
        $cecabank_client->setFormHiddens(array(
            'Num_operacion' => $payment_id,
            'Descripcion' => __('Pago del pedido ', 'givewp_cecabank').$payment_id,
            'Importe' => give_maybe_sanitize_amount( give_get_meta( $payment_id, '_give_payment_total', true ) ),
            'URL_OK' => $return,
            'URL_NOK' => $cancel,
            'TipoMoneda' => $cecabank_client->getCurrencyCode($currency),
            'datos_acs_20' => Give_Cecabank_Shared::encode_acs_data($acs),
            'Tipo_operacion' => 'D',
            'Datos_operaciones' => $data
        ));

        $payment_url = Give_Cecabank_Shared::build_redirect_url($cecabank_client);

        $payment_page = '<script type="text/javascript">
            window.onload = function(){
                window.parent.location = ' . wp_json_encode($payment_url) . ';
              }
            </script>';

        echo $payment_page;
    }

	/**
	 * Creates subscription payment profiles and sets the IDs so they can be stored.
	 *
	 * @access      public
	 */
	public function create_payment_profiles() {
		// Record Subscription.
		$this->record_signup();

		$redirect_to_url      = ! empty( $this->purchase_data['post_data']['give-current-url'] ) ? $this->purchase_data['post_data']['give-current-url'] : site_url();
		$session_key          = $this->cecabank_get_session_key();
		$donation_id          = ! empty( $this->payment_id ) ? intval( $this->payment_id ) : false;
		$subscription_details = give_recurring_get_subscription_by( 'payment', $donation_id );
		$subscription_id      = ! empty( $subscription_details->id ) ? intval( $subscription_details->id ) : false;

		// Update session key to database for reference.
		give_update_meta( $donation_id, 'give_cecabank_unique_session_key', $session_key );

		$form_id            = give_get_payment_form_id( $donation_id );
		$form_name          = give_get_meta( $donation_id, '_give_payment_form_title', true );
		$currency           = give_get_currency( $form_id );
		$donation_details   = give_get_payment_by( 'id', $donation_id );

		$config = $this-> get_client_config($form_id);
        $cecabank_client = new Cecabank\Client($config);
		
	    // Recurring donations.
        $first_payment_date   = date_i18n( 'Ymd', strtotime( $subscription_details->created ) );
        $ongoing_payments     = apply_filters( 'cecabank_update_ongoing_payments_count', 9999 );
        $number_of_payments   = $subscription_details->bill_times > 0 ? $subscription_details->bill_times : $ongoing_payments;
        $frequency            = $this->cecabank_recurring_get_frequency( $subscription_details->frequency, $subscription_details->period );
		$data = $first_payment_date.sprintf("%10d", $number_of_payments).sprintf("%02d", $frequency);

		$this->process_regular_payment($cecabank_client, $donation_details, $donation_id, $currency, $data);

		give_die();
	}

	/**
	 * Gets interval length and interval unit for Authorize.net based on Give subscription period.
	 *
	 * @param  string $period
	 * @param  int    $frequency
	 *
	 * @access public
	 *
	 * @return string
	 */
	public static function cecabank_recurring_get_frequency( $frequency, $period ) {

		$interval_count = $frequency;

		switch ( $period ) {

			case 'year':
				$interval_count = 12 * $frequency;
				break;

			case 'quarter':
				$interval_count = 3 * $frequency;
				break;
		}

		return $interval_count;
	}

}

new Cecabank_Recurring();