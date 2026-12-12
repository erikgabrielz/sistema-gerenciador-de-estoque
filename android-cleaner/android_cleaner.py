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
import time
import tkinter as tk
import urllib.error
import urllib.parse
import urllib.request
import webbrowser
import zipfile
from concurrent.futures import ThreadPoolExecutor, as_completed
import customtkinter as ctk
from PIL import Image
from tkinter import filedialog, messagebox, ttk

import adware_rules
from adware_rules import assess_app, friendly_name, sort_assessed
from desktop_auth import (
    APP_DATA_NAME,
    clear_session,
    device_fingerprint,
    device_name,
    load_session,
    save_session,
)
from license_check import (
    CLOCK_SKEW_SECONDS,
    BrowserAuthorization,
    LicenseError,
    authorize_url,
    decode_license,
    remaining_text,
)


# Endereço da plataforma. Ordem: variável de ambiente MANUTENCAOPRO_SERVIDOR (testes com o XAMPP),
# arquivo servidor.txt ao lado do programa (para trocar de domínio sem gerar o .exe de novo) e o padrão.
# Trocar o endereço não libera o app: a licença continua tendo que ser assinada pela plataforma.
PLATFORM_URL = "https://manutencaopro.unaux.com"


def program_folder():
    if getattr(sys, "frozen", False):
        return os.path.dirname(os.path.abspath(sys.executable))
    return os.path.dirname(os.path.abspath(__file__))


def valid_server(value):
    value = (value or "").strip().rstrip("/")
    if re.fullmatch(r"https://[A-Za-z0-9.-]+(:\d+)?", value) or re.fullmatch(r"http://(localhost|127\.0\.0\.1)(:\d+)?", value):
        return value
    return ""


def resolve_server():
    from_env = valid_server(os.environ.get("MANUTENCAOPRO_SERVIDOR", ""))
    if from_env:
        return from_env
    try:
        with open(os.path.join(program_folder(), "servidor.txt"), encoding="utf-8-sig") as config_file:
            for line in config_file:
                line = line.strip()
                if line and not line.startswith("#"):
                    from_file = valid_server(line)
                    if from_file:
                        return from_file
                    break
    except OSError:
        pass
    return PLATFORM_URL


DEFAULT_SERVER = resolve_server()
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


def default_aapt_path(tool="aapt"):
    bundle_dir = getattr(sys, "_MEIPASS", os.path.dirname(os.path.abspath(__file__)))
    bundled_aapt = os.path.join(bundle_dir, "tools", tool + ".exe")
    if os.path.isfile(bundled_aapt):
        return bundled_aapt
    discovered_aapt = shutil.which(tool)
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
            candidate = os.path.join(build_tools, version, tool + ".exe")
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


def _raster_to_png_base64(image_data, background=None):
    try:
        with Image.open(io.BytesIO(image_data)) as image:
            image.load()
            image = image.convert("RGBA")
            if background:
                canvas = Image.new("RGBA", image.size, background)
                canvas.alpha_composite(image)
                image = canvas
            buffer = io.BytesIO()
            image.save(buffer, format="PNG")
            return base64.b64encode(buffer.getvalue()).decode("ascii")
    except (OSError, ValueError):
        return None


def find_launcher_icon(apk_path, aapt_output):
    """Ícone adaptativo (XML) não abre fora do Android: procura um PNG/WebP do mesmo ícone no APK."""
    names = set()
    for match in re.finditer(r"icon=['\"]([^'\"]+)['\"]", aapt_output or ""):
        names.add(os.path.splitext(match.group(1).rsplit("/", 1)[-1])[0])
    names.update({"ic_launcher", "ic_launcher_round", "app_icon", "icon"})
    raster = (".png", ".webp", ".jpg", ".jpeg")
    density_rank = {"xxxhdpi": 6, "xxhdpi": 5, "xhdpi": 4, "hdpi": 3, "mdpi": 2, "ldpi": 1}
    try:
        with zipfile.ZipFile(apk_path) as apk:
            candidates = []
            for entry in apk.namelist():
                if not entry.startswith("res/") or not entry.lower().endswith(raster):
                    continue
                stem = os.path.splitext(entry.rsplit("/", 1)[-1])[0]
                folder = entry.split("/")[1] if entry.count("/") >= 2 else ""
                if not folder.startswith(("mipmap", "drawable")):
                    continue
                density = next((rank for key, rank in density_rank.items() if key in folder), 0)
                if stem in names:
                    candidates.append((2, density, entry, False))
                elif stem.endswith("_foreground") and stem[: -len("_foreground")] in names:
                    candidates.append((1, density, entry, True))
            for _priority, _density, entry, is_foreground in sorted(candidates, reverse=True):
                icon = _raster_to_png_base64(apk.read(entry), "#ffffff" if is_foreground else None)
                if icon:
                    return icon
    except (OSError, zipfile.BadZipFile, KeyError):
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
    """Confere a licença assinada pela plataforma, sem acessar a internet."""
    if not token:
        raise RuntimeError("Entre pelo navegador para liberar o app neste computador.")
    decode_license(token, device_id)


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
    aapt2_path=None,
    failures=None,
):
    """Lê nome, ícone e permissões de cada app (baixa o APK e lê com o AAPT).

    failures (dict opcional) recebe o motivo de cada app que não pôde ser lido.
    """
    if failures is None:
        failures = {}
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

    def read_one_label(item, pull_timeout=120):
        package, remote_path = item
        with tempfile.TemporaryDirectory(prefix="android-cleaner-label-") as temp_dir:
            apk_path = os.path.join(temp_dir, "app.apk")
            try:
                result = run_adb(
                    adb_path,
                    ["-s", serial, "pull", remote_path, apk_path],
                    timeout=pull_timeout,
                )
            except RuntimeError as error:
                return package, None, None, None, "Não foi possível copiar o APK: {}".format(error)
            if result.returncode != 0 or not os.path.isfile(apk_path):
                detail = (result.stderr or result.stdout or "").strip().splitlines()
                return package, None, None, None, "O celular não liberou a cópia do APK{}".format(
                    ": " + detail[-1] if detail else "."
                )
            aapt_output = ""
            error_text = None
            for tool in (aapt_path, aapt2_path):
                if not tool or not os.path.isfile(tool):
                    continue
                try:
                    output = run_aapt(tool, apk_path)
                except RuntimeError as error:
                    error_text = str(error)
                    continue
                aapt_output = output
                # O AAPT antigo às vezes não entende APKs novos: tenta o AAPT2
                if parse_aapt_label(output, locale):
                    break
            if not aapt_output:
                return package, None, None, None, "Não foi possível ler o APK ({}).".format(error_text or "formato não reconhecido")
            label = parse_aapt_label(aapt_output, locale)
            icon_data = read_aapt_icon(apk_path, aapt_output) or find_launcher_icon(apk_path, aapt_output)
            reason = None if label else "O APK não informa um nome legível."
            return package, label, icon_data, parse_aapt_permissions(aapt_output), reason

    def store_result(package, label, icon_data, permissions, reason):
        cache_key = cache_keys[package]
        label = label or cached_labels.get(cache_key)
        if label:
            labels[package] = label
            cached_labels[cache_key] = label
            failures.pop(package, None)
        else:
            missing.append(package)
            failures[package] = reason or "Nome não encontrado."
        cached_icons[cache_key] = icon_data or ""
        if not icon_data:
            missing_icons.add(package)
        if permissions is not None:
            cached_permissions[cache_key] = permissions
            if permissions_callback:
                permissions_callback(package, permissions)
        report_progress(package, label, icon_data)

    if unresolved:
        retry = []
        with ThreadPoolExecutor(max_workers=min(3, len(unresolved))) as executor:
            futures = {executor.submit(read_one_label, item): item for item in unresolved}
            for future in as_completed(futures):
                package, label, icon_data, permissions, reason = future.result()
                # APK grande ou USB lento: tenta de novo depois, um por vez e com mais tempo
                if not label and reason and reason.startswith(("Não foi possível copiar", "O celular não liberou")):
                    retry.append(futures[future])
                    continue
                store_result(package, label, icon_data, permissions, reason)
        for item in retry:
            store_result(*read_one_label(item, pull_timeout=300))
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


