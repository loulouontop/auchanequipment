# Auchan Equipment Management - Technical architecture

For developers maintaining the plugin. Functional behaviour is in the [User](user-guide.md), [Technician](technician-guide.md), and [Administrator](administrator-guide.md) guides.

**Stack:** GLPI 11.x plugin, PHP 8.1+, MySQL/MariaDB, Twig (config UI), TCPDF (service card PDF), jQuery (`ticket-sn.js`, `custom-fields.js`).

---

## 1. Plugin layout

```
plugin/auchanequipment/
├── setup.php              # Version, bootstrap, plugin_init, hooks
├── hook.php               # install / uninstall
├── front/                 # config, export, dropdown CRUD
├── ajax/checkserial.php   # Optional AJAX serial lookup (not used by ticket UI)
├── inc/                   # Domain classes
├── templates/             # Twig (config, service card tab)
├── js/ticket-sn.js        # Ticket SN visibility + form sync
├── js/custom-fields.js    # Asset + ticket field sync (central)
├── install/install.sql
└── docs/
```

Bootstrap (`plugin_auchanequipment_bootstrap`) loads `inc/*.class.php` listed in `setup.php`.

---

## 2. GLPI hooks

| Hook | Item | Handler | Role |
|------|------|---------|------|
| `pre_item_form` | Ticket | `Formhook::preItemForm` | Serial number block (top) |
| `post_item_form` | Asset types*, Ticket | `Formhook::postItemForm` | Asset fields; intervention block |
| `pre_item_add` | Assets*, Ticket | `Formhook::preAssetAdd`, `preTicketAdd` | Validation |
| `pre_item_update` | Assets*, Ticket | `Formhook::preAssetUpdate`, `preTicketUpdate` | Persist / closure validation |
| `item_add` | Assets*, Ticket, Item_Ticket | persist, link, notify | |
| `item_update` | Assets*, Ticket | persist interventions/fields | |
| `item_delete` / `item_purge` | Assets*, Ticket | `deleteForItem`, `deleteForTicket` | |

\*Assets: `Computer`, `Monitor`, `Printer`, `Phone`, `NetworkEquipment`, `Peripheral` (see `Computerfield::getSupportedItemtypes()`).

**Scripts/CSS:** `ticket-sn.js`, `custom-fields.js`, `custom-fields.css`, `helpdesk-sn.css` — loaded for all logged-in users.

**Config keys:** `far_csv_column_mappings`, `far_csv_asset_type`, `repair_cost_threshold_percent`.

---

## 3. Data model

```mermaid
erDiagram
    glpi_assets ||--o| glpi_plugin_auchanequipment_computerfields : "1:1 itemtype+items_id"
    glpi_tickets ||--o| glpi_plugin_auchanequipment_ticketinterventions : "1:1 tickets_id"
    glpi_plugin_auchanequipment_sncategories }o--|| glpi_itilcategories : "monitored"
    glpi_plugin_auchanequipment_computerfields }o--o| glpi_plugin_auchanequipment_positions : "position_id"
```

Table `glpi_plugin_auchanequipment_computerfields` stores extension data for all supported asset types (`itemtype`, `items_id`, unique `asset_uniq`). Legacy `computers_id` may exist on upgraded DBs.

---

## 4. Ticket create flow (serial number)

```mermaid
sequenceDiagram
    participant User
    participant SN_JS as ticket-sn.js
    participant GLPI as Ticket add
    participant TH as Tickethook
    participant SN as Computersn

    User->>SN_JS: Select monitored category
    SN_JS->>SN_JS: Show serial field (required)
    User->>GLPI: Submit ticket
    GLPI->>TH: preTicketAdd
    TH->>SN: findComputerBySerial
    alt not found
        TH-->>User: Error, abort save
    else found
        GLPI->>TH: postTicketAdd
        TH->>TH: link Computer + followup
        TH->>TH: Computerstatus defer Under Repair
    end
```

| Class | Role |
|-------|------|
| `Tickethook` | SN UI, `preTicketAdd` / `postTicketAdd` |
| `Computersn` | Lookup, autofill payload, follow-up text |
| `Sncategory` | Monitored categories |
| `Computerstatus` | State transitions (monitored category tickets) |
| `Categorymanagernotify` | Email on ticket create |

**Post field names:** `auchan_sn`, `auchan_computers_id` — must not trigger asset field validation (see `Computerfield::hasAssetFieldPostData`).

---

## 5. Asset extension fields

```mermaid
flowchart LR
    A[pre_item_form N/A] --> B[post_item_form]
    B --> C[Computerfield::showOnAssetForm]
    D[preAssetUpdate] --> E[hasAssetFieldPostData?]
    E -->|yes| F[validatePost + saveForAsset]
    E -->|no| G[skip validation]
```

| Class | Role |
|-------|------|
| `Computerfield` | CRUD, `ensureSchema`, `saveForAsset`, `getForAsset` |
| `Formui` | `shouldShowAssetForm`, field rendering |
| `Formhook` | `preAssetAdd` / `preAssetUpdate` / `postAsset*` |

**Validation guard:** Only keys in `ASSET_FIELD_POST_KEYS` (`auchan_acquisition_date`, `auchan_acquisition_price`, `auchan_warranty_months`, `auchan_position_id`, `_date_auchan_acquisition*`) count as asset form data — ticket fields (`auchan_sn`, `auchan_solutiontypes_id`, …) are ignored.

---

## 6. Ticket intervention

- Rendered in `post_item_form` after separator `Tickethook::renderTechnicianSeparator`.
- Visibility: `Formui::shouldShowTicketForm` + monitored category.
- Closure: `Ticketintervention::validatePostForClosure` in `preTicketUpdate`.

---

## 7. FAR CSV import

| Class | Role |
|-------|------|
| `Farcsvconfig` | Asset type, mappings, field choices per type, `canImportAssetType` |
| `Farcsvimport` | Rows, duplicate serial pre-scan, `saveForAsset` for plugin columns |
| `Entityhelper` | Active entity (incl. 0) |

Duplicate serials in one file: `collectDuplicateSerialsInFile` → skip all matching rows, one error message per serial.

---

## 8. Service card

Computer tab only: `Servicecard`, `Servicecardpdf`, `Servicecarddocument`, threshold from `Pluginconfig`.

---

## 9. Schema migration

`Computerfield::ensureSchema()` on `plugin_init`:

- Adds `itemtype`, `items_id` if missing
- Migrates `computers_id` → `items_id` for Computer rows
- Replaces index `computers_id` with `asset_uniq (itemtype, items_id)`

Index check uses `SHOW INDEX` (GLPI has no `DB::indexExists()`).

---

## 10. Security

- CSRF on config POST
- Rights per asset type for import and field edit
- Serial search: entity scope in `Computersn::getEntityScope`
- Empty `getDatabaseRelations()` — avoids FK nullify on unique asset rows

---

## 11. Extension points

| Change | Where |
|--------|--------|
| Monitored categories | Config → `Sncategory` |
| Supported asset types | `Computerfield::SUPPORTED_ITEMTYPES` + hooks loop in `setup.php` |
| CSV / asset type | `Farcsvconfig`, config UI |
| Not-found message | `Computersn::MSG_NOT_FOUND_DEFAULT` |
| Ticket SN UI | `Tickethook`, `ticket-sn.js` |
| New asset fields | `Computerfield`, `Formui`, `ASSET_FIELD_POST_KEYS` |

---

## 12. Version

`PLUGIN_AUCHANEQUIPMENT_VERSION` in `setup.php`: **1.0.0**.
