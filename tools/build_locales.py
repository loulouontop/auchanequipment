#!/usr/bin/env python3
"""Generate locales/ro_RO.po, ro_RO.mo and ro_RO.php for the auchanequipment plugin."""

from __future__ import annotations

import os
import re
from datetime import datetime, timezone

try:
    import polib
except ImportError:
    raise SystemExit("polib is required: pip install polib") from None

PLUGIN_DIR = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
LOCALES_DIR = os.path.join(PLUGIN_DIR, "locales")

TRANSLATIONS: dict[str, str] = {
    "- Select category -": "- Selectați categoria -",
    "- Select field -": "- Selectați câmpul -",
    "- Select user -": "- Selectați utilizatorul -",
    "Acquisition date": "Data achiziție",
    "Acquisition date is mandatory.": "Data achiziției este obligatorie.",
    "Acquisition price": "Preț achiziție",
    "Acquisition price is mandatory.": "Prețul achiziției este obligatoriu.",
    "Active entity": "Entitate activă",
    "Add mapping": "Adăugați mapare",
    "add failed": "adăugare eșuată",
    "Asset field": "Câmp activ",
    "Asset type": "Tip activ",
    "Associated tickets": "Tichete asociate",
    "Auchan Equipment": "Auchan Equipment",
    "Auchan Equipment - configuration": "Auchan Equipment - configurare",
    "Cannot open CSV.": "Nu se poate deschide fișierul CSV.",
    "Cannot read uploaded file.": "Nu se poate citi fișierul încărcat.",
    "Categories - serial number check (self-service)": "Categorii - verificare număr de serie (self-service)",
    "Category": "Categorie",
    "Category manager notifications saved.": "Notificările managerului pe categorie au fost salvate.",
    "Choose the GLPI asset type, map each CSV column header to an asset field, then import. Location uses two columns: store and position in store (combined as \"Store > Position\"). Serial and model are required. Duplicate serial numbers in the same file are skipped. Entity = your current active entity. Same serial in that entity = update.": "Alegeți tipul de activ GLPI, mapați fiecare antet de coloană CSV la un câmp de activ, apoi importați. Locația folosește două coloane: magazin și poziție în magazin (combinate ca „Magazin > Poziție”). Seria și modelul sunt obligatorii. Numerele de serie duplicate în același fișier sunt ignorate. Entitatea = entitatea activă curentă. Aceeași serie în acea entitate = actualizare.",
    "Asset deployment diagnostics": "Diagnostic deploy resurse",
    "Asset not found.": "Activul nu a fost găsit.",
    "Asset URLs vs disk": "URL-uri resurse vs disc",
    "Back to plugin configuration": "Înapoi la configurarea modulului",
    "Check": "Verifică",
    "Comment": "Comentariu",
    "1. Parts list": "1. Lista de piese",
    "2. Link parts to a category": "2. Asociați piesele unei categorii",
    "Add at least one part above, then you can assign parts to each ticket category.": "Adăugați cel puțin o piesă mai sus, apoi puteți atribui piese fiecărei categorii de tichet.",
    "Add part": "Adăugați piesă",
    "Configuration warning": "Avertisment configurare",
    "Could not add the replaced part.": "Nu s-a putut adăuga piesa înlocuită.",
    "Could not create the replaced parts table. Check plugin_auchanequipment.log.": "Nu s-a putut crea tabelul pieselor înlocuite. Verificați plugin_auchanequipment.log.",
    "Could not load default replaced parts. Check plugin_auchanequipment.log.": "Nu s-au putut încărca piesele înlocuite implicite. Verificați plugin_auchanequipment.log.",
    "Could not remove the replaced part.": "Nu s-a putut elimina piesa înlocuită.",
    "Could not update the replaced part.": "Nu s-a putut actualiza piesa înlocuită.",
    "Default replaced parts are already present.": "Piesele înlocuite implicite sunt deja prezente.",
    "Default replaced parts loaded (%1$d added, %2$d total).": "Piesele înlocuite implicite au fost încărcate (%1$d adăugate, %2$d în total).",
    "Edit part": "Editați piesa",
    "Load default parts": "Încărcați piesele implicite",
    "No parts yet. Click “Load default parts” or add the first part above.": "Nicio piesă încă. Faceți clic pe „Încărcați piesele implicite” sau adăugați prima piesă mai sus.",
    "No replaced parts found. Click “Load default parts” in the Replaced parts section.": "Nu s-au găsit piese înlocuite. Faceți clic pe „Încărcați piesele implicite” în secțiunea Piese înlocuite.",
    "Parts in catalog": "Piese în catalog",
    "Parts table missing": "Tabelul de piese lipsește",
    "Copied legacy assets into public/. Reload this page and retest the URLs below.": "Resursele vechi au fost copiate în public/. Reîncărcați pagina și retestați URL-urile de mai jos.",
    "e.g. Battery": "ex. Baterie",
    "First add the parts technicians can select. Then choose a ticket category and tick the parts that belong to that category.": "Mai întâi adăugați piesele pe care tehnicienii le pot selecta. Apoi alegeți o categorie de tichet și bifați piesele care aparțin acelei categorii.",
    "Copy the entire plugin public/ folder to the server. GLPI 11 serves JS/CSS from plugins/auchanequipment/public/.": "Copiați întreg folderul public/ al modulului pe server. GLPI 11 servește JS/CSS din plugins/auchanequipment/public/.",
    "Cost": "Cost",
    "Cost (RON)": "Cost (RON)",
    "Covered by warranty": "Acoperit de garanție",
    "Covered by warranty is mandatory when adding a solution or closing the ticket.": 'Câmpul "Acoperit de garanție" este obligatoriu atunci când se adaugă tipul soluției sau se închide tichetul.',
    "Created": "Creat",
    "CSV column header": "Antet coloană CSV",
    "CSV file": "Fișier CSV",
    "CSV headers in file: %s": "Antete CSV din fișier: %s",
    "CSV mapping must include the asset model field.": "Maparea CSV trebuie să includă câmpul model al activului.",
    "CSV mapping must include the asset serial field.": "Maparea CSV trebuie să includă câmpul serie al activului.",
    "Distance (km)": "Distanță (km)",
    "Download": "Descărcare",
    "Download latest": "Descărcați ultima versiune",
    "Dropdown is not installed. Disable and enable the plugin.": "Lista derulantă nu este instalată. Dezactivați și reactivați pluginul.",
    "e.g. Serial number": "ex. Număr de serie",
    "Environment": "Mediu",
    "Equipment": "Echipament",
    "Equipment identified": "Echipament identificat",
    "External labour": "Service extern",
    "External partner cost": "Cost partener extern",
    "External partner cost is mandatory.": "Costul partenerului extern este obligatoriu.",
    "failed to create location": "crearea locației a eșuat",
    "failed to create position location": "crearea locației de poziție a eșuat",
    "failed to create store location": "crearea locației magazinului a eșuat",
    "FAR CSV field mappings saved.": "Mapările câmpurilor FAR CSV au fost salvate.",
    "FAR CSV import": "Import FAR CSV",
    "Files are deployed. Asset URLs should load through PHP wrappers (*.php). All HTTP columns should be 200.": "Fișierele sunt deploy-ate. URL-urile resurselor ar trebui să se încarce prin wrapper-e PHP (*.php). Toate coloanele HTTP ar trebui să fie 200.",
    "Files are missing under public/. Upload the full plugin package.": "Lipsesc fișiere în public/. Încărcați pachetul complet al modulului.",
    "Files exist in old js/ or css/ folders but GLPI 11 only serves public/js and public/css. Use “Sync legacy assets” or move files manually.": "Fișierele există în js/ sau css/ vechi, dar GLPI 11 servește doar public/js și public/css. Sincronizați sau mutați manual fișierele.",
    "Files exist on disk but HTTP returns 404. Upgrade to plugin 2.0.12+ which serves JS/CSS through PHP wrappers on restrictive servers.": "Fișierele există pe disc, dar HTTP returnează 404. Actualizați la modulul 2.0.12+ care servește JS/CSS prin wrapper-e PHP pe servere restrictive.",
    "Files were found in old js/ or css/ folders but GLPI 11 only serves public/js and public/css. Move or sync them, then open Asset deployment diagnostics.": "Fișierele există în folderele vechi js/ sau css/, dar GLPI 11 servește doar public/js și public/css. Mutați sau sincronizați-le, apoi deschideți diagnosticul de deploy.",
    "Files were found in old js/ or css/ folders but GLPI 11 only serves public/js and public/css. Reinstall plugin 2.0.9+ or open Asset deployment diagnostics.": "Fișierele există în folderele vechi js/ sau css/, dar GLPI 11 servește doar public/js și public/css. Reinstalați modulul 2.0.9+ sau deschideți diagnosticul de deploy.",
    "Forms and serial-number checks need the plugin public/ folder. Upload the full plugin package (including public/js and public/css) to the GLPI server, then hard-refresh the browser.": "Formularele și verificarea SN necesită folderul public/ al modulului. Încărcați pachetul complet al modulului (inclusiv public/js și public/css) pe serverul GLPI, apoi reîmprospătați browserul.",
    "Generate document": "Generați document",
    "Generated documents": "Documente generate",
    "GLPI URL uses PHP wrappers (hook_path). Source files stay in public/js and public/css on disk.": "URL-ul GLPI folosește wrapper-e PHP (hook_path). Fișierele sursă rămân în public/js și public/css pe disc.",
    "GLPI version": "Versiune GLPI",
    "Hook (URL)": "Hook (URL)",
    "Hourly rate": "Tarif orar",
    "Hours worked": "Ore lucrate",
    "Hours worked is mandatory when adding a solution or closing the ticket.": "Numărul de ore lucrate este obligatoriu atunci când se adaugă tipul soluției sau se închide tichetul.",
    "HTTP": "HTTP",
    "ID": "ID",
    "Import": "Importă",
    "Import finished. Created: %1$d, updated: %2$d, skipped: %3$d. New models: %4$d, new locations: %5$d.": "Import finalizat. Create: %1$d, actualizate: %2$d, ignorate: %3$d. Modele noi: %4$d, locații noi: %5$d.",
    "Import messages (last run)": "Mesaje import (ultima rulare)",
    "Internal labour": "Service intern",
    "Internal labour cost": "Cost manoperă internă",
    "Internal labour cost is mandatory when adding a solution or closing the ticket.": "Costul manoperei este obligatoriu atunci când se adaugă tipul soluției sau se închide tichetul.",
    "invalid model class": "clasă model invalidă",
    "Invalid item.": "Element invalid.",
    "Invoice number": "Număr factură",
    "Labour type is mandatory when adding a solution or closing the ticket.": "Tipul de servisare este obligatoriu.",
    "Likely cause": "Cauză probabilă",
    "Line %d: asset class unavailable, skipped.": "Linia %d: clasa activului indisponibilă, ignorată.",
    "Line %d: could not create model \"%s\".": "Linia %d: nu s-a putut crea modelul „%s”.",
    "Line %d: could not resolve location \"%s\".": "Linia %d: nu s-a putut rezolva locația „%s”.",
    "Line %d: create failed for serial %s.": "Linia %d: crearea pentru seria %s a eșuat.",
    "Line %d: empty model, skipped.": "Linia %d: model gol, ignorat.",
    "Line %d: empty serial, skipped.": "Linia %d: serie goală, ignorată.",
    "Line %d: not enough columns, skipped.": "Linia %d: coloane insuficiente, ignorată.",
    "Line %d: plugin fields update failed for serial %s.": "Linia %d: actualizarea câmpurilor plugin pentru seria %s a eșuat.",
    "Line %d: serial %s already exists on asset type %s.": "Linia %d: seria %s există deja pentru tipul de activ %s.",
    "Line %d: unsupported asset type, skipped.": "Linia %d: tip de activ neacceptat, ignorat.",
    "Line %d: update failed for serial %s.": "Linia %d: actualizarea pentru seria %s a eșuat.",
    "Location": "Locație",
    "New part name": "Nume piesă nouă",
    "Manager (user)": "Manager (utilizator)",
    "Manager email notifications": "Notificări e-mail manager",
    "Manufacturer": "Producător",
    "Messages": "Mesaje",
    "min": "min",
    "Missing header row in CSV.": "Lipsește rândul de antet din CSV.",
    "Model": "Model",
    "MTBF (Mean Time Between Failures)": "MTBF (timp mediu între defecțiuni)",
    "MTTR (Mean Time To Repair)": "MTTR (timp mediu de reparație)",
    "Name": "Nume",
    "No": "Nu",
    "No categories found.": "Nu s-au găsit categorii.",
    "No categories match your search.": "Nicio categorie nu corespunde căutării.",
    "No data rows found in CSV (only the header row or empty lines).": "Nu s-au găsit rânduri de date în CSV (doar antetul sau linii goale).",
    "No messages for the last import.": "Niciun mesaj pentru ultimul import.",
    "No replaced parts are configured.": "Nu sunt configurate piese înlocuite.",
    "No replaced parts are configured for this category.": "Nu sunt configurate piese înlocuite pentru această categorie.",
    "No replaced parts are configured. Add parts to the list first.": "Nu sunt configurate piese înlocuite. Adăugați mai întâi piese în listă.",
    "No tickets linked to this equipment.": "Niciun tichet asociat acestui echipament.",
    "of acquisition price": "din prețul de achiziție",
    "On disk": "Pe disc",
    "On each computer asset, the Service card tab shows linked tickets, total repair cost, and the ratio to acquisition price. An alert is shown when the ratio reaches or exceeds this threshold.": "Pe fiecare activ de tip computer, fila Fișă service afișează tichetele asociate, costul total de reparație și raportul față de prețul de achiziție. Se afișează o alertă când raportul atinge sau depășește acest prag.",
    "On ticket creation, the serial number field is shown and mandatory only when the ticket category is one of the categories checked below.": "La crearea tichetului, câmpul număr de serie este afișat și obligatoriu doar când categoria tichetului este una dintre categoriile bifate mai jos.",
    "Opened": "Deschis",
    "Partner name": "Nume partener",
    "Please choose a CSV file.": "Vă rugăm să alegeți un fișier CSV.",
    "Please enter a part name.": "Vă rugăm să introduceți un nume de piesă.",
    "Please select a category.": "Vă rugăm să selectați o categorie.",
    "Plugin PHP dir (GLPI)": "Director PHP modul (GLPI)",
    "Plugin public assets are missing on the server.": "Resursele publice ale modulului lipsesc de pe server.",
    "Plugin root (this code)": "Rădăcina modulului (acest cod)",
    "Plugin root matches GLPI PHP dir": "Rădăcina modulului coincide cu directorul PHP GLPI",
    "Plugin version": "Versiune modul",
    "Position is mandatory.": "Poziția este obligatorie.",
    "Position list is not installed. Disable and enable the plugin.": "Lista de poziții nu este instalată. Dezactivați și reactivați pluginul.",
    "Product code": "Cod produs",
    "Public folder": "Folder public",
    "Raw JSON": "JSON brut",
    "Remove part": "Eliminați piesa",
    "Remove row": "Eliminați rândul",
    "Remove this part from the list?": "Eliminați această piesă din listă?",
    "Replaced parts table is missing. Open this page again or click “Load default parts”. If it persists, check plugin_auchanequipment.log.": "Tabelul pieselor înlocuite lipsește. Redeschideți această pagină sau faceți clic pe „Încărcați piesele implicite”. Dacă problema persistă, verificați plugin_auchanequipment.log.",
    "Repair cost summary": "Rezumat cost reparație",
    "Repair costs exceed the configured replacement threshold. Consider replacing this equipment.": "Costurile de reparație depășesc pragul configurat de înlocuire. Luați în considerare înlocuirea acestui echipament.",
    "Replacement threshold (%)": "Prag înlocuire (%)",
    "Replaced part added.": "Piesa înlocuită a fost adăugată.",
    "Replaced part removed.": "Piesa înlocuită a fost eliminată.",
    "Replaced part updated.": "Piesa înlocuită a fost actualizată.",
    "Replaced parts": "Piese înlocuite",
    "Save name": "Salvați numele",
    "Replaced parts by category": "Piese înlocuite pe categorie",
    "Replaced parts for category saved.": "Piesele înlocuite pentru categorie au fost salvate.",
    "Reserved for technician": "Rezervat pentru tehnician",
    "Resolution type is mandatory.": "Tipul de rezolvare este obligatoriu.",
    "Save categories": "Salvați categoriile",
    "Save manager notifications": "Salvați notificările manager",
    "Save mappings": "Salvați mapările",
    "Save replaced parts for category": "Salvați piesele înlocuite pentru categorie",
    "Save service card settings": "Salvați setările fișei service",
    "Select a category, tick the parts that can be replaced for that category, then save. Repeat for each category (for example weighing scale vs cash register).": "Selectați o categorie, bifați piesele care pot fi înlocuite pentru acea categorie, apoi salvați. Repetați pentru fiecare categorie (de exemplu cântar vs casă de marcat).",
    "Some selected replaced parts are not available for the new category and will be cleared. Continue?": "Unele piese înlocuite selectate nu sunt disponibile pentru noua categorie și vor fi eliminate. Continuați?",
    "Search for a category": "Căutați o categorie",
    "Serial number": "Număr de serie",
    "Serial number %s is duplicated in this file. Fix it and re-upload the CSV.": "Numărul de serie %s este duplicat în acest fișier. Corectați și reîncărcați CSV-ul.",
    "Serial number categories saved.": "Categoriile pentru număr de serie au fost salvate.",
    "Serial number found.": "Numărul de serie a fost găsit.",
    "Serial number is mandatory for this category.": "Numărul de serie este obligatoriu pentru această categorie.",
    "Serial number validation is disabled until you select at least one category below.": "Validarea numărului de serie este dezactivată până selectați cel puțin o categorie mai jos.",
    "Service card export failed. See plugin_auchanequipment.log for details.": "Exportul fișei service a eșuat. Consultați plugin_auchanequipment.log pentru detalii.",
    "Service card PDF generated and added to documents.": "PDF-ul fișei service a fost generat și adăugat la documente.",
    "Service card PDF was created but could not be attached to documents. See plugin_auchanequipment.log.": "PDF-ul fișei service a fost creat, dar nu a putut fi atașat la documente. Consultați plugin_auchanequipment.log.",
    "Service card settings saved.": "Setările fișei service au fost salvate.",
    "Show all": "Afișați tot",
    "Show checked only": "Afișați doar bifate",
    "Show unchecked only": "Afișați doar nebifate",
    "Skipped": "Ignorate",
    "SMTP is not configured in GLPI (Setup → Notifications → Email follow-ups). Manager notification emails are written to the log stub instead of being sent: %s": "SMTP nu este configurat în GLPI (Configurare → Notificări → Urmăriri e-mail). E-mailurile de notificare către manager sunt scrise în jurnal în loc să fie trimise: %s",
    "Solved": "Rezolvat",
    "Source file": "Fișier sursă",
    "Status": "Stare",
    "Supplier": "Furnizor",
    "switch entity in GLPI before import if needed.": "schimbați entitatea în GLPI înainte de import, dacă este necesar.",
    "Test URL": "URL test",
    "The same rule applies on GLPI forms (self-service): the serial number field appears when a monitored category is selected.": "Aceeași regulă se aplică și pe formularele GLPI (self-service): câmpul număr de serie apare când este selectată o categorie monitorizată.",
    "threshold": "prag",
    "Tickets linked to this asset": "Tichete asociate acestui activ",
    "Title": "Titlu",
    "Total cost": "Cost total",
    "Total repair cost": "Cost total reparație",
    "Travel cost": "Cost deplasare",
    "Type": "Tip",
    "Updated": "Actualizate",
    "Warranty": "Garanție",
    "Warranty expiry": "Expirare garanție",
    "Warranty expiry date": "Data expirării garanției",
    "Warranty period (months)": "Perioada garanției (luni)",
    "Warranty period is mandatory.": "Perioada garanției este obligatorie.",
    "When a ticket is created with one of the categories below, an email is sent to the selected manager using GLPI SMTP and the address on their user profile.": "Când se creează un tichet cu una dintre categoriile de mai jos, se trimite un e-mail managerului selectat folosind SMTP GLPI și adresa din profilul său de utilizator.",
    "Within the configured maintenance threshold.": "În cadrul pragului de mentenanță configurat.",
    "Yes": "Da",
    "You do not have permission to create %s assets; FAR CSV import is disabled.": "Nu aveți permisiunea de a crea active %s; importul FAR CSV este dezactivat.",
    "--- Associated equipment ---": "--- Echipament asociat ---",
    "Problem - %1$s (%2$s)": "Problemă - %1$s (%2$s)",
    "The serial number (SN) does not exist in our database. If you are sure it is correct, please open a ticket to request adding the equipment to the database, using the category \"Add equipment to Solaris\". After the IT team confirms and adds the equipment to the database, you will be able to open a ticket for the defect encountered.": "Numărul de serie (SN) nu există în baza noastră de date. Dacă sunteți sigur că este corect, vă rugăm să deschideți un tichet pentru solicitarea adăugării echipamentului în baza de date, folosind categoria „Adăugare echipament în Solaris”. După confirmarea și adăugarea echipamentului în baza de date de către echipa IT, veți putea deschide un tichet pentru defectul întâmpinat.",
    "User": "Utilizator",
}

