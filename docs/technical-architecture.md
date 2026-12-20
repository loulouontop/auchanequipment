# Auchan Equipment Management - Technical architecture

For developers maintaining the plugin. Functional behaviour is in the [User](user-guide.md), [Technician](technician-guide.md), and [Administrator](administrator-guide.md) guides.

**Stack:** GLPI 11.x plugin, PHP 8.1+, MySQL/MariaDB, Twig (config UI), TCPDF (service card PDF), jQuery (`ticket-sn.js`, `form-sn.js`, `custom-fields.js`).

**Version:** `PLUGIN_AUCHANEQUIPMENT_VERSION` in `setup.php` (currently **2.1.2**).

---

## 1. Plugin layout

```
plugin/auchanequipment/
├── setup.php                    # Version, bootstrap, plugin_init, hooks
├── hook.php                     # install / upgrade / uninstall
├── front/                       # config, export, dropdown CRUD, debug.assets.php
├── ajax/snconfig.php            # JSON config for GLPI Forms SN UI
├── inc/                         # Domain classes
│   ├── formsn.class.php         # GLPI Forms client config
│   ├── publicassets.class.php   # Asset registry, sync, diagnostics
│   ├── publicserve.class.php    # Serve static files through PHP wrappers
│   ├── tickethook.class.php     # Ticket SN block + validation
│   └── ...
├── public/                      # GLPI 11 web-accessible assets (required)
│   ├── sncheck.php              # AJAX serial lookup
│   ├── debug-assets.php         # JSON deployment diagnostics
│   ├── js/
│   │   ├── ticket-sn.js         # Standard ticket SN UI
│   │   ├── form-sn.js           # GLPI Forms SN UI
│   │   ├── form-sn-config.php   # Inline AUCHAN_FORM_SN config
│   │   ├── sn-success-ui.js     # Shared success card renderer
│   │   ├── custom-fields.js     # Asset + ticket field sync
│   │   └── *.php                # PHP wrappers (serve .js on restrictive servers)
│   └── css/
│       ├── helpdesk-sn.css
│       ├── custom-fields.css
│       └── *.php                # PHP wrappers (serve .css on restrictive servers)
├── templates/                   # Twig (config, service card tab)
└── install/install.sql
```

Bootstrap (`plugin_auchanequipment_bootstrap`) loads `inc/*.class.php` listed in `setup.php`.

### 1.1 GLPI 11 asset URLs

GLPI 11 serves plugin assets from the `public/` directory. Hook paths in `setup.php` are **relative to `public/`** and **omit** the `public/` segment in the URL:

| Hook path (setup.php) | Disk path | Browser URL |
|----------------------|-----------|-------------|
| `js/ticket-sn.php` | `public/js/ticket-sn.js` | `/plugins/auchanequipment/js/ticket-sn.php` |
| `css/helpdesk-sn.php` | `public/css/helpdesk-sn.css` | `/plugins/auchanequipment/css/helpdesk-sn.php` |
| `js/form-sn-config.php` | `public/js/form-sn-config.php` | `/plugins/auchanequipment/js/form-sn-config.php` |

Since v2.0.12, JS/CSS hooks register **PHP wrappers** (`*.php`) that `readfile()` the source `.js`/`.css`. This works on servers where static files return 404 but PHP routes correctly (same pattern as `form-sn-config.php` and `sncheck.php`).

The asset registry is centralised in `PluginAuchanequipmentPublicassets::getRegisteredAssets()` — used by both `setup.php` hooks and the diagnostics page.

**Do not** create root-level `js/` or `css/` folders at plugin root; GLPI 11 does not serve them.

---

## 2. GLPI hooks

| Hook | Item | Handler | Role |
|------|------|---------|------|
| `pre_item_form` | Ticket | `Formhook::preItemForm` | Serial number block (new tickets) |
| `post_item_form` | Asset types*, Ticket | `Formhook::postItemForm` | Asset fields; intervention block |
| `pre_item_add` | Assets*, Ticket, ITILSolution | `preAssetAdd`, `preTicketAdd`, `preItilSolutionAdd` | Validation |
| `pre_item_update` | Assets*, Ticket | `preAssetUpdate`, `preTicketUpdate` | SN on update, persist / closure validation |
| `item_add` | Assets*, Ticket, Item_Ticket | persist, link, notify | |
| `item_update` | Assets*, Ticket | persist interventions/fields | |
| `item_delete` / `item_purge` | Assets*, Ticket | `deleteForItem`, `deleteForTicket` | |

\*Assets: `Computer`, `Monitor`, `Printer`, `Phone`, `NetworkEquipment`, `Peripheral` (see `Computerfield::getSupportedItemtypes()`).

**Scripts/CSS** (via `PluginAuchanequipmentPublicassets` registry):

