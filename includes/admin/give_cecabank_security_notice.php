<?php
/**
 * Aviso de seguridad: clave secreta antigua de 8 caracteres (firma SHA2).
 *
 * Cecabank ha sustituido la clave de 8 caracteres (SHA2) por una de 32 (HMAC).
 * Mientras el comercio tenga configurada una clave de 8 caracteres se muestra
 * un aviso en todas las páginas del admin de WordPress y al principio de la
 * sección de ajustes de la pasarela (Donaciones > Ajustes > Pasarelas de pago >
 * Cecabank), esté o no activada la pasarela en GiveWP. Desaparece solo cuando
 * la clave deja de tener 8 caracteres.
 *
 * La regla "8 caracteres = SHA2" vive en Give_Cecabank_Shared::is_sha2_secret_key(),
 * la misma que usa la firma de las operaciones.
 *
 * @package GiveWP-Gateway-Cecabank
 */

if (!defined('ABSPATH')) {
    exit;
}

class Give_Cecabank_Security_Notice
{
    /**
     * Tipo de campo propio con el que GiveWP pinta el aviso dentro de la
     * sección de ajustes: Give_Admin_Settings::output_fields() dispara la
     * acción give_admin_field_{tipo} para los tipos que no conoce.
     */
    const FIELD_TYPE = 'cecabank_security_notice';

    const URL_TPV_PORTAL = 'https://comercios.ceca.es/';

    const URL_SECURITY_BULLETIN = 'https://comercios.ceca.es/docs_constpv/seguridad/TPV_Virtual_Boletin_de_Seguridad_0525_001.pdf';

    /**
     * URL del manual del plugin. Si se deja vacía, "Manual plugin" se muestra
     * como texto plano en vez de como enlace.
     */
    const URL_PLUGIN_MANUAL = 'https://comercios.ceca.es/resourcesPortal/descargables_portal/Manual_de_Usuario-GiveWP-Cecabank.pdf';

    /**
     * @var Give_Cecabank_Security_Notice
     */
    private static $instance;

    private function __construct()
    {
    }

    /**
     * @return Give_Cecabank_Security_Notice
     */
    public static function get_instance()
    {
        if (null === static::$instance) {
            static::$instance = new static();
        }

        return static::$instance;
    }

    /**
     * Setup hooks.
     */
    public function setup_hooks()
    {
        if (!is_admin()) {
            return;
        }

        // Aviso global en todas las páginas del admin.
        add_action('admin_notices', array($this, 'render_global_notice'));

        // Aviso al principio de la sección de ajustes de la pasarela.
        add_action('give_admin_field_' . self::FIELD_TYPE, array($this, 'render_settings_notice'));
    }

    /**
     * Campo que se añade al principio de los ajustes de la sección Cecabank.
     * No guarda nada: como no viaja en el POST, GiveWP lo ignora al guardar.
     *
     * @return array
     */
    public static function get_settings_field()
    {
        return array(
            'id'   => 'cecabank_security_notice',
            'type' => self::FIELD_TYPE,
        );
    }

