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
├── ajax/checkserial.php   # AJAX serial lookup + location autofill
├── inc/                   # Domain classes
├── templates/             # Twig (config, service card tab)
├── js/ticket-sn.js        # Ticket SN visibility, AJAX check, form sync
├── js/custom-fields.js    # Asset + ticket field sync (central)
├── install/install.sql
└── docs/
```

Bootstrap (`plugin_auchanequipment_bootstrap`) loads `inc/*.class.php` listed in `setup.php`.

---

## 2. GLPI hooks

| Hook | Item | Handler | Role |
|------|------|---------|------|
| `pre_item_form` | Ticket | `Formhook::preItemForm` | Serial number block (existing tickets) |
| `post_item_form` | Asset types*, Ticket | `Formhook::postItemForm` | Asset fields; intervention block |
| `pre_item_add` | Assets*, Ticket, ITILSolution | `preAssetAdd`, `preTicketAdd`, `preItilSolutionAdd` | Validation |
| `pre_item_update` | Assets*, Ticket | `preAssetUpdate`, `preTicketUpdate` | SN on update, persist / closure validation |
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

### 3.1 Plugin tables — columns (Power BI / reporting)

| Table | Column | Type | Description |
|-------|--------|------|-------------|
| `glpi_plugin_auchanequipment_pluginconfig` | `id` | int | Primary key |
| | `name` | varchar(191) | Config key (e.g. `repair_cost_threshold_percent`, `far_csv_column_mappings`) |
| | `value` | text | Config value (JSON or scalar) |
| | `date_creation`, `date_mod` | timestamp | Audit |
| `glpi_plugin_auchanequipment_sncategories` | `id` | int | Primary key |
| | `itilcategories_id` | int | GLPI ITIL category monitored for SN + intervention |
| | `date_creation`, `date_mod` | timestamp | Audit |
| `glpi_plugin_auchanequipment_categorymanagers` | `id` | int | Primary key |
| | `itilcategories_id` | int | Category for manager notification |
| | `users_id` | int | Manager user (`glpi_users.id`) |
| | `date_creation`, `date_mod` | timestamp | Audit |
| `glpi_plugin_auchanequipment_managernotifications` | `id` | int | Primary key |
| | `tickets_id` | int | Ticket notified |
| | `users_id` | int | Manager notified |
| | `date_creation` | timestamp | Sent at |
| `glpi_plugin_auchanequipment_positions` | `id` | int | Primary key |
| | `name` | varchar(255) | Position label (plugin dropdown) |
| | `comment` | text | Optional note |
| | `date_creation`, `date_mod` | timestamp | Audit |
| `glpi_plugin_auchanequipment_labourtypes` | `id` | int | Primary key |
| | `name` | varchar(255) | Display name |
| | `comment` | varchar | Code: `internal` or `external` |
| | `date_creation`, `date_mod` | timestamp | Audit |
| `glpi_plugin_auchanequipment_warrantyanswers` | `id` | int | Primary key |
| | `name` | varchar(255) | Yes / No label |
| | `comment` | varchar | Code: `1` or `0` |
| | `date_creation`, `date_mod` | timestamp | Audit |
| `glpi_plugin_auchanequipment_computerfields` | `id` | int | Primary key |
| | `itemtype` | varchar(100) | Asset class (`Computer`, `Monitor`, …) |
| | `items_id` | int | Asset id (`glpi_computers.id`, etc.) |
| | `computers_id` | int | Legacy; same as `items_id` for Computer |
| | `acquisition_date` | date | Purchase date |
| | `acquisition_price` | decimal(12,2) | Purchase price |
| | `warranty_months` | int | Warranty length in months |
| | `warranty_expiry_date` | date | Computed or explicit expiry |
| | `position_id` | int | FK → `glpi_plugin_auchanequipment_positions.id` |
| | `date_creation`, `date_mod` | timestamp | Audit |
| `glpi_plugin_auchanequipment_ticketinterventions` | `id` | int | Primary key |
| | `tickets_id` | int | FK → `glpi_tickets.id` (unique) |
| | `solution_type` | varchar(80) | Native GLPI solution type **name** (from `glpi_solutiontypes`) |
| | `labour_type` | varchar(20) | `internal` or `external` |
| | `parts_supplier` | varchar(190) | Supplier |
| | `parts_product_code` | varchar(120) | Product code |
| | `labour_cost` | decimal(12,2) | Internal labour cost |
| | `labour_hours` | decimal(6,2) | Hours worked |
| | `labour_hourly_rate` | decimal(8,2) | Computed hourly rate |
| | `partner_cost` | decimal(12,2) | External partner cost |
| | `partner_name` | varchar(190) | Partner name |
| | `partner_invoice_no` | varchar(120) | Invoice number |
| | `travel_cost` | decimal(12,2) | Travel cost |
| | `travel_distance_km` | decimal(8,2) | Distance (km) |
| | `covered_by_warranty` | tinyint(1) | 1 = yes, 0 = no |
| | `total_cost` | decimal(12,2) | Computed total |
| | `date_creation`, `date_mod` | timestamp | Audit |

### 3.2 Related GLPI tables (joins for Power BI)

| Table | Key columns | Join / use |
|-------|-------------|------------|
| `glpi_tickets` | `id`, `itilcategories_id`, `locations_id`, `status`, `date`, `solvedate`, `closedate` | Ticket header; `locations_id` auto-filled from asset on SN link |
| `glpi_items_tickets` | `tickets_id`, `itemtype`, `items_id` | Links ticket ↔ asset (`itemtype` = `Computer`, etc.) |
| `glpi_computers` | `id`, `serial`, `locations_id`, `states_id`, … | SN lookup target |
| `glpi_locations` | `id`, `name`, `completename` | Ticket / asset location |
| `glpi_states` | `id`, `name` | Asset state (Under Repair / In Service) |
| `glpi_solutiontypes` | `id`, `name` | Native solution types (ticket intervention dropdown) |
| `glpi_itilcategories` | `id`, `name` | Ticket category |

**Example join (ticket + intervention + asset):**

```sql
SELECT t.id, t.date, t.solvedate, t.locations_id,
       ti.total_cost, ti.solution_type, ti.labour_type,
       cf.acquisition_price, cf.position_id
FROM glpi_tickets t
LEFT JOIN glpi_plugin_auchanequipment_ticketinterventions ti ON ti.tickets_id = t.id
LEFT JOIN glpi_items_tickets it ON it.tickets_id = t.id AND it.itemtype = 'Computer'
LEFT JOIN glpi_plugin_auchanequipment_computerfields cf
       ON cf.itemtype = 'Computer' AND cf.items_id = it.items_id;
```

---

## 4. Ticket flow (serial number)

Monitored categories require a serial number on **ticket create**. After create, the SN field is read-only. Ticket **location** is not auto-filled from the linked asset.

```mermaid
sequenceDiagram
    participant User
    participant GLPI as Ticket create
    participant TH as Tickethook
    participant SN as Computersn

    User->>GLPI: Create ticket with SN (monitored category)
    GLPI->>TH: preTicketAdd
    TH->>SN: findComputerBySerial
    alt not found
        TH-->>User: Error, abort create
    else found
        GLPI->>TH: postTicketAdd
        TH->>TH: link Computer + followup + Under Repair
        TH->>TH: defer manager notification
    end
```

| Class | Role |
|-------|------|
| `Tickethook` | SN UI, `preTicketAdd` / `postTicketAdd` |
| `Computersn` | Lookup, autofill payload (no ticket location) |
| `Sncategory` | Monitored categories |
| `Computerstatus` | State transitions (monitored category tickets) |
| `Categorymanagernotify` | Email on ticket create (including when manager is requester) |

**Post field names:** `auchan_sn`, `auchan_computers_id` — must not trigger asset field validation (see `Computerfield::hasAssetFieldPostData`).

**Intervention fields:** `custom-fields.js` syncs `auchan_*` ticket fields (including solution type) into the submitted form on update and when adding a GLPI solution.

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
| `Farcsvconfig` | Asset type, mappings, field choices per type (`Location`, `Position`, asset fields) |
| `Farcsvimport` | Rows, duplicate serial pre-scan, cross-asset-type serial guard, location/position resolve |
| `Entityhelper` | Active entity (incl. 0) |

- **Location** maps to native `locations_id`; **Position** maps to plugin `auchan_position_id`.
- Location match: exact name/completename or suffix (`Store > Leg-Fru` matches CSV `Leg-Fru`).
- Duplicate serials in one file: `collectDuplicateSerialsInFile` → skip all matching rows, one error message per serial.
- Serial already on another asset type (same entity): row skipped with error.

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

`PLUGIN_AUCHANEQUIPMENT_VERSION` in `setup.php`: **1.5.0**.
