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
        $scope.find('#auchan-total-cost-scope').toggleClass(
            'd-none',
            code !== 'internal' && code !== 'external'
        );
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
    const baseName = normalizeAuchanFieldBaseName(name);
    return baseName.startsWith('auchan_') && !AUCHAN_ASSET_FIELD_NAMES.has(baseName);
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
    if ($el.is('input[type="checkbox"]')) {
        return $el.is(':checked') ? String($el.val() ?? '') : '';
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

function normalizeAuchanFieldBaseName(name) {
    if (typeof name !== 'string' || name === '') {
        return '';
    }
    return name.endsWith('[]') ? name.slice(0, -2) : name;
}

function getSelectedReplacedPartIds($scope) {
    const ids = [];
    ($scope || window.jQuery('#auchan-ticket-fields'))
        .find('input[name="auchan_replaced_parts[]"]:checked')
        .each(function () {
            const id = parseInt(window.jQuery(this).val(), 10);
            if (id > 0) {
                ids.push(id);
            }
        });
    return ids;
}

function getAllowedPartsForCategory(catId) {
    const cfg = window.AUCHAN_TICKET_FORM;
    const map = cfg && cfg.partsByCategory ? cfg.partsByCategory : {};
    const key = String(parseInt(catId, 10) || 0);
    const list = map[key] || map[parseInt(catId, 10)] || [];
    return Array.isArray(list) ? list.map(function (v) {
        return parseInt(v, 10);
    }).filter(function (v) {
        return v > 0;
    }) : [];
}

function applyAuchanReplacedPartsVisibility(preferredCatId) {
    const $scope = window.jQuery('#auchan-ticket-fields');
    if (!$scope.length) {
        return;
    }
    const catSelect = ticketCategorySelect();
    const catId = preferredCatId !== undefined && preferredCatId !== null
        ? preferredCatId
        : (catSelect ? catSelect.value : '');
    const allowed = getAllowedPartsForCategory(catId);
    const allowedSet = {};
    allowed.forEach(function (id) {
        allowedSet[id] = true;
    });

    let visibleCount = 0;
    $scope.find('.auchan-replaced-part-item').each(function () {
        const $item = window.jQuery(this);
        const partId = parseInt($item.attr('data-part-id'), 10);
        const visible = !!allowedSet[partId];
        $item.toggleClass('d-none', !visible);
        if (!visible) {
            $item.find('input[type="checkbox"]').prop('checked', false);
        } else {
            visibleCount += 1;
        }
    });
    $scope.find('.auchan-replaced-parts-empty').toggleClass('d-none', visibleCount > 0);
}

function handleAuchanCategoryChangeForReplacedParts(newCatId, previousCatId) {
    const $scope = window.jQuery('#auchan-ticket-fields');
    if (!$scope.length) {
        applyAuchanReplacedPartsVisibility(newCatId);
        return true;
    }

    const selected = getSelectedReplacedPartIds($scope);
    if (selected.length === 0) {
        applyAuchanReplacedPartsVisibility(newCatId);
        return true;
    }

    const allowed = getAllowedPartsForCategory(newCatId);
    const allowedSet = {};
    allowed.forEach(function (id) {
        allowedSet[id] = true;
    });
    const incompatible = selected.filter(function (id) {
        return !allowedSet[id];
    });

    if (incompatible.length === 0) {
        applyAuchanReplacedPartsVisibility(newCatId);
        return true;
    }

    const cfg = window.AUCHAN_TICKET_FORM;
    const message = (cfg && cfg.categoryChangeWarning)
        ? cfg.categoryChangeWarning
        : 'Some selected replaced parts are not available for the new category and will be cleared. Continue?';
    if (!window.confirm(message)) {
        const catSelect = ticketCategorySelect();
        if (catSelect && previousCatId !== undefined && previousCatId !== null) {
            const $cat = window.jQuery(catSelect);
            catSelect.dataset.auchanIgnoreCategoryChange = '1';
            $cat.val(String(previousCatId)).trigger('change');
            delete catSelect.dataset.auchanIgnoreCategoryChange;
        }
        return false;
    }

    applyAuchanReplacedPartsVisibility(newCatId);
    return true;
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
    const replacedParts = [];
    window.jQuery('#auchan-ticket-fields').find('input, select, textarea').each(function () {
        const $el = window.jQuery(this);
        const name = $el.attr('name');
        if (!isAuchanTicketFieldName(name)) {
            return;
        }
        if ($el.attr('data-auchan-computed')) {
            return;
        }
        const baseName = normalizeAuchanFieldBaseName(name);
        if (AUCHAN_COMPUTED_FIELD_NAMES.has(baseName) || AUCHAN_COMPUTED_FIELD_NAMES.has(name)) {
            return;
        }
        if ($el.attr('type') === 'file') {
            return;
        }
        if (baseName === 'auchan_replaced_parts') {
            if ($el.is('input[type="checkbox"]') && $el.is(':checked')) {
                replacedParts.push(String($el.val() ?? ''));
            }
            return;
        }
        const value = getAuchanTicketFieldValue(this);
        if (!shouldIncludeAuchanTicketField(baseName, value)) {
            return;
        }
        values[baseName] = value;
    });
    if (window.jQuery('#auchan-ticket-fields input[name="auchan_replaced_parts_present"]').length) {
        values.auchan_replaced_parts_present = '1';
        values['auchan_replaced_parts[]'] = replacedParts;
    }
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
            if (Array.isArray(value)) {
                data.delete(name);
                value.forEach(function (entry) {
                    data.append(name, String(entry));
                });
                return;
            }
            data.set(name, String(value));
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
            params.delete(name);
            if (Array.isArray(value)) {
                value.forEach(function (entry) {
                    params.append(name, String(entry));
                });
                return;
            }
            params.set(name, String(value));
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
        if (!name) {
            return;
        }
        if (value === null || value === undefined) {
            return;
        }
        if (Array.isArray(value)) {
            if (syncedNames.has(name)) {
                return;
            }
            syncedNames.add(name);
            value.forEach(function (entry) {
                $('<input>', {
                    type: 'hidden',
                    name: name,
                    value: entry,
                    class: syncClass,
                }).appendTo($form);
            });
            return;
        }
        if (syncedNames.has(name)) {
            return;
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

    const replacedParts = [];
    let hasReplacedPartsField = false;

    $scope.find('input, select, textarea').each(function () {
        const $el = $(this);
        const name = $el.attr('name');
        if (!filter(name)) {
            return;
        }
        if ($el.attr('data-auchan-computed')) {
            return;
        }
        const baseName = normalizeAuchanFieldBaseName(name);
        if (AUCHAN_COMPUTED_FIELD_NAMES.has(baseName) || AUCHAN_COMPUTED_FIELD_NAMES.has(name)) {
            return;
        }
        if ($el.attr('type') === 'file') {
            return;
        }

        if (baseName === 'auchan_replaced_parts') {
            hasReplacedPartsField = true;
            if ($el.is('input[type="checkbox"]') && $el.is(':checked') && !$el.is(':disabled')) {
                replacedParts.push(String($el.val() ?? ''));
            }
            return;
        }
        if (baseName === 'auchan_replaced_parts_present') {
            hasReplacedPartsField = true;
            appendHidden(baseName, '1');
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

    if (hasReplacedPartsField && filter('auchan_replaced_parts[]')) {
        appendHidden('auchan_replaced_parts_present', '1');
        appendHidden('auchan_replaced_parts[]', replacedParts);
    }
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
    applyAuchanReplacedPartsVisibility();
    const catSelect = ticketCategorySelect();
    if (catSelect) {
        catSelect.dataset.auchanPrevCategory = String(catSelect.value || '');
    }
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
        if (this.dataset.auchanIgnoreCategoryChange === '1') {
            applyAuchanTicketScopeVisibility();
            applyAuchanReplacedPartsVisibility(this.value);
            return;
        }
        const previous = this.dataset.auchanPrevCategory || '';
        const next = String(this.value || '');
        const accepted = handleAuchanCategoryChangeForReplacedParts(next, previous);
        if (!accepted) {
            applyAuchanTicketScopeVisibility();
            return;
        }
        this.dataset.auchanPrevCategory = next;
        applyAuchanTicketScopeVisibility();
        applyAuchanReplacedPartsVisibility(next);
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

$(function () {
    bindAuchanCustomFieldsSubmit();
    initAuchanCustomFields();
});

$(document).ajaxComplete(function () {
    initAuchanCustomFields();
});
