import base64
import io
import json
import os
import queue
import re
import shutil
import subprocess
import sys
import tempfile
import threading
import tkinter as tk
import urllib.error
import urllib.parse
import urllib.request
import zipfile
from concurrent.futures import ThreadPoolExecutor, as_completed
import customtkinter as ctk
from PIL import Image
from tkinter import filedialog, messagebox, ttk

from desktop_auth import (
    APP_DATA_NAME,
    clear_session,
    device_fingerprint,
    device_name,
    load_session,
    save_session,
)


PACKAGE_PATTERN = re.compile(r"[A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+)+")
SERIAL_PATTERN = re.compile(r"[A-Za-z0-9._:-]+")
HIDDEN_PROCESS_FLAGS = (
    getattr(subprocess, "CREATE_NO_WINDOW", 0)
    if os.name == "nt"
    else 0
)
APP_LABEL_CACHE_VERSION = 4
ADWARE_PERMISSION_SIGNALS = {
    "android.permission.SYSTEM_ALERT_WINDOW": (
        "Pode exibir conteúdo sobre outros apps (permissão de sobreposição)."
    ),
    "android.permission.REQUEST_INSTALL_PACKAGES": (
        "Pode solicitar a instalação de outros aplicativos."
    ),
    "android.permission.RECEIVE_BOOT_COMPLETED": (
        "Pode iniciar ações após o aparelho reiniciar."
    ),
}


def default_adb_path():
    bundle_dir = getattr(sys, "_MEIPASS", os.path.dirname(os.path.abspath(__file__)))
    bundled_adb = os.path.join(bundle_dir, "platform-tools", "adb.exe")
    if os.path.isfile(bundled_adb):
        return bundled_adb
    return shutil.which("adb") or ""


def default_aapt_path():
    bundle_dir = getattr(sys, "_MEIPASS", os.path.dirname(os.path.abspath(__file__)))
    bundled_aapt = os.path.join(bundle_dir, "tools", "aapt.exe")
    if os.path.isfile(bundled_aapt):
        return bundled_aapt
    discovered_aapt = shutil.which("aapt")
    if discovered_aapt:
        return discovered_aapt

    sdk_roots = [
        os.environ.get("ANDROID_SDK_ROOT", ""),
        os.environ.get("ANDROID_HOME", ""),
        os.path.join(os.environ.get("LOCALAPPDATA", ""), "Android", "Sdk"),
    ]
    for sdk_root in dict.fromkeys(root for root in sdk_roots if root):
        build_tools = os.path.join(sdk_root, "build-tools")
        if not os.path.isdir(build_tools):
            continue
        versions = [
            name
            for name in os.listdir(build_tools)
            if not re.search(r"(?:rc|preview|beta|alpha)", name, re.IGNORECASE)
        ]
        versions.sort(
            key=lambda name: tuple(int(part) for part in re.findall(r"\d+", name)),
            reverse=True,
        )
        for version in versions:
            candidate = os.path.join(build_tools, version, "aapt.exe")
            if os.path.isfile(candidate):
                return candidate
    return ""


def parse_devices(output):
    devices = []
    for line in output.splitlines()[1:]:
        fields = line.split()
        if len(fields) >= 2:
            devices.append((fields[0], fields[1]))
    return devices


def parse_packages(output):
    packages = set()
    for line in output.splitlines():
        value = line.strip()
        if not value.startswith("package:"):
            continue
        parts = value[len("package:"):].split()
        if not parts:
            continue
        package = parts[0].split("=")[-1]
        if PACKAGE_PATTERN.fullmatch(package):
            packages.add(package)
    return sorted(packages, key=str.casefold)


def clean_named_packages(packages, labels):
    return [
        package
        for package in packages
        if "clean" in (labels.get(package) or package).casefold()
    ]


def parse_aapt_permissions(output):
    if not re.search(r"(?im)^\s*package:\s+name=['\"]", output):
        return None
    permission_pattern = re.compile(
        r"^uses-permission(?:-[^:]+)?:\s+name=['\"]([^'\"]+)['\"]",
        re.IGNORECASE,
    )
    return sorted(
        {
            match.group(1)
            for line in output.splitlines()
            if (match := permission_pattern.match(line.strip()))
        }
    )


def assess_adware_risk(permissions, is_system=None):
    if permissions is None:
        return "Não analisado", []

    signals = [
        description
        for permission, description in ADWARE_PERMISSION_SIGNALS.items()
        if permission in permissions
    ]
    if not signals:
        return "Sem sinais (inconclusivo)", []
    if is_system:
        return "App do sistema — revisar com cautela", signals
    if len(signals) > 1:
        if is_system is None:
            return "Origem desconhecida — revisar", signals
        return "Sinais combinados — revisar", signals
    return "Sinal isolado — inconclusivo", signals


def parse_package_apk_info(output):
    paths = {}
    versions = {}
    for line in output.splitlines():
        value = line.strip()
        if not value.startswith("package:") or "=" not in value:
            continue
        path, package_info = value[len("package:"):].split("=", 1)
        package_fields = package_info.split(None, 1)
        if not package_fields:
            continue
        package = package_fields[0]
        if not path.lower().endswith(".apk") or not PACKAGE_PATTERN.fullmatch(package):
            continue
        version_match = re.search(r"(?:^|\s)versionCode[:=](\d+)(?:\s|$)", package_info)
        if version_match:
            versions[package] = version_match.group(1)
        if (
            package not in paths
            or path.replace("\\", "/").rsplit("/", 1)[-1].casefold() == "base.apk"
        ):
            paths[package] = path
    return paths, versions


def parse_pm_path_output(output):
    paths = [
        line.strip()[len("package:"):].strip()
        for line in output.splitlines()
        if line.strip().startswith("package:")
        and line.strip()[len("package:"):].strip().lower().endswith(".apk")
    ]
    if not paths:
        return None
    return next(
        (path for path in paths if path.replace("\\", "/").rsplit("/", 1)[-1].casefold() == "base.apk"),
        paths[0],
    )


def parse_package_apk_paths(output):
    paths, _versions = parse_package_apk_info(output)
    return paths


def default_app_label_cache_path():
    local_app_data = os.environ.get("LOCALAPPDATA")
    if not local_app_data:
        return None
    return os.path.join(local_app_data, APP_DATA_NAME, "app-labels.json")


def load_app_label_cache(cache_path):
    if not cache_path:
        return {}, {}, {}, []
    try:
        with open(cache_path, "r", encoding="utf-8") as cache_file:
            data = json.load(cache_file)
    except FileNotFoundError:
        return {}, {}, {}, []
    except (OSError, ValueError) as error:
        return {}, {}, {}, ["O cache de nomes não pôde ser lido; os nomes serão extraídos novamente: {}".format(error)]

    if (
        not isinstance(data, dict)
        or data.get("version") not in (1, 2, 3, APP_LABEL_CACHE_VERSION)
        or not isinstance(data.get("labels"), dict)
    ):
        return {}, {}, {}, ["O cache de nomes está inválido; ele será recriado."]
    labels = {
        key: value
        for key, value in data["labels"].items()
        if isinstance(key, str) and isinstance(value, str) and value.strip()
    }
    icons_data = data.get("icons", {}) if data.get("version") in (2, 3, APP_LABEL_CACHE_VERSION) else {}
    if not isinstance(icons_data, dict):
        return labels, {}, {}, ["O cache dos ícones está inválido; os ícones serão extraídos novamente."]
    icons = {
        key: value
        for key, value in icons_data.items()
        if isinstance(key, str)
        and isinstance(value, str)
        and (value or data.get("version") == APP_LABEL_CACHE_VERSION)
    }
    permissions_data = data.get("permissions", {}) if data.get("version") in (3, APP_LABEL_CACHE_VERSION) else {}
    if not isinstance(permissions_data, dict):
        return labels, icons, {}, ["O cache de permissões está inválido; os dados serão extraídos novamente."]
    permissions = {
        key: value
        for key, value in permissions_data.items()
        if isinstance(key, str)
        and isinstance(value, list)
        and all(isinstance(permission, str) for permission in value)
    }
    return labels, icons, permissions, []


def save_app_label_cache(cache_path, labels, icons, permissions=None):
    if not cache_path:
        return None

    temporary_path = None
    warning = None
    cache_directory = os.path.dirname(cache_path) or "."
    try:
        os.makedirs(cache_directory, exist_ok=True)
        with tempfile.NamedTemporaryFile(
            "w",
            encoding="utf-8",
            dir=cache_directory,
            prefix="app-labels-",
            suffix=".tmp",
            delete=False,
        ) as cache_file:
            temporary_path = cache_file.name
            json.dump(
                {
                    "version": APP_LABEL_CACHE_VERSION,
                    "labels": labels,
                    "icons": icons,
                    "permissions": permissions or {},
                },
                cache_file,
                ensure_ascii=False,
            )
        os.replace(temporary_path, cache_path)
        temporary_path = None
    except OSError as error:
        warning = "O cache de nomes não pôde ser salvo; a próxima análise poderá demorar mais: {}".format(error)
    finally:
        if temporary_path and os.path.exists(temporary_path):
            try:
                os.remove(temporary_path)
            except OSError as error:
                warning = "{} Falha ao remover arquivo temporário do cache: {}".format(
                    warning or "O cache de nomes não foi salvo.",
                    error,
                )
    return warning


