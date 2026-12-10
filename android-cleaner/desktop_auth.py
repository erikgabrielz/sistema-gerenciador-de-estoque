import ctypes
import hashlib
import json
import os
import platform
import tempfile
from ctypes import wintypes

try:
    import winreg
except ImportError:
    winreg = None


APP_DATA_NAME = "ManutencaoPro\\AndroidCleaner"
DPAPI_UI_FORBIDDEN = 0x1


class DataBlob(ctypes.Structure):
    _fields_ = [
        ("cbData", wintypes.DWORD),
        ("pbData", ctypes.POINTER(ctypes.c_byte)),
    ]


def device_fingerprint():
    if os.name != "nt" or winreg is None:
        raise RuntimeError("A vinculação do computador só está disponível no Windows.")

    try:
        with winreg.OpenKey(
            winreg.HKEY_LOCAL_MACHINE,
            r"SOFTWARE\Microsoft\Cryptography",
            0,
            winreg.KEY_READ | getattr(winreg, "KEY_WOW64_64KEY", 0),
        ) as key:
            machine_guid, _kind = winreg.QueryValueEx(key, "MachineGuid")
    except OSError as error:
        raise RuntimeError("Não foi possível identificar este computador no Windows: " + str(error))

    if not isinstance(machine_guid, str) or not machine_guid.strip():
        raise RuntimeError("O Windows não forneceu um identificador válido para este computador.")

    value = "ManutencaoPro.AndroidCleaner.v1:" + machine_guid.strip().lower()
    return hashlib.sha256(value.encode("utf-8")).hexdigest()


def device_name():
    return (platform.node().strip() or "Este computador")[:100]


def _dpapi(data, protect):
    if os.name != "nt":
        raise RuntimeError("O armazenamento protegido só está disponível no Windows.")

    crypt32 = ctypes.WinDLL("Crypt32.dll", use_last_error=True)
    kernel32 = ctypes.WinDLL("Kernel32.dll", use_last_error=True)
    data_buffer = ctypes.create_string_buffer(data, len(data))
    input_blob = DataBlob(
        len(data),
        ctypes.cast(data_buffer, ctypes.POINTER(ctypes.c_byte)),
    )
    output_blob = DataBlob()

    if protect:
        function = crypt32.CryptProtectData
        function.argtypes = [
            ctypes.POINTER(DataBlob),
            wintypes.LPCWSTR,
            ctypes.POINTER(DataBlob),
            ctypes.c_void_p,
            ctypes.c_void_p,
            wintypes.DWORD,
            ctypes.POINTER(DataBlob),
        ]
        succeeded = function(
            ctypes.byref(input_blob),
            "ManutencaoPro Android Cleaner",
            None,
            None,
            None,
            DPAPI_UI_FORBIDDEN,
            ctypes.byref(output_blob),
        )
    else:
        function = crypt32.CryptUnprotectData
        function.argtypes = [
            ctypes.POINTER(DataBlob),
            ctypes.c_void_p,
            ctypes.POINTER(DataBlob),
            ctypes.c_void_p,
            ctypes.c_void_p,
            wintypes.DWORD,
            ctypes.POINTER(DataBlob),
        ]
        succeeded = function(
            ctypes.byref(input_blob),
            None,
            None,
            None,
            None,
            DPAPI_UI_FORBIDDEN,
            ctypes.byref(output_blob),
        )

    if not succeeded:
        error = ctypes.get_last_error()
        raise RuntimeError("O Windows não conseguiu proteger a sessão (erro {}).".format(error))

    try:
        return ctypes.string_at(output_blob.pbData, output_blob.cbData)
    finally:
        kernel32.LocalFree.argtypes = [ctypes.c_void_p]
        kernel32.LocalFree.restype = ctypes.c_void_p
        kernel32.LocalFree(output_blob.pbData)


def _session_path():
    base = os.environ.get("LOCALAPPDATA")
    if not base:
        raise RuntimeError("A pasta de dados local do Windows não está disponível.")
    return os.path.join(base, APP_DATA_NAME, "session.dat")


def save_session(session):
    path = _session_path()
    folder = os.path.dirname(path)
    os.makedirs(folder, exist_ok=True)
    payload = json.dumps(session, ensure_ascii=False).encode("utf-8")
    encrypted = _dpapi(payload, True)
    temporary_path = None

    try:
        with tempfile.NamedTemporaryFile(dir=folder, delete=False) as temporary_file:
            temporary_path = temporary_file.name
            temporary_file.write(encrypted)
            temporary_file.flush()
            os.fsync(temporary_file.fileno())
        os.replace(temporary_path, path)
    except OSError as error:
        if temporary_path and os.path.exists(temporary_path):
            os.remove(temporary_path)
        raise RuntimeError("Não foi possível salvar a sessão protegida: " + str(error))


def load_session():
    path = _session_path()
    if not os.path.isfile(path):
        return None

    try:
        with open(path, "rb") as session_file:
            encrypted = session_file.read()
        payload = _dpapi(encrypted, False)
        session = json.loads(payload.decode("utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError, RuntimeError) as error:
        raise RuntimeError("A sessão salva não pôde ser recuperada. Entre novamente: " + str(error))

    required = ("server", "login", "token", "device_id")
    if not isinstance(session, dict) or any(not isinstance(session.get(key), str) or not session[key] for key in required):
        raise RuntimeError("A sessão salva está incompleta. Entre novamente.")

    return session


def clear_session():
    path = _session_path()
    try:
        if os.path.isfile(path):
            os.remove(path)
    except OSError as error:
        raise RuntimeError("Não foi possível apagar a sessão salva: " + str(error))
