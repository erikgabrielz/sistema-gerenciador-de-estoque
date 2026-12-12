import base64
from io import BytesIO
import json
import os
import queue
import tempfile
import unittest
from types import SimpleNamespace
from unittest.mock import patch
import zipfile
from PIL import Image

from android_cleaner import (
    AndroidCleaner,
    HIDDEN_PROCESS_FLAGS,
    app_label_cache_key,
    assess_adware_risk,
    clean_named_packages,
    license_request,
    license_url,
    parse_battery_stats,
    parse_aapt_label,
    parse_aapt_icon_paths,
    parse_aapt_permissions,
    parse_devices,
    parse_notification_counts,
    parse_package_apk_info,
    parse_package_apk_paths,
    parse_pm_path_output,
    parse_package_uids,
    parse_packages,
    parse_usage_stats,
    rank_packages,
    read_app_labels,
    read_aapt_icon,
    run_adb,
    run_aapt,
    uninstall_command,
)
from adware_rules import assess_app, guide_text
from desktop_auth import clear_session, load_session, save_session


class AndroidCleanerHelpersTest(unittest.TestCase):
    def test_parse_devices_keeps_serial_and_state(self):
        output = (
            "List of devices attached\n"
            "emulator-5554 device product:sdk_gphone64_x86_64\n"
            "R58N123 unauthorized usb:1-1\n"
        )
        self.assertEqual(
            parse_devices(output),
            [("emulator-5554", "device"), ("R58N123", "unauthorized")],
        )

    def test_parse_packages_ignores_invalid_lines_and_deduplicates(self):
        output = (
            "package:com.example.good\n"
            "package:com.example.good\n"
            "package:\n"
            "package:com.example.bad;pm uninstall\n"
            "failure [not available]\n"
        )
        self.assertEqual(parse_packages(output), ["com.example.good"])

    def test_clean_named_packages_matches_case_insensitive_display_names(self):
        packages = [
            "com.example.cleaner",
            "com.example.clean",
            "com.example.notes",
            "com.example.cleanbackup",
        ]
        labels = {
            "com.example.cleaner": "Phone CLEANER",
            "com.example.clean": "Clean storage",
            "com.example.notes": "Notes",
        }

        self.assertEqual(
            clean_named_packages(packages, labels),
            ["com.example.cleaner", "com.example.clean", "com.example.cleanbackup"],
        )

    def test_parse_aapt_permissions_reads_requested_permission_variants(self):
        output = (
            "package: name='com.example.app' versionCode='1'\n"
            "uses-permission: name='android.permission.SYSTEM_ALERT_WINDOW'\n"
            "uses-permission-sdk-23: name='android.permission.RECEIVE_BOOT_COMPLETED'\n"
            "uses-permission: name='android.permission.SYSTEM_ALERT_WINDOW'\n"
        )

        self.assertEqual(
            parse_aapt_permissions(output),
            [
                "android.permission.RECEIVE_BOOT_COMPLETED",
                "android.permission.SYSTEM_ALERT_WINDOW",
            ],
        )
        self.assertEqual(
            parse_aapt_permissions("package: name='com.example.app'\n"),
            [],
        )
        self.assertIsNone(
            parse_aapt_permissions("application-label:'partial output'\n")
        )

    def test_assess_adware_risk_reports_explainable_permission_signals(self):
        self.assertEqual(
            assess_adware_risk(None),
            ("Não analisado", []),
        )
        self.assertEqual(
            assess_adware_risk([]),
            ("Sem sinais (inconclusivo)", []),
        )
        self.assertEqual(
            assess_adware_risk(["android.permission.SYSTEM_ALERT_WINDOW"]),
            (
                "Sinal isolado — inconclusivo",
                [
                    "Pode exibir conteúdo sobre outros apps (permissão de sobreposição)."
                ],
            ),
        )
        combined, signals = assess_adware_risk(
            [
                "android.permission.SYSTEM_ALERT_WINDOW",
                "android.permission.RECEIVE_BOOT_COMPLETED",
            ],
            is_system=False,
        )
        self.assertEqual(combined, "Sinais combinados — revisar")
        self.assertEqual(len(signals), 2)
        system_risk, _system_signals = assess_adware_risk(
            [
                "android.permission.SYSTEM_ALERT_WINDOW",
                "android.permission.RECEIVE_BOOT_COMPLETED",
            ],
            is_system=True,
        )
        self.assertEqual(system_risk, "App do sistema — revisar com cautela")

    def test_parse_package_apk_paths_prefers_base_apk(self):
        output = (
            "package:/data/app/com.example.chat-1/split_config.en.apk=com.example.chat\n"
            "package:/data/app/com.example.chat-1/base.apk=com.example.chat versionCode=14 versionName=1.4\n"
            "package:/data/app/com.example.bad/not-an-apk=com.example.bad\n"
            "package:/data/app/com.example.bad/base.apk=com.example.bad;invalid\n"
        )
        self.assertEqual(
            parse_package_apk_paths(output),
            {
                "com.example.chat": "/data/app/com.example.chat-1/base.apk",
            },
        )
        self.assertEqual(
            parse_package_apk_info(output)[1],
            {"com.example.chat": "14"},
        )
        self.assertEqual(
            parse_pm_path_output(
                "package:/data/app/com.example.app/split_config.en.apk\n"
                "package:/data/app/com.example.app/base.apk\n"
            ),
            "/data/app/com.example.app/base.apk",
        )
        self.assertIsNone(parse_pm_path_output("Failure [package not found]\n"))

    def test_parse_aapt_label_prefers_locale_and_falls_back_to_language(self):
        output = (
            "application-label:'Default name'\n"
            "application-label-pt:'Nome do app'\n"
            "application-label-en:'App name'\n"
        )
        self.assertEqual(parse_aapt_label(output, "pt-BR"), "Nome do app")
        self.assertEqual(parse_aapt_label(output, "en-US"), "App name")
        self.assertIsNone(parse_aapt_label("package:com.example.app"))

    def test_aapt_icon_paths_prefer_largest_raster_variant(self):
        output = (
            "application-icon-160:'res/mipmap-mdpi/icon.png'\n"
            "application-icon-320:'res/mipmap-xhdpi/icon.jpg'\n"
            "application-icon-480:'res/mipmap-xxhdpi/icon.webp'\n"
            "application-icon-640:'res/mipmap-anydpi/icon.xml'\n"
        )
        self.assertEqual(
            parse_aapt_icon_paths(output),
            [
                "res/mipmap-xxhdpi/icon.webp",
                "res/mipmap-xhdpi/icon.jpg",
                "res/mipmap-mdpi/icon.png",
            ],
        )

    def test_read_aapt_icon_extracts_png_from_apk(self):
        image_160 = b"\x89PNG\r\n\x1a\nmdpi"
        image_480 = b"\x89PNG\r\n\x1a\nxxhdpi"
        with tempfile.TemporaryDirectory() as folder:
            apk_path = os.path.join(folder, "app.apk")
            with zipfile.ZipFile(apk_path, "w") as apk:
                apk.writestr("res/mipmap-mdpi/icon.png", image_160)
                apk.writestr("res/mipmap-xxhdpi/icon.png", image_480)
            output = (
                "application-icon-160:'res/mipmap-mdpi/icon.png'\n"
                "application-icon-480:'res/mipmap-xxhdpi/icon.png'\n"
            )
            self.assertEqual(
                read_aapt_icon(apk_path, output),
                base64.b64encode(image_480).decode("ascii"),
            )

    def test_read_aapt_icon_converts_webp_to_png(self):
        webp_buffer = BytesIO()
        Image.new("RGBA", (2, 2), (255, 0, 0, 255)).save(webp_buffer, format="WEBP")
        with tempfile.TemporaryDirectory() as folder:
            apk_path = os.path.join(folder, "app.apk")
            with zipfile.ZipFile(apk_path, "w") as apk:
                apk.writestr("res/icon.webp", webp_buffer.getvalue())

            icon_data = read_aapt_icon(
                apk_path,
                "application-icon-320:'res/icon.webp'",
            )

        png_data = base64.b64decode(icon_data)
        self.assertTrue(png_data.startswith(b"\x89PNG\r\n\x1a\n"))
        with Image.open(BytesIO(png_data)) as image:
            self.assertEqual(image.format, "PNG")
            self.assertEqual(image.size, (2, 2))

    def test_read_aapt_icon_converts_jpeg_to_png(self):
        jpeg_buffer = BytesIO()
        Image.new("RGB", (2, 2), (40, 100, 220)).save(jpeg_buffer, format="JPEG")
        with tempfile.TemporaryDirectory() as folder:
            apk_path = os.path.join(folder, "app.apk")
            with zipfile.ZipFile(apk_path, "w") as apk:
                apk.writestr("res/icon.jpg", jpeg_buffer.getvalue())

            icon_data = read_aapt_icon(
                apk_path,
                "application-icon-320:'res/icon.jpg'",
            )

        png_data = base64.b64decode(icon_data)
        with Image.open(BytesIO(png_data)) as image:
            self.assertEqual(image.format, "PNG")
            self.assertEqual(image.size, (2, 2))

    def test_adb_and_aapt_subprocesses_do_not_create_console_windows(self):
        with tempfile.TemporaryDirectory() as folder:
            executable_path = os.path.join(folder, "tool.exe")
            with open(executable_path, "wb") as executable:
                executable.write(b"test")
            result = SimpleNamespace(returncode=0, stdout="", stderr="")
            with patch("android_cleaner.subprocess.run", return_value=result) as process_run:
                run_adb(executable_path, ["devices"])
                self.assertEqual(
                    process_run.call_args.kwargs["creationflags"],
                    HIDDEN_PROCESS_FLAGS,
                )
                process_run.return_value = SimpleNamespace(
                    returncode=0,
                    stdout="application-label:'Example app'\n",
                    stderr="",
                )
                run_aapt(executable_path, "app.apk")
                self.assertEqual(
                    process_run.call_args.kwargs["creationflags"],
                    HIDDEN_PROCESS_FLAGS,
                )

    def test_read_app_labels_removes_temporary_apk_after_reading(self):
        with tempfile.TemporaryDirectory() as folder:
            aapt_path = os.path.join(folder, "aapt.exe")
            with open(aapt_path, "wb") as executable:
                executable.write(b"test")
            pulled_paths = []
            progress = []

            def fake_pull(_adb_path, args, timeout):
                apk_path = args[-1]
                with open(apk_path, "wb") as apk_file:
                    apk_file.write(b"test apk")
                pulled_paths.append(apk_path)
                return SimpleNamespace(returncode=0, stdout="", stderr="")

            def fake_aapt(_aapt_path, apk_path):
                self.assertTrue(os.path.isfile(apk_path))
                return (
                    "package: name='com.example.app' versionCode='14'\n"
                    "application-label:'Example app'\n"
                    "uses-permission: name='android.permission.SYSTEM_ALERT_WINDOW'"
                )

            with patch("android_cleaner.run_adb", side_effect=fake_pull), patch(
                "android_cleaner.run_aapt", side_effect=fake_aapt
            ):
                permissions = {}
                labels, missing, warnings = read_app_labels(
                    "adb.exe",
                    "device-1",
                    aapt_path,
                    {"com.example.app": "/data/app/com.example.app/base.apk"},
                    ["com.example.app"],
                    "",
                    cache_path=os.path.join(folder, "labels.json"),
                    progress_callback=lambda *args: progress.append(args),
                    permissions_callback=lambda package, values: permissions.update(
                        {package: values}
                    ),
                )

        self.assertEqual(labels, {"com.example.app": "Example app"})
        self.assertEqual(missing, [])
        self.assertEqual(len(warnings), 1)
        self.assertIn("sem ícone raster compatível", warnings[0])
        self.assertEqual(
            permissions,
            {
                "com.example.app": [
                    "android.permission.SYSTEM_ALERT_WINDOW"
                ]
            },
        )
        self.assertEqual(
            progress,
            [(1, 1, "com.example.app", "Example app", None)],
        )
        self.assertEqual(len(pulled_paths), 1)
        self.assertFalse(os.path.exists(pulled_paths[0]))

    def test_read_app_labels_caches_by_app_version(self):
        with tempfile.TemporaryDirectory() as folder:
            aapt_path = os.path.join(folder, "aapt.exe")
            cache_path = os.path.join(folder, "labels.json")
            with open(aapt_path, "wb") as executable:
                executable.write(b"test")
            pull_count = []
            aapt_count = []
            progress = []
            progress_callback = lambda *args: progress.append(args)
            icon_bytes = b"\x89PNG\r\n\x1a\ncached icon"

            def fake_pull(_adb_path, args, timeout):
                with zipfile.ZipFile(args[-1], "w") as apk_file:
                    apk_file.writestr("res/icon.png", icon_bytes)
                pull_count.append(args[-2])
                return SimpleNamespace(returncode=0, stdout="", stderr="")

            def fake_aapt(_aapt_path, _apk_path):
                aapt_count.append(True)
                return (
                    "package: name='com.example.app' versionCode='14'\n"
                    "application-label:'Example app'\n"
                    "application-icon-320:'res/icon.png'\n"
                    "uses-permission: name='android.permission.RECEIVE_BOOT_COMPLETED'\n"
                )

            with patch("android_cleaner.run_adb", side_effect=fake_pull), patch(
                "android_cleaner.run_aapt", side_effect=fake_aapt
            ):
                first = read_app_labels(
                    "adb.exe",
                    "device-1",
                    aapt_path,
                    {"com.example.app": "/data/app/com.example.app/base.apk"},
                    ["com.example.app"],
                    "en-US",
                    {"com.example.app": "14"},
                    cache_path,
                    progress_callback,
                )
                repeated = read_app_labels(
                    "adb.exe",
                    "device-1",
                    aapt_path,
                    {"com.example.app": "/data/app/com.example.app/base.apk"},
                    ["com.example.app"],
                    "en-US",
                    {"com.example.app": "14"},
                    cache_path,
                    progress_callback,
                )
                updated = read_app_labels(
                    "adb.exe",
                    "device-1",
                    aapt_path,
                    {"com.example.app": "/data/app/com.example.app/base.apk"},
                    ["com.example.app"],
                    "en-US",
                    {"com.example.app": "15"},
                    cache_path,
                    progress_callback,
                )

        self.assertEqual(first[0], {"com.example.app": "Example app"})
        self.assertEqual(repeated[0], first[0])
        self.assertEqual(updated[0], first[0])
        self.assertEqual(len(pull_count), 2)
        self.assertEqual(len(aapt_count), 2)
        expected_icon = base64.b64encode(icon_bytes).decode("ascii")
        self.assertEqual([item[4] for item in progress], [expected_icon] * 3)

    def test_read_app_labels_refreshes_icons_from_legacy_cache(self):
        with tempfile.TemporaryDirectory() as folder:
            aapt_path = os.path.join(folder, "aapt.exe")
            cache_path = os.path.join(folder, "labels.json")
            with open(aapt_path, "wb") as executable:
                executable.write(b"test")
            cache_key = app_label_cache_key(
                "device-1",
                "com.example.app",
                "/data/app/com.example.app/base.apk",
                "14",
                "en-US",
            )
            with open(cache_path, "w", encoding="utf-8") as cache_file:
                json.dump(
                    {
                        "version": 1,
                        "labels": {cache_key: "Example app"},
                        "icons": {cache_key: ""},
                    },
                    cache_file,
                )

            webp_buffer = BytesIO()
            Image.new("RGBA", (2, 2), (0, 128, 255, 255)).save(
                webp_buffer,
                format="WEBP",
            )
            progress = []

            def fake_pull(_adb_path, args, timeout):
                with zipfile.ZipFile(args[-1], "w") as apk_file:
                    apk_file.writestr("res/icon.webp", webp_buffer.getvalue())
                return SimpleNamespace(returncode=0, stdout="", stderr="")

            def fake_aapt(_aapt_path, _apk_path):
                return (
                    "package: name='com.example.app' versionCode='14'\n"
                    "application-label:'Example app'\n"
                    "application-icon-320:'res/icon.webp'\n"
                )

            with patch("android_cleaner.run_adb", side_effect=fake_pull), patch(
                "android_cleaner.run_aapt",
                side_effect=fake_aapt,
            ):
                labels, missing, warnings = read_app_labels(
                    "adb.exe",
                    "device-1",
                    aapt_path,
                    {"com.example.app": "/data/app/com.example.app/base.apk"},
                    ["com.example.app"],
                    "en-US",
                    {"com.example.app": "14"},
                    cache_path,
                    lambda *args: progress.append(args),
                )

        self.assertEqual(labels, {"com.example.app": "Example app"})
        self.assertEqual(missing, [])
        self.assertEqual(warnings, [])
        self.assertTrue(base64.b64decode(progress[0][4]).startswith(b"\x89PNG\r\n\x1a\n"))

    def test_scan_result_preserves_resolved_app_names(self):
        cleaner = AndroidCleaner.__new__(AndroidCleaner)
        cleaner.access_token = "token"
        cleaner.device = SimpleNamespace(get=lambda: "device-1")
        cleaner.devices = {"device-1": "device"}
        cleaner.adb_path = SimpleNamespace(get=lambda: "adb.exe")
        cleaner.server = SimpleNamespace(get=lambda: "https://platform.example.test")
        cleaner.device_id = "device-id"
        cleaner.aapt_path = "aapt.exe"
        cleaner.busy = False
        cleaner.results = queue.Queue()
        cleaner._prepare_scan_ui = lambda: None
        result = {}
        cleaner._start_task = lambda _status, work, _callback: result.update(work())

        resolved_paths = {}

        def fake_read_app_labels(
            *args,
            progress_callback=None,
            permissions_callback=None,
            **_kwargs,
        ):
            resolved_paths.update(args[3])
            progress_callback(1, 1, "com.example.app", "Example app", None)
            return {"com.example.app": "Example app"}, [], []

        def fake_optional_adb(_adb_path, _serial, args, _label, timeout=45):
            if "--show-versioncode" in args:
                return "package:com.example.app\n", None
            if args == ["shell", "pm", "path", "com.example.app"]:
                return "package:/data/app/com.example.app/base.apk\n", None
            if args == ["shell", "getprop", "persist.sys.locale"]:
                return "en-US", None
            return None, "Not available"

        with patch("android_cleaner.require_module_access"), patch(
            "android_cleaner.run_adb",
            return_value=SimpleNamespace(
                returncode=0,
                stdout="package:com.example.app\n",
                stderr="",
            ),
        ), patch("android_cleaner.run_optional_adb", side_effect=fake_optional_adb), patch(
            "android_cleaner.read_app_labels",
            side_effect=fake_read_app_labels,
        ):
            cleaner.scan_packages()

        self.assertEqual(result["labels"], {"com.example.app": "Example app"})
        self.assertEqual(
            resolved_paths,
            {"com.example.app": "/data/app/com.example.app/base.apk"},
        )
        events = []
        while not cleaner.results.empty():
            events.append(cleaner.results.get_nowait())
        self.assertEqual(
            [event[0] for event in events],
            ["scan_started", "scan_progress", "scan_phase", "scan_phase"],
        )
        self.assertIn("assessments", result)
        self.assertEqual(result["assessments"]["com.example.app"]["level"], "baixo")

    def _loaded_cleaner(self, removed):
        cleaner = AndroidCleaner.__new__(AndroidCleaner)
        cleaner.app_labels = {}
        cleaner.app_icons = {}
        cleaner.filter_mode = "suspeitos"
        cleaner.app_count = SimpleNamespace(set=lambda _value: None)
        cleaner.status = SimpleNamespace(set=lambda _value: None)
        cleaner.safe_mode_banner = SimpleNamespace(grid=lambda: None, grid_remove=lambda: None)
        cleaner._update_filter_labels = lambda: None
        cleaner._render_app_list = lambda: None
        cleaner._show_app_details = lambda: None
        cleaner._finish_scan_progress = lambda: None
        cleaner._remove_packages = lambda packages, automatic=False: removed.append((packages, automatic))
        return cleaner

    def test_packages_loaded_sorts_by_risk_and_removes_untrusted_clean_apps(self):
        removed = []
        cleaner = self._loaded_cleaner(removed)
        packages = ["com.whatsapp", "com.junk.cleaner", "com.example.notes"]
        scan_result = {
            "packages": packages,
            "labels": {"com.whatsapp": "WhatsApp", "com.junk.cleaner": "Super Cleaner", "com.example.notes": "Notas"},
            "metrics": {package: {"usage": None, "notifications": None, "battery": None} for package in packages},
            "available": [],
            "warnings": [],
            "assessments": {
                "com.whatsapp": assess_app({"package": "com.whatsapp", "installer": "com.android.vending"}),
                "com.junk.cleaner": assess_app({
                    "package": "com.junk.cleaner", "label": "Super Cleaner",
                    "installer": "com.google.android.packageinstaller", "has_launcher": False, "overlay_granted": True,
                }),
                "com.example.notes": assess_app({"package": "com.example.notes", "installer": "com.android.vending"}),
            },
        }
        cleaner._packages_loaded(scan_result, None)
        self.assertEqual(cleaner.all_packages[0], "com.junk.cleaner")
        self.assertEqual(cleaner.all_packages[-1], "com.whatsapp")
        self.assertEqual(removed, [(["com.junk.cleaner"], True)])
        self.assertEqual(cleaner.filter_mode, "suspeitos")

    def test_packages_loaded_never_auto_removes_trusted_or_factory_apps(self):
        removed = []
        cleaner = self._loaded_cleaner(removed)
        packages = ["com.samsung.android.cleaner", "com.example.notes"]
        scan_result = {
            "packages": packages,
            "labels": {"com.samsung.android.cleaner": "Device Clean", "com.example.notes": "Notas"},
            "metrics": {package: {"usage": None, "notifications": None, "battery": None} for package in packages},
            "available": [],
            "warnings": [],
            "assessments": {
                "com.samsung.android.cleaner": assess_app({"package": "com.samsung.android.cleaner", "label": "Device Clean"}),
                "com.example.notes": assess_app({"package": "com.example.notes", "installer": "com.android.vending"}),
            },
        }
        cleaner._packages_loaded(scan_result, None)
        self.assertEqual(removed, [])
        self.assertEqual(cleaner.filter_mode, "suspeitos")

    def test_automatic_removal_notice_lists_display_names(self):
        status = {}
        cleaner = AndroidCleaner.__new__(AndroidCleaner)
        cleaner.root = None
        cleaner.app_labels = {"com.example.cleaner": "Example Cleaner"}
        cleaner.status = SimpleNamespace(set=lambda value: status.update({"value": value}))
        cleaner.app_list = SimpleNamespace(
            delete=lambda *_items: None,
            get_children=lambda: (),
        )
        cleaner.app_count = SimpleNamespace(set=lambda _value: None)

        with patch("android_cleaner.messagebox.showinfo") as showinfo:
            cleaner._removal_finished(
                (
                    [("com.example.cleaner", True, "Success")],
                    "",
                    True,
                ),
                None,
            )

        self.assertIn("Example Cleaner (com.example.cleaner)", status["value"])
        self.assertIn("Example Cleaner (com.example.cleaner)", showinfo.call_args.args[1])

    def test_run_aapt_accepts_label_from_partial_output(self):
        with tempfile.TemporaryDirectory() as folder:
            aapt_path = os.path.join(folder, "aapt.exe")
            with open(aapt_path, "wb") as executable:
                executable.write(b"test")
            partial_output = "application-label:'System app'\n"
            with patch(
                "android_cleaner.subprocess.run",
                return_value=SimpleNamespace(
                    returncode=1,
                    stdout=partial_output,
                    stderr="AndroidManifest.xml: error resolving icon",
                ),
            ):
                self.assertEqual(run_aapt(aapt_path, "app.apk"), partial_output)

            with patch(
                "android_cleaner.subprocess.run",
                return_value=SimpleNamespace(
                    returncode=1,
                    stdout="",
                    stderr="Unable to parse APK",
                ),
            ):
                with self.assertRaisesRegex(RuntimeError, "Unable to parse APK"):
                    run_aapt(aapt_path, "app.apk")

    def test_parse_usage_notifications_and_battery_metrics(self):
        packages = ["com.example.chat", "com.example.maps"]
        uid_output = (
            "package:com.example.chat uid:10123\n"
            "package:com.example.maps uid:10124\n"
        )
        usage_output = (
            "In-memory daily stats\n"
            "  timeRange=\"last 24h\"\n"
            "  Package com.example.chat:\n"
            "    mTotalTimeInForeground=3600000\n"
            "  package=com.example.maps totalTimeInForeground=900000 lastTimeUsed=1000\n"
        )
        notification_output = (
            "Notification Manager state:\n"
            "  Notification List:\n"
            "    NotificationRecord(0x1 pkg=com.example.chat user=UserHandle{0})\n"
            "    NotificationRecord(0x2 pkg=com.example.chat user=UserHandle{0})\n"
        )
        battery_output = (
            "Estimated power use (mAh):\n"
            "  Uid u0a123: 6.5 ( cpu=6.5 )\n"
            "  Uid 10124: 2.0 ( cpu=2.0 )\n"
            "  Screen: 1.0\n"
        )

        package_uids = parse_package_uids(uid_output)
        self.assertEqual(package_uids, {"com.example.chat": 10123, "com.example.maps": 10124})
        self.assertEqual(
            parse_usage_stats(usage_output, packages),
            {"com.example.chat": 3600000, "com.example.maps": 900000},
        )
        self.assertEqual(
            parse_notification_counts(notification_output, packages),
            {"com.example.chat": 2},
        )
        self.assertIsNone(
            parse_notification_counts(
                "Historical notifications:\n"
                "  NotificationRecord(0x3 pkg=com.example.maps)\n",
                packages,
            )
        )
        self.assertEqual(
            parse_battery_stats(battery_output, package_uids),
            {"com.example.chat": 6.5, "com.example.maps": 2.0},
        )
        self.assertIsNone(parse_battery_stats("Battery data unavailable.", package_uids))

    def test_combined_ranking_gives_equal_weight_to_available_metrics(self):
        packages = ["used", "notify", "drain", "steady"]
        metrics = {
            "used": {"usage": 300, "notifications": 0, "battery": 0.0},
            "notify": {"usage": 0, "notifications": 10, "battery": 0.0},
            "drain": {"usage": 0, "notifications": 0, "battery": 20.0},
            "steady": {"usage": 200, "notifications": 5, "battery": 10.0},
        }
        self.assertEqual(
            rank_packages(packages, metrics, ["usage", "notifications", "battery"]),
            ["steady", "drain", "notify", "used"],
        )

    def test_license_api_requires_https_for_remote_hosts(self):
        self.assertEqual(
            license_url("https://platform.example.test/app", "login"),
            "https://platform.example.test/app/desktop/login",
        )
        self.assertEqual(
            license_url("http://localhost:8080", "status"),
            "http://localhost:8080/desktop/status",
        )
        with self.assertRaises(ValueError):
            license_url("http://platform.example.test", "login")
        with self.assertRaises(ValueError):
            license_url("https://user:password@platform.example.test", "login")

    def test_license_request_sends_standard_and_apache_fallback_tokens(self):
        class Response:
            def __enter__(self):
                return self

            def __exit__(self, _type, _value, _traceback):
                return False

            def read(self):
                return b'{"active":true}'

        with patch("android_cleaner.urllib.request.urlopen", return_value=Response()) as urlopen:
            result = license_request(
                "https://platform.example.test",
                "status",
                token="a" * 64,
                device_id="b" * 64,
            )

        request = urlopen.call_args.args[0]
        self.assertEqual(request.get_header("Authorization"), "Bearer " + "a" * 64)
        self.assertEqual(request.get_header("X-desktop-token"), "a" * 64)
        self.assertEqual(request.get_header("X-desktop-device"), "b" * 64)
        self.assertTrue(result["active"])

    def test_uninstall_command_uses_validated_package_as_argument(self):
        self.assertEqual(
            uninstall_command("adb.exe", "R58N123", "com.example.app"),
            ["adb.exe", "-s", "R58N123", "uninstall", "com.example.app"],
        )
        with self.assertRaises(ValueError):
            uninstall_command("adb.exe", "R58N123", "com.example.app;reboot")

    def test_recovery_guide_explains_safe_mode_and_samsung_auto_blocker(self):
        text = guide_text("Samsung")
        self.assertIn("Modo de segurança", text)
        self.assertIn("Depuração USB não pode ser ativada remotamente", text)
        self.assertIn("Bloqueador automático", text)
        self.assertIn("Depuração USB", guide_text("Marca desconhecida"))

    def test_saved_session_round_trip_and_clear(self):
        session = {
            "server": "https://platform.example.test",
            "login": "customer",
            "token": "a" * 64,
            "device_id": "b" * 64,
        }
        with tempfile.TemporaryDirectory() as folder:
            path = os.path.join(folder, "session.dat")

            def fake_dpapi(data, protect):
                return b"enc:" + data if protect else data[4:]

            with patch("desktop_auth._session_path", return_value=path), patch(
                "desktop_auth._dpapi", side_effect=fake_dpapi
            ):
                save_session(session)
                self.assertEqual(load_session(), session)
                clear_session()
                self.assertIsNone(load_session())