def app_label_cache_key(serial, package, remote_path, version, locale):
    return json.dumps(
        [
            serial,
            package,
            version or "",
            remote_path,
            locale.replace("_", "-").casefold(),
        ],
        ensure_ascii=False,
        separators=(",", ":"),
    )


def parse_aapt_label(output, locale=""):
    labels = {}
    label_pattern = re.compile(r"^application-label(?:-([^:]+))?:(['\"])(.*)\2$", re.IGNORECASE)
    for line in output.splitlines():
        match = label_pattern.match(line.strip())
        if match:
            language = (match.group(1) or "").replace("_", "-").casefold()
            label = match.group(3).replace("\\'", "'").replace("\\\\", "\\").strip()
            if label:
                labels[language] = label

    normalized_locale = locale.replace("_", "-").casefold()
    preferred = [normalized_locale, normalized_locale.split("-")[0], ""]
    for language in preferred:
        if language and labels.get(language):
            return labels[language]
    if labels.get(""):
        return labels[""]
    return next(iter(labels.values()), None)


def parse_aapt_icon_paths(output):
    icons = []
    icon_pattern = re.compile(r"^application-icon(?:-(\d+))?:(['\"])(.*)\2$", re.IGNORECASE)
    for line in output.splitlines():
        match = icon_pattern.match(line.strip())
        if match:
            path = match.group(3).strip()
            if path.lower().endswith((".png", ".webp", ".jpg", ".jpeg", ".gif", ".bmp")):
                density = int(match.group(1) or 0)
                icons.append((density, path))
    return [path for _density, path in sorted(icons, reverse=True)]


def read_aapt_icon(apk_path, output):
    icon_paths = parse_aapt_icon_paths(output)
    if not icon_paths:
        return None
    try:
        with zipfile.ZipFile(apk_path) as apk:
            for icon_path in icon_paths:
                try:
                    image_data = apk.read(icon_path)
                except KeyError:
                    continue
                if image_data.startswith(b"\x89PNG\r\n\x1a\n"):
                    return base64.b64encode(image_data).decode("ascii")
                try:
                    with Image.open(io.BytesIO(image_data)) as image:
                        image.load()
                        png_buffer = io.BytesIO()
                        image.convert("RGBA").save(png_buffer, format="PNG")
                        return base64.b64encode(png_buffer.getvalue()).decode("ascii")
                except (OSError, ValueError):
                    continue
    except (OSError, zipfile.BadZipFile):
        return None
    return None


def parse_package_uids(output):
    package_uids = {}
    for line in output.splitlines():
        match = re.search(
            r"package:([A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+)+)\s+uid:\s*(\d+)",
            line.strip(),
        )
        if match:
            package_uids[match.group(1)] = int(match.group(2))
    return package_uids


def parse_usage_stats(output, packages):
    known_packages = set(packages)
    package_header = re.compile(
        r"^\s*(?:Package\s+\[?([A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+)+)\]?\s*:|"
        r"(?:mPackageName|packageName|package)\s*[=:]\s*([A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+)+))",
        re.IGNORECASE,
    )
    foreground_time = re.compile(
        r"(?:mTotalTimeInForeground|totalTimeInForeground)\s*[=:]\s*(\d+)",
        re.IGNORECASE,
    )
    result = {}
    current_package = None
    for line in output.splitlines():
        header = package_header.search(line)
        if header:
            candidate = header.group(1) or header.group(2)
            current_package = candidate if candidate in known_packages else None
        elif line and not line[0].isspace():
            current_package = None

        time_match = foreground_time.search(line)
        if current_package and time_match:
            result[current_package] = max(result.get(current_package, 0), int(time_match.group(1)))
    return result or None


def parse_notification_counts(output, packages):
    known_packages = set(packages)
    counts = {}
    in_notification_list = False
    found_notification_list = False
    for line in output.splitlines():
        if re.search(r"Notification List:|Active notifications:", line, re.IGNORECASE):
            in_notification_list = True
            found_notification_list = True
            continue
        if in_notification_list and line and not line[0].isspace():
            in_notification_list = False
        if not in_notification_list:
            continue
        if "NotificationRecord" not in line:
            continue
        match = re.search(r"\b(?:pkg|package)\s*[=:]\s*([A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+)+)", line)
        if match and match.group(1) in known_packages:
            package = match.group(1)
            counts[package] = counts.get(package, 0) + 1
    return counts if found_notification_list else None


def _numeric_android_uid(value):
    if value.isdigit():
        return int(value)
    match = re.fullmatch(r"u(\d+)a(\d+)", value)
    if match:
        return int(match.group(1)) * 100000 + 10000 + int(match.group(2))
    return None


def parse_battery_stats(output, package_uids):
    if not package_uids:
        return None

    uid_pattern = re.compile(r"^\s*Uid\s+([^\s:]+)\s*:\s*([\d.]+)", re.IGNORECASE)
    uid_power = {}
    in_power_section = False
    found_power_section = False
    for line in output.splitlines():
        if "Estimated power use (mAh):" in line:
            in_power_section = True
            found_power_section = True
            continue
        if in_power_section and line and not line[0].isspace():
            break
        if in_power_section:
            match = uid_pattern.match(line)
            if match:
                uid = _numeric_android_uid(match.group(1))
                if uid is not None:
                    uid_power[uid] = float(match.group(2))

    if not found_power_section:
        return None

    return {
        package: uid_power.get(uid, 0.0)
        for package, uid in package_uids.items()
    }


def rank_packages(packages, metrics, available_metrics):
    scores = {package: {} for package in packages}
    for metric in available_metrics:
        values = {package: metrics[package].get(metric) or 0 for package in packages}
        distinct_positive_values = sorted(
            {value for value in values.values() if value > 0},
            reverse=True,
        )
        for package, value in values.items():
            if value > 0:
                scores[package][metric] = (
                    1.0
                    if len(distinct_positive_values) == 1
                    else (len(distinct_positive_values) - distinct_positive_values.index(value))
                    / len(distinct_positive_values)
                )
            else:
                scores[package][metric] = 0.0

    def sort_key(package):
        metric_scores = scores[package].values()
        return (
            -sum(metric_scores),
            -max(metric_scores, default=0.0),
            package.casefold(),
        )

    return sorted(packages, key=sort_key)


def uninstall_command(adb_path, serial, package):
    if not SERIAL_PATTERN.fullmatch(serial):
        raise ValueError("Identificador de dispositivo inválido.")
    if not PACKAGE_PATTERN.fullmatch(package):
        raise ValueError("Identificador de aplicativo inválido.")
    return [adb_path, "-s", serial, "uninstall", package]


def license_url(server, endpoint):
    parsed = urllib.parse.urlparse(server.strip())
    local_hosts = {"localhost", "127.0.0.1", "::1"}
    if parsed.scheme not in ("https", "http") or not parsed.hostname:
        raise ValueError("Informe o endereço HTTPS da plataforma.")
    if parsed.scheme != "https" and parsed.hostname not in local_hosts:
        raise ValueError("A validação da assinatura exige HTTPS fora do computador local.")
    if parsed.username or parsed.password or parsed.query or parsed.fragment:
        raise ValueError("O endereço da plataforma não pode conter credenciais ou parâmetros.")
    return server.strip().rstrip("/") + "/desktop/" + endpoint


def license_request(server, endpoint, payload=None, token=None, device_id=None, timeout=10):
    url = license_url(server, endpoint)
    headers = {"Accept": "application/json"}
    data = None
    if payload is not None:
        headers["Content-Type"] = "application/json"
        data = json.dumps(payload).encode("utf-8")
    if token:
        headers["Authorization"] = "Bearer " + token
        headers["X-Desktop-Token"] = token
    if device_id:
        headers["X-Desktop-Device"] = device_id
    request = urllib.request.Request(url, data=data, headers=headers)
    try:
        with urllib.request.urlopen(request, timeout=timeout) as response:
            result = json.loads(response.read().decode("utf-8"))
    except urllib.error.HTTPError as error:
        try:
            result = json.loads(error.read().decode("utf-8"))
            detail = result.get("error", "A plataforma recusou o acesso.")
        except (ValueError, AttributeError):
            detail = "A plataforma recusou o acesso (HTTP {}).".format(error.code)
        raise RuntimeError(detail)
    except (urllib.error.URLError, TimeoutError, OSError) as error:
        raise RuntimeError("Não foi possível validar o módulo com a plataforma: " + str(error))
    except ValueError:
        raise RuntimeError("A plataforma retornou uma resposta inválida.")
    if not isinstance(result, dict):
        raise RuntimeError("A plataforma retornou uma resposta inválida.")
    return result


def require_module_access(server, token, device_id):
    if not token:
        raise RuntimeError("Entre na plataforma para validar o módulo.")
    response = license_request(server, "status", token=token, device_id=device_id)
    if response.get("active") is not True:
        raise RuntimeError("O módulo não está ativo. Entre novamente na plataforma.")


