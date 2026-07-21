/**
 * GLPI 11 Forms (self-service): show serial number when a monitored ITIL category is chosen.
 *
 * Category fields are named like answers_12[items_id] + answers_12[itemtype]=ITILCategory.
 * Do not use CSS attribute selectors with [ ] in the name — they break querySelector.
 */
(function () {
    "use strict";

    var STATE = {
        cfg: null,
        loading: null,
        observer: null,
        refreshTimer: null,
        refreshing: false,
    };

    function formEl() {
        return document.getElementById("forms_form_answers");
    }

    function pluginRoot() {
        if (STATE.cfg && STATE.cfg.pluginRoot) {
            return STATE.cfg.pluginRoot;
        }
        if (window.AUCHAN_FORM_SN && window.AUCHAN_FORM_SN.pluginRoot) {
            return window.AUCHAN_FORM_SN.pluginRoot;
        }
        var root = (window.CFG_GLPI && CFG_GLPI.root_doc) ? String(CFG_GLPI.root_doc) : "";
        return root.replace(/\/$/, "") + "/plugins/auchanequipment";
    }

    function getFormId(form) {
        if (!form) {
            return 0;
        }
        var inputs = form.getElementsByTagName("input");
        for (var i = 0; i < inputs.length; i++) {
            var n = inputs[i].name || "";
            if (n === "forms_id" || n === "forms_forms_id") {
                return parseInt(inputs[i].value, 10) || 0;
            }
        }
        var match = window.location.pathname.match(/Form\/Render\/(\d+)/i);
        if (match) {
            return parseInt(match[1], 10) || 0;
        }
        match = window.location.href.match(/[?&]id=(\d+)/i);
        return match ? (parseInt(match[1], 10) || 0) : 0;
    }

    function monitoredIds() {
        if (!STATE.cfg || !Array.isArray(STATE.cfg.monitoredIds)) {
            return [];
        }
        return STATE.cfg.monitoredIds.map(function (id) {
            return parseInt(id, 10);
        }).filter(function (id) {
            return id > 0;
        });
    }

    function isMonitored(catId) {
        var id = parseInt(catId, 10);
        if (!id || id < 0) {
            return false;
        }
        return monitoredIds().indexOf(id) !== -1;
    }

    function isItilCategoryItemtype(value) {
        var v = String(value || "");
        return v === "ITILCategory" || v.indexOf("ITILCategory") !== -1;
    }

    function fieldsByName(form, name) {
        var out = [];
        if (!form || !name) {
            return out;
        }
        var all = form.querySelectorAll("input, select, textarea");
        for (var i = 0; i < all.length; i++) {
            if (all[i].name === name) {
                out.push(all[i]);
            }
        }
        return out;
    }

    function findCategorySelects(form) {
        var selects = [];
        if (!form) {
            return selects;
        }

        var inputs = form.getElementsByTagName("input");
        for (var i = 0; i < inputs.length; i++) {
            var hidden = inputs[i];
            if ((hidden.type || "").toLowerCase() !== "hidden") {
                continue;
            }
            var name = String(hidden.name || "");
            if (name.indexOf("[itemtype]") === -1) {
                continue;
            }
            if (!isItilCategoryItemtype(hidden.value)) {
                continue;
            }
            var itemsName = name.split("[itemtype]").join("[items_id]");
            var found = fieldsByName(form, itemsName);
            for (var j = 0; j < found.length; j++) {
                if (selects.indexOf(found[j]) === -1) {
                    selects.push(found[j]);
                }
            }
        }

        return selects;
    }

    function currentCategoryId(form) {
        var selects = findCategorySelects(form);
        var last = 0;
        for (var i = 0; i < selects.length; i++) {
            var val = parseInt(selects[i].value, 10);
            if (val > 0) {
                last = val;
            }
        }
        return last;
    }

    function snRequired(form) {
        if (!STATE.cfg || !STATE.cfg.enabled) {
            return false;
        }
        if (STATE.cfg.forcedShow) {
            return true;
        }
        return isMonitored(currentCategoryId(form));
    }

    function labels() {
        return (STATE.cfg && STATE.cfg.labels) || {};
    }

    function escapeHtml(text) {
        var d = document.createElement("div");
        d.textContent = text == null ? "" : String(text);
        return d.innerHTML;
    }

    function snFieldHtml(lbl) {
        return (
            '<label class="form-label fw-bold" for="auchan_sn">' +
            escapeHtml(lbl.serial || "Serial number") +
            ' <span class="required">*</span></label>' +
            '<div class="input-group auchan-sn-input-group">' +
            '<input type="text" class="form-control" id="auchan_sn" name="auchan_sn" autocomplete="off" value="">' +
            '<button type="button" class="btn btn-outline-secondary" id="auchan_sn_check_btn">' +
            escapeHtml(lbl.check || "Check") +
            "</button>" +
            "</div>" +
            '<input type="hidden" name="auchan_assets_id" id="auchan_assets_id" value="">' +
            '<input type="hidden" name="auchan_computers_id" id="auchan_computers_id" value="">' +
            '<input type="hidden" name="auchan_asset_itemtype" id="auchan_asset_itemtype" value="">' +
            '<div id="auchan_sn_feedback" class="mt-2" style="display:none;"></div>'
        );
    }

    function ensureCheckControls(block) {
        if (!block || block.querySelector("#auchan_sn_check_btn")) {
            return block;
        }
        var input = block.querySelector("#auchan_sn");
        if (!input || input.readOnly || input.disabled) {
            return block;
        }
        var lbl = labels();
        var value = input.value || "";
        var assets = block.querySelector("#auchan_assets_id");
        var computers = block.querySelector("#auchan_computers_id");
        var itemtype = block.querySelector("#auchan_asset_itemtype");
        var keep = {
            assets: assets ? assets.value : "",
            computers: computers ? computers.value : "",
            itemtype: itemtype ? itemtype.value : "",
        };
        block.innerHTML = snFieldHtml(lbl);
        var newInput = block.querySelector("#auchan_sn");
        if (newInput) {
            newInput.value = value;
        }
        var a = block.querySelector("#auchan_assets_id");
        var c = block.querySelector("#auchan_computers_id");
        var t = block.querySelector("#auchan_asset_itemtype");
        if (a) {
            a.value = keep.assets;
        }
        if (c) {
            c.value = keep.computers;
        }
        if (t) {
            t.value = keep.itemtype;
        }
        return block;
    }

    function ensureSnBlock(form) {
        var existing = document.getElementById("auchan_sn_block");
        if (existing) {
            if (form && !form.contains(existing)) {
                form.appendChild(existing);
            }
            return ensureCheckControls(existing);
        }

        var lbl = labels();
        var block = document.createElement("div");
        block.id = "auchan_sn_block";
        block.className = "auchan-form-sn mb-3";
        block.setAttribute("data-auchan-form-sn", "1");
        block.style.display = "none";
        block.innerHTML = snFieldHtml(lbl);

        var categorySelects = findCategorySelects(form);
        var insertAfter = null;
        if (categorySelects.length) {
            insertAfter = categorySelects[categorySelects.length - 1]
                .closest("[data-glpi-form-renderer-question]");
            if (!insertAfter) {
                insertAfter = categorySelects[categorySelects.length - 1].closest(".mb-3, .form-field, .card-body, div");
            }
        }
        if (insertAfter && insertAfter.parentNode) {
            insertAfter.parentNode.insertBefore(block, insertAfter.nextSibling);
        } else {
            var actions = form.querySelector("[data-glpi-form-renderer-actions]");
            if (actions && actions.parentNode) {
                actions.parentNode.insertBefore(block, actions);
            } else {
                form.appendChild(block);
            }
        }

        return block;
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

    function toggleSnBlock(form, visible) {
        var block = ensureSnBlock(form);
        block.style.display = visible ? "" : "none";
        var input = document.getElementById("auchan_sn");
        if (input) {
            input.required = !!visible;
            if (!visible) {
                input.value = "";
                input.classList.remove("is-invalid");
                clearAssetPayload();
                showFeedback("", false);
            }
        }
    }

    function syncVisibility(form) {
        if (!form) {
            return;
        }
        toggleSnBlock(form, snRequired(form));
    }

    function clearAssetPayload() {
        ["auchan_assets_id", "auchan_computers_id", "auchan_asset_itemtype"].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) {
                el.value = "";
            }
        });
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

    function checkSerialAjax(sn) {
        var base = (STATE.cfg && STATE.cfg.checkUrl) || (pluginRoot() + "/sncheck.php");
        var url = base
            + (base.indexOf("?") >= 0 ? "&" : "?")
            + "sn=" + encodeURIComponent(sn);

        var headers = {
            "X-Requested-With": "XMLHttpRequest",
        };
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
                return res.text().then(function () {
                    throw new Error("checkserial_http_" + res.status);
                });
            }
            return res.json();
        });
    }

    function runManualCheck() {
        var input = document.getElementById("auchan_sn");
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
            .catch(function (err) {
                clearAssetPayload();
                if (input) {
                    input.classList.add("is-invalid");
                }
                var msg = lbl.notFound || "Serial number not found.";
                if (err && String(err.message || "").indexOf("checkserial_http_") === 0) {
                    msg = "Serial number check failed (server " + String(err.message).replace("checkserial_http_", "") + "). Please retry.";
                }
                showFeedback(msg, true);
            })
            .then(function () {
                if (btn) {
                    btn.disabled = false;
                    btn.classList.remove("btn-loading");
                }
            });
    }

    function bindCheckButton() {
        if (document.body.dataset.auchanFormSnCheckBound === "1") {
            return;
        }
        document.body.dataset.auchanFormSnCheckBound = "1";

        document.addEventListener(
            "click",
            function (event) {
                if (!formEl()) {
                    return;
                }
                var btn = event.target && event.target.closest
                    ? event.target.closest("#auchan_sn_check_btn")
                    : null;
                if (!btn) {
                    return;
                }
                event.preventDefault();
                event.stopPropagation();
                runManualCheck();
            },
            true
        );

        document.addEventListener("input", function (event) {
            if (!formEl() || !event.target || event.target.id !== "auchan_sn") {
                return;
            }
            event.target.classList.remove("is-invalid");
            clearAssetPayload();
            showFeedback("", false);
        });
    }

    function bindCategoryWatchers(form) {
        var selects = findCategorySelects(form);
        selects.forEach(function (sel) {
            if (sel.dataset.auchanSnBound === "1") {
                return;
            }
            sel.dataset.auchanSnBound = "1";
            sel.addEventListener("change", function () {
                syncVisibility(form);
            });
            if (window.jQuery) {
                window.jQuery(sel).on("select2:select select2:clear select2:unselect change", function () {
                    syncVisibility(form);
                });
            }
        });
        return selects.length;
    }

    function loadConfig(formsId) {
        if (STATE.cfg && STATE.cfg.enabled !== undefined && !formsId) {
            return Promise.resolve(STATE.cfg);
        }
        if (window.AUCHAN_FORM_SN && typeof window.AUCHAN_FORM_SN === "object" && !STATE.loading) {
            STATE.cfg = window.AUCHAN_FORM_SN;
            if (!formsId || STATE.cfg._formsIdLoaded === formsId || !formsId) {
                return Promise.resolve(STATE.cfg);
            }
        }
        if (STATE.loading) {
            return STATE.loading;
        }

        var url = ((STATE.cfg && STATE.cfg.configUrl) || (pluginRoot() + "/ajax/snconfig.php"))
            + (String(((STATE.cfg && STATE.cfg.configUrl) || "")).indexOf("?") >= 0 ? "&" : "?")
            + "forms_id=" + encodeURIComponent(formsId || 0);
        STATE.loading = fetch(url, {
            credentials: "same-origin",
            headers: { "X-Requested-With": "XMLHttpRequest" },
        })
            .then(function (res) {
                return res.json();
            })
            .then(function (data) {
                STATE.cfg = data || { enabled: false, monitoredIds: [] };
                STATE.cfg._formsIdLoaded = formsId || 0;
                window.AUCHAN_FORM_SN = STATE.cfg;
                STATE.loading = null;
                return STATE.cfg;
            })
            .catch(function () {
                if (!STATE.cfg) {
                    STATE.cfg = window.AUCHAN_FORM_SN || { enabled: false, monitoredIds: [] };
                }
                STATE.loading = null;
                return STATE.cfg;
            });

        return STATE.loading;
    }

    function refresh() {
        var form = formEl();
        if (!form || STATE.refreshing) {
            return;
        }

        STATE.refreshing = true;
        loadConfig(getFormId(form)).then(function (cfg) {
            if (!cfg || !cfg.enabled) {
                return;
            }
            ensureSnBlock(form);
            bindCategoryWatchers(form);
            bindCheckButton();
            syncVisibility(form);
        }).finally(function () {
            STATE.refreshing = false;
        });
    }

    function scheduleRefresh() {
        if (STATE.refreshTimer) {
            clearTimeout(STATE.refreshTimer);
        }
        STATE.refreshTimer = setTimeout(function () {
            STATE.refreshTimer = null;
            refresh();
        }, 200);
    }

    function startObserver() {
        if (STATE.observer || !document.body) {
            return;
        }
        STATE.observer = new MutationObserver(function (mutations) {
            if (!formEl() || STATE.refreshing) {
                return;
            }
            for (var i = 0; i < mutations.length; i++) {
                var t = mutations[i].target;
                if (t && t.closest && t.closest("#auchan_sn_block, .auchan-form-sn")) {
                    continue;
                }
                scheduleRefresh();
                return;
            }
        });
        STATE.observer.observe(document.body, { childList: true, subtree: true });
    }

    function boot() {
        scheduleRefresh();
        startObserver();

        // Select2 often fires on document; keep visibility in sync.
        if (window.jQuery && !document.body.dataset.auchanFormSnDocBound) {
            document.body.dataset.auchanFormSnDocBound = "1";
            window.jQuery(document).on(
                "change select2:select select2:clear select2:unselect",
                "#forms_form_answers select",
                function () {
                    var form = formEl();
                    if (form) {
                        syncVisibility(form);
                    }
                }
            );
            window.jQuery(document).ajaxComplete(function () {
                scheduleRefresh();
            });
        }
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", boot);
    } else {
        boot();
    }

    // Late init: form renderer module may load after our script.
    setTimeout(boot, 500);
    setTimeout(boot, 1500);
})();
