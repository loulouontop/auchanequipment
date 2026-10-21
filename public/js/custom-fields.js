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

function isIncidentTicketType(typeValue) {
    const cfg = window.AUCHAN_TICKET_FORM;
    const incidentType = cfg && cfg.incidentType !== undefined ? parseInt(cfg.incidentType, 10) : 1;
    const type = parseInt(typeValue, 10);
    return type === incidentType;
}

function ticketCategorySelect() {
    return document.querySelector('select[name="itilcategories_id"]');
}

function ticketTypeSelect() {
    return document.querySelector('select[name="type"]');
}

function applyAuchanTicketScopeVisibility() {
    const ticketScope = document.getElementById('auchan-ticket-scope');
    const resolutionScope = document.getElementById('auchan-ticket-resolution-scope');
    const interventionScope = document.getElementById('auchan-ticket-intervention-scope');
    const typeSelect = ticketTypeSelect();
    const catSelect = ticketCategorySelect();
    const typeValue = typeSelect ? typeSelect.value : '';
    const catId = catSelect ? catSelect.value : '';

    const showResolution = isIncidentTicketType(typeValue);
    const cfg = window.AUCHAN_TICKET_FORM;
    const hasMonitored = cfg && Array.isArray(cfg.monitoredIds) && cfg.monitoredIds.length > 0;
    const showIntervention = hasMonitored && isMonitoredTicketCategory(catId);
    const showAny = showResolution || showIntervention;

    if (ticketScope) {
        ticketScope.style.display = showAny ? '' : 'none';
    }
    if (resolutionScope) {
        resolutionScope.style.display = showResolution ? '' : 'none';
    }
    if (interventionScope) {
        interventionScope.style.display = showIntervention ? '' : 'none';
    }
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
        'form[data-glpi-itemtype]',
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

function isAuchanTicketFieldName(name) {
    if (typeof name !== 'string' || name === '') {
        return false;
    }
    if (name.startsWith('_date_auchan_')) {
        return true;
    }
    return name.startsWith('auchan_') && !AUCHAN_ASSET_FIELD_NAMES.has(name);
}

function linkAuchanTicketFieldsToItilForm() {
    const $scope = $('#auchan-ticket-fields');
    if (!$scope.length) {
        return;
    }

    const $forms = $('#itil-object-container form[method="post"], form#main-form').filter(function () {
        const $form = $(this);
        return $form.attr('id') === 'main-form'
            || $form.find('[name="itilcategories_id"]').length > 0
            || $form.find('input[name="itemtype"][value="Ticket"]').length > 0;
    });

    $forms.each(function () {
        const formId = $(this).attr('id');
        if (!formId) {
            return;
        }

        $scope.find('input, select, textarea').each(function () {
            const $el = $(this);
            const name = $el.attr('name');
            if (!isAuchanTicketFieldName(name)) {
                return;
            }
            if ($el.attr('data-auchan-computed')) {
                return;
            }
            $el.attr('form', formId);
        });
    });
}

function getAuchanTicketFieldValue(el) {
    const $el = window.jQuery(el);
    if (!$el.length) {
        return '';
    }
    if ($el.is('select')) {
        const raw = $el.val();
        if (raw === null || raw === undefined) {
            return '';
        }
        return String(Array.isArray(raw) ? raw[0] : raw);
    }
    const value = $el.val();
    return value === null || value === undefined ? '' : String(value);
}

function shouldIncludeAuchanTicketField(name, value) {
    if (value === null || value === undefined) {
        return false;
    }
    const text = String(Array.isArray(value) ? value.join(',') : value).trim();
    if (text === '') {
        return false;
    }
    if ((name.endsWith('_id') || name.indexOf('types_id') !== -1) && text === '0') {
        return false;
    }
    return true;
}

function collectAuchanTicketFieldValues() {
    const values = {};
    window.jQuery('#auchan-ticket-fields').find('input, select, textarea').each(function () {
        const $el = window.jQuery(this);
        const name = $el.attr('name');
        if (!isAuchanTicketFieldName(name)) {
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
        const value = getAuchanTicketFieldValue(this);
        if (!shouldIncludeAuchanTicketField(name, value)) {
            return;
        }
        values[name] = value;
    });
    return values;
}

function appendAuchanTicketFieldsToPayload(data) {
    const fields = collectAuchanTicketFieldValues();
    if (data instanceof FormData) {
        Object.keys(fields).forEach(function (name) {
            const value = fields[name];
            if (value === null || value === undefined) {
                return;
            }
            data.set(name, Array.isArray(value) ? value.join(',') : String(value));
        });
        return data;
    }
    if (typeof data === 'string') {
        const params = new URLSearchParams(data);
        Object.keys(fields).forEach(function (name) {
            const value = fields[name];
            if (value === null || value === undefined) {
                return;
            }
            params.set(name, Array.isArray(value) ? value.join(',') : String(value));
        });
        return params.toString();
    }
    if (data && typeof data === 'object') {
        return Object.assign({}, data, fields);
    }
    return data;
}

function shouldAttachAuchanTicketFieldsToRequest(url, data) {
    const target = String(url || '');
    const body = typeof data === 'string' ? data : '';
    return /ITILSolution|itilsolution|add.?solution|solution/i.test(target)
        || /ITILSolution|itilsolution|solutiontypes_id/i.test(body);
}

function syncAuchanTicketFieldsBeforeSolution($trigger) {
    if (!$('#auchan-ticket-fields').length) {
        return;
    }
    linkAuchanTicketFieldsToItilForm();
    const $form = $trigger && $trigger.length ? $trigger.closest('form') : $();
    if ($form.length) {
        syncAuchanTicketFieldsToForm($form);
        return;
    }
    syncAuchanTicketFieldsToForm(getItilPropertiesForm($trigger || $()));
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

function syncAuchanFieldsToForm($form, $scope, syncClass, nameFilter) {
    if (!$scope.length || !$form.length) {
        return;
    }

    const filter = typeof nameFilter === 'function' ? nameFilter : isAuchanComputerFieldName;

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
        if ((name.endsWith('_id') || name.indexOf('types_id') !== -1) && text === '0') {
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
        if (!filter(name)) {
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

        let value = getAuchanTicketFieldValue($el);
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
    syncAuchanFieldsToForm($form, $('#auchan-ticket-fields'), 'auchan-ticket-sync', isAuchanTicketFieldName);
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

    $(document).on('mousedown click', '#itil-footer button[name="add"], #itil-footer button[type="submit"]', function () {
        syncAuchanTicketFieldsBeforeSolution($(this));
    });

    $(document).on(
        'mousedown click',
        'button[data-bs-target*="solution"], button[data-bs-target*="Solution"], [data-actor-action="add-solution"], [data-glpi-submit*="solution"], [name="add_solution"]',
        function () {
            syncAuchanTicketFieldsBeforeSolution($(this));
        }
    );

    $(document).on('submit', 'form', function () {
        if ($('#auchan-ticket-fields').length && /solution|itilsolution/i.test(String(this.action || ''))) {
            syncAuchanTicketFieldsToForm($(this));
        }
    });

    $(document).ajaxSend(function (_event, _jqXHR, settings) {
        if (!$('#auchan-ticket-fields').length) {
            return;
        }
        if (!shouldAttachAuchanTicketFieldsToRequest(settings.url, settings.data)) {
            return;
        }
        syncAuchanTicketFieldsBeforeSolution($());
        settings.data = appendAuchanTicketFieldsToPayload(settings.data);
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
    linkAuchanTicketFieldsToItilForm();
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
    'change select2:select select2:clear select2:unselect',
    'select[name="type"]',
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

function isAuchanServiceCardTabLink(link) {
    if (!link) {
        return false;
    }
    const haystack = [
        link.getAttribute('data-glpi-ajax-content') || '',
        link.getAttribute('href') || '',
        link.getAttribute('data-bs-target') || '',
        link.getAttribute('aria-label') || '',
        link.innerHTML || '',
    ].join(' ');
    return /PluginAuchanequipmentServicecard/i.test(haystack)
        || (/ti-file-type-pdf/i.test(haystack)
            && /Service card|Fișă service|Fisa service|Fișa service/i.test(haystack));
}

function isAuchanMainTabLink(link) {
    if (!link) {
        return false;
    }
    const haystack = [
        link.getAttribute('data-glpi-ajax-content') || '',
        link.getAttribute('href') || '',
        link.getAttribute('data-bs-target') || '',
    ].join(' ');
    // Computer$main, Printer$main, etc. (also URL-encoded $ -> %24)
    return /(?:\$|%24)main(?:&|$|")/i.test(haystack)
        || /_glpi_tab=[^&"']*(?:\$|%24)main/i.test(haystack)
        || /forcetab=[^&"']*(?:\$|%24)main/i.test(haystack);
}

function moveAuchanServiceCardTabToTop() {
    const navs = document.querySelectorAll('.card-tabs ul.nav-tabs[role="tablist"], ul.nav.nav-tabs[role="tablist"]');
    navs.forEach((nav) => {
        const links = Array.from(nav.querySelectorAll('a.nav-link, button.nav-link'));
        if (links.length < 2) {
            return;
        }

        const serviceLink = links.find(isAuchanServiceCardTabLink);
        if (!serviceLink) {
            return;
        }

        const serviceItem = serviceLink.closest('.nav-item, li');
        if (!serviceItem || serviceItem.parentElement !== nav) {
            return;
        }

        const mainLink = links.find(isAuchanMainTabLink) || links[0];
        const mainItem = mainLink ? mainLink.closest('.nav-item, li') : nav.firstElementChild;
        if (!mainItem || mainItem.parentElement !== nav) {
            return;
        }

        if (serviceItem === mainItem.nextElementSibling) {
            return;
        }

        mainItem.after(serviceItem);

        // Keep the mobile <select> option order in sync with the nav.
        const select = document.getElementById(nav.id + '-select');
        if (select && select.tagName === 'SELECT') {
            const items = Array.from(nav.querySelectorAll(':scope > .nav-item, :scope > li'));
            const orderedLabels = items.map((item) => {
                const a = item.querySelector('a.nav-link, button.nav-link');
                return (a && (a.getAttribute('aria-label') || a.textContent) || '').trim();
            }).filter(Boolean);
            if (orderedLabels.length === select.options.length) {
                Array.from(select.options).forEach((opt, idx) => {
                    if (orderedLabels[idx]) {
                        opt.textContent = orderedLabels[idx];
                    }
                });
            }
        }
    });
}

function scheduleAuchanServiceCardTabMove() {
    moveAuchanServiceCardTabToTop();
    window.requestAnimationFrame(moveAuchanServiceCardTabToTop);
    [50, 200, 500, 1000].forEach((ms) => {
        window.setTimeout(moveAuchanServiceCardTabToTop, ms);
    });
}

window.moveAuchanServiceCardTabToTop = moveAuchanServiceCardTabToTop;
window.scheduleAuchanServiceCardTabMove = scheduleAuchanServiceCardTabMove;

if (!window.__auchanServiceCardTabObserver) {
    let observerTimer = null;
    window.__auchanServiceCardTabObserver = new MutationObserver(() => {
        if (observerTimer) {
            window.clearTimeout(observerTimer);
        }
        observerTimer = window.setTimeout(moveAuchanServiceCardTabToTop, 30);
    });
    const startObserver = () => {
        const root = document.querySelector('.card-tabs') || document.body;
        if (!root) {
            return;
        }
        window.__auchanServiceCardTabObserver.observe(root, {
            childList: true,
            subtree: true,
        });
    };
    if (document.body) {
        startObserver();
    } else {
        document.addEventListener('DOMContentLoaded', startObserver);
    }
}

$(function () {
    bindAuchanCustomFieldsSubmit();
    initAuchanCustomFields();
    scheduleAuchanServiceCardTabMove();
});

$(document).ajaxComplete(function () {
    initAuchanCustomFields();
    scheduleAuchanServiceCardTabMove();
});
