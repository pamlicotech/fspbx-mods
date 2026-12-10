#!/usr/bin/env python3

from pathlib import Path

root = Path(__file__).resolve().parent.parent

relative = Path(
    "resources/js/Pages/components/forms/"
    "UpdateDeviceForm.vue"
)

source = Path("/var/www/fspbx") / relative
target = root / relative

content = source.read_text()

if "FSPBX_WALLPAPER_DEVICE_TAB" in content:
    raise SystemExit("Live device form already modified.")

def insert_before(content, anchor, block):
    if content.count(anchor) != 1:
        raise SystemExit(
            f"Expected one anchor: {anchor}"
        )

    return content.replace(
        anchor, block + anchor, 1
    )

tab_anchor = '<FormTab name="advanced"'

tab = """<!-- FSPBX_WALLPAPER_DEVICE_TAB -->
                                                <FormTab name="wallpaper"
                                                    :label="$t('Wallpaper')"
                                                    :elements="['wallpaper_panel']"
                                                    :conditions="[() => options?.permissions?.is_superadmin && !!options?.item?.device_uuid]" />
                                                """

content = insert_before(
    content,
    tab_anchor,
    tab
)

element_anchor = '<StaticElement name="h4"'

element = """<StaticElement name="wallpaper_panel">
                                                    <DeviceWallpaper
                                                        v-if="options?.permissions?.is_superadmin && options?.item?.device_uuid"
                                                        :key="options.item.device_uuid"
                                                        :device-uuid="options.item.device_uuid" />
                                                </StaticElement>

                                                """

content = insert_before(
    content,
    element_anchor,
    element
)

script_anchor = "<script setup>"

if content.count(script_anchor) != 1:
    raise SystemExit(
        "Unexpected Vue script structure."
    )

content = content.replace(
    script_anchor,
    script_anchor +
    "\nimport DeviceWallpaper from '../DeviceWallpaper.vue'\n",
    1
)

target.parent.mkdir(
    parents=True,
    exist_ok=True
)

target.write_text(content)

print("DEVICE WALLPAPER TAB: PREPARED")
print("Development file:", target)
print("Production form unchanged.")
