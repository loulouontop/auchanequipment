/**
 * Ticket form: serial number block for monitored ITIL categories.
 */
(function () {
    "use strict";

    var boundGlobals = false;

    function cfg() {
        return window.AUCHAN_TICKET_SN || null;
    }

    function labels() {
        var c = cfg();
        return (c && c.labels) || {};
    }

    function isFormRendererPage() {
        return !!document.getElementById("forms_form_answers");
    }

    function isReadOnly() {
        var c = cfg();
        if (c && c.readOnly) {
            return true;
        }
        var input = document.getElementById("auchan_sn");
        return !!(input && (input.readOnly || input.disabled));
    }

    function monitoredIds() {
        var c = cfg();
        if (!c || !Array.isArray(c.monitoredIds)) {
            return [];
        }
        return c.monitoredIds.map(function (id) {
            return parseInt(id, 10);
        });
    }

    function isMonitoredCategory(catId) {
        var id = parseInt(catId, 10);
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

    function escapeHtml(text) {
        var d = document.createElement("div");
        d.textContent = text == null ? "" : String(text);
        return d.innerHTML;
    }

    function showFeedback(message, isError) {
        var box = document.getElementById("auchan_sn_feedback");
        if (!box) {
            return;
        }
        if (!message) {
            box.style.display = "none";
            box.innerHTML = "";
            return;
        }
        box.style.display = "";
        box.innerHTML =
            '<div class="alert alert-' + (isError ? "danger" : "success") + ' mb-0 py-2">' +
            escapeHtml(message) +
            "</div>";
    }

    function showAssetSuccess(asset) {
        if (window.AuchanSnSuccess && typeof window.AuchanSnSuccess.render === "function") {
            window.AuchanSnSuccess.render(asset, labels(), "auchan_sn_feedback");
        }
    }

    function getCsrfToken() {
        if (typeof window.getAjaxCsrfToken === "function") {
            try {
                return String(window.getAjaxCsrfToken() || "");
            } catch (e) {
                // ignore
            }
        }
        var meta = document.querySelector('meta[property="glpi:csrf_token"]');
        return meta ? String(meta.getAttribute("content") || "") : "";
    }

    function pluginCheckUrl() {
        var c = cfg();
        if (c && c.checkUrl) {
            return c.checkUrl;
        }
        var root = (window.CFG_GLPI && CFG_GLPI.root_doc) ? String(CFG_GLPI.root_doc) : "";
        return root.replace(/\/$/, "") + "/plugins/auchanequipment/sncheck.php";
    }

    function applyAssetPayload(payload) {
        if (!payload || typeof payload !== "object") {
            return;
        }
        var id = parseInt(payload.items_id || payload.id || 0, 10) || 0;
        var type = String(payload.itemtype || "");
        var assetsId = document.getElementById("auchan_assets_id");
        var computersId = document.getElementById("auchan_computers_id");
        var itemtype = document.getElementById("auchan_asset_itemtype");
        if (assetsId) {
            assetsId.value = id > 0 ? String(id) : "";
        }
        if (computersId) {
            computersId.value = id > 0 ? String(id) : "";
        }
        if (itemtype) {
            itemtype.value = type;
        }
    }

    function clearAssetPayload() {
        ["auchan_assets_id", "auchan_computers_id", "auchan_asset_itemtype"].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) {
                el.value = "";
            }
        });
    }

    function checkSerialAjax(sn) {
        var base = pluginCheckUrl();
        var url = base + (base.indexOf("?") >= 0 ? "&" : "?") + "sn=" + encodeURIComponent(sn);
        var headers = { "X-Requested-With": "XMLHttpRequest" };
        var csrf = getCsrfToken();
        if (csrf) {
            headers["X-Glpi-Csrf-Token"] = csrf;
        }
        return fetch(url, {
            method: "GET",
            headers: headers,
            credentials: "same-origin",
        }).then(function (res) {
            if (!res.ok) {
                throw new Error("checkserial_http_" + res.status);
            }
            return res.json();
        });
    }

    function runManualCheck() {
        if (isFormRendererPage() || isReadOnly()) {
            return;
        }
        var input = snInput();
        var btn = document.getElementById("auchan_sn_check_btn");
        var lbl = labels();
        var sn = input ? String(input.value || "").trim() : "";

        if (sn === "") {
            clearAssetPayload();
            showFeedback(lbl.mandatory || "Serial number is mandatory for this category.", true);
            if (input) {
                input.classList.add("is-invalid");
                input.focus();
            }
            return;
        }

        if (btn) {
            btn.disabled = true;
            btn.classList.add("btn-loading");
        }

        checkSerialAjax(sn)
            .then(function (data) {
                if (data && data.ok) {
                    applyAssetPayload(data.asset || data.computer || {});
                    if (input) {
                        input.classList.remove("is-invalid");
                    }
                    showAssetSuccess(data.asset || data.computer || {});
                    return;
                }
                clearAssetPayload();
                if (input) {
                    input.classList.add("is-invalid");
                }
                showFeedback(
                    (data && data.message) || lbl.notFound || "Serial number not found.",
                    true
                );
            })
            .catch(function () {
                clearAssetPayload();
                if (input) {
                    input.classList.add("is-invalid");
                }
                showFeedback(lbl.notFound || "Serial number not found.", true);
            })
            .then(function () {
                if (btn) {
                    btn.disabled = false;
                    btn.classList.remove("btn-loading");
                }
            });
    }

    function toggleSnBlock(visible) {
        var block = document.getElementById("auchan_sn_block");
        if (!block) {
            return;
        }
        block.style.display = visible ? "" : "none";
        var input = snInput();
        if (input && !isReadOnly()) {
            input.required = visible;
            if (!visible) {
                input.value = "";
                input.classList.remove("is-invalid");
                clearAssetPayload();
                showFeedback("", false);
            }
        }
    }

    function getMainTicketForm() {
        if (!window.jQuery) {
            return null;
        }
        var $form = window.jQuery(
            'form[name="asset_form"], form#main-form, #itil-object-container form[method="post"]'
        ).first();
        return $form.length ? $form : null;
    }

    function snBlockIsInsideMainForm() {
        var block = document.getElementById("auchan_sn_block");
        var $form = getMainTicketForm();
        if (!block || !$form) {
            return false;
        }
        return $form[0].contains(block);
    }

    function cleanupSnSyncDuplicates() {
        if (!window.jQuery) {
            return;
        }
        window.jQuery("form input.auchan-sn-sync").remove();
    }

    function syncSnFieldsToMainForm() {
        if (isReadOnly()) {
            return;
        }
        cleanupSnSyncDuplicates();
        if (snBlockIsInsideMainForm()) {
            // SN inputs are already in the ticket form; duplicate hidden names break GLPI refreshContainer().
            return;
        }
        var block = document.getElementById("auchan_sn_block");
        var $form = getMainTicketForm();
        if (!block || !$form) {
            return;
        }
        ["auchan_sn", "auchan_assets_id", "auchan_asset_itemtype", "auchan_computers_id"].forEach(function (name) {
            var $el = window.jQuery('[name="' + name + '"]', block);
            if (!$el.length) {
                return;
            }
            var value = $el.val();
            if (value === null || value === undefined || String(value).trim() === "") {
                return;
            }
            window.jQuery("<input>", {
                type: "hidden",
                name: name,
                value: value,
                class: "auchan-sn-sync",
            }).appendTo($form);
        });
    }

    function bindCategoryWatcher() {
        var sel = categorySelect();
        if (!sel) {
            return;
        }
        function update() {
            toggleSnBlock(isMonitoredCategory(sel.value));
        }
        if (sel.dataset.auchanCatBound !== "1") {
            sel.dataset.auchanCatBound = "1";
            sel.addEventListener("change", update);
            if (window.jQuery) {
                window.jQuery(sel).on("select2:select select2:clear select2:unselect", update);
            }
        }
        update();
    }

    function bindGlobalsOnce() {
        if (boundGlobals) {
            return;
        }
        boundGlobals = true;

        document.addEventListener(
            "click",
            function (event) {
                var btn = event.target && event.target.closest
                    ? event.target.closest("#auchan_sn_check_btn")
                    : null;
                if (!btn) {
                    return;
                }
                if (isFormRendererPage()) {
                    return;
                }
                event.preventDefault();
                event.stopPropagation();
                runManualCheck();
            },
            true
        );

        document.addEventListener("input", function (event) {
            if (!event.target || event.target.id !== "auchan_sn") {
                return;
            }
            if (isFormRendererPage()) {
                return;
            }
            event.target.classList.remove("is-invalid");
            clearAssetPayload();
            showFeedback("", false);
        });

        if (window.jQuery) {
            window.jQuery(document).on("submit", "form", function () {
                if (document.getElementById("auchan_sn_block") && !isFormRendererPage()) {
                    syncSnFieldsToMainForm();
                }
            });
            window.jQuery(document).on(
                "mousedown click",
                'button[name="add"], button[name="update"], form button[type="submit"]',
                function () {
                    if (document.getElementById("auchan_sn_block") && !isFormRendererPage()) {
                        syncSnFieldsToMainForm();
                    }
                }
            );
        }
    }

    function init() {
        if (!document.getElementById("auchan_sn_block") || isFormRendererPage()) {
            return;
        }
        cleanupSnSyncDuplicates();
        bindGlobalsOnce();
        bindCategoryWatcher();
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }

    // Always register delegation early (ticket form may load via AJAX).
    bindGlobalsOnce();

    if (window.jQuery) {
        window.jQuery(document).ajaxComplete(init);
    }
})();