def collect_adware_signals(adb_path, serial, warnings):
    """Lê do celular o que ajuda a separar adware de app comum. Tudo é opcional:
    se o Android não informar algo, aquele sinal só não é usado."""
    def shell(args, label, timeout=45):
        output, error = run_optional_adb(adb_path, serial, ["shell"] + args, label, timeout=timeout)
        return output if not error else None

    installers = adware_rules.parse_installers(shell(["pm", "list", "packages", "-3", "-i"], "Origem dos apps") or "")

    install_info = adware_rules.parse_install_info(shell(["dumpsys", "package", "--checkin"], "Datas de instalação", 60) or "")
    if not any(item.get("first_install") for item in install_info.values()):
        install_info = adware_rules.parse_install_info(shell(["dumpsys", "package", "packages"], "Datas de instalação", 90) or "")
    for package, data in install_info.items():
        if package not in installers and data.get("installer"):
            installers[package] = data["installer"]

    launcher_output = shell(
        ["cmd", "package", "query-activities", "--brief", "-a", "android.intent.action.MAIN", "-c", "android.intent.category.LAUNCHER"],
        "Apps com ícone",
    )
    launcher = adware_rules.parse_component_packages(launcher_output) if launcher_output else None
    if launcher is not None and not launcher:
        launcher = None

    overlay_output = shell(["appops", "query-op", "SYSTEM_ALERT_WINDOW", "allow"], "Sobreposição concedida")
    overlay = adware_rules.parse_package_lines(overlay_output) if overlay_output is not None else None

    accessibility = adware_rules.parse_component_packages(
        shell(["settings", "get", "secure", "enabled_accessibility_services"], "Acessibilidade") or ""
    )
    listeners = adware_rules.parse_component_packages(
        shell(["settings", "get", "secure", "enabled_notification_listeners"], "Acesso às notificações") or ""
    )
    admins = adware_rules.parse_component_packages(shell(["dumpsys", "device_policy"], "Administradores do dispositivo") or "")
    home_output = shell(
        ["cmd", "package", "resolve-activity", "--brief", "-a", "android.intent.action.MAIN", "-c", "android.intent.category.HOME"],
        "Tela inicial",
    ) or ""
    home = adware_rules.parse_component_packages(home_output.strip().splitlines()[-1] if home_output.strip() else "")

    safe_mode = False
    for prop in ("ro.sys.safemode", "persist.sys.safemode"):
        if (shell(["getprop", prop], "Modo de segurança", 10) or "").strip() == "1":
            safe_mode = True

    if launcher is None:
        warnings.append("Este Android não informou quais apps têm ícone; esse sinal não foi usado.")
    if not installers:
        warnings.append("Este Android não informou a origem dos apps; esse sinal não foi usado.")

    return {
        "installers": installers,
        "install_info": install_info,
        "launcher": launcher,
        "overlay": overlay,
        "accessibility": accessibility,
        "listeners": listeners,
        "admins": admins,
        "home": home,
        "safe_mode": safe_mode,
    }


