/* global $ */

function getAuchanLabourCode($scope) {
    const id = $scope.find('select[name="auchan_labourtypes_id"]').val();
    if (window.AUCHAN_LABOUR_CODES && window.AUCHAN_LABOUR_CODES[id]) {
        return window.AUCHAN_LABOUR_CODES[id];
    }
    return '';
}

function applyAuchanLabourVisibility() {
    $('#auchan-ticket-fields').each(function () {
        const $scope = $(this);
        const code = getAuchanLabourCode($scope);
        $scope.find('#auchan-labour-internal').toggleClass('d-none', code !== 'internal');
        $scope.find('#auchan-labour-external').toggleClass('d-none', code !== 'external');
    });
}

function refreshAuchanTicketCalculations($scope) {
    const labour = getAuchanLabourCode($scope);
    const cost = parseFloat($scope.find('[name="auchan_labour_cost"]').val()) || 0;
    const hours = parseFloat($scope.find('[name="auchan_labour_hours"]').val()) || 0;
    const rate = hours > 0 ? (cost / hours).toFixed(2) : '';
    $scope.find('[name="auchan_labour_hourly_rate"]').val(rate);

    let total = 0;
    if (labour === 'internal') {
        total += cost;
    } else if (labour === 'external') {
        total += parseFloat($scope.find('[name="auchan_partner_cost"]').val()) || 0;
        total += parseFloat($scope.find('[name="auchan_travel_cost"]').val()) || 0;
    }
    $scope.find('[name="auchan_total_cost"]').val(total > 0 ? total.toFixed(2) : '');
}

function getAcquisitionDateInput($root) {
    const $candidates = $root.find('input[name="auchan_acquisition_date"]');
    const $visible = $candidates.filter(':visible');
    return $visible.length ? $visible.first() : $candidates.first();
}