    /**
     * Clave secreta global del comercio.
     *
     * Al guardar la sección de ajustes, GiveWP procesa el formulario después de
     * imprimir admin_notices, así que en esa petición se usa la clave recién
     * enviada para que el aviso global refleje ya el valor que se va a guardar.
     *
     * @return string
     */
    public static function get_configured_secret_key()
    {
        if (
            isset($_POST['_give-save-settings'], $_POST['cecabank_secret_key'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_give-save-settings'])), 'give-save-settings')
            && function_exists('give_get_current_setting_section')
            && 'cecabank' === give_get_current_setting_section()
        ) {
            return (string) give_clean(wp_unslash($_POST['cecabank_secret_key']));
        }

        return (string) give_get_option('cecabank_secret_key', '');
    }

    /**
     * Si el comercio sigue configurado con la clave antigua de 8 caracteres,
     * esté o no activada la pasarela en GiveWP.
     *
     * @return bool
     */
    public static function is_legacy_key_configured()
    {
        return Give_Cecabank_Shared::is_sha2_secret_key(self::get_configured_secret_key());
    }

    /**
     * Aviso global (hook admin_notices).
     */
    public function render_global_notice()
    {
        if (!current_user_can('manage_give_settings') && !current_user_can('manage_options')) {
            return;
        }

        if (!self::is_legacy_key_configured()) {
            return;
        }

        $this->render_notice(false);
    }

    /**
     * Aviso dentro de la sección de ajustes de la pasarela (campo propio).
     */
    public function render_settings_notice()
    {
        if (!self::is_legacy_key_configured()) {
            return;
        }

        $this->render_notice(true);
    }

    /**
     * Etiqueta de apertura de un enlace que se abre en una pestaña nueva.
     *
     * @param string $url
     *
     * @return string
     */
    private static function get_link_tag($url)
    {
        return '<a href="' . esc_url($url) . '" target="_blank" rel="noopener">';
    }

    /**
     * Imprime el aviso.
     *
     * @param bool $inline true dentro de la sección de ajustes (WordPress deja
     *                     el aviso donde se imprime); false para el aviso
     *                     global, que WordPress mueve bajo el título de la página.
     */
    private function render_notice($inline)
    {
        $allowed = array(
            'strong' => array(),
            'br'     => array(),
            'a'      => array(
                'href'   => true,
                'target' => true,
                'rel'    => true,
            ),
            'ul'     => array('class' => true),
            'li'     => array(),
        );

        $header = '<strong>' . esc_html__('Acción requerida: actualización de seguridad pendiente', 'givewp_cecabank') . '</strong><br>'
            . sprintf(
                /* translators: %d: longitud de la clave secreta antigua */
                esc_html__('Tu comercio está configurado con una clave de %d caracteres. Para completar la adaptación de seguridad debes:', 'givewp_cecabank'),
                Give_Cecabank_Shared::SHA2_SECRET_KEY_LENGTH
            );

        $manual_open  = self::URL_PLUGIN_MANUAL ? self::get_link_tag(self::URL_PLUGIN_MANUAL) : '';
        $manual_close = self::URL_PLUGIN_MANUAL ? '</a>' : '';

        $list = '<ul class="ul-disc">'
            . '<li>' . sprintf(
                /* translators: %1$s: apertura del enlace al Portal de Administración del TPV Virtual, %2$s: cierre del enlace */
                esc_html__('Configurar la nueva clave de 32 caracteres que puedes encontrar en el %1$sPortal de Administración del TPV Virtual%2$s, en la configuración de tu comercio.', 'givewp_cecabank'),
                self::get_link_tag(self::URL_TPV_PORTAL),
                '</a>'
            ) . '</li>'
            . '<li>' . sprintf(
                /* translators: %1$s y %3$s: apertura de los enlaces (Boletín de Seguridad, Manual plugin), %2$s y %4$s: cierre de los enlaces */
                esc_html__('📖 Más información: %1$sBoletín de Seguridad%2$s %3$sManual plugin%4$s', 'givewp_cecabank'),
                self::get_link_tag(self::URL_SECURITY_BULLETIN),
                '</a>',
                $manual_open,
                $manual_close
            ) . '</li>'
            . '</ul>';

        $footer = esc_html__('Si ya has completado estas actualizaciones, puedes ignorar este mensaje.', 'givewp_cecabank');

        $class = $inline ? 'notice notice-warning inline' : 'notice notice-warning';

        echo '<div class="' . esc_attr($class) . '">';
        echo '<p>' . wp_kses($header, $allowed) . '</p>';
        echo wp_kses($list, $allowed);
        echo '<p>' . wp_kses($footer, $allowed) . '</p>';
        echo '</div>';
    }
}

Give_Cecabank_Security_Notice::get_instance()->setup_hooks();