| Hook | Source file |
|------|-------------|
| `js/sn-success-ui.php` | `public/js/sn-success-ui.js` |
| `js/ticket-sn.php` | `public/js/ticket-sn.js` |
| `js/form-sn-config.php` | `public/js/form-sn-config.php` |
| `js/form-sn.php` | `public/js/form-sn.js` |
| `js/custom-fields.php` | `public/js/custom-fields.js` |
| `css/custom-fields.php` | `public/css/custom-fields.css` |
| `css/helpdesk-sn.php` | `public/css/helpdesk-sn.css` |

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
| `glpi_plugin_auchanequipment_replacedparts` | `id` | int | Primary key |
| | `name` | varchar(255) | Part label |
| | `comment` | text | Optional note |
| | `date_creation`, `date_mod` | timestamp | Audit |
| `glpi_plugin_auchanequipment_categoryreplacedparts` | `id` | int | Primary key |
| | `itilcategories_id` | int | ITIL category |
| | `replacedparts_id` | int | Part from catalog |
| | `date_creation`, `date_mod` | timestamp | Audit |
| `glpi_plugin_auchanequipment_ticketreplacedparts` | `id` | int | Primary key |
| | `tickets_id` | int | Ticket |
| | `replacedparts_id` | int | Selected part |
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
| | `resolution_type` | varchar(255) | Plugin resolution type **name** (Incident tickets; all categories) |
| | `solution_type` | varchar(255) | Native GLPI solution type **name** (from `glpi_solutiontypes`) |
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
| `glpi_tickets` | `id`, `itilcategories_id`, `locations_id`, `status`, `date`, `solvedate`, `closedate` | Ticket header |
| `glpi_items_tickets` | `tickets_id`, `itemtype`, `items_id` | Links ticket ↔ asset (`itemtype` = `Computer`, etc.) |
| `glpi_computers` | `id`, `serial`, `locations_id`, `states_id`, … | SN lookup target |
| `glpi_locations` | `id`, `name`, `completename` | Ticket / asset location |
| `glpi_states` | `id`, `name` | Asset state (Under Repair / In Service) |
| `glpi_solutiontypes` | `id`, `name` | Native solution types (ticket intervention dropdown) |
| `glpi_itilcategories` | `id`, `name` | Ticket category |

### 3.3 Replaced parts (Power BI)

| UI / form | Storage |
|-----------|---------|
| Ticket field label | **Replaced parts** (`__('Replaced parts')`) |
| Ticket POST field | `auchan_replaced_parts[]` |
| Catalog table | `glpi_plugin_auchanequipment_replacedparts` (`id`, `name`) |
| Category mapping | `glpi_plugin_auchanequipment_categoryreplacedparts` (`itilcategories_id`, `replacedparts_id`) |
| Ticket selections | `glpi_plugin_auchanequipment_ticketreplacedparts` (`tickets_id`, `replacedparts_id`) |

Join path for reports: `glpi_tickets.id` → `ticketreplacedparts.tickets_id` → `replacedparts.id` / `name`.  
Category allow-list: `glpi_itilcategories.id` → `categoryreplacedparts.itilcategories_id` → `replacedparts`.

---

## 4. Serial number flow

Monitored categories require a serial number on **ticket create** (standard form and GLPI Forms). After create, the SN field is read-only.

### 4.1 Standard ticket form

| Component | Role |
|-----------|------|
| `Tickethook::showSerialNumberBlock` | Renders SN input + **Check** button + feedback div (`pre_item_form`) |
| `ticket-sn.js` | Category show/hide, manual Check via AJAX, form submit sync |
| `Tickethook::preTicketAdd` | Server-side validation on submit |

### 4.2 GLPI Forms (self-service)

| Component | Role |
|-----------|------|
| `Formsn::getClientConfig` | JSON config (monitored IDs, URLs, labels) |
| `form-sn-config.php` | Inline `window.AUCHAN_FORM_SN` |
| `ajax/snconfig.php` | JSON config endpoint (forms_id aware) |
| `form-sn.js` | Injects SN block when ITIL category question = monitored; Check button |

Category detection on forms: fields named `answers_N[items_id]` with hidden `answers_N[itemtype]=ITILCategory`.

Forms with a **fixed monitored category** destination (no category question) use `forcedShow` from `Formsn::getForcedMonitoredCategoryIdsForForm`.

### 4.3 AJAX serial check

**Endpoint:** `public/sncheck.php`  
**URL:** `/plugins/auchanequipment/sncheck.php?sn=...`  
**Method:** GET (with CSRF header)

**Response (found):**

```json
{
  "ok": true,
  "asset": {
    "itemtype": "Computer",
    "items_id": 123,
    "serial": "ABC123",
    "name": "POS-Till-03",
    "asset_type": "Computer",
    "model": "Dell OptiPlex 7090",
    "location": "Store > Aisle 3"
  },
  "computer": { }
}
```

**Success UI:** green card via `sn-success-ui.js` → `AuchanSnSuccess.render()`:

```
✓ Equipment identified
  Type:     Computer
  Name:     POS-Till-03
  Model:    Dell OptiPlex 7090
  Location: Store > Aisle 3   (optional, if available)
```

### 4.4 Server-side validation

