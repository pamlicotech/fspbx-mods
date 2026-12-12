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

## Installation

Each modification is maintained independently and will
include its own installation instructions, compatibility
requirements and rollback procedures.

Run `sudo bash install.sh` and choose **8) Wallpaper Manager** or
**9) Firmware Manager**. Each submenu offers **1) Install / Upgrade** and
**2) Dry Run / Validate Installation**. The installer defaults to
`/var/www/fspbx`. Set `FSPBX_DIR` to use a different checkout.

After installation, open **Advanced > Firmware Manager** in FS PBX.
See the [Firmware Manager guide](integrations/wallpaper-manager/FIRMWARE.md)
for supported provisioning and upload configuration.

## Support

Pamlico Tech Solutions
https://pamlicotech.com

## Disclaimer

This is an independently maintained community project.
It is not officially affiliated with FSPBX or 14IP.