function parseAcquisitionDateForExpiry(raw) {
    const value = (raw || '').trim();
    if (!value) {
        return null;
    }
    const iso = value.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (iso) {
        return new Date(parseInt(iso[1], 10), parseInt(iso[2], 10) - 1, parseInt(iso[3], 10));
    }
    const dmy = value.match(/^(\d{1,2})[./-](\d{1,2})[./-](\d{4})$/);
    if (dmy) {
        return new Date(parseInt(dmy[3], 10), parseInt(dmy[2], 10) - 1, parseInt(dmy[1], 10));
    }
    const parsed = new Date(value);
    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

const AUCHAN_COMPUTED_FIELD_NAMES = new Set([
    'auchan_total_cost',
    'auchan_labour_hourly_rate',
]);

function getWarrantyExpiryDisplay($root) {
    return $root.find('[data-auchan-computed="warranty_expiry"]');
}

function refreshAuchanComputerCalculations($root) {
    const $date = getAcquisitionDateInput($root);
    const $months = $root.find('[name="auchan_warranty_months"]');
    const $expiry = getWarrantyExpiryDisplay($root);
    if (!$expiry.length) {
        return;
    }
    const raw = ($date.val() || '').trim();
    const months = parseInt($months.val(), 10) || 0;

    if (!raw || months <= 0) {
        return;
    }

    const base = parseAcquisitionDateForExpiry(raw);
    if (!base) {
        return;
    }

    base.setMonth(base.getMonth() + months);
    const y = base.getFullYear();
    const m = String(base.getMonth() + 1).padStart(2, '0');
    const d = String(base.getDate()).padStart(2, '0');
    $expiry.val(`${y}-${m}-${d}`);
}

function initAuchanComputerFields($root) {
    const $date = getAcquisitionDateInput($root);

    $date.on('change input', function () {
        refreshAuchanComputerCalculations($root);
    });
    $root.find('[name="auchan_warranty_months"]').on('input change', function () {
        refreshAuchanComputerCalculations($root);
    });
}

function isMonitoredTicketCategory(catId) {
    const cfg = window.AUCHAN_TICKET_FORM;
    if (!cfg || !Array.isArray(cfg.monitoredIds)) {
        return false;
    }
    const id = parseInt(catId, 10);
    if (!id) {
        return false;
    }
    return cfg.monitoredIds.map(function (v) {
        return parseInt(v, 10);
    }).indexOf(id) !== -1;
}

function ticketCategorySelect() {
    return document.querySelector('select[name="itilcategories_id"]');
}

function applyAuchanTicketScopeVisibility() {
    const scope = document.getElementById('auchan-ticket-scope');
    if (!scope) {
        return;
    }
    const select = ticketCategorySelect();
    const catId = select ? select.value : '';
    scope.style.display = isMonitoredTicketCategory(catId) ? '' : 'none';
}

function getItilPropertiesForm($trigger) {
    const formAttr = $trigger && $trigger.length ? $trigger.attr('form') : null;
    if (formAttr) {
        const $byAttr = $('#' + formAttr);
        if ($byAttr.length) {
            return $byAttr;
        }
    }

    const selectors = ['form#main-form', 'form[name="asset_form"]', '#itil-object-container form[method="post"]'];
    for (let i = 0; i < selectors.length; i += 1) {
        const $form = $(selectors[i]).first();
        if ($form.length) {
            return $form;
        }
    }

    return $();
}

function getComputerForm($trigger) {
    if ($trigger && $trigger.length) {
        const formAttr = $trigger.attr('form');
        if (formAttr) {
            const $byAttr = $('#' + formAttr);
            if ($byAttr.length) {
                return $byAttr;
            }
        }
        const $btnForm = $trigger.closest('form');
        if ($btnForm.length) {
            return $btnForm;
        }
    }

    const selectors = [
        'form[name="asset_form"]',
        'form#main-form',
        '#main-form',
        'form[data-glpi-itemtype="Computer"]',
    ];
    for (let i = 0; i < selectors.length; i += 1) {
        const $form = $(selectors[i]).first();
        if ($form.length) {
            return $form;
        }
    }

    return $();
}

const AUCHAN_ASSET_FIELD_NAMES = new Set([
    'auchan_acquisition_date',
    'auchan_acquisition_price',
    'auchan_warranty_months',
    'auchan_position_id',
]);

function isAuchanComputerFieldName(name) {
    if (typeof name !== 'string') {
        return false;
    }
    if (AUCHAN_ASSET_FIELD_NAMES.has(name)) {
        return true;
    }
    return name.startsWith('_date_auchan_acquisition');
}

function linkAuchanComputerFieldsToAssetForm() {
    const $scope = $('#auchan-computer-fields');
    if (!$scope.length) {
        return;
    }

    const $form = getComputerForm();
    const formId = $form.attr('id');
    if (!formId) {
        return;
    }

    $scope.find('input, select, textarea').each(function () {
        const $el = $(this);
        const name = $el.attr('name');
        if (!isAuchanComputerFieldName(name)) {
            return;
        }
        if ($el.attr('data-auchan-computed')) {
            return;
        }
        $el.attr('form', formId);
    });
}

function syncAuchanFieldsToForm($form, $scope, syncClass) {
    if (!$scope.length || !$form.length) {
        return;
    }

    $form.find('input.' + syncClass).remove();

    const syncedNames = new Set();

    function appendHidden(name, value) {
        if (!name || syncedNames.has(name)) {
            return;
        }
        if (value === null || value === undefined) {
            return;
        }
        if (Array.isArray(value)) {
            value = value.join(',');
        }
        const text = String(value).trim();
        if (text === '' && !name.startsWith('_date_')) {
            return;
        }
        syncedNames.add(name);
        $('<input>', {
            type: 'hidden',
            name: name,
            value: value,
            class: syncClass,
        }).appendTo($form);
    }

    $scope.find('input, select, textarea').each(function () {
        const $el = $(this);
        const name = $el.attr('name');
        if (!isAuchanComputerFieldName(name)) {
            return;
        }
        if ($el.attr('data-auchan-computed')) {
            return;
        }
        if (AUCHAN_COMPUTED_FIELD_NAMES.has(name)) {
            return;
        }
        if ($el.attr('type') === 'file') {
            return;
        }

        let value = $el.val();
        if (name === 'auchan_acquisition_date') {
            const trimmed = String(value ?? '').trim();
            if (trimmed === '' && ($el.is(':hidden') || !$el.is(':visible'))) {
                const $visible = getAcquisitionDateInput($scope);
                value = $visible.length ? $visible.val() : value;
            }
        }

        if ($el.is(':disabled')) {
            if (value !== null && value !== undefined && String(value).trim() !== '') {
                appendHidden(name, value);
            }
            return;
        }

        appendHidden(name, value);
    });
}

function syncAuchanTicketFieldsToForm($form) {
    syncAuchanFieldsToForm($form, $('#auchan-ticket-fields'), 'auchan-ticket-sync');
}

function syncAuchanComputerFieldsToForm($form) {
    syncAuchanFieldsToForm($form, $('#auchan-computer-fields'), 'auchan-computer-sync');
}

function syncAuchanComputerFieldsBeforeSave($trigger) {
    if (!$('#auchan-computer-fields').length) {
        return;
    }
    linkAuchanComputerFieldsToAssetForm();
    const $form = getComputerForm($trigger);
    syncAuchanComputerFieldsToForm($form);
}

function bindAuchanCustomFieldsSubmit() {
    $(document).on('submit', 'form', function () {
        const $form = $(this);
        if ($('#auchan-ticket-fields').length) {
            syncAuchanTicketFieldsToForm($form);
        }
        if ($('#auchan-computer-fields').length) {
            linkAuchanComputerFieldsToAssetForm();
            syncAuchanComputerFieldsToForm($form);
        }
    });

    $(document).on('mousedown click', '#itil-footer button[name="update"]', function () {
        const $form = getItilPropertiesForm($(this));
        syncAuchanTicketFieldsToForm($form);
    });

    $(document).on('mousedown click', 'button[name="update"], button[name="add"]', function () {
        const $btn = $(this);
        if ($btn.closest('#itil-footer').length) {
            return;
        }
        syncAuchanComputerFieldsBeforeSave($btn);
    });

    $(document).on(
        'mousedown click',
        'form[name="asset_form"] button[type="submit"], form#main-form button[type="submit"]',
        function () {
            syncAuchanComputerFieldsBeforeSave($(this));
        }
    );
}

function initAuchanCustomFields() {
    const $computer = $('#auchan-computer-fields');
    if ($computer.length) {
        linkAuchanComputerFieldsToAssetForm();
        initAuchanComputerFields($computer);
    }
    applyAuchanLabourVisibility();
    applyAuchanTicketScopeVisibility();
    $('#auchan-ticket-fields').each(function () {
        refreshAuchanTicketCalculations($(this));
    });
}

$(document).on(
    'change select2:select select2:clear select2:unselect',
    '#auchan-ticket-fields select[name="auchan_labourtypes_id"]',
    function () {
        applyAuchanLabourVisibility();
        refreshAuchanTicketCalculations($(this).closest('#auchan-ticket-fields'));
    }
);

$(document).on(
    'change select2:select select2:clear select2:unselect',
    'select[name="itilcategories_id"]',
    function () {
        applyAuchanTicketScopeVisibility();
    }
);

$(document).on(
    'input change',
    '#auchan-ticket-fields [name="auchan_labour_cost"], #auchan-ticket-fields [name="auchan_labour_hours"], #auchan-ticket-fields [name="auchan_partner_cost"], #auchan-ticket-fields [name="auchan_travel_cost"]',
    function () {
        refreshAuchanTicketCalculations($(this).closest('#auchan-ticket-fields'));
    }
);

$(function () {
    bindAuchanCustomFieldsSubmit();
    initAuchanCustomFields();
});

$(document).ajaxComplete(function () {
    initAuchanCustomFields();
});
