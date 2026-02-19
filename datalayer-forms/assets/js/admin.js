/**
 * DataLayer Forms – Admin JS
 * Gestiona el modal de configuración individual y el listado de URLs.
 */
/* global dlfAdmin, jQuery */

(function ($) {
    'use strict';

    // ── Estado actual del modal ──────────────────────────────────────────────
    let currentFormId    = null;
    let currentFormTitle = '';
    let currentFields    = {};  // { field_id: { label, type } }
    let currentConfig    = null; // config guardada o null

    // ── Referencias de DOM ───────────────────────────────────────────────────
    const $modal     = $('#dlf-modal');
    const $modalBody = $('#dlf-modal-body');

    // ── Abrir modal de configuración ─────────────────────────────────────────
    $(document).on('click', '.dlf-btn-configure', function () {
        currentFormId    = $(this).data('form-id');
        currentFormTitle = $(this).data('form-title');

        openModal();
        renderConfigSkeleton();
        loadFormFields();
    });

    // ── Abrir modal de URLs ───────────────────────────────────────────────────
    $(document).on('click', '.dlf-btn-urls', function () {
        currentFormId    = $(this).data('form-id');
        currentFormTitle = $(this).data('form-title');

        openModal();
        renderUrlsSkeleton();
        loadUrls();
    });

    // ── Botón "Restablecer" (al predeterminado) ───────────────────────────────
    $(document).on('click', '.dlf-btn-delete', function () {
        if (!confirm(dlfAdmin.i18n.confirmReset)) return;

        const $btn    = $(this);
        const $row    = $btn.closest('tr');
        const form_id = $btn.data('form-id');

        $.post(dlfAdmin.ajaxUrl, {
            action   : 'dlf_delete_form',
            nonce    : dlfAdmin.nonce,
            form_id  : form_id,
        }).done(function () {
            // Actualizar badge
            $row.find('.dlf-badge')
                .removeClass('dlf-badge--custom')
                .addClass('dlf-badge--default')
                .text('Predeterminada');
            $btn.remove();
        });
    });

    // ── Cerrar modal ─────────────────────────────────────────────────────────
    $(document).on('click', '.dlf-modal__close, .dlf-modal__overlay', closeModal);
    $(document).on('keydown', function (e) {
        if (e.key === 'Escape') closeModal();
    });

    // ── Toggle "usar predeterminado" ─────────────────────────────────────────
    $modalBody.on('change', '#dlf-use-default', function () {
        const checked = $(this).is(':checked');
        $('#dlf-individual-config').toggleClass('dlf-hidden', checked);
        updatePreview();
    });

    // ── Cambios en campos ────────────────────────────────────────────────────
    $modalBody.on('change input', '#dlf-fields-body input', function () {
        const $row = $(this).closest('tr');
        const included = $row.find('input[type="checkbox"]').is(':checked');
        $row.toggleClass('dlf-excluded', !included);
        updatePreview();
    });

    $modalBody.on('input', '#dlf-event-name', updatePreview);

    // ── Guardar ───────────────────────────────────────────────────────────────
    $modalBody.on('click', '#dlf-btn-save', saveFormConfig);

    // ────────────────────────────────────────────────────────────────────────
    //  Helpers
    // ────────────────────────────────────────────────────────────────────────

    function openModal() {
        $modal.fadeIn(150);
        $('body').css('overflow', 'hidden');
    }

    function closeModal() {
        $modal.fadeOut(150, function () {
            $modalBody.html('');
        });
        $('body').css('overflow', '');
    }

    // ── Skeleton configuraciónón ──────────────────────────────────────────────
    function renderConfigSkeleton() {
        const tpl = $('#tmpl-dlf-form-config').html();
        $modalBody.html(tpl);
        $modalBody.find('.dlf-form-name').text(currentFormTitle);
    }

    // ── Skeleton URLs ─────────────────────────────────────────────────────────
    function renderUrlsSkeleton() {
        const tpl = $('#tmpl-dlf-urls').html();
        $modalBody.html(tpl);
        $modalBody.find('.dlf-form-name').text(currentFormTitle);
        $('#dlf-urls-body').html('<p>' + dlfAdmin.i18n.loading + '</p>');
    }

    // ── Carga de campos ───────────────────────────────────────────────────────
    function loadFormFields() {
        $.post(dlfAdmin.ajaxUrl, {
            action  : 'dlf_get_form_fields',
            nonce   : dlfAdmin.nonce,
            form_id : currentFormId,
        }).done(function (res) {
            if (!res.success) return;

            currentFields = res.data.fields    || {};
            currentConfig = res.data.form_config || null;

            populateFields();
            populateExistingConfig();
            updatePreview();
        });
    }

    // ── Poblar tabla de campos ────────────────────────────────────────────────
    function populateFields() {
        const $tbody = $('#dlf-fields-body');
        $tbody.empty();

        const fieldIds = Object.keys(currentFields);
        if (!fieldIds.length) {
            $tbody.append('<tr><td colspan="4">Sin campos disponibles.</td></tr>');
            return;
        }

        fieldIds.forEach(function (fid) {
            const field        = currentFields[fid];
            const savedField   = (currentConfig && currentConfig.fields && currentConfig.fields[fid]) || {};
            const included     = savedField.hasOwnProperty('include') ? savedField.include : true;
            const customLabel  = savedField.label || '';
            const defaultKey   = slugify(field.label) || ('field_' + fid);

            const $tr = $('<tr>').attr('data-field-id', fid);
            if (!included) $tr.addClass('dlf-excluded');

            $tr.append(
                $('<td>').append(
                    $('<input>', { type: 'checkbox', checked: included, 'data-fid': fid, 'data-role': 'include' })
                ),
                $('<td>').html('<strong>' + escHtml(field.label) + '</strong><br><small>ID: ' + fid + '</small>'),
                $('<td>').append(
                    $('<input>', {
                        type       : 'text',
                        value      : customLabel,
                        placeholder: defaultKey,
                        'data-fid' : fid,
                        'data-role': 'label',
                        class      : 'regular-text',
                    })
                ),
                $('<td>').text(field.type)
            );

            $tbody.append($tr);
        });
    }

    // ── Rellenar config existente ─────────────────────────────────────────────
    function populateExistingConfig() {
        if (!currentConfig) return;

        const useDefault = currentConfig.use_default !== false;
        $('#dlf-use-default').prop('checked', useDefault);
        $('#dlf-individual-config').toggleClass('dlf-hidden', useDefault);

        if (currentConfig.event) {
            $('#dlf-event-name').val(currentConfig.event);
        }
    }

    // ── Vista previa del push ─────────────────────────────────────────────────
    function updatePreview() {
        const $pre = $('#dlf-push-preview');
        if (!$pre.length) return;

        const useDefault = $('#dlf-use-default').is(':checked');

        if (useDefault) {
            $pre.text('// Se usará la configuración predeterminada');
            return;
        }

        const event = $('#dlf-event-name').val() || '<event_predeterminado>';
        const data  = {};

        $('#dlf-fields-body tr').each(function () {
            const fid      = $(this).data('field-id');
            const included = $(this).find('input[data-role="include"]').is(':checked');
            if (!included) return;

            const customLabel = $(this).find('input[data-role="label"]').val().trim();
            const field       = currentFields[fid];
            const key         = customLabel || slugify((field && field.label) || '') || ('field_' + fid);
            data[key]         = '<valor>';
        });

        const push = {
            event   : event,
            form_id : parseInt(currentFormId, 10),
            data    : data,
        };

        $pre.text(JSON.stringify(push, null, 2));
    }

    // ── Guardar configuración ─────────────────────────────────────────────────
    function saveFormConfig() {
        const $status = $modalBody.find('.dlf-save-status');
        $status.text('…').removeClass('error');

        const useDefault = $('#dlf-use-default').is(':checked');
        const config     = {
            use_default : useDefault ? 1 : 0,
            event       : $('#dlf-event-name').val().trim(),
            fields      : {},
        };

        $('#dlf-fields-body tr').each(function () {
            const fid      = $(this).data('field-id');
            const included = $(this).find('input[data-role="include"]').is(':checked');
            const label    = $(this).find('input[data-role="label"]').val().trim();
            config.fields[fid] = { include: included ? 1 : 0, label: label };
        });

        $.post(dlfAdmin.ajaxUrl, {
            action  : 'dlf_save_form',
            nonce   : dlfAdmin.nonce,
            form_id : currentFormId,
            config  : JSON.stringify(config),
        }).done(function (res) {
            if (res.success) {
                $status.text(dlfAdmin.i18n.saved);
                refreshRowBadge();
            } else {
                $status.addClass('error').text(dlfAdmin.i18n.error);
            }
        }).fail(function () {
            $status.addClass('error').text(dlfAdmin.i18n.error);
        });
    }

    // ── Actualizar badge de la fila en la tabla ────────────────────────────────
    function refreshRowBadge() {
        const useDefault = $('#dlf-use-default').is(':checked');
        const $row       = $('tr[data-form-id="' + currentFormId + '"]');
        const $badge     = $row.find('.dlf-badge');

        if (useDefault) {
            $badge.removeClass('dlf-badge--custom').addClass('dlf-badge--default').text('Predeterminada');
            $row.find('.dlf-btn-delete').remove();
        } else {
            $badge.removeClass('dlf-badge--default').addClass('dlf-badge--custom').text('Individual');
            if (!$row.find('.dlf-btn-delete').length) {
                $row.find('.dlf-btn-urls').after(
                    $('<button>', {
                        type      : 'button',
                        class     : 'button dlf-btn-delete',
                        'data-form-id': currentFormId,
                        text      : 'Restablecer',
                    })
                );
            }
        }
    }

    // ── Carga URLs ────────────────────────────────────────────────────────────
    function loadUrls() {
        $.post(dlfAdmin.ajaxUrl, {
            action  : 'dlf_get_urls',
            nonce   : dlfAdmin.nonce,
            form_id : currentFormId,
        }).done(function (res) {
            const $body = $('#dlf-urls-body');
            $body.empty();

            if (!res.success || !res.data.urls || !res.data.urls.length) {
                $body.html('<p class="dlf-no-urls">' + dlfAdmin.i18n.noUrls + '</p>');
                return;
            }

            const $ul = $('<ul>', { class: 'dlf-url-list' });
            res.data.urls.forEach(function (item) {
                $ul.append(
                    $('<li>').append(
                        $('<span>', { class: 'dlf-url-type', text: item.type }),
                        $('<a>', { href: item.url, target: '_blank', rel: 'noopener', text: item.title }),
                        $('<small>').html(' – <a href="' + escAttr(item.url) + '" target="_blank">' + escHtml(item.url) + '</a>')
                    )
                );
            });
            $body.append($ul);
        });
    }

    // ── Utilidades ────────────────────────────────────────────────────────────

    /** Convierte un string en slug/key para dataLayer. */
    function slugify(str) {
        return String(str)
            .toLowerCase()
            .replace(/\s+/g, '_')
            .replace(/[^a-z0-9_]/g, '');
    }

    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function escAttr(str) {
        return escHtml(str);
    }

    // Ocultar con clase en lugar de inline style (compatibilidad)
    $('<style>.dlf-hidden{display:none!important}</style>').appendTo('head');

})(jQuery);
