/**
 * GLPI 11 Forms: validate serial on submit; show only the plugin message (no GLPI wrapper).
 */
(function () {
    "use strict";

    const GLPI_FORM_FAIL_PREFIX =
        /Failed to submit form,?\s*please contact your administrator\.?\s*/gi;
    const GLPI_DETAILS_PREFIX = /^Details:\s*/gi;

    const DEFAULTS = {
        snQuestionId: 17,
        reportFormId: 1,
        monitoredIds: [],
        snCheckEnabled: false,
        notFoundMsg:
            "Numărul de serie introdus nu există în baza noastră de date. Dacă sunteți sigur că este corect, vă rugăm să schimbați categoria tichetului în «New equipment registration request» și să completați informațiile necesare. După validarea de către echipa Assets, echipamentul va fi adăugat și veți fi notificat.",
    };

    let runtimeCfg = window.AUCHAN_FORM_SN || null;

    function cfg() {
        return Object.assign({}, DEFAULTS, runtimeCfg || {});
    }

    function pluginBase() {
        if (typeof CFG_GLPI !== "undefined" && CFG_GLPI.root_doc) {
            return CFG_GLPI.root_doc + "/plugins/auchanequipment/";
        }
        return "/plugins/auchanequipment/";
    }

    function cleanGlpiFormErrorMessage(msg) {
        return String(msg || "")
            .replace(GLPI_FORM_FAIL_PREFIX, "")
            .replace(GLPI_DETAILS_PREFIX, "")
            .trim();
    }

    function isSnValidationText(msg) {
        const t = String(msg || "").toLowerCase();
        return t.indexOf("serial number") !== -1 || t.indexOf("does not exist in our database") !== -1;
    }

    function isFormRenderPage() {
        return /\/Form\/Render\/(\d+)/i.test(window.location.pathname);
    }

    function isSubmitAnswersUrl(url) {
        return String(url || "").indexOf("SubmitAnswers") !== -1;
    }

    function findForm() {
        return (
            document.getElementById("forms_form_answers") ||
            document.querySelector("form[data-glpi-form-renderer-id]")
        );
    }

    function findSnInput(c) {
        const qid = parseInt(c.snQuestionId, 10) || 17;
        const form = findForm();
        if (form) {
            const el = form.querySelector('input[name="answers_' + qid + '"]');
            if (el) {
                return el;
            }
        }
        const section = document.querySelector(
            'section[aria-label="Serial Number"], section[aria-label*="Serial"]'
        );
        if (section) {
            return section.querySelector("input, textarea");
        }
        return null;
    }

    function extractSnFromAjaxData(data, c) {
        const qid = parseInt(c.snQuestionId, 10) || 17;
        const key = "answers_" + qid;

        if (typeof data === "string") {
            return (new URLSearchParams(data).get(key) || "").trim();
        }
        if (data && typeof data === "object" && !(data instanceof FormData)) {
            if (data[key] !== undefined) {
                return String(data[key]).trim();
            }
        }
        if (data instanceof FormData) {
            return (data.get(key) || "").toString().trim();
        }
        return "";
    }

    function extractFormIdFromAjaxData(data) {
        if (typeof data === "string") {
            return parseInt(new URLSearchParams(data).get("forms_id") || "0", 10);
        }
        if (data && typeof data === "object" && !(data instanceof FormData)) {
            return parseInt(data.forms_id || "0", 10);
        }
        if (data instanceof FormData) {
            return parseInt(data.get("forms_id") || "0", 10);
        }
        return 0;
    }

    function isSnCheckActive(c) {
        if (c.snCheckEnabled === false) {
            return false;
        }
        const ids = Array.isArray(c.monitoredIds) ? c.monitoredIds : [];
        return ids.length > 0;
    }

    function shouldValidateCategory(c, catValue) {
        if (!isSnCheckActive(c)) {
            return false;
        }
        const catQ = parseInt(c.categoryQuestionId, 10);
        if (catQ <= 0) {
            return true;
        }
        const id = parseInt(catValue, 10);
        if (!id) {
            return false;
        }
        const ids = Array.isArray(c.monitoredIds) ? c.monitoredIds : [];
        return ids.map(Number).indexOf(id) !== -1;
    }

    function findCategoryValue(form, c) {
        const qid = parseInt(c.categoryQuestionId, 10);
        if (qid > 0 && form) {
            const el = form.querySelector('[name="answers_' + qid + '"]');
            if (el) {
                return el.value;
            }
        }
        return "";
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }

    function notFoundMessage(c) {
        return cleanGlpiFormErrorMessage(c.notFoundMsg || DEFAULTS.notFoundMsg);
    }

    function showError(snInput, message) {
        if (!snInput) {
            return;
        }
        const text = cleanGlpiFormErrorMessage(String(message || "").replace(/<[^>]+>/g, ""));
        if (!text) {
            return;
        }

        let box = document.getElementById("auchan_sn_feedback");
        if (!box) {
            box = document.createElement("div");
            box.id = "auchan_sn_feedback";
            box.className = "mt-2";
            const section = snInput.closest("section") || snInput.parentElement;
            if (section) {
                section.appendChild(box);
            }
        }
        if (box.tagName !== "DIV") {
            const div = document.createElement("div");
            div.id = box.id;
            div.className = box.className;
            box.replaceWith(div);
            box = div;
        }
        box.innerHTML =
            '<div class="alert alert-danger mb-0" role="alert">' + escapeHtml(text) + "</div>";
        box.scrollIntoView({ behavior: "smooth", block: "nearest" });
        snInput.classList.add("is-invalid");
        snInput.focus();
    }

    function clearError(snInput) {
        if (!snInput) {
            return;
        }
        snInput.classList.remove("is-invalid");
        const box = document.getElementById("auchan_sn_feedback");
        if (box) {
            box.innerHTML = "";
        }
    }

    function displaySnError(message) {
        const c = cfg();
        const snInput = findSnInput(c);
        const text = cleanGlpiFormErrorMessage(message) || notFoundMessage(c);
        showError(snInput, text);
    }

    function installToastFilter() {
        if (!window.glpi_toast_error || window.glpi_toast_error.__auchanSnFilter) {
            return;
        }
        const original = window.glpi_toast_error;
        window.glpi_toast_error = function (msg) {
            if (isFormRenderPage()) {
                const cleaned = cleanGlpiFormErrorMessage(msg);
                if (cleaned && isSnValidationText(cleaned)) {
                    displaySnError(cleaned);
                    return;
                }
            }
            original.apply(this, arguments);
        };
        window.glpi_toast_error.__auchanSnFilter = true;
    }

    function extractAjaxErrorMessage(jqXHR) {
        const json = jqXHR && jqXHR.responseJSON;
        if (json && Array.isArray(json.errors) && json.errors.length) {
            return cleanGlpiFormErrorMessage(json.errors.join(" "));
        }
        if (json && json.message) {
            return cleanGlpiFormErrorMessage(json.message);
        }
        if (jqXHR && jqXHR.responseText) {
            try {
                const parsed = JSON.parse(jqXHR.responseText);
                if (parsed.errors && parsed.errors.length) {
                    return cleanGlpiFormErrorMessage(parsed.errors.join(" "));
                }
            } catch (e) {
                /* ignore */
            }
        }
        return "";
    }

    function installAjaxErrorFilter() {
        if (!window.jQuery || window.jQuery(document).data("auchanSnAjaxFilter")) {
            return;
        }
        window.jQuery(document).data("auchanSnAjaxFilter", true);
        window.jQuery(document).on("ajaxError.auchanSn", function (event, jqXHR, settings) {
            if (!isFormRenderPage() || !settings || !isSubmitAnswersUrl(settings.url)) {
                return;
            }
            const cleaned = extractAjaxErrorMessage(jqXHR);
            if (cleaned && isSnValidationText(cleaned)) {
                event.stopImmediatePropagation();
                displaySnError(cleaned);
            } else if (!cleaned) {
                displaySnError(notFoundMessage(cfg()));
                event.stopImmediatePropagation();
            }
        });
    }

    function validateSnAsync(sn, c) {
        const base = c.checkUrl || pluginBase() + "ajax/checkserial.php";
        const url = base + (base.indexOf("?") >= 0 ? "&" : "?") + "sn=" + encodeURIComponent(sn);
        return fetch(url, { credentials: "same-origin" }).then(function (r) {
            return r.json();
        });
    }

    function validateBeforeSubmit(c, ajaxData) {
        if (!isSnCheckActive(c)) {
            return Promise.resolve({ ok: true });
        }

        const sn = extractSnFromAjaxData(ajaxData, c);
        if (!sn) {
            return Promise.resolve({ ok: true });
        }

        const formId = extractFormIdFromAjaxData(ajaxData);
        const expected = parseInt(c.reportFormId, 10) || 1;
        if (formId && formId !== expected) {
            return Promise.resolve({ ok: true });
        }

        const form = findForm();
        const catVal = form ? findCategoryValue(form, c) : "";
        if (!shouldValidateCategory(c, catVal)) {
            return Promise.resolve({ ok: true });
        }

        return validateSnAsync(sn, c).then(function (d) {
            if (d.ok && d.computer) {
                clearError(findSnInput(c));
                return { ok: true };
            }
            return { ok: false, message: d.message || notFoundMessage(c) };
        });
    }

    function installAjaxSubmitGuard() {
        if (!window.jQuery || window.jQuery.ajax.__auchanSnGuard) {
            return;
        }
        const $ = window.jQuery;
        const originalAjax = $.ajax;
        $.ajax = function (url, options) {
            let settings;
            if (typeof url === "object") {
                settings = $.extend(true, {}, url);
            } else {
                settings = $.extend(true, {}, options || {});
                settings.url = url;
            }

            if (!isSubmitAnswersUrl(settings.url)) {
                return originalAjax.apply(this, arguments);
            }

            const c = cfg();
            const deferred = $.Deferred();

            validateBeforeSubmit(c, settings.data).then(function (result) {
                if (!result.ok) {
                    displaySnError(result.message);
                    deferred.reject({
                        status: 400,
                        statusText: "auchan_sn_validation",
                        responseJSON: { errors: [result.message || notFoundMessage(c)] },
                        auchanSnBlocked: true,
                    });
                    return;
                }
                const xhr = originalAjax.call($, settings);
                if (xhr && typeof xhr.then === "function") {
                    xhr.then(deferred.resolve, deferred.reject);
                } else {
                    deferred.resolve(xhr);
                }
            });

            return deferred.promise();
        };
        $.ajax.__auchanSnGuard = true;
    }

    function installSubmitButtonGuard(c) {
        document.addEventListener(
            "click",
            function (e) {
                const btn = e.target.closest('[data-glpi-form-renderer-action="submit"]');
                if (!btn) {
                    return;
                }
                const form = findForm();
                if (!form || !form.contains(btn)) {
                    return;
                }
                if (form.dataset.auchanAllowSubmit === "1") {
                    form.dataset.auchanAllowSubmit = "0";
                    return;
                }

                const snInput = findSnInput(c);
                if (!snInput) {
                    return;
                }
                const sn = (snInput.value || "").trim();
                if (!sn || !shouldValidateCategory(c, findCategoryValue(form, c))) {
                    return;
                }

                e.preventDefault();
                e.stopPropagation();
                if (typeof e.stopImmediatePropagation === "function") {
                    e.stopImmediatePropagation();
                }

                const serialized = window.jQuery ? window.jQuery(form).serialize() : "";
                validateBeforeSubmit(c, serialized).then(function (result) {
                    if (!result.ok) {
                        return;
                    }
                    form.dataset.auchanAllowSubmit = "1";
                    if (window.jQuery) {
                        window.jQuery(btn).trigger("click");
                    } else {
                        btn.click();
                    }
                });
            },
            true
        );
    }

    function boot() {
        if (!isFormRenderPage()) {
            return;
        }
        runtimeCfg = window.AUCHAN_FORM_SN || runtimeCfg;
        installToastFilter();
        installAjaxErrorFilter();
        installAjaxSubmitGuard();
        installSubmitButtonGuard(cfg());
    }

    function waitForJqueryAndBoot() {
        installToastFilter();
        if (window.jQuery) {
            boot();
            return;
        }
        window.setTimeout(waitForJqueryAndBoot, 30);
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", waitForJqueryAndBoot);
    } else {
        waitForJqueryAndBoot();
    }
})();
