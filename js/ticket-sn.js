/**
 * Ticket form: serial number block for monitored ITIL categories.
 */
(function () {
    "use strict";

    function cfg() {
        return window.AUCHAN_TICKET_SN || null;
    }

    function isReadOnly() {
        const c = cfg();
        if (c && c.readOnly) {
            return true;
        }
        const input = document.getElementById("auchan_sn");
        return !!(input && input.readOnly);
    }

    function monitoredIds() {
        const c = cfg();
        if (!c || !Array.isArray(c.monitoredIds)) {
            return [];
        }
        return c.monitoredIds.map(function (id) {
            return parseInt(id, 10);
        });
    }

    function isMonitoredCategory(catId) {
        const id = parseInt(catId, 10);
        if (!id) {
            return false;
        }
        return monitoredIds().indexOf(id) !== -1;
    }

    function categorySelect() {
        return document.querySelector('select[name="itilcategories_id"]');
    }

    function snInput() {
        return document.getElementById("auchan_sn");
    }

    function toggleSnBlock(visible) {
        const block = document.getElementById("auchan_sn_block");
        if (!block) {
            return;
        }
        block.style.display = visible ? "" : "none";
        const input = snInput();
        if (input && !isReadOnly()) {
            input.required = visible;
        }
    }

    function syncSnFieldsToMainForm() {
        if (isReadOnly()) {
            return;
        }
        const block = document.getElementById("auchan_sn_block");
        if (!block || !window.jQuery) {
            return;
        }
        const $form = window.jQuery(
            'form[name="asset_form"], form#main-form, #itil-object-container form[method="post"]'
        ).first();
        if (!$form.length) {
            return;
        }
        $form.find("input.auchan-sn-sync").remove();
        ["auchan_sn", "auchan_computers_id"].forEach(function (name) {
            const $el = window.jQuery('[name="' + name + '"]', block);
            if (!$el.length) {
                return;
            }
            const value = $el.val();
            if (value === null || value === undefined || String(value).trim() === "") {
                return;
            }
            window
                .jQuery("<input>", {
                    type: "hidden",
                    name: name,
                    value: value,
                    class: "auchan-sn-sync",
                })
                .appendTo($form);
        });
    }

    function bindCategoryWatcher() {
        const sel = categorySelect();
        if (!sel) {
            return;
        }
        function update() {
            toggleSnBlock(isMonitoredCategory(sel.value));
        }
        sel.addEventListener("change", update);
        if (window.jQuery) {
            window.jQuery(sel).on("select2:select select2:clear select2:unselect", update);
        }
        update();
    }

    function bindFormSubmit() {
        if (!window.jQuery || isReadOnly()) {
            return;
        }
        window.jQuery(document).on("submit", "form", function () {
            if (document.getElementById("auchan_sn_block")) {
                syncSnFieldsToMainForm();
            }
        });
        window.jQuery(document).on(
            "mousedown click",
            'button[name="add"], button[name="update"], form button[type="submit"]',
            function () {
                if (document.getElementById("auchan_sn_block")) {
                    syncSnFieldsToMainForm();
                }
            }
        );
    }

    function init() {
        if (!document.getElementById("auchan_sn_block")) {
            return;
        }
        bindCategoryWatcher();
        bindFormSubmit();
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }

    if (window.jQuery) {
        window.jQuery(document).ajaxComplete(init);
    }
})();
