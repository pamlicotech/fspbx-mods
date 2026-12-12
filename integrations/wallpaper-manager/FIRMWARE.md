# Firmware Manager

Choose **9) Firmware Manager** in the master installer, then **1) Install / Upgrade Firmware Manager**. Open **Advanced > Firmware Manager** in FS PBX. The device list follows the selected FS PBX domain. It displays the model and last firmware version reported during provisioning. The catalog links to the manufacturers' release resources.

Upload a custom file with its exact compatible models, version, and optional source link. Custom releases belong to the active domain. System releases are available to every domain. Multiple models can share a release, and identical file contents share one SHA-256-addressed artifact. Files are stored on Laravel's local disk. Phones download them over HTTPS using the public link in the catalog.

For supported Yealink T-series phones, choose a target version in the device row. **Save target** stages it for the next provisioning request, or choose **Request update** to save it and queue a provisioning request for the device's matching registration. Refresh after the phone provisions to see the version it reports. Selecting **No target** and saving clears the assignment. Assignments apply to individual devices in the active domain. Verify the vendor's model, hardware revision, and upgrade-path guidance before assigning firmware.

Use the MAC address checkboxes or **Select all** to manage multiple devices. Choose a target release to see how many selected devices support it. **Configure only** saves the target for the next provisioning request. **Update now** also queues provisioning for matched registrations. **Reboot now** queues a reboot independently of the target release. The results report queued requests and skipped devices.

The catalog accepts uploads for installed vendors. Provisioning assignment currently supports Yealink T-series templates using the existing firmware URL field. Other vendors require their own provisioning adapters. The catalog does not automatically track or activate upstream releases.

The upload endpoint is `POST /firmware-manager/upload`. To support large ROM files, set the reverse proxy request limit and PHP `post_max_size` above the desired file size and set PHP `upload_max_filesize` to the file limit. The application accepts files up to 512 MiB. On fspbx1, the Nginx configuration scopes the higher limit to this endpoint.