PLURAL_TRANSLATIONS: dict[tuple[str, str], tuple[str, str]] = {
    ("Labour type", "Labour types"): ("Tip servisare", "Tipuri servisare"),
    ("Position", "Positions"): ("Poziție", "Poziții"),
    ("Warranty answer", "Warranty answers"): ("Răspuns garanție", "Răspunsuri garanție"),
    ("Resolution type", "Resolution types"): ("Tip de rezolvare", "Tipuri de rezolvare"),
    ("Replaced part", "Replaced parts"): ("Piesă înlocuită", "Piese înlocuite"),
    ("Service card", "Service cards"): ("Fișă service", "Fișe service"),
    ("day", "days"): ("zi", "zile"),
    ("hour", "hours"): ("oră", "ore"),
    ("minute", "minutes"): ("minut", "minute"),
}


def collect_strings() -> tuple[set[str], set[tuple[str, str]]]:
    strings: set[str] = set(TRANSLATIONS.keys())
    plurals: set[tuple[str, str]] = set(PLURAL_TRANSLATIONS.keys())
    for dirpath, _, files in os.walk(PLUGIN_DIR):
        if "locales" in dirpath:
            continue
        for f in files:
            if not f.endswith((".php", ".twig")):
                continue
            text = open(os.path.join(dirpath, f), encoding="utf-8", errors="replace").read()
            for m in re.finditer(
                r"__\(\s*'((?:\\'|[^'])*)'\s*,\s*'auchanequipment'\s*\)",
                text,
            ):
                strings.add(m.group(1).replace("\\'", "'"))
            for m in re.finditer(
                r"_n\(\s*'((?:\\'|[^'])*)'\s*,\s*'((?:\\'|[^'])*)'[^)]*'auchanequipment'",
                text,
            ):
                plurals.add(
                    (
                        m.group(1).replace("\\'", "'"),
                        m.group(2).replace("\\'", "'"),
                    )
                )
    return strings, plurals