if __name__ == "__main__":
    unittest.main()


class ServerAddressTests(unittest.TestCase):
    def test_default_and_overrides(self):
        import android_cleaner
        self.assertEqual(android_cleaner.valid_server("https://manutencaopro.unaux.com/"), "https://manutencaopro.unaux.com")
        self.assertEqual(android_cleaner.valid_server("http://evil.com"), "")
        self.assertEqual(android_cleaner.valid_server("http://localhost"), "http://localhost")
        with tempfile.TemporaryDirectory() as folder:
            with patch.object(android_cleaner, "program_folder", return_value=folder), patch.dict(os.environ, {}, clear=False):
                os.environ.pop("MANUTENCAOPRO_SERVIDOR", None)
                self.assertEqual(android_cleaner.resolve_server(), android_cleaner.PLATFORM_URL)
                with open(os.path.join(folder, "servidor.txt"), "w", encoding="utf-8") as f:
                    f.write("# endereço da plataforma\nhttps://novo.exemplo.com\n")
                self.assertEqual(android_cleaner.resolve_server(), "https://novo.exemplo.com")
                os.environ["MANUTENCAOPRO_SERVIDOR"] = "http://localhost"
                self.assertEqual(android_cleaner.resolve_server(), "http://localhost")
                os.environ.pop("MANUTENCAOPRO_SERVIDOR", None)