```mermaid
sequenceDiagram
    participant User
    participant GLPI as Ticket create
    participant TH as Tickethook
    participant SN as Computersn

    User->>GLPI: Create ticket with SN (monitored category)
    GLPI->>TH: preTicketAdd
    TH->>SN: findAssetBySerial
    alt not found
        TH-->>User: Error, abort create
    else found
        GLPI->>TH: postTicketAdd
        TH->>TH: link asset + followup + Under Repair
        TH->>TH: defer manager notification
    end
```

| Class | Role |
|-------|------|
| `Tickethook` | SN UI, `preTicketAdd` / `postTicketAdd` |
| `Computersn` | Lookup all supported asset types, `buildAutofillPayload()` |
| `Sncategory` | Monitored categories |
| `Computerstatus` | State transitions (monitored category tickets) |
| `Categorymanagernotify` | Email on ticket create |

**Post field names:** `auchan_sn`, `auchan_assets_id`, `auchan_asset_itemtype`, `auchan_computers_id`.

---

## 5. Asset extension fields

| Class | Role |
|-------|------|
| `Computerfield` | CRUD, `ensureSchema`, `saveForAsset`, `getForAsset` |
| `Formui` | `shouldShowAssetForm`, field rendering |
| `Formhook` | `preAssetAdd` / `preAssetUpdate` / `postAsset*` |

**Validation guard:** Only keys in `ASSET_FIELD_POST_KEYS` count as asset form data — ticket fields (`auchan_sn`, …) are ignored.

**Intervention fields:** `custom-fields.js` syncs `auchan_*` ticket fields into the submitted form on update and when adding a GLPI solution.

---

## 6. Ticket intervention

- Rendered in `post_item_form` after separator `Tickethook::renderTechnicianSeparator` (existing tickets, central UI).
- **Resolution type:** Incident tickets only (all categories); plugin dropdown; mandatory only on solve / add solution (not forms/helpdesk, not Requests).
- **Solution type / labour / costs:** `#auchan-ticket-intervention-scope`, only for plugin-monitored categories (toggled by JS on category change).
- **Replaced parts:** checkbox multi-select in the intervention scope; options come from `categoryreplacedparts` for the current ITIL category; category changes warn before clearing incompatible selections (`custom-fields.js` + `AUCHAN_TICKET_FORM.partsByCategory`).
- Closure: resolution for Incidents; solution/labour only when monitored.

---

## 7. FAR CSV import

| Class | Role |
|-------|------|
| `Farcsvconfig` | Asset type, mappings, field choices per type (includes Asset Tracker physical container) |
| `Farcsvimport` | Rows, duplicate serial pre-scan, cross-asset-type guard |
| `Entityhelper` | Active entity (incl. 0) |

---

## 8. Service card

Computer tab: `Servicecard`, `Servicecardpdf`, `Servicecarddocument`. CSS via `css/servicecard.php` wrapper.

---

## 9. Deployment diagnostics

| URL | Role |
|-----|------|
| `/plugins/auchanequipment/front/debug.assets.php` | Admin HTML diagnostics page |
| `/plugins/auchanequipment/debug-assets.php` | JSON diagnostics API |

Checks: disk paths, HTTP status per asset URL, GLPI plugin dir, likely cause.

Install/upgrade runs `Publicassets::syncLegacyAssetsToPublic()` to copy old root `js/`/`css/` into `public/` if needed.

---

## 10. Schema migration / runtime performance

`plugin_auchanequipment_run_maintenance_once()` (session-gated, once per plugin version) runs:

- install/seed defaults
- `Computerfield::ensureSchema()` / `Ticketintervention::ensureSchema()`
- state visibility sync
- legacy public asset sync

Dropdown label language sync runs only when the GLPI UI language changes.

Ticket form: Resolution type / labour dropdowns are built only when their scopes are visible; Select2 uses AJAX and skips comment widgets for large lists.

---

## 11. Security

- CSRF on config POST and `sncheck.php`
- Rights per asset type for import and field edit
- Serial search: entity scope in `Computersn`
- `Publicserve` path traversal protection (whitelist `js/*`, `css/*` under `public/`)
- Empty `getDatabaseRelations()` — avoids FK nullify on unique asset rows

---

## 12. Extension points

| Change | Where |
|--------|--------|
| Monitored categories | Config → `Sncategory` |
| Supported asset types | `Computerfield::SUPPORTED_ITEMTYPES` + hooks loop in `setup.php` |
| Asset registry (JS/CSS) | `Publicassets::getRegisteredAssets()` |
| CSV / asset type | `Farcsvconfig`, config UI |
| Not-found message | `Computersn::getNotFoundMessage()` |
| Ticket SN UI | `Tickethook`, `ticket-sn.js` |
| Forms SN UI | `Formsn`, `form-sn.js` |
| Success card labels | `Formsn::getClientConfig`, `Tickethook` labels, `sn-success-ui.js` |
| New asset fields | `Computerfield`, `Formui`, `ASSET_FIELD_POST_KEYS` |
