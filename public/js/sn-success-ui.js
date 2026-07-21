/**
 * Shared serial-check success card (Option D).
 * @version 2.0.7
 */
(function (global) {
    "use strict";

    function escapeHtml(text) {
        var d = document.createElement("div");
        d.textContent = text == null ? "" : String(text);
        return d.innerHTML;
    }

    function assetDisplayName(asset) {
        var name = String((asset && asset.name) || "").trim();
        if (name) {
            return name;
        }
        return String((asset && asset.serial) || "").trim() || "—";
    }

    function assetTypeLabel(asset) {
        var type = String((asset && asset.asset_type) || "").trim();
        if (type) {
            return type;
        }
        type = String((asset && asset.itemtype) || "").trim();
        return type || "—";
    }

    function render(asset, labels, boxId) {
        var box = document.getElementById(boxId || "auchan_sn_feedback");
        if (!box) {
            return;
        }
        labels = labels || {};

        if (!asset || typeof asset !== "object") {
            box.style.display = "none";
            box.innerHTML = "";
            return;
        }

        var rows = [
            [labels.labelType || "Type", assetTypeLabel(asset)],
            [labels.labelName || "Name", assetDisplayName(asset)],
        ];

        var model = String(asset.model || "").trim();
        if (model) {
            rows.push([labels.labelModel || "Model", model]);
        }

        var location = String(asset.location || "").trim();
        if (location) {
            rows.push([labels.labelLocation || "Location", location]);
        }

        var details = rows.map(function (row) {
            return (
                '<div class="auchan-sn-success__row">' +
                '<span class="auchan-sn-success__label">' + escapeHtml(row[0]) + ":</span>" +
                '<span class="auchan-sn-success__value">' + escapeHtml(row[1]) + "</span>" +
                "</div>"
            );
        }).join("");

        box.style.display = "";
        box.innerHTML =
            '<div class="alert alert-success mb-0 py-2 auchan-sn-success">' +
            '<div class="auchan-sn-success__title">' +
            '<i class="ti ti-circle-check-filled me-1" aria-hidden="true"></i>' +
            escapeHtml(labels.equipmentIdentified || "Equipment identified") +
            "</div>" +
            '<div class="auchan-sn-success__grid">' +
            details +
            "</div>" +
            "</div>";
    }

    global.AuchanSnSuccess = {
        render: render,
        escapeHtml: escapeHtml,
    };
})(window);
