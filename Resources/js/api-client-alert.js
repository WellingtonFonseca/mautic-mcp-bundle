/*
 * An info alert on Settings > API Credentials, new/edit form of an OAuth2 credential, with the exact token URL and MCP endpoint of this
 * instance (ApiClientFormAlertSubscriber hands in the texts and URLs). The form is loaded by ajax, so the alert is added on every ajax
 * response and every change of the "Protocolo de Autorização" select, whenever the form is on the page and not already marked.
 */
(function (root) {
    'use strict';

    var ALERT_CLASS = 'mcp-api-client-alert';

    function line($, label, value, options) {
        var $copy = $('<button type="button" class="btn btn-ghost btn-xs"></button>').text(options.copy).on('click', function () {
            var done = function () { $copy.text(options.copied); };
            if (root.navigator && root.navigator.clipboard) {
                root.navigator.clipboard.writeText(value).then(done);
            }
        });

        return $('<div class="mcp-notice__line"></div>')
            .append($('<span></span>').text(label + ' '))
            .append($('<code></code>').text(value))
            .append(' ')
            .append($copy);
    }

    function add($, options) {
        var $form = $('form[name="client"]');
        if (!$form.length || $form.find('.' + ALERT_CLASS).length) { return false; }

        // the protocol select exists only on the new form; the edit form of an OAuth2 credential has none
        var mode = $form.find('#client_api_mode').val();
        if (mode && 'oauth2' !== mode) { return false; }

        // own component (icon | title + message lines stacked), not core's .alert, so the layout holds in both themes
        var $body = $('<div class="mcp-notice__body"></div>')
            .append($('<div class="mcp-notice__title"></div>').text(options.title))
            .append(line($, options.tokenLabel, options.tokenUrl, options))
            .append(line($, options.mcpLabel, options.mcpUrl, options))
            .append($('<div class="mcp-notice__line"></div>').text(options.grantType));
        var $alert = $('<div class="mcp-notice ' + ALERT_CLASS + '" role="note"></div>')
            .append('<i class="ri-information-line mcp-notice__icon" aria-hidden="true"></i>')
            .append($body);

        var $buttons = $form.find('#client_buttons_apply').closest('.form-buttons, .modal-form-buttons, .row, div').first();
        var $last = $form.find('.form-group').last();
        $alert.insertAfter($last.length ? $last : $buttons);

        return true;
    }

    function install($, options) {
        if (!$) { return; }
        var run = function () { add($, options); };
        $(document).ajaxComplete(function () { setTimeout(run, 0); });
        $(document).on('change', '#client_api_mode', function () { setTimeout(run, 300); });
        $(run);
    }

    var api = {install: install, add: add};

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    } else {
        root.mauticMcpApiClientAlertApi = api;
    }
})(typeof window !== 'undefined' ? window : this);
