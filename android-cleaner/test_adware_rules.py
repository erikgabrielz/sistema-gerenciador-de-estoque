import io
import os
import tempfile
import unittest
import zipfile
from datetime import datetime

from PIL import Image

from adware_rules import (
    assess_app,
    factory_install_time,
    friendly_name,
    parse_component_packages,
    parse_device_list,
    parse_install_info,
    parse_installers,
    parse_package_lines,
    sort_assessed,
)
from android_cleaner import find_launcher_icon

NOW = datetime(2026, 12, 11, 10, 0, 0)


class AssessAppTest(unittest.TestCase):
    def test_common_apps_from_play_store_are_trusted_even_with_overlay_and_notifications(self):
        for package in ("com.whatsapp", "com.facebook.katana", "com.instagram.android"):
            result = assess_app({
                "package": package,
                "installer": "com.android.vending",
                "permissions": ["android.permission.SYSTEM_ALERT_WINDOW", "android.permission.RECEIVE_BOOT_COMPLETED"],
                "overlay_granted": True,
                "notifications_high": True,
            }, now=NOW)
            self.assertEqual(result["level"], "confiavel", package)

    def test_factory_apps_are_not_flagged(self):
        oem = assess_app({"package": "com.samsung.android.app.notes", "installer": None}, now=NOW)
        self.assertEqual(oem["level"], "fabrica")
        preloaded = assess_app({"package": "com.example.preload", "installer": None, "preinstalled": True,
                                "permissions": ["android.permission.SYSTEM_ALERT_WINDOW"]}, now=NOW)
        self.assertEqual(preloaded["level"], "fabrica")

    def test_hidden_sideloaded_cleaner_with_overlay_is_high_risk_with_reasons(self):
        result = assess_app({
            "package": "com.fast.phonecleaner",
            "label": "Phone Cleaner Pro",
            "installer": "com.google.android.packageinstaller",
            "has_launcher": False,
            "overlay_granted": True,
            "permissions": ["android.permission.RECEIVE_BOOT_COMPLETED"],
            "first_install": datetime(2026, 12, 5),
        }, now=NOW)
        self.assertEqual(result["level"], "alto")
        for reason in ("fora da loja", "sem ícone", "anúncios sobre apps", "nome genérico", "instalado há 6 dia(s)"):
            self.assertIn(reason, result["reasons"])
        self.assertEqual(result["origin"], "APK (fora da loja)")

    def test_known_app_installed_outside_store_is_suspicious(self):
        result = assess_app({"package": "com.whatsapp", "installer": "com.android.chrome"}, now=NOW)
        self.assertEqual(result["level"], "suspeito")
        self.assertIn("versão modificada", result["details"][0])

    def test_regular_play_store_app_without_signals_is_low_risk(self):
        result = assess_app({"package": "com.example.notes", "label": "Notas", "installer": "com.android.vending",
                             "has_launcher": True, "overlay_granted": False}, now=NOW)
        self.assertEqual(result["level"], "baixo")
        self.assertEqual(result["reasons"], [])

    def test_accessibility_and_device_admin_raise_risk_even_from_play(self):
        result = assess_app({"package": "com.unknown.tool", "installer": "com.android.vending",
                             "accessibility": True, "device_admin": True}, now=NOW)
        self.assertEqual(result["level"], "alto")

    def test_sort_puts_high_risk_first_and_trusted_last(self):
        assessments = {
            "com.whatsapp": assess_app({"package": "com.whatsapp", "installer": "com.android.vending"}, now=NOW),
            "com.bad.app": assess_app({"package": "com.bad.app", "installer": "com.android.packageinstaller",
                                       "has_launcher": False}, now=NOW),
            "com.example.notes": assess_app({"package": "com.example.notes", "installer": "com.android.vending"}, now=NOW),
        }
        order = sort_assessed(list(assessments), assessments, {})
        self.assertEqual(order, ["com.bad.app", "com.example.notes", "com.whatsapp"])