class AndroidCleaner:
    FILTER_ORDER = ("suspeitos", "todos", "confiaveis")
    FILTER_LABELS = {"suspeitos": "Para revisar", "todos": "Todos", "confiaveis": "Confiáveis e de fábrica"}
    LEVEL_COLORS = {"alto": "#dc2626", "suspeito": "#d97706", "baixo": "#4b5563", "confiavel": "#166534", "fabrica": "#1e3a8a"}

    def __init__(self, root):
        self.root = root
        self.root.title("ManutençãoPro | Assistente Android")
        self.root.geometry("1120x760")
        self.root.minsize(940, 680)
        if sys.platform == "win32":
            self.root.state("zoomed")

        self.adb_path = tk.StringVar(value=default_adb_path())
        self.aapt_path = default_aapt_path()
        self.aapt2_path = default_aapt_path("aapt2")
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
            self.saved_session_error = "A licença salva pertence a outro computador. Entre pelo navegador."
            self.saved_session = None

        self.server = tk.StringVar(value=DEFAULT_SERVER)
        self.login_name = tk.StringVar(
            value=self.saved_session.get("login", "") if self.saved_session else ""
        )
        self.device = tk.StringVar()
        initial_status = self.device_id_error or self.saved_session_error or "Clique em \"Entrar pelo navegador\" para começar."
        self.status = tk.StringVar(value=initial_status)
        self.app_count = tk.StringVar(value="Aguardando análise")
        self.devices = {}
        self.app_labels = {}
        self.app_icons = {}
        self.app_risks = {}
        self.app_assessments = {}
        self.app_metrics = {}
        self.label_failures = {}
        self.all_packages = []
        self.device_labels = {}
        self.scan_progress_text = tk.StringVar(value="")
        self.results = queue.Queue()
        self.busy = False
        self.access_token = ""
        self.license_data = None
        self.auth_cancel = threading.Event()
        self.waiting_browser = False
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
        auth_content.grid_columnconfigure(0, weight=1)
        auth_actions = ctk.CTkFrame(auth_content, fg_color="transparent")
        auth_actions.grid(row=0, column=0, sticky="ew")
        ctk.CTkLabel(
            auth_actions,
            text=(
                "O navegador abre no sistema: entre com sua conta e confirme. A licença fica presa a este "
                "computador e vale por alguns dias, mesmo sem internet. Para usar em outro PC, peça a troca no sistema.\n"
                "Plataforma: " + re.sub(r"^https?://", "", DEFAULT_SERVER)
            ),
            font=("Segoe UI", 10),
            text_color=self.colors["muted"],
            wraplength=640,
            justify="left",
            anchor="w",
        ).pack(side="left", fill="x", expand=True, padx=(0, 12))
        self.cancel_auth_button = ctk.CTkButton(
            auth_actions,
            text="Cancelar",
            command=self.cancel_browser_login,
            width=108,
            height=40,
            corner_radius=10,
            fg_color=self.colors["input"],
            hover_color="#4b4b4b",
            text_color=self.colors["text"],
            font=("Segoe UI", 11, "bold"),
        )
        self.cancel_auth_button.pack(side="right", padx=(8, 0))
        self.login_button = ctk.CTkButton(
            auth_actions,
            text="Entrar pelo navegador",
            command=self.login,
            width=190,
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
            "Ligue a Depuração USB no celular, conecte o cabo e autorize este computador. Celular tomado por anúncios? Veja o passo a passo.",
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
            width=200,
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
            text="Passo a passo",
            command=self.show_adware_recovery_guide,
            width=120,
            height=40,
            corner_radius=10,
            fg_color=self.colors["input"],
            hover_color="#4b4b4b",
            text_color=self.colors["text"],
        )
        self.adware_help_button.grid(row=0, column=6, padx=(10, 0))

        list_card = ctk.CTkFrame(
            main,
            fg_color=self.colors["card"],
            border_color=self.colors["border"],
            border_width=1,
            corner_radius=18,
        )
        list_card.grid(row=3, column=0, sticky="nsew")
        list_card.columnconfigure(0, weight=1)
        list_card.rowconfigure(3, weight=1)

        # Cabeçalho da lista: título, contagem e progresso
        list_header = ctk.CTkFrame(list_card, fg_color="transparent")
        list_header.grid(row=0, column=0, sticky="ew", padx=18, pady=(12, 6))
        list_header.columnconfigure(0, weight=1)
        ctk.CTkLabel(
            list_header,
            text="Aplicativos do celular",
            font=("Segoe UI", 15, "bold"),
            text_color=self.colors["text"],
        ).grid(row=0, column=0, sticky="w")
        ctk.CTkLabel(
            list_header,
            text="Os mais arriscados aparecem primeiro. Clique em um app para ver o motivo e confira antes de remover.",
            font=("Segoe UI", 10),
            text_color=self.colors["muted"],
        ).grid(row=1, column=0, sticky="w", pady=(3, 0))
        ctk.CTkLabel(
            list_header,
            textvariable=self.scan_progress_text,
            font=("Segoe UI", 9),
            text_color=self.colors["muted"],
        ).grid(row=0, column=1, sticky="e", padx=(12, 0))
        self.scan_progress = ctk.CTkProgressBar(
            list_header,
            width=180,
            height=8,
            corner_radius=4,
            fg_color=self.colors["input"],
            progress_color=self.colors["accent"],
        )
        self.scan_progress.grid(row=0, column=2, sticky="e", padx=(10, 0))
        self.scan_progress.set(0)
        self.scan_progress.grid_remove()
        ctk.CTkLabel(
            list_header,
            textvariable=self.app_count,
            corner_radius=12,
            fg_color="#262626",
            text_color=self.colors["muted"],
            font=("Segoe UI", 9, "bold"),
        ).grid(row=0, column=3, rowspan=2, sticky="e", padx=(12, 0), ipadx=12, ipady=7)

        # Aviso do Modo de segurança
        self.safe_mode_banner = ctk.CTkLabel(
            list_card,
            text="✓ Celular em Modo de segurança: os anúncios ficam parados e os apps podem ser removidos com calma.",
            fg_color="#14361f",
            text_color="#86efac",
            corner_radius=10,
            font=("Segoe UI", 10, "bold"),
            anchor="w",
        )
        self.safe_mode_banner.grid(row=1, column=0, sticky="ew", padx=18, pady=(0, 6), ipadx=10, ipady=6)
        self.safe_mode_banner.grid_remove()

        # Filtros: suspeitos / todos / confiáveis, e busca
        toolbar = ctk.CTkFrame(list_card, fg_color="transparent")
        toolbar.grid(row=2, column=0, sticky="ew", padx=18, pady=(2, 8))
        toolbar.columnconfigure(1, weight=1)
        self.filter_mode = "suspeitos"
        self.filter_buttons = ctk.CTkSegmentedButton(
            toolbar,
            values=[self.FILTER_LABELS[key] for key in self.FILTER_ORDER],
            command=self._filter_changed,
            height=34,
            corner_radius=10,
            fg_color=self.colors["input"],
            selected_color=self.colors["accent"],
            selected_hover_color=self.colors["accent_hover"],
            unselected_color=self.colors["input"],
            unselected_hover_color="#4b4b4b",
            text_color=self.colors["text"],
            font=("Segoe UI", 10, "bold"),
        )
        self.filter_buttons.set(self.FILTER_LABELS["suspeitos"])
        self.filter_buttons.grid(row=0, column=0, sticky="w")
        self.search_entry = ctk.CTkEntry(
            toolbar,
            placeholder_text="Buscar por nome ou pacote",
            height=34,
            corner_radius=10,
            border_color=self.colors["border"],
            fg_color=self.colors["input"],
            text_color=self.colors["text"],
        )
        self.search_entry.grid(row=0, column=1, sticky="ew", padx=(12, 0))
        self.search_entry.bind("<KeyRelease>", lambda _event: self._render_app_list())

        # Lista (esquerda) e detalhes do app selecionado (direita)
        body = ctk.CTkFrame(list_card, fg_color="transparent")
        body.grid(row=3, column=0, sticky="nsew", padx=18)
        body.columnconfigure(0, weight=1)
        body.rowconfigure(0, weight=1)
        tree_host = ttk.Frame(body, style="TreeHost.TFrame")
        tree_host.grid(row=0, column=0, sticky="nsew")
        tree_host.columnconfigure(0, weight=1)
        tree_host.rowconfigure(0, weight=1)
        self.app_list = ttk.Treeview(
            tree_host,
            columns=("risk", "reasons", "origin", "installed"),
            show="tree headings",
            selectmode="extended",
            height=12,
        )
        self.app_list.heading("#0", text="APLICATIVO", anchor="w")
        self.app_list.heading("risk", text="RISCO", anchor="w")
        self.app_list.heading("reasons", text="POR QUÊ", anchor="w")
        self.app_list.heading("origin", text="ORIGEM", anchor="w")
        self.app_list.heading("installed", text="INSTALADO", anchor="w")
        self.app_list.column("#0", anchor="w", width=290, minwidth=200, stretch=True)
        self.app_list.column("risk", anchor="w", width=120, minwidth=110, stretch=False)
        self.app_list.column("reasons", anchor="w", width=300, minwidth=160, stretch=True)
        self.app_list.column("origin", anchor="w", width=170, minwidth=120, stretch=False)
        self.app_list.column("installed", anchor="w", width=100, minwidth=90, stretch=False)
        self.app_list.tag_configure("alto", foreground="#f87171")
        self.app_list.tag_configure("suspeito", foreground="#fbbf24")
        self.app_list.tag_configure("baixo", foreground=self.colors["text"])
        self.app_list.tag_configure("confiavel", foreground=self.colors["muted"])
        self.app_list.tag_configure("fabrica", foreground=self.colors["muted"])
        self.app_list.tag_configure("analisando", foreground=self.colors["muted"])
        self.app_list.grid(row=0, column=0, sticky="nsew")
        scrollbar = ttk.Scrollbar(tree_host, orient="vertical", command=self.app_list.yview)
        scrollbar.grid(row=0, column=1, sticky="ns")
        self.app_list.configure(yscrollcommand=scrollbar.set)
        self.app_list.bind("<<TreeviewSelect>>", lambda _event: self._show_app_details())

        self.details_panel = ctk.CTkScrollableFrame(
            body,
            width=320,
            fg_color="#191919",
            border_color=self.colors["border"],
            border_width=1,
            corner_radius=14,
        )
        self.details_panel.grid(row=0, column=1, sticky="ns", padx=(12, 0))
        self._show_app_details()

        list_actions = ctk.CTkFrame(list_card, fg_color="transparent")
        list_actions.grid(row=4, column=0, sticky="ew", padx=18, pady=(10, 12))
        self.select_all_button = ctk.CTkButton(
            list_actions,
            text="Selecionar alto risco",
            command=self.select_all,
            width=150,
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
            text="Reiniciar celular",
            command=self.reboot_device,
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
            badge = "LICENÇA ATIVA · {}".format(self.login_name.get())
            if self.license_data:
                badge += " · vence em " + remaining_text(self.license_data)
            self.account_badge.set(badge)
            self.auth_card.grid_remove()
        else:
            self.account_badge.set("MÓDULO DESKTOP")
            self.auth_card.grid(row=1, column=0, sticky="ew", pady=(0, 14))
        self._set_app_controls(enabled)
        self.login_button.configure(
            state="normal" if not self.busy and not self.access_token and bool(self.device_id) else "disabled"
        )
        self.cancel_auth_button.configure(state="normal" if self.waiting_browser else "disabled")
        self.logout_button.configure(state="normal" if enabled else "disabled")

    def login(self):
        server = self.server.get().strip()
        if not self.device_id:
            messagebox.showerror("Vínculo deste PC indisponível", self.device_id_error, parent=self.root)
            return
        if not server:
            messagebox.showinfo("Entrar", "Informe o endereço da plataforma.", parent=self.root)
            return
        try:
            license_url(server, "autorizar")
        except ValueError as error:
            messagebox.showerror("Endereço inválido", str(error), parent=self.root)
            return
        try:
            authorization = BrowserAuthorization(self.device_id)
        except OSError as error:
            messagebox.showerror("Entrar", "Não foi possível preparar a entrada pelo navegador: " + str(error), parent=self.root)
            return

        url = authorize_url(server, self.device_id, device_name(), authorization.port, authorization.state)
        self.auth_cancel = threading.Event()
        cancel = self.auth_cancel
        device_id = self.device_id

        def work():
            if not webbrowser.open(url):
                raise RuntimeError("Não consegui abrir o navegador. Copie este endereço no navegador: " + url)
            license_text, data = authorization.wait(cancel)
            session = {
                "server": server,
                "login": str(data.get("store_name") or "Loja")[:80],
                "token": license_text,
                "device_id": device_id,
                "last_seen": int(time.time()),
            }
            save_session(session)
            return session, data

        self.waiting_browser = True
        self._start_task("Aguardando você entrar e confirmar no navegador...", work, self._login_finished)

    def cancel_browser_login(self):
        self.auth_cancel.set()

    def _login_finished(self, result, error):
        self.waiting_browser = False
        if error:
            self.status.set(error)
            self._refresh_auth_controls()
            if "cancelada" not in error:
                messagebox.showerror("Acesso não liberado", error, parent=self.root)
            return

        session, data = result
        self._activate_session(session, data)
        self.status.set("App liberado neste PC. A licença vale por {}.".format(remaining_text(data)))
        self.refresh_devices()

    def _activate_session(self, session, data):
        self.saved_session = session
        self.license_data = data
        self.access_token = session["token"]
        self.login_name.set(session["login"])
        self._refresh_auth_controls()

    def resume_saved_session(self, show_errors=True):
        if not self.saved_session:
            self.status.set("Não há licença salva. Entre pelo navegador.")
            return

        session = dict(self.saved_session)
        if session["device_id"] != self.device_id:
            self.status.set("A licença salva pertence a outro computador. Entre pelo navegador.")
            return

        self.resume_errors = show_errors

        def work():
            now = int(time.time())
            last_seen = session.get("last_seen")
            if isinstance(last_seen, int) and now < last_seen - CLOCK_SKEW_SECONDS:
                raise LicenseError("A data do computador voltou no tempo. Acerte a data e a hora do Windows.")
            data = decode_license(session["token"], session["device_id"], now=now)
            session["last_seen"] = max(now, last_seen if isinstance(last_seen, int) else 0)
            try:
                save_session(session)
            except RuntimeError:
                pass
            return session, data

        self._start_task("Conferindo a licença deste PC...", work, self._resume_finished)

    def _resume_finished(self, result, error):
        if error:
            self.status.set(error)
            if self.resume_errors:
                messagebox.showwarning("Licença não validada", error, parent=self.root)
            return

        session, data = result
        self._activate_session(session, data)
        if data["exp"] - time.time() < 86400:
            self.status.set("Licença vence em {}. Saia e entre pelo navegador para renovar.".format(remaining_text(data)))
        else:
            self.status.set("Licença ativa neste PC por mais {}.".format(remaining_text(data)))
        self.refresh_devices()

    def logout(self):
        try:
            clear_session()
        except RuntimeError as error:
            messagebox.showerror("Não foi possível sair", error, parent=self.root)
            return

        self.access_token = ""
        self.license_data = None
        self.saved_session = None
        self._refresh_auth_controls()
        self.app_list.delete(*self.app_list.get_children())
        self.app_labels = {}
        self.app_count.set("Aguardando análise")
        self.device.set("")
        self.devices = {}
        self.device_combo.configure(values=[])
        self.status.set("Você saiu. Este PC continua vinculado à loja; para usar em outro, peça a troca no sistema.")

    def choose_adb(self):
        path = filedialog.askopenfilename(
            title="Selecione adb.exe",
            filetypes=[("ADB", "adb.exe"), ("Executáveis", "*.exe")],
        )
        if path:
            self.adb_path.set(path)
            self.refresh_devices()

    def show_adware_recovery_guide(self):
        """Passo a passo por marca: Modo de segurança, Opções do desenvolvedor e Depuração USB."""
        dialog = ctk.CTkToplevel(self.root)
        dialog.title("Passo a passo: celular com anúncios")
        dialog.geometry("720x620")
        dialog.minsize(560, 480)
        dialog.configure(fg_color=self.colors["background"])
        dialog.transient(self.root)
        ctk.CTkLabel(
            dialog,
            text=adware_rules.GUIDE_INTRO,
            wraplength=660,
            justify="left",
            font=("Segoe UI", 11),
            text_color=self.colors["text"],
        ).pack(fill="x", padx=22, pady=(20, 10))
        tabs = ctk.CTkTabview(
            dialog,
            fg_color=self.colors["card"],
            segmented_button_selected_color=self.colors["accent"],
            segmented_button_selected_hover_color=self.colors["accent_hover"],
        )
        tabs.pack(fill="both", expand=True, padx=22, pady=(0, 10))
        for brand, steps in adware_rules.GUIDE_STEPS.items():
            frame = ctk.CTkScrollableFrame(tabs.add(brand), fg_color="transparent")
            frame.pack(fill="both", expand=True)
            for title, body in steps + adware_rules.GUIDE_FINISH:
                ctk.CTkLabel(frame, text=title, font=("Segoe UI", 12, "bold"), text_color=self.colors["text"],
                             anchor="w").pack(fill="x", padx=8, pady=(10, 2))
                ctk.CTkLabel(frame, text=body, font=("Segoe UI", 10), text_color=self.colors["muted"],
                             wraplength=600, justify="left", anchor="w").pack(fill="x", padx=8)
        ctk.CTkButton(
            dialog,
            text="Fechar",
            command=dialog.destroy,
            width=110,
            height=36,
            corner_radius=10,
            fg_color=self.colors["input"],
            hover_color="#4b4b4b",
            text_color=self.colors["text"],
        ).pack(anchor="e", padx=22, pady=(0, 16))

    def _selected_serial(self):
        value = self.device.get().strip()
        return getattr(self, "device_labels", {}).get(value, value)

    def _device_changed(self, _event=None):
        serial = self._selected_serial()
        if serial:
            self.status.set(adware_rules.device_state_help(self.devices.get(serial, "")))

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
            return adware_rules.parse_device_list(result.stdout)

        self._start_task("Verificando dispositivos...", work, self._devices_loaded)

    def _devices_loaded(self, devices, error):
        if error:
            self.status.set(error)
            messagebox.showerror("Erro ao consultar ADB", error, parent=self.root)
            return

        # Aceita o formato antigo [(serial, estado)] e o novo [{serial, state, model}]
        devices = [
            item if isinstance(item, dict) else {"serial": item[0], "state": item[1], "model": ""}
            for item in devices
        ]
        state_text = {"device": "autorizado", "unauthorized": "falta autorizar", "offline": "sem resposta"}
        self.devices = {item["serial"]: item["state"] for item in devices}
        self.device_labels = {}
        for item in devices:
            name = item.get("model") or item["serial"]
            label = "{} · {}".format(name, state_text.get(item["state"], item["state"]))
            if label in self.device_labels:
                label = "{} ({})".format(label, item["serial"])
            self.device_labels[label] = item["serial"]
        labels = list(self.device_labels)
        self.device_combo.configure(values=labels)
        current = self._selected_serial()
        if current not in self.devices:
            authorized = [label for label, serial in self.device_labels.items() if self.devices[serial] == "device"]
            self.device.set(authorized[0] if len(authorized) == 1 else (labels[0] if labels else ""))
        else:
            self.device.set(next((label for label, serial in self.device_labels.items() if serial == current), ""))

        authorized_count = sum(1 for item in devices if item["state"] == "device")
        if authorized_count == 0:
            if devices:
                self.status.set(adware_rules.device_state_help(devices[0]["state"]))
            else:
                self.status.set(adware_rules.no_device_help())
        elif authorized_count > 1:
            self.status.set("Selecione o celular correto e clique em Analisar apps.")
        else:
            self.status.set("Celular autorizado. Clique em Analisar apps.")

    def scan_packages(self):
        if not self.access_token:
            messagebox.showinfo("Acesso necessário", "Entre na plataforma para validar o módulo.", parent=self.root)
            return
        serial = self._selected_serial()
        if not serial:
            messagebox.showinfo("Nenhum dispositivo", adware_rules.no_device_help(), parent=self.root)
            return
        if self.devices.get(serial) != "device":
            messagebox.showwarning(
                "Celular ainda não autorizado",
                adware_rules.device_state_help(self.devices.get(serial, "")),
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
            label_failures = {}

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
                        aapt2_path=getattr(self, "aapt2_path", None),
                        failures=label_failures,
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

            # Sinais de adware: origem, ícone, permissões concedidas, acessos especiais
            self.results.put(("scan_phase", "Verificando origem e comportamento dos apps..."))
            signals = collect_adware_signals(adb_path, serial, warnings)

            metrics = {}
            notification_counts = parsed_metrics["notifications"] or {}
            busy_counts = sorted((count for count in notification_counts.values() if count >= 3), reverse=True)
            high_threshold = busy_counts[max(0, len(busy_counts) // 10 - 1)] if busy_counts else None
            setup_time = adware_rules.factory_install_time(signals["install_info"], signals["installers"])
            assessments = {}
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
                install = signals["install_info"].get(package, {})
                installer = signals["installers"].get(package, install.get("installer"))
                first_install = install.get("first_install")
                preinstalled = bool(
                    not installer
                    and first_install
                    and setup_time
                    and abs((first_install - setup_time).total_seconds()) <= 6 * 3600
                )
                assessments[package] = assess_app({
                    "package": package,
                    "label": labels.get(package) or "",
                    "permissions": scan_permissions.get(package),
                    "installer": installer,
                    "preinstalled": preinstalled,
                    "has_launcher": (package in signals["launcher"]) if signals["launcher"] is not None else None,
                    "overlay_granted": (package in signals["overlay"]) if signals["overlay"] is not None else None,
                    "accessibility": package in signals["accessibility"],
                    "device_admin": package in signals["admins"],
                    "notification_listener": package in signals["listeners"],
                    "default_home": package in signals["home"],
                    "first_install": first_install,
                    "notifications_high": bool(
                        high_threshold and notification_counts.get(package, 0) >= high_threshold
                    ),
                })
                assessments[package]["first_install"] = first_install
                assessments[package]["installer"] = installer

            return {
                "packages": packages,
                "labels": labels,
                "metrics": metrics,
                "assessments": assessments,
                "label_failures": label_failures,
                "available": available,
                "warnings": warnings,
                "safe_mode": signals["safe_mode"],
            }

        self._start_task("Listando apps instalados pelo usuário...", work, self._packages_loaded)

    def _prepare_scan_ui(self):
        self.app_list.delete(*self.app_list.get_children())
        self.app_labels = {}
        self.app_icons = {}
        self.app_risks = {}
        self.app_assessments = {}
        self.app_metrics = {}
        self.label_failures = {}
        self.all_packages = []
        self.safe_mode_banner.grid_remove()
        self._show_app_details()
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
                text=friendly_name(package),
                image=self._letter_icon(friendly_name(package)),
                values=("Analisando...", "", "", ""),
                tags=("analisando",),
            )
        self.app_count.set("0 / {} apps".format(len(packages)))
        self.scan_progress_text.set("Carregando nomes e ícones...")
        self.scan_progress.set(0)

    def _create_app_icon(self, icon_data, size=28):
        if not icon_data:
            return None
        try:
            image = tk.PhotoImage(master=self.root, data=icon_data)
        except tk.TclError:
            return None
        scale = max(1, (max(image.width(), image.height()) + size - 1) // size)
        return image.subsample(scale, scale) if scale > 1 else image

    def _letter_icon(self, name, size=28):
        """Ícone com a inicial do app, quando o APK não tem um ícone que dê para mostrar."""
        cache = getattr(self, "_letter_icons", None)
        if cache is None:
            cache = self._letter_icons = {}
        letter = (name or "?").strip()[:1].upper() or "?"
        key = (letter, size)
        if key in cache:
            return cache[key]
        palette = ["#3b82f6", "#8b5cf6", "#ec4899", "#f59e0b", "#10b981", "#06b6d4", "#ef4444", "#64748b"]
        color = palette[ord(letter) % len(palette)]
        try:
            from PIL import ImageDraw, ImageFont
            image = Image.new("RGBA", (size, size), (0, 0, 0, 0))
            draw = ImageDraw.Draw(image)
            draw.rounded_rectangle((0, 0, size - 1, size - 1), radius=size // 4, fill=color)
            try:
                font = ImageFont.truetype("segoeuib.ttf", int(size * 0.55))
            except OSError:
                try:
                    font = ImageFont.load_default(size=int(size * 0.55))
                except TypeError:
                    font = ImageFont.load_default()
            draw.text((size / 2, size / 2), letter, fill="#ffffff", font=font, anchor="mm")
            buffer = io.BytesIO()
            image.save(buffer, format="PNG")
            photo = tk.PhotoImage(master=self.root, data=base64.b64encode(buffer.getvalue()).decode("ascii"))
        except (tk.TclError, OSError, ValueError, AttributeError):
            photo = ""
        cache[key] = photo
        return photo

    def _display_name(self, package):
        return self.app_labels.get(package) or friendly_name(package)

    def _app_scan_progress(self, completed, total, package, label, icon_data):
        if label:
            self.app_labels[package] = label
        if icon_data:
            image = self._create_app_icon(icon_data)
            if image:
                self.app_icons[package] = image
                if not hasattr(self, "app_icon_data"):
                    self.app_icon_data = {}
                self.app_icon_data[package] = icon_data
        if self.app_list.exists(package):
            self.app_list.item(
                package,
                text=self._display_name(package),
                image=self.app_icons.get(package) or self._letter_icon(self._display_name(package)),
            )
        self.app_count.set("{}/{} apps".format(completed, total))
        self.scan_progress_text.set("Carregando nomes e ícones...")
        self.scan_progress.set(completed / total if total else 0)

    def _finish_scan_progress(self):
        self.scan_progress_text.set("")
        self.scan_progress.set(0)
        self.scan_progress.grid_remove()

    # ---------- Lista organizada ----------

    def _filter_counts(self):
        counts = {"suspeitos": 0, "todos": len(self.all_packages), "confiaveis": 0}
        for package in self.all_packages:
            level = self.app_assessments.get(package, {}).get("level")
            if level in ("alto", "suspeito", "baixo"):
                counts["suspeitos"] += 1
            elif level in ("confiavel", "fabrica"):
                counts["confiaveis"] += 1
        return counts

    def _update_filter_labels(self):
        counts = self._filter_counts()
        labels = {key: "{} ({})".format(self.FILTER_LABELS[key], counts[key]) for key in self.FILTER_ORDER}
        self._filter_lookup = {value: key for key, value in labels.items()}
        self.filter_buttons.configure(values=[labels[key] for key in self.FILTER_ORDER])
        self.filter_buttons.set(labels[self.filter_mode])

    def _filter_changed(self, value):
        lookup = getattr(self, "_filter_lookup", {})
        self.filter_mode = lookup.get(value) or next(
            (key for key, label in self.FILTER_LABELS.items() if value.startswith(label)), "todos"
        )
        self._render_app_list()

    def _package_visible(self, package):
        level = self.app_assessments.get(package, {}).get("level")
        if self.filter_mode == "suspeitos" and level not in ("alto", "suspeito", "baixo"):
            return False
        if self.filter_mode == "confiaveis" and level not in ("confiavel", "fabrica"):
            return False
        term = (self.search_entry.get() if hasattr(self, "search_entry") else "").strip().casefold()
        if term and term not in self._display_name(package).casefold() and term not in package.casefold():
            return False
        return True

    def _render_app_list(self):
        if not self.all_packages:
            return
        selected = set(self.app_list.selection())
        self.app_list.delete(*self.app_list.get_children())
        visible = [package for package in self.all_packages if self._package_visible(package)]
        for package in visible:
            assessment = self.app_assessments.get(package, {})
            level = assessment.get("level", "baixo")
            first_install = assessment.get("first_install")
            reasons = assessment.get("reasons") or []
            self.app_list.insert(
                "",
                "end",
                iid=package,
                text=self._display_name(package),
                image=self.app_icons.get(package) or self._letter_icon(self._display_name(package)),
                values=(
                    "{} · {}".format(assessment.get("level_text", "—"), assessment.get("score", 0))
                    if level in ("alto", "suspeito", "baixo") and assessment.get("score")
                    else assessment.get("level_text", "—"),
                    " · ".join(reasons) if reasons else ("—" if level in ("confiavel", "fabrica") else "nenhum sinal"),
                    assessment.get("origin", "—"),
                    first_install.strftime("%d/%m/%Y") if first_install else "—",
                ),
                tags=(level,),
            )
        keep = [package for package in selected if self.app_list.exists(package)]
        if keep:
            self.app_list.selection_set(keep)
        shown = len(visible)
        total = len(self.all_packages)
        self.app_count.set("{} de {} apps".format(shown, total) if shown != total else "{} apps".format(total))
        if not visible and self.filter_mode == "suspeitos":
            self.status.set("Nenhum app para revisar. Veja a aba Todos para conferir a lista completa.")

    def _show_app_details(self):
        panel = self.details_panel
        for child in panel.winfo_children():
            child.destroy()
        selected = list(self.app_list.selection()) if self.all_packages else []

        def text(value, size=10, color=None, bold=False, pady=(0, 4)):
            ctk.CTkLabel(
                panel,
                text=value,
                font=("Segoe UI", size, "bold" if bold else "normal"),
                text_color=color or self.colors["text"],
                wraplength=290,
                justify="left",
                anchor="w",
            ).pack(fill="x", padx=12, pady=pady)

        if not selected:
            text("Detalhes do app", 13, bold=True, pady=(14, 4))
            text("Clique em um app da lista para ver por que ele foi marcado, de onde veio e quando foi instalado.", 10, self.colors["muted"])
            text("Cores da lista", 10, bold=True, pady=(14, 4))
            for level, label in (("alto", "Alto risco: remova se não reconhecer"), ("suspeito", "Suspeito: confira com o cliente"),
                                 ("baixo", "Baixo risco: provavelmente comum"), ("confiavel", "Confiável ou de fábrica")):
                ctk.CTkLabel(panel, text="  " + label, fg_color=self.LEVEL_COLORS[level], corner_radius=8, text_color="#ffffff",
                             font=("Segoe UI", 9, "bold"), anchor="w").pack(fill="x", padx=12, pady=2)
            return
        if len(selected) > 1:
            text("{} apps selecionados".format(len(selected)), 13, bold=True, pady=(14, 4))
            for package in selected[:12]:
                text("• " + self._display_name(package), 10, self.colors["muted"], pady=(0, 2))
            if len(selected) > 12:
                text("e mais {}...".format(len(selected) - 12), 10, self.colors["muted"])
            return

        package = selected[0]
        assessment = self.app_assessments.get(package, {})
        metrics = self.app_metrics.get(package, {})
        header = ctk.CTkFrame(panel, fg_color="transparent")
        header.pack(fill="x", padx=12, pady=(14, 6))
        icon_data = getattr(self, "app_icon_data", {}).get(package)
        icon = None
        if icon_data:
            try:
                icon = ctk.CTkImage(Image.open(io.BytesIO(base64.b64decode(icon_data))), size=(48, 48))
            except (OSError, ValueError):
                icon = None
        ctk.CTkLabel(header, text="" if icon else self._display_name(package)[:1].upper(), image=icon, width=48, height=48,
                     fg_color="transparent" if icon else "#3b82f6", corner_radius=12, font=("Segoe UI", 20, "bold"),
                     text_color="#ffffff").pack(side="left")
        names = ctk.CTkFrame(header, fg_color="transparent")
        names.pack(side="left", fill="x", expand=True, padx=(10, 0))
        ctk.CTkLabel(names, text=self._display_name(package), font=("Segoe UI", 13, "bold"), text_color=self.colors["text"],
                     wraplength=220, justify="left", anchor="w").pack(fill="x")
        ctk.CTkLabel(names, text=package, font=("Segoe UI", 9), text_color=self.colors["muted"], wraplength=220,
                     justify="left", anchor="w").pack(fill="x")
        level = assessment.get("level", "baixo")
        badge = assessment.get("level_text", "Sem análise")
        if level in ("alto", "suspeito", "baixo"):
            badge += " · pontuação {}".format(assessment.get("score", 0))
        ctk.CTkLabel(panel, text="  " + badge, fg_color=self.LEVEL_COLORS.get(level, "#4b5563"), corner_radius=8,
                     text_color="#ffffff", font=("Segoe UI", 10, "bold"), anchor="w").pack(fill="x", padx=12, pady=(4, 10))
        if package not in self.app_labels:
            reason = self.label_failures.get(package)
            text("Nome estimado pelo pacote." + (" Motivo: " + reason if reason else ""), 9, "#fbbf24")
        details = assessment.get("details") or []
        text("Por que", 11, bold=True, pady=(4, 2))
        if details:
            for line in details:
                text("• " + line, 10, self.colors["muted"], pady=(0, 3))
        else:
            text("Nenhum sinal de adware encontrado.", 10, self.colors["muted"])
        text("Informações", 11, bold=True, pady=(10, 2))
        first_install = assessment.get("first_install")
        info = [
            ("Origem", assessment.get("origin", "—")),
            ("Instalado em", first_install.strftime("%d/%m/%Y %H:%M") if first_install else "—"),
            ("Uso em primeiro plano", self._format_usage(metrics["usage"]) if metrics.get("usage") is not None else "—"),
            ("Notificações ativas", str(metrics["notifications"]) if metrics.get("notifications") is not None else "—"),
            ("Bateria estimada", (self._format_battery(metrics["battery"]) + " mAh") if metrics.get("battery") is not None else "—"),
        ]
        for label, value in info:
            row = ctk.CTkFrame(panel, fg_color="transparent")
            row.pack(fill="x", padx=12, pady=1)
            ctk.CTkLabel(row, text=label, font=("Segoe UI", 9), text_color=self.colors["muted"], anchor="w").pack(side="left")
            ctk.CTkLabel(row, text=value, font=("Segoe UI", 9, "bold"), text_color=self.colors["text"], anchor="e").pack(side="right")
        ctk.CTkButton(panel, text="Remover este app", command=lambda: self._remove_with_confirmation([package]), height=34,
                      corner_radius=10, fg_color=self.colors["danger"], hover_color="#b91c1c", text_color="#ffffff",
                      font=("Segoe UI", 10, "bold")).pack(fill="x", padx=12, pady=(14, 12))

    def _remove_with_confirmation(self, packages):
        if not self.access_token:
            messagebox.showinfo("Acesso necessário", "Entre na plataforma para validar o módulo.", parent=self.root)
            return
        if self.confirm_removal(packages):
            self._remove_packages(packages)

    def _packages_loaded(self, scan_result, error):
        if error:
            self._finish_scan_progress()
            self.status.set(error)
            messagebox.showerror("Erro ao listar apps", error, parent=self.root)
            return
        packages = scan_result["packages"]
        self.app_labels = scan_result["labels"]
        self.app_metrics = scan_result["metrics"]
        self.label_failures = scan_result.get("label_failures", {})
        self.app_assessments = scan_result.get("assessments") or {
            package: assess_app({"package": package, "label": self.app_labels.get(package, "")}) for package in packages
        }
        self.all_packages = sort_assessed(packages, self.app_assessments, self.app_labels)
        if scan_result.get("safe_mode"):
            self.safe_mode_banner.grid()
        else:
            self.safe_mode_banner.grid_remove()
        counts = self._filter_counts()
        # Sem nada para revisar, mostra a lista inteira
        self.filter_mode = "suspeitos" if counts["suspeitos"] else "todos"
        self._update_filter_labels()
        self._render_app_list()
        self._show_app_details()
        self._finish_scan_progress()

        high = sum(1 for package in packages if self.app_assessments[package]["level"] == "alto")
        if not packages:
            self.status.set("Nenhum app de usuário encontrado.")
        else:
            suspect = sum(1 for package in packages if self.app_assessments[package]["level"] == "suspeito")
            summary = "{} apps analisados: {} de alto risco, {} suspeito(s), {} confiável(is) ou de fábrica.".format(
                len(packages), high, suspect, counts["confiaveis"]
            )
            if self.label_failures:
                summary += " {} app(s) com nome estimado (clique para ver o motivo).".format(len(self.label_failures))
            if scan_result["warnings"]:
                summary += " Avisos: " + " ".join(scan_result["warnings"])
            self.status.set(summary)

        # Apps com "clean" no nome são removidos sozinhos, menos os confiáveis e os de fábrica
        matches = [
            package
            for package in clean_named_packages(packages, self.app_labels)
            if self.app_assessments[package]["level"] not in ("confiavel", "fabrica")
        ]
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
        """Seleciona os apps de alto risco que estão na lista."""
        high = [
            package
            for package in self.app_list.get_children()
            if self.app_assessments.get(package, {}).get("level") == "alto"
        ]
        if not high:
            messagebox.showinfo("Selecionar", "Nenhum app de alto risco na lista atual.", parent=self.root)
            return
        self.app_list.selection_set(high)

    def clear_selection(self):
        self.app_list.selection_remove(self.app_list.selection())

    def show_risk_details(self):
        self._show_app_details()

    def reboot_device(self):
        """Reinicia o celular (sai do Modo de segurança depois da limpeza)."""
        serial = self._selected_serial()
        if not serial or self.devices.get(serial) != "device":
            messagebox.showinfo("Nenhum celular", "Conecte e autorize um celular primeiro.", parent=self.root)
            return
        if not messagebox.askyesno(
            "Reiniciar celular",
            "Reiniciar o celular agora? Se ele estiver em Modo de segurança, volta ao modo normal. Nenhum dado é apagado.",
            parent=self.root,
        ):
            return
        adb_path = self.adb_path.get().strip()

        def work():
            result = run_adb(adb_path, ["-s", serial, "reboot"], timeout=30)
            if result.returncode != 0:
                raise RuntimeError((result.stderr or result.stdout).strip() or "O celular não aceitou o comando.")
            return True

        def done(_result, error):
            if error:
                self.status.set(error)
                messagebox.showerror("Reiniciar celular", error, parent=self.root)
            else:
                self.status.set("Celular reiniciando. Lembre de desligar a Depuração USB nas Opções do desenvolvedor depois da limpeza.")

        self._start_task("Reiniciando o celular...", work, done)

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
        serial = self._selected_serial()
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
