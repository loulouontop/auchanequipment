# Auchan Equipment Management - User guide (self-service)

For **store staff and end users** who create **tickets** in GLPI — via the **standard ticket form** or **GLPI Forms** (service catalog).

Technicians handle closure and repair details — see the [Technician guide](technician-guide.md).

---

## 1. Where you create requests

You may use either:

| Interface | How to open |
|-----------|-------------|
| **Create a ticket** | Helpdesk / self-service portal — advanced ticket creation |
| **GLPI Form** | Service catalog form (e.g. equipment repair request) |

Typical fields:

| Field | What to enter |
|-------|----------------|
| **Category** | Type of request (repair, registration, etc.) |
| **Serial number** | Shown for certain categories — **required** when visible |
| **Title / description** | What is wrong or what you need |

Choose the **correct category** first — it controls whether the serial number is required.

---

## 2. Serial number field

For categories configured by your administrator (monitored categories):

1. Select the category (on a GLPI Form, this may be an ITIL category question).
2. A **Serial number** field appears with a **Check** button.
3. Enter the serial **exactly** as on the equipment label.
4. Click **Check** — a green box confirms the equipment:

   ```
   ✓ Equipment identified
     Type:     Computer
     Name:     POS-Till-03
     Model:    Dell OptiPlex 7090
   ```

5. Complete the rest of the ticket/form and submit.

If the serial is wrong or not in the database, **Check** shows an error and the ticket will not save.

---

## 3. Logic by case

### Case A — Repair on **existing** equipment (serial **found**)

**When:** Monitored category + serial exists in the equipment database.

**What happens after submit:**

- A **ticket** is created.
- The equipment is **linked** to the ticket.
- A **summary** follow-up is added with model, location, warranty, etc.
- Equipment status may change to **Under repair**.
- A **manager** may receive an email if configured.

---

### Case B — Repair but serial **not found**

**When:** Monitored category + serial is **not** in the database.

**What you see:**

- The ticket **does not save** (or Check shows an error before submit).
- A message explains the serial was not found and suggests the registration category.

**What you should do:**

1. Check the serial (typos, spaces).
2. Use the **registration** category if equipment is new.
3. After Assets adds the equipment, use Case A for future repairs.

---

### Case C — Category **without** serial check

**When:** Category is **not** in the administrator's monitored list.

- Fill the ticket normally; the serial block stays hidden.

---

### Case D — **New equipment registration**

1. Choose the **registration** category.
2. Provide serial, model, store, and other details.
3. Submit — Assets / technicians validate and create the asset.

---

## 4. What you do not see

- **Technician-only block** — `--- Reserved for technician ---` and intervention fields are for technicians when **closing** the ticket.

---

## 5. Tips for serial numbers

- Copy from the label; avoid extra spaces.
- Use **Check** before submitting to confirm the equipment.
- If unsure which category to use, ask your store manager or helpdesk.

---

## 6. Problems

| Problem | What to try |
|---------|-------------|
| Serial field does not appear | Wrong category — pick a monitored repair category |
| Check shows not found | Serial not in database — use registration category |
| Serial exists but fails | Equipment may be in another entity — contact Assets |
| Check button does nothing | Contact IT — plugin assets may not be loaded |

Your administrator can check: *Setup → Plugins → Auchan Equipment → Configure* → **Asset deployment diagnostics**.

---

## 7. Related documentation

- [Technician guide](technician-guide.md)
- [Administrator guide](administrator-guide.md)