class ParsersTest(unittest.TestCase):
    def test_friendly_name_uses_known_names_and_readable_package(self):
        self.assertEqual(friendly_name("com.zhiliaoapp.musically"), "TikTok")
        self.assertEqual(friendly_name("com.example.superCleaner"), "Super Cleaner")
        self.assertEqual(friendly_name("br.com.loja.app"), "Loja")

    def test_parse_installers_handles_null(self):
        output = "package:com.a.b  installer=com.android.vending\npackage:com.c.d  installer=null\n"
        self.assertEqual(parse_installers(output), {"com.a.b": "com.android.vending", "com.c.d": ""})

    def test_parse_install_info_reads_checkin_and_full_formats(self):
        checkin = "vers,1\npkg,com.a.b,10,1733900000000,1733900000000,com.android.vending\n"
        info = parse_install_info(checkin)
        self.assertEqual(info["com.a.b"]["installer"], "com.android.vending")
        self.assertIsNotNone(info["com.a.b"]["first_install"])
        full = (
            "Packages:\n  Package [com.c.d] (abc):\n    userId=10234\n"
            "    firstInstallTime=2026-12-05 08:10:00\n    lastUpdateTime=2026-12-06 09:00:00\n"
            "    installerPackageName=com.google.android.packageinstaller\n"
        )
        info = parse_install_info(full)
        self.assertEqual(info["com.c.d"]["first_install"], datetime(2026, 12, 5, 8, 10))
        self.assertEqual(info["com.c.d"]["installer"], "com.google.android.packageinstaller")

    def test_factory_time_ignores_store_installs(self):
        info = {
            "com.pre.one": {"first_install": datetime(2025, 1, 2, 10)},
            "com.play.app": {"first_install": datetime(2024, 1, 1, 10)},
            "com.pre.two": {"first_install": datetime(2025, 1, 2, 11)},
        }
        self.assertEqual(factory_install_time(info, {"com.play.app": "com.android.vending"}), datetime(2025, 1, 2, 10))

    def test_component_and_line_parsers(self):
        self.assertEqual(parse_component_packages("com.a.b/com.a.b.Service:com.c.d/.S"), {"com.a.b", "com.c.d"})
        self.assertEqual(parse_component_packages("null"), set())
        self.assertEqual(parse_component_packages("  Admin: ComponentInfo{com.bad.app/com.bad.app.Admin}"), {"com.bad.app"})
        self.assertEqual(parse_package_lines("com.a.b\npackage:com.c.d\n"), {"com.a.b", "com.c.d"})

    def test_parse_device_list_reads_model_and_states(self):
        output = (
            "List of devices attached\n"
            "R58N123 device usb:1-1 product:a12nsxx model:SM_A125M device:a12 transport_id:1\n"
            "ZY22 unauthorized usb:1-2 transport_id:2\n"
            "abc no permissions (user in plugdev group); see [http://developer.android.com/tools/device.html]\n"
        )
        devices = parse_device_list(output)
        self.assertEqual(devices[0]["model"], "SM A125M")
        self.assertEqual(devices[1]["state"], "unauthorized")
        self.assertEqual(devices[2]["state"], "no permissions")


class LauncherIconTest(unittest.TestCase):
    def test_finds_raster_icon_when_manifest_points_to_adaptive_xml(self):
        with tempfile.TemporaryDirectory() as folder:
            apk = os.path.join(folder, "app.apk")
            image = io.BytesIO()
            Image.new("RGBA", (96, 96), "#ff0000").save(image, format="PNG")
            with zipfile.ZipFile(apk, "w") as archive:
                archive.writestr("res/mipmap-anydpi-v26/ic_launcher.xml", "<adaptive-icon/>")
                archive.writestr("res/mipmap-xxhdpi-v4/ic_launcher.png", image.getvalue())
            icon = find_launcher_icon(apk, "application: label='X' icon='res/mipmap-anydpi-v26/ic_launcher.xml'")
            self.assertTrue(icon)


if __name__ == "__main__":
    unittest.main()
