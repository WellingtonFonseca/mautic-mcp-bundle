/**
 * Chaves de confirmação: the callback of the "Excluir" confirmation modal (core's modal, as "delete contact"). Core's executeAction closes the
 * modal at once; here the modal stays open and its confirm button shows the spinner (as the "send test" modal of the Infobip number) until
 * the server answers, then the page content is refreshed with the answer.
 */
Mautic.mcpConfirmationDiscard = function (action, el) {
    var button = mQuery('.confirmation-modal #confirm');
    if (button.prop('disabled')) {
        return;
    }
    button.prop('disabled', true).find('i').remove();
    button.append(mQuery('<i class="ri-loader-4-line ri-spin"></i>'));

    mQuery.ajax({
        showLoadingBar: true,
        url: action,
        type: 'POST',
        dataType: 'json',
        success: function (response) {
            Mautic.dismissConfirmation();
            Mautic.processPageContent(response);
        },
        error: function (request, textStatus, errorThrown) {
            Mautic.dismissConfirmation();
            Mautic.processAjaxError(request, textStatus, errorThrown);
        }
    });
};
