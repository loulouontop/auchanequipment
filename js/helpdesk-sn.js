/**
 * Self-service ticket form: SN block visibility + Check SN (Phase 2).
 */
(function () {
    "use strict";

    function cfg() {
        return window.AUCHAN_HELPDESK_SN || null;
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

    function toggleSnBlock(visible) {
        const block = document.getElementById("auchan_sn_block");
        if (!block) {
            return;
        }
        block.style.display = visible ? "" : "none";
    }

    function setFeedback(html, alertClass) {
        const el = document.getElementById("auchan_sn_feedback");
        if (!el) {
            return;
        }
        if (!html) {
            el.innerHTML = "";
            return;
        }
        el.innerHTML =
            '<div class="alert alert-' +
            (alertClass || "info") +
            ' mb-0">' +
            html +
            "</div>";
    }

    function setFieldValue(name, value) {
        if (value === null || value === undefined || value === "") {
            return;
        }
        const el = document.querySelector('[name="' + name + '"]');
        if (!el) {
            return;
        }
        el.value = value;
        if (window.jQuery) {
            window.jQuery(el).trigger("change");
        } else {
            el.dispatchEvent(new Event("change", { bubbles: true }));
        }
    }

    function applyAutofill(data) {
        if (!data || !data.autofill) {
            return;
        }
        const af = data.autofill;
        if (af.name) {
            setFieldValue("name", af.name);
        }
        if (af.locations_id) {
            setFieldValue("locations_id", af.locations_id);
        }
        const hid = document.getElementById("auchan_computers_id");
        if (hid && data.computers_id) {
            hid.value = String(data.computers_id);
        }
    }

    function showSuccessInfo(data) {
        const parts = [];
        if (data.serial) {
            parts.push("<strong>" + escapeHtml(data.serial) + "</strong>");
        }
        if (data.name) {
            parts.push(escapeHtml(data.name));
        }
        if (data.model) {
            parts.push(escapeHtml(data.model));
        }
        if (data.location) {
            parts.push(escapeHtml(data.location));
        }
        if (data.position) {
            parts.push(escapeHtml(data.position));
        }
        setFeedback(parts.join(" - "), "success");
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }

    function checkSerial() {
        const c = cfg();
        const input = document.getElementById("auchan_sn");
        if (!c || !input || !c.checkUrl) {
            return;
        }
        const sn = (input.value || "").trim();
        if (!sn) {
            setFeedback("", "");
            return;
        }

        setFeedback("", "");
        const url =
            c.checkUrl +
            (c.checkUrl.indexOf("?") >= 0 ? "&" : "?") +
            "sn=" +
            encodeURIComponent(sn);

        fetch(url, { credentials: "same-origin" })
            .then(function (r) {
                return r.json();
            })
            .then(function (d) {
                if (d.ok && d.computer) {
                    applyAutofill(d.computer);
                    showSuccessInfo(d.computer);
                    return;
                }
                const msg =
                    d.message || c.notFoundMsg || "Numărul de serie nu a fost găsit.";
                setFeedback(escapeHtml(msg), "danger");
                const hid = document.getElementById("auchan_computers_id");
                if (hid) {
                    hid.value = "";
                }
            })
            .catch(function () {
                setFeedback("Unable to check serial number.", "warning");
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
        update();
    }

    function init() {
        if (!document.getElementById("auchan_sn_block")) {
            return;
        }
        bindCategoryWatcher();
        const btn = document.getElementById("auchan_check_sn");
        if (btn) {
            btn.addEventListener("click", checkSerial);
        }
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }
})();