def run_adb(adb_path, args, timeout=30):
    if not adb_path or not os.path.isfile(adb_path):
        raise RuntimeError("Não encontrei o adb.exe. Instale o Android Platform Tools ou localize o arquivo.")
    try:
        return subprocess.run(
            [adb_path] + list(args),
            capture_output=True,
            text=True,
            encoding="utf-8",
            errors="replace",
            timeout=timeout,
            check=False,
            creationflags=HIDDEN_PROCESS_FLAGS,
        )
    except subprocess.TimeoutExpired:
        raise RuntimeError("O ADB demorou demais para responder. Verifique a conexão USB e tente novamente.")
    except OSError as error:
        raise RuntimeError("Não foi possível iniciar o ADB: " + str(error))


def run_optional_adb(adb_path, serial, args, label, timeout=45):
    try:
        result = run_adb(adb_path, ["-s", serial] + list(args), timeout=timeout)
    except RuntimeError as error:
        return None, "{} indisponível: {}".format(label, error)
    if result.returncode != 0:
        detail = (result.stderr or result.stdout).strip()
        return None, "{} indisponível{}".format(
            label,
            ": " + detail if detail else ".",
        )
    return result.stdout, None


def run_aapt(aapt_path, apk_path, timeout=45):
    if not aapt_path or not os.path.isfile(aapt_path):
        raise RuntimeError("Não encontrei aapt.exe para ler os nomes dos aplicativos.")
    try:
        result = subprocess.run(
            [aapt_path, "dump", "badging", apk_path],
            capture_output=True,
            text=True,
            encoding="utf-8",
            errors="replace",
            timeout=timeout,
            check=False,
            creationflags=HIDDEN_PROCESS_FLAGS,
        )
    except subprocess.TimeoutExpired:
        raise RuntimeError("A leitura do nome do aplicativo demorou demais.")
    except OSError as error:
        raise RuntimeError("Não foi possível iniciar o leitor de nomes: " + str(error))
    has_app_data = re.search(
        r"(?im)^\s*application-(?:label|icon)(?:-[^:]+)?:",
        result.stdout,
    )
    if result.returncode != 0 and not has_app_data:
        raise RuntimeError((result.stderr or result.stdout).strip() or "O AAPT não conseguiu ler o APK.")
    return result.stdout


def read_app_labels(
    adb_path,
    serial,
    aapt_path,
    package_paths,
    packages,
    locale,
    package_versions=None,
    cache_path=None,
    progress_callback=None,
    permissions_callback=None,
):
    labels = {}
    missing = []
    missing_icons = set()
    warnings = []
    completed = 0
    total = len(packages)

    def report_progress(package, label, icon_data):
        nonlocal completed
        completed += 1
        if progress_callback:
            progress_callback(completed, total, package, label, icon_data)

    if not aapt_path or not os.path.isfile(aapt_path):
        for package in packages:
            missing.append(package)
            report_progress(package, None, None)
        return labels, missing, warnings

    if cache_path is None:
        cache_path = default_app_label_cache_path()
    cached_labels, cached_icons, cached_permissions, cache_warnings = load_app_label_cache(cache_path)
    warnings.extend(cache_warnings)
    package_versions = package_versions or {}
    cache_keys = {}
    unresolved = []

    for package in packages:
        remote_path = package_paths.get(package)
        if not remote_path:
            missing.append(package)
            report_progress(package, None, None)
            continue
        cache_key = app_label_cache_key(
            serial,
            package,
            remote_path,
            package_versions.get(package),
            locale,
        )
        cache_keys[package] = cache_key
        cached_label = cached_labels.get(cache_key)
        if cached_label and cache_key in cached_icons and cache_key in cached_permissions:
            labels[package] = cached_label
            if not cached_icons[cache_key]:
                missing_icons.add(package)
            if permissions_callback:
                permissions_callback(package, cached_permissions[cache_key])
            report_progress(package, cached_label, cached_icons[cache_key] or None)
        else:
            unresolved.append((package, remote_path))

    def read_one_label(item):
        package, remote_path = item
        with tempfile.TemporaryDirectory(prefix="android-cleaner-label-") as temp_dir:
            apk_path = os.path.join(temp_dir, "app.apk")
            try:
                result = run_adb(
                    adb_path,
                    ["-s", serial, "pull", remote_path, apk_path],
                    timeout=120,
                )
            except RuntimeError:
                return package, None, None, None
            if result.returncode != 0 or not os.path.isfile(apk_path):
                return package, None, None, None
            try:
                aapt_output = run_aapt(aapt_path, apk_path)
            except RuntimeError:
                return package, None, None, None
            label = parse_aapt_label(aapt_output, locale)
            icon_data = read_aapt_icon(apk_path, aapt_output)
            return package, label, icon_data, parse_aapt_permissions(aapt_output)

    if unresolved:
        with ThreadPoolExecutor(max_workers=min(3, len(unresolved))) as executor:
            futures = {executor.submit(read_one_label, item): item[0] for item in unresolved}
            for future in as_completed(futures):
                package, label, icon_data, permissions = future.result()
                cache_key = cache_keys[package]
                label = label or cached_labels.get(cache_key)
                if label:
                    labels[package] = label
                    cached_labels[cache_key] = label
                else:
                    missing.append(package)
                cached_icons[cache_key] = icon_data or ""
                if not icon_data:
                    missing_icons.add(package)
                if permissions is not None:
                    cached_permissions[cache_key] = permissions
                    if permissions_callback:
                        permissions_callback(package, permissions)
                report_progress(package, label, icon_data)
        if len(cached_labels) > 2000:
            retained_keys = set(list(cached_labels)[-2000:])
            cached_labels = {
                key: value for key, value in cached_labels.items() if key in retained_keys
            }
            cached_icons = {
                key: value for key, value in cached_icons.items() if key in retained_keys
            }
            cached_permissions = {
                key: value for key, value in cached_permissions.items() if key in retained_keys
            }
        cache_warning = save_app_label_cache(
            cache_path,
            cached_labels,
            cached_icons,
            cached_permissions,
        )
        if cache_warning:
            warnings.append(cache_warning)
    if missing_icons:
        warnings.append(
            "{} app(s) sem ícone raster compatível; alguns ícones adaptativos do Android não puderam ser renderizados.".format(
                len(missing_icons)
            )
        )
    return labels, missing, warnings


