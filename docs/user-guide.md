# Auchan Equipment Management - User guide (self-service)

For **store staff and end users** who create **tickets** in GLPI using the **advanced ticket creation** interface (same layout as technicians, via your self-service profile). You do not need full technician rights.

Technicians handle closure and repair details — see the [Technician guide](technician-guide.md).

---

## 1. Where you create requests

Open **Create a ticket** in the helpdesk / self-service portal (not the old GLPI Form builder flow).

Typical fields:

| Field | What to enter |
|-------|----------------|
| **Category** | Type of request (repair, registration, etc.) |
| **Serial number** | Shown for certain categories — **required** when visible |
| **Title / description** | What is wrong or what you need |
| Other fields | As shown on the ticket form |

Choose the **correct category** first — it controls whether the serial number is required and how your request is routed.

---

## 2. Serial number on the ticket form

For categories configured by your administrator (monitored categories):

1. Select the category.
2. A **Serial number** field appears at the **top** of the form.
3. Enter the serial **exactly** as on the equipment label.
4. Complete the rest of the ticket and submit.

---

## 3. Logic by case

### Case A — Repair on **existing** equipment (serial **found**)

**When:** Monitored category + serial exists in the equipment database (correct entity).

**What happens after submit:**

- A **ticket** is created.
- The equipment is **linked** to the ticket.
- A **summary** follow-up is added (`--- Echipament asociat ---`) with model, location, warranty, etc.
- Equipment status may change to **Under repair**.
- A **manager** may receive an email if the category is mapped in plugin configuration.

---

### Case B — Repair but serial **not found**

**When:** Monitored category + serial is **not** in the database.

**What you see:**

- The ticket **does not save**.
- An error message (Romanian by default) explains that the serial was not found and suggests using the **new equipment registration** category.

**What you should do:**

1. Check the serial (typos, spaces).
2. If correct, use the **registration** category and provide the information requested there.
3. After Assets adds the equipment, use Case A for future repairs.

---

### Case C — Category **without** serial check

**When:** Category is **not** in the administrator’s monitored list.

**What you do:**

- Fill the ticket normally; the serial block stays hidden.

**What happens:**

- Standard ticket creation — no automatic serial validation from this plugin.

---

### Case D — **New equipment registration**

**When:** Equipment is not yet in GLPI.

**What you do:**

1. Choose the **registration** category.
2. Provide serial, model, store, and other details as requested.
3. Submit.

**What happens:**

- Ticket goes to Assets / technicians for validation and creation (or FAR import).
- After the asset exists, future repairs use **Case A**.

---

## 4. What you do not see

- **Technician-only block** — Below the serial area you may see a line `--- Reserved for technician ---` and extra fields (solution type, labour costs, etc.). Those are for technicians when **closing** the ticket; you can leave them empty when creating the request.

---

## 5. Tips for serial numbers

- Copy from the label; avoid extra spaces.
- Use the same format as stored in the system.
- If unsure which category to use, ask your store manager or helpdesk contact.

---

## 6. After you submit

| You can… | You cannot… |
|----------|-------------|
| Track the ticket in the portal (if enabled) | Change linked equipment yourself |
| Add follow-ups if allowed | Close the ticket as solved (technicians do that) |
| Open a **new** request for a different problem | Bypass serial validation on a repair category with a wrong serial |

When the ticket is **closed**, equipment may return to **In service** status.

---

## 7. Problems

| Problem | What to try |
|---------|-------------|
| Serial field does not appear | Wrong category — pick a monitored repair category |
| Ticket will not save — serial error | Serial not in database — use registration category or contact Assets |
| Serial exists but fails | Equipment may be in another entity — contact Assets |
| Wrong category | Cancel and create a new ticket with the correct category |

Your administrator can check monitored categories and logs: `files/_log/plugin_auchanequipment.log`.

---

## 8. Related documentation

- [Technician guide](technician-guide.md) — technician side
- [Administrator guide](administrator-guide.md) — configuration (IT only)
