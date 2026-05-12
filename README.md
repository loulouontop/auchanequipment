# Auchan Equipment Management (GLPI 11 plugin)

Status: **Week 1 — empty installable skeleton**. No features yet. The only goal
of this drop is to confirm the plugin installs, enables, disables and
uninstalls cleanly on Auchan's environment.

## Requirements

- GLPI **11.0.2** or later (tested up to 11.9.x)
- PHP **8.1+**

## Install (UAT)

1. Copy this folder into `<glpi>/plugins/auchanequipment/`.
2. Open *Setup → Plugins*.
3. Click **Install** on the row "Auchan Equipment Management".
4. Click **Enable** on the same row.

## What you should see (Week 1)

- The plugin appears in *Setup → Plugins*.
- After install + enable, no error in *Setup → General → System*.
- No new menu entry yet (this is expected — features start in Week 2).

## Uninstall

In *Setup → Plugins* click **Disable** then **Uninstall**.

## Versioning

| Version | Date       | Scope                                                      |
|---------|------------|------------------------------------------------------------|
| 0.1.0   | Week 1     | Empty installable skeleton (no features)                   |
| 0.2.0   | Week 2     | FAR import + equipment master + manual maintenance         |
| 0.3.0   | Week 3     | Monitored categories + SN validation + registration request|
| 0.4.0   | Week 4     | Closure costs + manager email notifications                |
| 0.5.0   | Week 5     | Service card + threshold + PDF                             |
| 1.0.0   | Week 6     | Stabilisation + handover                                   |
