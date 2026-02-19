/**
 * DataLayer Forms – Frontend JS
 * Intercepta el evento de envío de WPForms y empuja al dataLayer.
 */
/* global dataLayer, jQuery */

(function ($) {
    'use strict';

    // Asegurar que window.dataLayer existe
    window.dataLayer = window.dataLayer || [];

    /**
     * WPForms dispara el evento jQuery `wpformsAjaxSubmitSuccess`
     * en el document cuando un envío AJAX se completa correctamente.
     *
     * El servidor añade la clave `dlf_push` a la respuesta si el
     * formulario tiene configuración activa.
     *
     * @see WPForms_Integration::inject_datalayer_response()
     */
    $(document).on('wpformsAjaxSubmitSuccess', function (event, res /*, $form */) {
        if (!res || !res.data || !res.data.dlf_push) {
            return;
        }

        var push = res.data.dlf_push;

        // Validación mínima: debe tener "event"
        if (!push.event) {
            return;
        }

        try {
            window.dataLayer.push(push);
        } catch (e) {
            if (window.console && console.error) {
                console.error('[DataLayer Forms] Error al hacer push:', e);
            }
        }
    });

})(jQuery);