def php_export(value: str) -> str:
    return "'" + value.replace("\\", "\\\\").replace("'", "\\'") + "'"


def build_po(strings: set[str], plurals: set[tuple[str, str]]) -> polib.POFile:
    now = datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M+0000")
    po = polib.POFile()
    po.metadata = {
        "Project-Id-Version": "auchanequipment",
        "POT-Creation-Date": now,
        "PO-Revision-Date": now,
        "Language": "ro_RO",
        "MIME-Version": "1.0",
        "Content-Type": "text/plain; charset=UTF-8",
        "Content-Transfer-Encoding": "8bit",
        "Plural-Forms": "nplurals=3; plural=(n==1?0:(((n%100>19)||((n%100==0)&&(n!=0)))?2:1));",
    }

    plural_singulars = {singular for singular, _ in plurals}
    missing: list[str] = []

    for msgid in sorted(strings):
        if msgid in plural_singulars:
            continue
        msgstr = TRANSLATIONS.get(msgid)
        if msgstr is None:
            missing.append(msgid)
            msgstr = msgid
        po.append(polib.POEntry(msgid=msgid, msgstr=msgstr))

    for singular, plural in sorted(plurals):
        s, p = PLURAL_TRANSLATIONS.get((singular, plural), (singular, plural))
        entry = polib.POEntry(msgid=singular, msgid_plural=plural)
        entry.msgstr_plural = {0: s, 1: p, 2: p}
        po.append(entry)

    if missing:
        print("WARNING: missing Romanian translations for:", ", ".join(missing))

    return po


