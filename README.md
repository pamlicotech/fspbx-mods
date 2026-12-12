# FSPBX Mods

Community-developed modifications, integrations,
provisioning templates and utilities for FSPBX.

Developed and maintained by Pamlico Tech Solutions.

## Available Modifications

| Modification | Description | Status |
|---|---|---|
| 14IP Messaging | Native SMS and MMS integration | Beta |
| ClearlyIP Provisioning | ClearlyIP telephone provisioning templates | In Development |
| Wallpaper & Firmware Managers | Phone wallpaper management, firmware catalog, and supported device updates | Available |

## Installation

Each modification is maintained independently and will
include its own installation instructions, compatibility
requirements and rollback procedures.

To install or upgrade Wallpaper Manager and Firmware Manager together, run
`sudo bash install.sh` and choose **8) Wallpaper & Firmware Managers**, then
**1) Install / Upgrade Wallpaper & Firmware Managers**. Choose **2) Dry Run /
Validate Installation** to check the target first. The installer defaults to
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

