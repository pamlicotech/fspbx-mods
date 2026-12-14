# FSPBX Mods

Community-developed modifications, integrations,
provisioning templates and utilities for FSPBX.

Developed and maintained by Pamlico Tech Solutions.

## Available Modifications

| Modification | Description | Status |
|---|---|---|
| 14IP Messaging | Native SMS and MMS integration | Beta |
| ClearlyIP Provisioning | ClearlyIP telephone provisioning templates | In Development |
| Wallpaper Manager | Phone wallpaper management | Available |
| Firmware Manager | Firmware catalog and supported device updates | Available |
| Mobile App Self-Service | Telephone menu for mobile app account management | Available |

## Installation

Install stock FS PBX **v2.3.7** first and complete its migrations. The mod
installer checks the exact release commit. Run these commands on the new server
from a directory outside the FS PBX checkout. The web mods require Node.js 20
or later and npm to build the frontend. Wallpaper Manager also requires PHP GD.

```bash
git clone git@github.com:pamlicotech/fspbx-mods.git
cd fspbx-mods
sudo bash install.sh
```

- **1) 14IP SMS & MMS Integration** adds the carrier to Message Settings. Set
  up the carrier credentials and webhook for the receiving account.
- **2) ClearlyIP Phone Provisioning** installs and seeds the bundled template.
- **8) Wallpaper Manager** and **9) Firmware Manager** install independently.
  Find each installed manager under **Advanced**.
- **3) Install All Web Mods** installs those four mods with one frontend build.
- **7) Mobile App Self-Service** has its own preflight, feature code selection,
  backend service setup, and configuration.

The web-mod submenus provide **Dry Run / Validate Installation** for a source
and dependency preflight. The installer uses the upstream npm lockfile and
publishes the compiled UI through FS PBX's asset publisher. It defaults to
`/var/www/fspbx`. Pass `FSPBX_DIR` explicitly if the PBX is installed elsewhere.

The packages contain application code and the default wallpaper. Upload
firmware files in your new server's Firmware Manager or restore the catalog and
artifacts from your backup. See the
[Firmware Manager guide](integrations/wallpaper-manager/FIRMWARE.md) and the
[Mobile App Self-Service guide](integrations/mobile-app-self-service/README.md).

## Support

Pamlico Tech Solutions
https://pamlicotech.com

## Disclaimer

This is an independently maintained community project.
It is not officially affiliated with FSPBX or 14IP.