def write_php(strings: set[str], plurals: set[tuple[str, str]], php_path: str) -> None:
    plural_singulars = {singular for singular, _ in plurals}
    lines = ["<?php", "", "return ["]

    for msgid in sorted(strings):
        if msgid in plural_singulars:
            continue
        msgstr = TRANSLATIONS.get(msgid, msgid)
        lines.append(f"    {php_export(msgid)} => {php_export(msgstr)},")

    for singular, plural in sorted(plurals):
        s, p = PLURAL_TRANSLATIONS.get((singular, plural), (singular, plural))
        lines.append(f"    {php_export(singular)} => [")
        lines.append(f"        0 => {php_export(s)},")
        lines.append(f"        1 => {php_export(p)},")
        lines.append(f"        2 => {php_export(p)},")
        lines.append("    ],")

    lines.append("];")
    lines.append("")
    with open(php_path, "w", encoding="utf-8", newline="\n") as fh:
        fh.write("\n".join(lines))


def main() -> None:
    os.makedirs(LOCALES_DIR, exist_ok=True)
    strings, plurals = collect_strings()
    po = build_po(strings, plurals)

    po_path = os.path.join(LOCALES_DIR, "ro_RO.po")
    mo_path = os.path.join(LOCALES_DIR, "ro_RO.mo")
    php_path = os.path.join(LOCALES_DIR, "ro_RO.php")

    po.save(po_path)
    po.save_as_mofile(mo_path)
    write_php(strings, plurals, php_path)

    dupes = [e.msgid for e in po if not e.msgid_plural]
    plural_dupes = [e.msgid for e in po if e.msgid_plural]
    overlap = set(dupes) & set(plural_dupes)
    if overlap:
        raise SystemExit(f"Duplicate gettext msgids remain: {sorted(overlap)}")

    print(f"Wrote {po_path}, {mo_path}, {php_path} ({len(po)} entries)")


if __name__ == "__main__":
    main()