class AndroidCleaner:
    def __init__(self, root):
        self.root = root
        self.root.title("ManutençãoPro | Assistente Android")
        self.root.geometry("1120x760")
        self.root.minsize(940, 680)
        if sys.platform == "win32":
            self.root.state("zoomed")

        self.adb_path = tk.StringVar(value=default_adb_path())
        self.aapt_path = default_aapt_path()
        self.device_id = ""
        self.device_id_error = ""
        self.saved_session = None
        self.saved_session_error = ""
        try:
            self.device_id = device_fingerprint()
        except RuntimeError as error:
            self.device_id_error = str(error)
        try:
            self.saved_session = load_session()
        except RuntimeError as error:
            self.saved_session_error = str(error)
        if self.saved_session and self.device_id and self.saved_session["device_id"] != self.device_id:
            self.saved_session_error = "A sessão salva pertence a outro computador. Peça ao administrador para liberar o vínculo."
            self.saved_session = None

        self.server = tk.StringVar(
            value=self.saved_session.get("server", "") if self.saved_session else ""
        )
        self.login_name = tk.StringVar(
            value=self.saved_session.get("login", "") if self.saved_session else ""
        )
        self.login_password = tk.StringVar()
        self.device = tk.StringVar()
        initial_status = self.device_id_error or self.saved_session_error or "Entre na plataforma para começar."
        self.status = tk.StringVar(value=initial_status)
        self.app_count = tk.StringVar(value="Aguardando análise")
        self.devices = {}
        self.app_labels = {}
        self.app_icons = {}
        self.app_risks = {}
        self.scan_progress_text = tk.StringVar(value="")
        self.results = queue.Queue()
        self.busy = False
        self.access_token = ""
        self.resume_errors = False

        self._configure_theme()
        self._build_ui()
        self.root.after(100, self._poll_results)
        if self.saved_session and self.device_id:
            self.root.after(250, lambda: self.resume_saved_session(show_errors=False))

    def _configure_theme(self):
        self.colors = {
            "background": "#161616",
            "card": "#1f1f1f",
            "input": "#393939",
            "border": "#393939",
            "text": "#ffffff",
            "muted": "#a9a9a9",
            "accent": "#3b82f6",
            "accent_hover": "#2563eb",
            "success": "#22c55e",
            "danger": "#dc2626",
            "selection": "#263b5b",
        }
        self.root.configure(fg_color=self.colors["background"])
        style = ttk.Style(self.root)
        style.theme_use("clam")
        style.configure(
            "Treeview",
            background=self.colors["input"],
            fieldbackground=self.colors["input"],
            foreground=self.colors["text"],
            rowheight=38,
            borderwidth=0,
            bordercolor=self.colors["border"],
            lightcolor=self.colors["border"],
            darkcolor=self.colors["border"],
            relief="flat",
            font=("Segoe UI", 10),
        )
        style.configure(
            "Treeview.Heading",
            background=self.colors["card"],
            foreground=self.colors["muted"],
            padding=(12, 10),
            font=("Segoe UI", 9, "bold"),
            borderwidth=0,
            bordercolor=self.colors["card"],
            relief="flat",
        )
        style.map(
            "Treeview",
            background=[("selected", self.colors["selection"])],
            foreground=[("selected", self.colors["text"])],
            bordercolor=[("focus", self.colors["border"]), ("!focus", self.colors["border"])],
        )
        style.configure(
            "Vertical.TScrollbar",
            background=self.colors["input"],
            troughcolor=self.colors["card"],
            bordercolor=self.colors["card"],
            arrowcolor=self.colors["muted"],
            width=10,
            relief="flat",
        )
        style.map(
            "Vertical.TScrollbar",
            background=[("active", "#4b4b4b"), ("!active", self.colors["input"])],
        )
        style.configure("TreeHost.TFrame", background=self.colors["card"])

    def _create_card(self, parent, title, description):
        card = ctk.CTkFrame(
            parent,
            fg_color=self.colors["card"],
            border_color=self.colors["border"],
            border_width=1,
            corner_radius=18,
        )
        card.grid_columnconfigure(0, weight=1)
        ctk.CTkLabel(
            card,
            text=title,
            font=("Segoe UI", 15, "bold"),
            text_color=self.colors["text"],
        ).grid(row=0, column=0, sticky="w", padx=18, pady=(16, 0))
        ctk.CTkLabel(
            card,
            text=description,
            font=("Segoe UI", 11),
            text_color=self.colors["muted"],
            wraplength=950,
            justify="left",
        ).grid(row=1, column=0, sticky="w", padx=18, pady=(4, 0))
        content = ctk.CTkFrame(card, fg_color="transparent")
        content.grid(row=2, column=0, sticky="ew", padx=18, pady=(16, 18))
        content.grid_columnconfigure(0, weight=1)
        return card, content

    def _build_ui(self):
        main = ctk.CTkFrame(self.root, fg_color="transparent")
        main.pack(fill="both", expand=True, padx=24, pady=12)
        main.columnconfigure(0, weight=1)
        main.rowconfigure(3, weight=1, minsize=300)
        main.configure(corner_radius=0)

        header = ctk.CTkFrame(main, fg_color="transparent")
        header.grid(row=0, column=0, sticky="ew", pady=(0, 12))
        header.columnconfigure(1, weight=1)
        self.account_badge = tk.StringVar(value="MÓDULO DESKTOP")
        ctk.CTkLabel(
            header,
            text="MP",
            width=48,
            height=48,
            corner_radius=15,
            fg_color=self.colors["accent"],
            text_color="#ffffff",
            font=("Segoe UI", 16, "bold"),
        ).grid(row=0, column=0, rowspan=2, sticky="w", padx=(0, 14))
        ctk.CTkLabel(
            header,
            text="MANUTENÇÃOPRO  /  FERRAMENTAS",
            font=("Segoe UI", 9, "bold"),
            text_color=self.colors["muted"],
        ).grid(row=0, column=1, sticky="sw")
        ctk.CTkLabel(
            header,
            text="Assistente Android",
            font=("Segoe UI", 24, "bold"),
            text_color=self.colors["text"],
        ).grid(row=1, column=1, sticky="nw")
        ctk.CTkLabel(
            header,
            text="Gerencie aplicativos do aparelho conectado com segurança.",
            font=("Segoe UI", 11),
            text_color=self.colors["muted"],
        ).grid(row=2, column=1, sticky="nw", pady=(2, 0))
        ctk.CTkLabel(
            header,
            textvariable=self.account_badge,
            corner_radius=12,
            fg_color="#262626",
            text_color=self.colors["muted"],
            font=("Segoe UI", 9, "bold"),
            wraplength=220,
        ).grid(row=0, column=2, rowspan=3, sticky="e", padx=(12, 0), ipadx=14, ipady=8)

        auth, auth_content = self._create_card(
            main,
            "Conta e licença",
            "Acesso protegido e vinculado a este computador.",
        )
        self.auth_card = auth
        auth.grid(row=1, column=0, sticky="ew", pady=(0, 14))
        auth_content.grid_columnconfigure(0, weight=4)
        auth_content.grid_columnconfigure(1, weight=2)
        auth_content.grid_columnconfigure(2, weight=2)
        ctk.CTkLabel(
            auth_content,
            text="ENDEREÇO DA PLATAFORMA",
            font=("Segoe UI", 9, "bold"),
            text_color=self.colors["muted"],
        ).grid(row=0, column=0, sticky="w", pady=(0, 6), padx=(0, 8))
        ctk.CTkLabel(
            auth_content,
            text="USUÁRIO OU E-MAIL",
            font=("Segoe UI", 9, "bold"),
            text_color=self.colors["muted"],
        ).grid(row=0, column=1, sticky="w", pady=(0, 6), padx=(8, 8))
        ctk.CTkLabel(
            auth_content,
            text="SENHA",
            font=("Segoe UI", 9, "bold"),
            text_color=self.colors["muted"],
        ).grid(row=0, column=2, sticky="w", pady=(0, 6), padx=(8, 0))
        self.server_entry = ctk.CTkEntry(
            auth_content,
            textvariable=self.server,
            height=40,
            corner_radius=10,
            border_color=self.colors["border"],
            fg_color=self.colors["input"],
            text_color=self.colors["text"],
        )
        self.server_entry.grid(row=1, column=0, sticky="ew", padx=(0, 8))
        self.login_entry = ctk.CTkEntry(
            auth_content,
            textvariable=self.login_name,
            height=40,
            corner_radius=10,
            border_color=self.colors["border"],
            fg_color=self.colors["input"],
            text_color=self.colors["text"],
        )
        self.login_entry.grid(row=1, column=1, sticky="ew", padx=8)
        self.password_entry = ctk.CTkEntry(
            auth_content,
            textvariable=self.login_password,
            show="*",
            height=40,
            corner_radius=10,
            border_color=self.colors["border"],
            fg_color=self.colors["input"],
            text_color=self.colors["text"],
        )
        self.password_entry.grid(row=1, column=2, sticky="ew", padx=(8, 0))
        auth_actions = ctk.CTkFrame(auth_content, fg_color="transparent")
        auth_actions.grid(row=2, column=0, columnspan=3, sticky="ew", pady=(12, 0))
        ctk.CTkLabel(
            auth_actions,
            text="A sessão fica salva com proteção do Windows. Para trocar de PC, solicite liberação ao administrador.",
            font=("Segoe UI", 10),
            text_color=self.colors["muted"],
            wraplength=640,
            justify="left",
        ).pack(side="left", fill="x", expand=True, padx=(0, 12))
        self.resume_button = ctk.CTkButton(
            auth_actions,
            text="Retomar sessão",
            command=self.resume_saved_session,
            width=145,
            height=40,
            corner_radius=10,
            fg_color=self.colors["input"],
            hover_color="#4b4b4b",
            text_color=self.colors["text"],
            font=("Segoe UI", 11, "bold"),
        )
        self.resume_button.pack(side="right", padx=(8, 0))
        self.login_button = ctk.CTkButton(
            auth_actions,
            text="Entrar",
            command=self.login,
            width=108,
            height=40,
            corner_radius=10,
            fg_color="#ffffff",
            hover_color="#e5e5e5",
            text_color=self.colors["background"],
            font=("Segoe UI", 11, "bold"),
        )
        self.login_button.pack(side="right")

        connection, connection_content = self._create_card(
            main,
            "Conexão com o Android",
            "ADB incluído no aplicativo. Ative a Depuração USB e autorize este computador no aparelho.",
        )
        connection.grid(row=2, column=0, sticky="ew", pady=(0, 10))
        connection_content.grid_columnconfigure(1, weight=1)
        ctk.CTkLabel(
            connection_content,
            text="APARELHO",
            font=("Segoe UI", 9, "bold"),
            text_color=self.colors["muted"],
        ).grid(row=0, column=0, sticky="w", padx=(0, 12))
        self.device_combo = ctk.CTkOptionMenu(
            connection_content,
            variable=self.device,
            values=[],
            command=self._device_changed,
            width=235,
            height=40,
            corner_radius=10,
            fg_color=self.colors["input"],
            button_color="#4b4b4b",
            button_hover_color="#5b5b5b",
            dropdown_fg_color=self.colors["card"],
            dropdown_hover_color="#393939",
            dropdown_text_color=self.colors["text"],
            text_color=self.colors["text"],
            font=("Segoe UI", 10),
        )
        self.device_combo.grid(row=0, column=1, sticky="ew")
        self.refresh_button = ctk.CTkButton(
            connection_content,
            text="Atualizar",
            command=self.refresh_devices,
            width=96,
            height=40,
            corner_radius=10,
            fg_color=self.colors["input"],
            hover_color="#4b4b4b",
            text_color=self.colors["text"],
        )
        self.refresh_button.grid(row=0, column=2, padx=(10, 0))
        self.scan_button = ctk.CTkButton(
            connection_content,
            text="Analisar apps",
            command=self.scan_packages,
            width=132,
            height=40,
            corner_radius=10,
            fg_color=self.colors["accent"],
            hover_color=self.colors["accent_hover"],
            text_color="#ffffff",
            font=("Segoe UI", 10, "bold"),
        )
        self.scan_button.grid(row=0, column=3, padx=(10, 0))
        self.logout_button = ctk.CTkButton(
            connection_content,
            text="Sair",
            command=self.logout,
            width=70,
            height=40,
            corner_radius=10,
            fg_color="transparent",
            hover_color="#393939",
            border_width=1,
            border_color=self.colors["border"],
            text_color=self.colors["muted"],
            state="disabled",
        )
        self.logout_button.grid(row=0, column=4, padx=(10, 0))
        self.browse_button = ctk.CTkButton(
            connection_content,
            text="Trocar ADB",
            command=self.choose_adb,
            width=110,
            height=40,
            corner_radius=10,
            fg_color=self.colors["input"],
            hover_color="#4b4b4b",
            text_color=self.colors["text"],
        )
        self.browse_button.grid(row=0, column=5, padx=(10, 0))
        self.adware_help_button = ctk.CTkButton(
            connection_content,
            text="Anúncios bloqueando?",
            command=self.show_adware_recovery_guide,
            width=180,
            height=34,
            corner_radius=10,
            fg_color=self.colors["input"],
            hover_color="#4b4b4b",
            text_color=self.colors["text"],
        )
        self.adware_help_button.grid(
            row=1,
            column=0,
            columnspan=2,
            sticky="w",
            pady=(10, 0),
        )
        ctk.CTkLabel(
            connection_content,
            text="Veja como usar o Modo de segurança para remover apps de terceiros.",
            font=("Segoe UI", 9),
            text_color=self.colors["muted"],
        ).grid(row=1, column=2, columnspan=4, sticky="w", padx=(10, 0), pady=(10, 0))

        list_card = ctk.CTkFrame(
            main,
            fg_color=self.colors["card"],
            border_color=self.colors["border"],
            border_width=1,
            corner_radius=18,
        )
        list_card.grid(row=3, column=0, sticky="nsew")
        list_card.columnconfigure(0, weight=1)
        list_card.rowconfigure(1, weight=1)
        list_header = ctk.CTkFrame(list_card, fg_color="transparent")
        list_header.grid(row=0, column=0, sticky="ew", padx=18, pady=(12, 8))
        list_header.columnconfigure(0, weight=1)
        ctk.CTkLabel(
            list_header,
            text="Aplicativos instalados pelo usuário",
            font=("Segoe UI", 15, "bold"),
            text_color=self.colors["text"],
        ).grid(row=0, column=0, sticky="w")
        ctk.CTkLabel(
            list_header,
            text="Triagem local por permissões: sinais não confirmam adware nem garantem que um app seja seguro.",
            font=("Segoe UI", 10),
            text_color=self.colors["muted"],
        ).grid(row=1, column=0, sticky="w", pady=(3, 0))
        ctk.CTkLabel(
            list_header,
            textvariable=self.app_count,
            corner_radius=12,
            fg_color="#262626",
            text_color=self.colors["muted"],
            font=("Segoe UI", 9, "bold"),
        ).grid(row=0, column=1, rowspan=2, sticky="e", padx=(12, 0), ipadx=12, ipady=7)
        ctk.CTkLabel(
            list_header,
            textvariable=self.scan_progress_text,
            font=("Segoe UI", 9),
            text_color=self.colors["muted"],
        ).grid(row=2, column=0, sticky="w", pady=(8, 0))
        self.scan_progress = ctk.CTkProgressBar(
            list_header,
            width=220,
            height=8,
            corner_radius=4,
            fg_color=self.colors["input"],
            progress_color=self.colors["accent"],
        )
        self.scan_progress.grid(row=2, column=1, sticky="e", padx=(12, 0), pady=(8, 0))
        self.scan_progress.set(0)
        self.scan_progress.grid_remove()

        list_frame = ctk.CTkFrame(list_card, fg_color="transparent")
        list_frame.grid(row=1, column=0, sticky="nsew", padx=18)
        list_frame.columnconfigure(0, weight=1)
        list_frame.rowconfigure(0, weight=1)
        tree_host = ttk.Frame(list_frame, style="TreeHost.TFrame")
        tree_host.grid(row=0, column=0, sticky="nsew")
        tree_host.columnconfigure(0, weight=1)
        tree_host.rowconfigure(0, weight=1)
        self.app_list = ttk.Treeview(
            tree_host,
            columns=("usage", "notifications", "battery", "risk"),
            show="tree headings",
            selectmode="extended",
            height=12,
        )
        self.app_list.heading("#0", text="APLICATIVO", anchor="w")
        self.app_list.heading("usage", text="USO (MIN)", anchor="e")
        self.app_list.heading("notifications", text="AVISOS ATIVOS", anchor="e")
        self.app_list.heading("battery", text="BATERIA (mAh)", anchor="e")
        self.app_list.heading("risk", text="TRIAGEM", anchor="w")
        self.app_list.column("#0", anchor="w", width=620, minwidth=280, stretch=True)
        self.app_list.column("usage", anchor="e", width=110, minwidth=90, stretch=False)
        self.app_list.column("notifications", anchor="e", width=130, minwidth=110, stretch=False)
        self.app_list.column("battery", anchor="e", width=125, minwidth=110, stretch=False)
        self.app_list.column("risk", anchor="w", width=190, minwidth=160, stretch=False)
        self.app_list.tag_configure("adware_suspect", foreground=self.colors["danger"])
        self.app_list.grid(row=0, column=0, sticky="nsew")
        scrollbar = ttk.Scrollbar(tree_host, orient="vertical", command=self.app_list.yview)
        scrollbar.grid(row=0, column=1, sticky="ns")
        self.app_list.configure(yscrollcommand=scrollbar.set)

        list_actions = ctk.CTkFrame(list_card, fg_color="transparent")
        list_actions.grid(row=2, column=0, sticky="ew", padx=18, pady=(10, 12))
        self.select_all_button = ctk.CTkButton(
            list_actions,
            text="Selecionar todos",
            command=self.select_all,
            width=130,
            height=34,
            corner_radius=10,
            fg_color=self.colors["input"],
            hover_color="#4b4b4b",
            text_color=self.colors["text"],
        )
        self.select_all_button.pack(side="left")
        self.clear_selection_button = ctk.CTkButton(
            list_actions,
            text="Limpar seleção",
            command=self.clear_selection,
            width=130,
            height=34,
            corner_radius=10,
            fg_color=self.colors["input"],
            hover_color="#4b4b4b",
            text_color=self.colors["text"],
        )
        self.clear_selection_button.pack(side="left", padx=8)
        self.risk_details_button = ctk.CTkButton(
            list_actions,
            text="Sinais de risco",
            command=self.show_risk_details,
            width=140,
            height=36,
            corner_radius=10,
            fg_color=self.colors["input"],
            hover_color="#4b4b4b",
            text_color=self.colors["text"],
        )
        self.risk_details_button.pack(side="right", padx=(8, 0))
        self.remove_button = ctk.CTkButton(
            list_actions,
            text="Remover selecionados",
            command=self.remove_selected,
            width=190,
            height=36,
            corner_radius=10,
            fg_color=self.colors["danger"],
            hover_color="#b91c1c",
            text_color="#ffffff",
            font=("Segoe UI", 10, "bold"),
        )
        self.remove_button.pack(side="right")

        status_panel = ctk.CTkFrame(
            main,
            fg_color=self.colors["card"],
            border_color=self.colors["border"],
            border_width=1,
            corner_radius=12,
        )
        status_panel.grid(row=4, column=0, sticky="ew", pady=(14, 0))
        status_panel.columnconfigure(1, weight=1)
        ctk.CTkLabel(
            status_panel,
            text="●",
            text_color=self.colors["accent"],
            font=("Segoe UI", 12, "bold"),
        ).grid(row=0, column=0, padx=(14, 8), pady=8)
        ctk.CTkLabel(
            status_panel,
            textvariable=self.status,
            text_color=self.colors["muted"],
            font=("Segoe UI", 10),
            wraplength=900,
            justify="left",
        ).grid(row=0, column=1, sticky="w", padx=(0, 14), pady=8)

        self._refresh_auth_controls()

    def _set_app_controls(self, enabled):
        state = "normal" if enabled else "disabled"
        self.refresh_button.configure(state=state)
        self.scan_button.configure(state=state)
        self.select_all_button.configure(state=state)
        self.clear_selection_button.configure(state=state)
        self.remove_button.configure(state=state)
        self.risk_details_button.configure(state=state)
        self.adware_help_button.configure(
            state="disabled" if self.busy else "normal"
        )
        if enabled:
            self.app_list.state(["!disabled"])
        else:
            self.app_list.state(["disabled"])

    def _refresh_auth_controls(self):
        enabled = bool(self.access_token) and not self.busy
        if self.access_token:
            self.account_badge.set("SESSÃO ATIVA · {}".format(self.login_name.get()))
            self.auth_card.grid_remove()
        else:
            self.account_badge.set("MÓDULO DESKTOP")
            self.auth_card.grid(row=1, column=0, sticky="ew", pady=(0, 14))
        self._set_app_controls(enabled)
        entry_state = "disabled" if self.busy or self.access_token else "normal"
        self.server_entry.configure(state=entry_state)
        self.login_entry.configure(state=entry_state)
        self.login_button.configure(
            state="normal" if not self.busy and not self.access_token and bool(self.device_id) else "disabled"
        )
        self.resume_button.configure(
            state="normal"
            if not self.busy and not self.access_token and self.saved_session and self.device_id
            else "disabled"
        )
        self.logout_button.configure(state="normal" if enabled else "disabled")

    def login(self):
        server = self.server.get().strip()
        login = self.login_name.get().strip()
        password = self.login_password.get()
        if not self.device_id:
            messagebox.showerror("Vínculo deste PC indisponível", self.device_id_error, parent=self.root)
            return
        if not server or not login or not password:
            messagebox.showinfo("Entrar", "Informe o endereço da plataforma, usuário/e-mail e senha.", parent=self.root)
            return

        computer_name = device_name()

        def work():
            result = license_request(
                server,
                "login",
                {
                    "login": login,
                    "password": password,
                    "device_id": self.device_id,
                    "device_name": computer_name,
                },
            )
            session = {
                "server": server,
                "login": login,
                "token": result.get("token", ""),
                "device_id": self.device_id,
            }
            if not re.fullmatch(r"[a-f0-9]{64}", session["token"]):
                raise RuntimeError("A plataforma não retornou um token de acesso válido.")
            save_session(session)
            return session

        self._start_task("Validando conta e vinculando este PC...", work, self._login_finished)

    def _login_finished(self, session, error):
        if error:
            self.status.set(error)
            messagebox.showerror("Acesso não autorizado", error, parent=self.root)
            return

        self.saved_session = session
        self.access_token = session["token"]
        self.server.set(session["server"])
        self.login_name.set(session["login"])
        self.login_password.set("")
        self.status.set("Acesso ativo neste PC. A sessão foi salva com proteção do Windows.")
        self._refresh_auth_controls()
        self.refresh_devices()

    def resume_saved_session(self, show_errors=True):
        if not self.saved_session:
            self.status.set("Não há sessão salva para retomar.")
            return

        session = dict(self.saved_session)
        if session["device_id"] != self.device_id:
            self.status.set("A sessão salva pertence a outro computador. Peça ao administrador para liberar o vínculo.")
            return

        self.resume_errors = show_errors

        def work():
            require_module_access(session["server"], session["token"], session["device_id"])
            return session

        self._start_task("Validando sessão salva neste PC...", work, self._resume_finished)

    def _resume_finished(self, session, error):
        if error:
            self.status.set("Não foi possível retomar a sessão: " + error)
            if self.resume_errors:
                messagebox.showwarning(
                    "Sessão não validada",
                    "Confira sua conexão. Se o computador foi trocado ou o módulo foi revogado, fale com o administrador.\n\n"
                    + error,
                    parent=self.root,
                )
            return

        self.saved_session = session
        self.access_token = session["token"]
        self.server.set(session["server"])
        self.login_name.set(session["login"])
        self.status.set("Sessão retomada. Este PC continua vinculado à conta.")
        self._refresh_auth_controls()
        self.refresh_devices()

    def logout(self):
        token = self.access_token
        server = self.saved_session["server"] if self.saved_session else self.server.get().strip()
        try:
            clear_session()
        except RuntimeError as error:
            messagebox.showerror("Não foi possível sair", error, parent=self.root)
            return

        self.access_token = ""
        self.saved_session = None
        self.login_password.set("")
        self._refresh_auth_controls()
        self.app_list.delete(*self.app_list.get_children())
        self.app_labels = {}
        self.app_count.set("Aguardando análise")
        self.device.set("")
        self.devices = {}
        self.device_combo.configure(values=[])

        if token:
            def work():
                return license_request(server, "logout", payload={}, token=token, device_id=self.device_id)
            self._start_task("Encerrando sessão...", work, self._logout_finished)
        else:
            self.status.set("Sessão local encerrada. O vínculo deste PC permanece até o administrador liberá-lo.")

    def _logout_finished(self, _result, error):
        if error:
            self.status.set("Sessão local encerrada; não foi possível confirmar a revogação no servidor: " + error)
        else:
            self.status.set("Sessão encerrada. O vínculo deste PC permanece até o administrador liberá-lo.")

    def choose_adb(self):
        path = filedialog.askopenfilename(
            title="Selecione adb.exe",
            filetypes=[("ADB", "adb.exe"), ("Executáveis", "*.exe")],
        )
        if path:
            self.adb_path.set(path)
            self.refresh_devices()

    def show_adware_recovery_guide(self):
        messagebox.showinfo(
            "Anúncios bloqueando o celular?",
            (
                "O Modo de segurança desativa temporariamente apps instalados por você "
                "e pode liberar a tela para remover o app que mostra os anúncios.\n\n"
                "1. Tente abrir o menu de energia do celular. Toque e segure "
                "'Desligar' até aparecer a opção de reiniciar em Modo de segurança; "
                "confirme.\n\n"
                "2. Se os anúncios impedirem isso, desligue o aparelho. Ligue-o e, "
                "quando aparecer o logotipo, mantenha Volume para baixo pressionado "
                "até a tela inicial. O método pode variar por fabricante.\n\n"
                "3. No Modo de segurança, abra Configurações > Aplicativos. Revise "
                "apps instalados recentemente e desinstale somente o que reconhecer "
                "como indesejado. Para anúncios sobre outros apps, revise também "
                "Acesso especial > Exibir sobre outros apps.\n\n"
                "4. Reinicie normalmente para sair do Modo de segurança. Isso não "
                "apaga seus dados. Não escolha opções de redefinição de fábrica.\n\n"
                "A Depuração USB não pode ser ativada remotamente: o Android exige "
                "que você a habilite e autorize este computador no próprio celular."
            ),
            parent=self.root,
        )

    def _device_changed(self, _event=None):
        serial = self.device.get()
        if serial and self.devices.get(serial) != "device":
            self.status.set("Desbloqueie o celular e autorize a depuração USB neste computador.")
        else:
            self.status.set("Dispositivo autorizado. Clique em Analisar apps.")

    def refresh_devices(self):
        if not self.access_token:
            self.status.set("Entre na plataforma para liberar as funções.")
            return
        adb_path = self.adb_path.get().strip()
        server = self.server.get().strip()
        token = self.access_token
        device_id = self.device_id

        def work():
            require_module_access(server, token, device_id)
            result = run_adb(adb_path, ["devices", "-l"])
            if result.returncode != 0:
                raise RuntimeError((result.stderr or result.stdout).strip() or "Falha ao consultar dispositivos.")
            return parse_devices(result.stdout)

        self._start_task("Verificando dispositivos...", work, self._devices_loaded)

    def _devices_loaded(self, devices, error):
        if error:
            self.status.set(error)
            messagebox.showerror("Erro ao consultar ADB", error, parent=self.root)
            return

        self.devices = dict(devices)
        serials = [serial for serial, _state in devices]
        self.device_combo.configure(values=serials)
        if self.device.get() not in serials:
            authorized = [serial for serial, state in devices if state == "device"]
            self.device.set(authorized[0] if len(authorized) == 1 else (serials[0] if serials else ""))

        authorized_count = sum(1 for _serial, state in devices if state == "device")
        if authorized_count == 0:
            if devices:
                self.status.set(
                    "Celular encontrado, mas não autorizado. Desbloqueie-o e aceite no Android a solicitação "
                    "'Permitir depuração USB'."
                )
            else:
                self.status.set(
                    "O ADB não encontrou o celular. 'Transferência de arquivos' não ativa a depuração USB: "
                    "ative Opções do desenvolvedor > Depuração USB, desbloqueie o aparelho e aceite a autorização. "
                    "Se não aparecer, verifique o cabo de dados e o driver ADB do fabricante."
                )
        elif authorized_count > 1:
            self.status.set("Selecione o celular correto e clique em Analisar apps.")
        else:
            self.status.set("Celular autorizado. Clique em Analisar apps.")

    def scan_packages(self):
        if not self.access_token:
            messagebox.showinfo("Acesso necessário", "Entre na plataforma para validar o módulo.", parent=self.root)
            return
        serial = self.device.get().strip()
        if not serial:
            messagebox.showinfo("Nenhum dispositivo", "Conecte e autorize um celular primeiro.", parent=self.root)
            return
        if self.devices.get(serial) != "device":
            messagebox.showwarning(
                "Depuração USB não autorizada",
                "Desbloqueie o celular e aceite a solicitação de depuração USB.",
                parent=self.root,
            )
            return
        if self.busy:
            return
        self._prepare_scan_ui()

        adb_path = self.adb_path.get().strip()
        server = self.server.get().strip()
        token = self.access_token
        device_id = self.device_id

        def work():
            require_module_access(server, token, device_id)
            result = run_adb(adb_path, ["-s", serial, "shell", "pm", "list", "packages", "-3"])
            if result.returncode != 0:
                raise RuntimeError((result.stderr or result.stdout).strip() or "Falha ao listar os aplicativos.")
            packages = parse_packages(result.stdout)
            self.results.put(("scan_started", packages))
            if not packages:
                return {
                    "packages": [],
                    "labels": {},
                    "metrics": {},
                    "available": [],
                    "warnings": [],
                }

            warnings = []
            available = []
            labels = {}
            scan_permissions = {}

            def report_permissions(package, permissions):
                scan_permissions[package] = permissions

            def report_package_progress(completed, total, package, label, icon_data):
                self.results.put(
                    ("scan_progress", completed, total, package, label, icon_data)
                )

            if not self.aapt_path:
                warnings.append("O AAPT não foi encontrado; nomes de pacote serão usados.")
                for completed, package in enumerate(packages, 1):
                    report_package_progress(completed, len(packages), package, None, None)
            else:
                apk_path_output, apk_path_error = run_optional_adb(
                    adb_path,
                    serial,
                    ["shell", "pm", "list", "packages", "-3", "-f", "--show-versioncode"],
                    "Caminhos dos APKs",
                )
                if apk_path_error:
                    apk_path_output, apk_path_error = run_optional_adb(
                        adb_path,
                        serial,
                        ["shell", "pm", "list", "packages", "-3", "-f"],
                        "Caminhos dos APKs",
                    )
                if apk_path_error:
                    warnings.append(apk_path_error)
                    apk_path_output = ""
                package_paths, package_versions = parse_package_apk_info(apk_path_output)
                unresolved_paths = [
                    package for package in packages if package not in package_paths
                ]
                path_failures = []

                def read_package_path(package):
                    output, error = run_optional_adb(
                        adb_path,
                        serial,
                        ["shell", "pm", "path", package],
                        "Caminho do APK",
                        timeout=15,
                    )
                    return package, parse_pm_path_output(output or ""), error

                if unresolved_paths:
                    with ThreadPoolExecutor(
                        max_workers=min(4, len(unresolved_paths))
                    ) as executor:
                        futures = {
                            executor.submit(read_package_path, package): package
                            for package in unresolved_paths
                        }
                        for future in as_completed(futures):
                            package, apk_path, path_error = future.result()
                            if apk_path:
                                package_paths[package] = apk_path
                            elif path_error:
                                path_failures.append(path_error)

                unresolved_paths = [
                    package for package in packages if package not in package_paths
                ]
                if unresolved_paths:
                    warning = (
                        "O Android não informou o caminho do APK de {} app(s); "
                        "não foi possível ler nomes, ícones e permissões desses apps.".format(
                            len(unresolved_paths)
                        )
                    )
                    if path_failures:
                        warning += " Primeiro erro: " + path_failures[0]
                    warnings.append(warning)

                if not package_paths:
                    for completed, package in enumerate(packages, 1):
                        report_package_progress(completed, len(packages), package, None, None)
                else:
                    locale_output, _locale_error = run_optional_adb(
                        adb_path,
                        serial,
                        ["shell", "getprop", "persist.sys.locale"],
                        "Idioma do Android",
                        timeout=10,
                    )
                    locale = locale_output.strip() if locale_output else ""
                    labels, missing_labels, label_warnings = read_app_labels(
                        adb_path,
                        serial,
                        self.aapt_path,
                        package_paths,
                        packages,
                        locale,
                        package_versions,
                        progress_callback=report_package_progress,
                        permissions_callback=report_permissions,
                    )
                    warnings.extend(label_warnings)
                    if missing_labels:
                        warnings.append(
                            "O nome legível de {} app(s) não pôde ser extraído; o pacote será exibido nesses casos.".format(
                                len(missing_labels)
                            )
                        )

            system_output, system_error = run_optional_adb(
                adb_path,
                serial,
                ["shell", "pm", "list", "packages", "-s"],
                "Lista de apps do sistema",
            )
            parsed_system_packages = (
                parse_packages(system_output)
                if system_output and not system_error
                else []
            )
            system_packages = (
                set(parsed_system_packages) if parsed_system_packages else None
            )
            if system_packages is None:
                warnings.append(
                    "Não foi possível distinguir os apps nativos; a triagem não os destacará como suspeitos."
                )

            self.results.put(("scan_phase", "Coletando métricas de uso e bateria..."))
            package_uids = {}
            uid_output, uid_error = run_optional_adb(
                adb_path,
                serial,
                ["shell", "pm", "list", "packages", "-3", "-U"],
                "IDs dos aplicativos",
            )
            if uid_error:
                warnings.append(uid_error)
            else:
                package_uids = parse_package_uids(uid_output)
                if not package_uids:
                    warnings.append("O Android não informou os IDs dos aplicativos para estimar a bateria.")
                elif len(package_uids) < len(packages):
                    warnings.append(
                        "O Android não informou o ID de bateria de todos os aplicativos."
                    )

            metric_outputs = {}
            for name, args, label in (
                ("usage", ["shell", "dumpsys", "usagestats"], "Uso em primeiro plano"),
                ("notifications", ["shell", "dumpsys", "notification"], "Notificações ativas"),
                ("battery", ["shell", "dumpsys", "-t", "30", "batterystats", "--charged"], "Bateria estimada"),
            ):
                output, error = run_optional_adb(adb_path, serial, args, label)
                if error:
                    warnings.append(error)
                    metric_outputs[name] = None
                else:
                    metric_outputs[name] = output

            parsed_metrics = {
                "usage": parse_usage_stats(metric_outputs["usage"], packages)
                if metric_outputs["usage"] is not None
                else None,
                "notifications": parse_notification_counts(metric_outputs["notifications"], packages)
                if metric_outputs["notifications"] is not None
                else None,
                "battery": parse_battery_stats(metric_outputs["battery"], package_uids)
                if metric_outputs["battery"] is not None
                else None,
            }
            metric_labels = {
                "usage": "uso",
                "notifications": "notificações",
                "battery": "bateria",
            }
            for name, values in parsed_metrics.items():
                if values is None:
                    warnings.append("Formato de {} não reconhecido pelo Android.".format(metric_labels[name]))
                else:
                    available.append(name)

            metrics = {}
            risks = {}
            for package in packages:
                metrics[package] = {
                    "usage": parsed_metrics["usage"].get(package, 0)
                    if parsed_metrics["usage"] is not None
                    else None,
                    "notifications": parsed_metrics["notifications"].get(package, 0)
                    if parsed_metrics["notifications"] is not None
                    else None,
                    "battery": parsed_metrics["battery"].get(package)
                    if parsed_metrics["battery"] is not None
                    else None,
                }
                is_system = (
                    package in system_packages
                    if system_packages is not None
                    else None
                )
                risks[package] = assess_adware_risk(
                    scan_permissions.get(package),
                    is_system,
                )

            return {
                "packages": packages,
                "labels": labels,
                "metrics": metrics,
                "risks": risks,
                "available": available,
                "warnings": warnings,
            }

        self._start_task("Listando apps instalados pelo usuário...", work, self._packages_loaded)

    def _prepare_scan_ui(self):
        self.app_list.delete(*self.app_list.get_children())
        self.app_labels = {}
        self.app_icons = {}
        self.app_risks = {}
        self.app_count.set("Preparando análise...")
        self.scan_progress_text.set("Localizando aplicativos...")
        self.scan_progress.set(0)
        self.scan_progress.grid()

    def _scan_started(self, packages):
        self.app_list.delete(*self.app_list.get_children())
        for package in packages:
            self.app_list.insert(
                "",
                "end",
                iid=package,
                text=package,
                values=("...", "...", "...", "Analisando..."),
            )
        self.app_count.set("0 / {} apps".format(len(packages)))
        self.scan_progress_text.set("Carregando nomes e ícones...")
        self.scan_progress.set(0)

    def _create_app_icon(self, icon_data):
        if not icon_data:
            return None
        try:
            image = tk.PhotoImage(master=self.root, data=icon_data)
        except tk.TclError:
            return None
        scale = max(1, (max(image.width(), image.height()) + 27) // 28)
        return image.subsample(scale, scale) if scale > 1 else image

    def _app_scan_progress(self, completed, total, package, label, icon_data):
        if label:
            self.app_labels[package] = label
        if icon_data:
            image = self._create_app_icon(icon_data)
            if image:
                self.app_icons[package] = image
        if self.app_list.exists(package):
            self.app_list.item(
                package,
                text=self.app_labels.get(package, package),
                image=self.app_icons.get(package, ""),
            )
        self.app_count.set("{}/{} apps".format(completed, total))
        self.scan_progress_text.set("Carregando nomes e ícones...")
        self.scan_progress.set(completed / total if total else 0)

    def _finish_scan_progress(self):
        self.scan_progress_text.set("")
        self.scan_progress.set(0)
        self.scan_progress.grid_remove()

    def _packages_loaded(self, scan_result, error):
        if error:
            self._finish_scan_progress()
            self.status.set(error)
            messagebox.showerror("Erro ao listar apps", error, parent=self.root)
            return
        packages = scan_result["packages"]
        self.app_labels = scan_result["labels"]
        self.app_risks = scan_result.get("risks", {})
        metrics = scan_result["metrics"]
        available = scan_result["available"]
        self.app_list.delete(*self.app_list.get_children())
        for package in rank_packages(packages, metrics, available):
            app_metrics = metrics[package]
            usage = app_metrics["usage"]
            notifications = app_metrics["notifications"]
            battery = app_metrics["battery"]
            risk, _signals = self.app_risks.get(
                package,
                assess_adware_risk(None),
            )
            values = (
                self._format_usage(usage) if usage is not None else "N/D",
                str(notifications) if notifications is not None else "N/D",
                self._format_battery(battery) if battery is not None else "N/D",
                risk,
            )
            self.app_list.insert(
                "",
                "end",
                iid=package,
                text=self.app_labels.get(package, package),
                image=self.app_icons.get(package, ""),
                values=values,
                tags=("adware_suspect",)
                if risk == "Sinais combinados — revisar"
                else (),
            )
        self.app_count.set("{} aplicativo(s)".format(len(packages)))
        self._finish_scan_progress()
        if not packages:
            self.status.set("Nenhum app de usuário encontrado.")
        elif scan_result["warnings"]:
            self.status.set(
                "{} apps; ordem combinada considera apenas métricas disponíveis. N/D indica dado não fornecido. "
                "Avisos: {}".format(len(packages), " ".join(scan_result["warnings"]))
            )
        else:
            self.status.set(
                "{} apps ordenados por destaque relativo em uso, notificações ativas e bateria estimada. "
                "As notificações são as ativas agora; a lista não é um diagnóstico de malware.".format(len(packages))
            )
        matches = clean_named_packages(packages, self.app_labels)
        if matches:
            self.status.set(
                "{} app(s) com 'clean' no nome serão desinstalados automaticamente.".format(len(matches))
            )
            self._remove_packages(matches, automatic=True)

    @staticmethod
    def _format_usage(milliseconds):
        total_minutes = int(milliseconds) // 60000
        hours, minutes = divmod(total_minutes, 60)
        if hours:
            return "{}h {}m".format(hours, minutes)
        return "{} min".format(minutes)

    @staticmethod
    def _format_battery(milliamp_hours):
        return "{:.1f}".format(milliamp_hours).replace(".", ",")

    def select_all(self):
        self.app_list.selection_set(self.app_list.get_children())

    def clear_selection(self):
        self.app_list.selection_remove(self.app_list.selection())

    def show_risk_details(self):
        selected = list(self.app_list.selection())
        if len(selected) != 1:
            messagebox.showinfo(
                "Sinais de risco",
                "Selecione exatamente um aplicativo para ver os sinais encontrados.",
                parent=self.root,
            )
            return

        package = selected[0]
        risk, signals = self.app_risks.get(package, assess_adware_risk(None))
        details = "{}\nPacote: {}\nResultado: {}".format(
            self.app_labels.get(package, package),
            package,
            risk,
        )
        if signals:
            details += "\n\n" + "\n".join("- " + signal for signal in signals)
        elif risk.startswith("Sem sinais"):
            details += "\n\nNenhuma das permissões observadas nesta triagem foi encontrada."
        else:
            details += "\n\nNão foi possível obter permissões suficientes para a triagem."
        details += (
            "\n\nA análise é local e considera apenas permissões declaradas no APK. "
            "Permissões comuns isoladas não bastam para destacar um app em vermelho; "
            "apps identificados como sistema recebem análise conservadora. Isso não "
            "confirma adware nem substitui o Play Protect ou uma análise especializada."
        )
        messagebox.showinfo("Sinais de risco — triagem local", details, parent=self.root)

    def remove_selected(self):
        if not self.access_token:
            messagebox.showinfo("Acesso necessário", "Entre na plataforma para validar o módulo.", parent=self.root)
            return
        selected = list(self.app_list.selection())
        if not selected:
            messagebox.showinfo("Nenhum app selecionado", "Selecione ao menos um app da lista.", parent=self.root)
            return

        if not self.confirm_removal(selected):
            return

        self._remove_packages(selected)

    def _remove_packages(self, packages, automatic=False):
        if not self.access_token:
            messagebox.showinfo("Acesso necessário", "Entre na plataforma para validar o módulo.", parent=self.root)
            return

        adb_path = self.adb_path.get().strip()
        serial = self.device.get().strip()
        server = self.server.get().strip()
        token = self.access_token
        device_id = self.device_id

        def work():
            results = []
            access_error = ""
            for package in packages:
                try:
                    require_module_access(server, token, device_id)
                except RuntimeError as error:
                    access_error = str(error)
                    break
                command = uninstall_command(adb_path, serial, package)
                result = run_adb(adb_path, command[1:], timeout=90)
                output = (result.stdout or result.stderr).strip()
                success = result.returncode == 0 and "Success" in output
                results.append((package, success, output or "O ADB não informou o resultado."))
            return results, access_error, automatic

        status = (
            "Desinstalando apps encontrados automaticamente..."
            if automatic
            else "Desinstalando apps selecionados..."
        )
        self._start_task(status, work, self._removal_finished)

    def confirm_removal(self, packages):
        dialog = ctk.CTkToplevel(self.root)
        dialog.title("Confirmar remoção")
        dialog.geometry("620x500")
        dialog.minsize(480, 360)
        dialog.configure(fg_color=self.colors["background"])
        dialog.transient(self.root)
        dialog.grab_set()
        dialog.columnconfigure(0, weight=1)
        dialog.rowconfigure(1, weight=1)

        ctk.CTkLabel(
            dialog,
            text=(
                "A ferramenta não sabe quais apps são vírus. "
                "Desinstalar apaga os dados locais. Revise todos os apps selecionados:"
            ),
            wraplength=560,
            justify="left",
            font=("Segoe UI", 12),
            text_color=self.colors["text"],
        ).grid(row=0, column=0, sticky="ew", padx=22, pady=(22, 16))

        package_list = ctk.CTkScrollableFrame(
            dialog,
            fg_color=self.colors["card"],
            border_color=self.colors["border"],
            border_width=1,
            corner_radius=12,
        )
        package_list.grid(row=1, column=0, sticky="nsew", padx=22)
        for package in packages:
            ctk.CTkLabel(
                package_list,
                text="{}\nPacote: {}".format(self.app_labels.get(package, package), package),
                anchor="w",
                font=("Segoe UI", 10),
                text_color=self.colors["text"],
            ).pack(fill="x", padx=12, pady=6)

        confirmed = {"value": False}

        def finish(value):
            confirmed["value"] = value
            dialog.destroy()

        actions = ctk.CTkFrame(dialog, fg_color="transparent")
        actions.grid(row=2, column=0, sticky="e", padx=22, pady=18)
        ctk.CTkButton(
            actions,
            text="Cancelar",
            command=lambda: finish(False),
            width=110,
            height=40,
            corner_radius=10,
            fg_color=self.colors["input"],
            hover_color="#4b4b4b",
            text_color=self.colors["text"],
        ).pack(side="right", padx=(8, 0))
        ctk.CTkButton(
            actions,
            text="Confirmar remoção",
            command=lambda: finish(True),
            width=170,
            height=40,
            corner_radius=10,
            fg_color=self.colors["danger"],
            hover_color="#b91c1c",
            text_color="#ffffff",
            font=("Segoe UI", 10, "bold"),
        ).pack(
            side="right"
        )
        dialog.protocol("WM_DELETE_WINDOW", lambda: finish(False))
        dialog.wait_window()
        return confirmed["value"]

    def _removal_finished(self, results, error):
        if error:
            self.status.set(error)
            messagebox.showerror("Erro na remoção", error, parent=self.root)
            return

        results, access_error, automatic = results
        succeeded = sum(1 for _package, success, _output in results if success)
        removed_names = [
            "{} ({})".format(self.app_labels.get(package, package), package)
            for package, success, _output in results
            if success
        ]
        details = "\n".join(
            "{} ({}): {}".format(self.app_labels.get(package, package), package, output)
            for package, success, output in results
            if not success
        )
        summary = "{} de {} app(s) removido(s).".format(succeeded, len(results))
        if automatic and removed_names:
            summary += "\n\nApps removidos automaticamente:\n" + "\n".join(
                "- " + name for name in removed_names
            )
        if access_error:
            summary += "\n\nProcesso interrompido: " + access_error
        if details:
            summary += "\n\nFalhas:\n" + details
        self.status.set(summary)
        messagebox.showinfo(
            "Remoção automática" if automatic else "Resultado",
            summary,
            parent=self.root,
        )
        if automatic and succeeded:
            for package, success, _output in results:
                if success:
                    self.app_list.delete(package)
            self.app_count.set("{} aplicativo(s)".format(len(self.app_list.get_children())))
        elif succeeded:
            self.scan_packages()

    def _start_task(self, status, work, callback):
        if self.busy:
            return
        self.busy = True
        self.status.set(status)
        self._refresh_auth_controls()

        def worker():
            try:
                self.results.put(("complete", callback, work(), None))
            except Exception as error:
                self.results.put(("complete", callback, None, str(error)))

        threading.Thread(target=worker, daemon=True).start()

    def _poll_results(self):
        try:
            while True:
                event = self.results.get_nowait()
                if event[0] == "scan_started":
                    self._scan_started(event[1])
                    continue
                if event[0] == "scan_progress":
                    self._app_scan_progress(*event[1:])
                    continue
                if event[0] == "scan_phase":
                    self.scan_progress_text.set(event[1])
                    continue
                _kind, callback, result, error = event
                self.busy = False
                self._refresh_auth_controls()
                callback(result, error)
        except queue.Empty:
            pass
        self.root.after(100, self._poll_results)


def main():
    ctk.set_appearance_mode("dark")
    ctk.set_default_color_theme("blue")
    root = ctk.CTk()
    AndroidCleaner(root)
    root.mainloop()


if __name__ == "__main__":
    main()
