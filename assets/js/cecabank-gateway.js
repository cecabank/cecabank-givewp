/**
 * Método de pago Cecabank para los formularios v3 de GiveWP (Visual Form
 * Builder / bloques).
 *
 * La pasarela es "offsite": el servidor responde con una redirección a la
 * página intermedia que envía al donante al TPV de Cecabank, así que aquí solo
 * se registra el método y se pinta el mensaje informativo.
 */
(function () {
    if (!window.givewp || !window.givewp.gateways || !window.React) {
        return;
    }

    var createElement = window.React.createElement;
    var settings = {};

    var cecabankGateway = {
        id: 'cecabank',

        initialize: function () {
            settings = this.settings || {};
        },

        Fields: function CecabankFields() {
            return createElement(
                'div',
                {
                    className: 'give-cecabank-fields',
                    style: {
                        display: 'flex',
                        flexDirection: 'column',
                        alignItems: 'center',
                        rowGap: '0.5rem',
                        textAlign: 'center',
                    },
                },
                settings.heading ? createElement('b', null, settings.heading) : null,
                settings.message ? createElement('div', null, settings.message) : null
            );
        },
    };

    window.givewp.gateways.register(cecabankGateway);
})();
