# Auchan Equipment Management — User guide (self-service)

For **store staff and end users** who submit requests through the GLPI **helpdesk Form** (self-service portal). You do not need access to the technician interface.

Administrators configure which categories and forms apply. Technicians handle tickets after submission — see the [Technician guide](technician-guide.md).

---

## 1. Where you submit requests

Open the **report issue** form provided by your organisation (GLPI *Forms*, often linked from the helpdesk home page).

Typical form fields (labels may vary):

| Field | What to enter |
|-------|----------------|
| **Category** | Type of request (repair, registration, etc.) |
| **Serial number** | Equipment serial — required for certain categories |
| **Description** | What is wrong or what you need |
| Other questions | As shown on the form (location, urgency, etc.) |

Always choose the **correct category** first — it controls whether the serial number is checked and how your request is routed.

---

## 2. Logic by case

### Case A — Repair / incident on **existing** equipment (serial **found**)

**When:** Category is one where the system checks serial numbers (configured by admin), and you enter a serial that **exists** in the equipment database.

**What you do:**

1. Select the repair/incident **category**.
2. Enter the **serial number** exactly as on the equipment label.
3. Complete the rest of the form.
4. Submit.

**What happens after submit:**

- A **ticket** is created.
- The equipment is **linked** to the ticket automatically.
- A **summary** of the equipment (model, location, warranty, etc.) is added to the ticket so technicians can see it.
- Equipment status may change to **Under repair** (technician view).
- A **manager** may receive an email if your category is mapped in plugin configuration.

You should receive the usual GLPI confirmation that the form was submitted.

---

### Case B — Repair / incident but serial **not found**

**When:** Same monitored category as Case A, but the serial is **not** in the database.

**What you see:**

- The form **does not submit**.
- An error message appears (Romanian by default), explaining that the serial was not found and what to do next.

**What you should do:**

1. **Check the serial** — typos, spaces, wrong label.
2. If the serial is correct, switch the ticket **category** to **New equipment registration request** (or the name your organisation uses for new assets).
3. Fill in the registration fields requested on that category.
4. Submit — the Assets team validates and adds the equipment; you will be notified when it is available for future repair requests.

Do **not** keep retrying the same wrong serial on a repair category — use the registration path instead.

---

### Case C — Category **without** serial check

**When:** You select a category that is **not** in the admin’s monitored list (e.g. general IT question, registration-only category).

**What you do:**

- Fill the form normally.
- Serial may be optional or ignored for validation.

**What happens:**

- Standard ticket creation — no automatic serial lookup block.
- No “serial not found” error from this plugin for that category.

---

### Case D — **New equipment registration**

**When:** You need equipment added to the system (never on FAR import, new device, etc.).

**What you do:**

1. Choose the **registration** category (not a standard repair category).
2. Provide the information requested (serial, model, store, etc. — as defined on the form).
3. Submit.

**What happens:**

- Ticket goes to **Assets** / technicians for validation and manual or bulk creation.
- After the computer exists in GLPI, future repair requests can use **Case A** with that serial.

---

## 3. Tips for serial numbers

- Copy from the label when possible; avoid extra spaces.
- Use the same format as stored in the system (often printed on the scale/device).
- If unsure which category to use, ask your store manager or helpdesk contact.

---

## 4. After you submit

| You can… | You cannot… |
|----------|-------------|
| Track the ticket in the helpdesk portal (if enabled) | Change linked equipment yourself |
| Add follow-ups or photos if the form allows | Close the ticket as solved (technicians do that) |
| Open a **new** request if the problem is different | Re-open validation for a wrong serial without fixing category or serial |

Technicians will update status, costs, and closure. When the ticket is **closed**, equipment may return to **In service** status.

---

## 5. Problems with the form

| Problem | What to try |
|---------|-------------|
| Form does not load | Contact helpdesk; GLPI or network issue |
| Error in English/GLPI wrapper + your message | Read the **plugin message** (serial / category guidance) |
| Serial found yesterday but not today | Equipment may be in another entity or not yet imported — contact Assets |
| Wrong category selected | Cancel and start again with the correct category |

Your administrator can check plugin configuration and logs if the behaviour does not match this guide.

---

## 6. Related documentation

- [Technician guide](technician-guide.md) — what happens on the technician side
- [Administrator guide](administrator-guide.md) — configuration (for IT only)
