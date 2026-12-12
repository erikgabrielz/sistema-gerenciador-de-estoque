"""Licença do app assinada pela plataforma (RSA-2048, SHA-256).

A hospedagem do site bloqueia programas que não sejam navegador (proteção anti-robô),
então o app não conversa direto com o site: a pessoa entra pelo navegador, o site
assina uma licença presa a este computador e devolve para o app pelo endereço local
(127.0.0.1). O app confere a assinatura sozinho, sem precisar da internet, até a
licença vencer.
"""

import base64
import hashlib
import hmac
import html
import http.server
import json
import re
import secrets
import threading
import time
import urllib.parse

# Chave pública da plataforma. A chave privada correspondente fica só no banco do site.
LICENSE_PUBLIC_KEYS = [
    (
        int(
            "".join(
                (
    "bdc645dec6e8fcb3f669191fc553b79e70a91a834ecb303ce4c10865c40dd2f1"
    "9121461ec5eceb83776bbb04d2a2324228f2e97cafcf558e23c7b4240978b6de"
    "072ed21cd2ea0f0e6d949c630adea6992bc15e76028f2f092835256d8b514f84"
    "2666093064e29980b3185fd551b8da0f119a7f3e78fa22b1f646b9919afda459"
    "b8e19426458ea1e9cef284ed2da0c070b8b233eb946a4c3c5b2a05e3456ce488"
    "5539cab25296c2b1f01b8238677e0e66b01db48bf5ca9807da273eedb44f78c0"
    "4359c1fd3216f84999a6125d23341016a7a4e96af9105eb0666f854858e8fece"
    "51d2e72b39bd24b9d58e50af2800e90753506cac9409213a2329dfe980564acb"
                )
            ),
            16,
        ),
        65537,
    ),
]
LICENSE_MODULE = "android_cleaner"
# Tolerância para relógio do PC um pouco adiantado/atrasado em relação ao servidor.
CLOCK_SKEW_SECONDS = 10 * 60
SHA256_DIGEST_INFO = bytes.fromhex("3031300d060960864801650304020105000420")
LICENSE_PATTERN = re.compile(r"[A-Za-z0-9_-]{20,4000}\.[A-Za-z0-9_-]{300,700}")
STATE_PATTERN = re.compile(r"[a-f0-9]{32}")


class LicenseError(RuntimeError):
    pass


def _b64decode(value):
    padding = "=" * (-len(value) % 4)
    return base64.urlsafe_b64decode(value + padding)


def _rsa_pkcs1_sha256_valid(message, signature, public_key):
    modulus, exponent = public_key
    size = (modulus.bit_length() + 7) // 8
    if len(signature) != size:
        return False
    number = int.from_bytes(signature, "big")
    if number >= modulus:
        return False
    encoded = pow(number, exponent, modulus).to_bytes(size, "big")
    digest_info = SHA256_DIGEST_INFO + hashlib.sha256(message).digest()
    padding_length = size - len(digest_info) - 3
    if padding_length < 8:
        return False
    expected = b"\x00\x01" + b"\xff" * padding_length + b"\x00" + digest_info
    return hmac.compare_digest(encoded, expected)


def decode_license(license_text, device_id, now=None, public_keys=None):
    """Confere assinatura, computador e validade. Devolve os dados da licença."""
    if not isinstance(license_text, str) or not LICENSE_PATTERN.fullmatch(license_text):
        raise LicenseError("Licença do app inválida. Entre novamente pelo navegador.")
    payload_part, signature_part = license_text.split(".", 1)
    try:
        signature = _b64decode(signature_part)
    except (ValueError, TypeError):
        raise LicenseError("Licença do app inválida. Entre novamente pelo navegador.")

    keys = LICENSE_PUBLIC_KEYS if public_keys is None else public_keys
    message = payload_part.encode("ascii")
    if not any(_rsa_pkcs1_sha256_valid(message, signature, key) for key in keys):
        raise LicenseError("A licença não foi emitida pela plataforma ManutençãoPro.")

    try:
        data = json.loads(_b64decode(payload_part).decode("utf-8"))
    except (ValueError, UnicodeDecodeError):
        raise LicenseError("Licença do app ilegível. Entre novamente pelo navegador.")
    if not isinstance(data, dict) or data.get("v") != 1 or data.get("module") != LICENSE_MODULE:
        raise LicenseError("Esta licença não é do app de limpeza Android.")

    for field in ("store", "iat", "exp"):
        if not isinstance(data.get(field), int):
            raise LicenseError("Licença do app incompleta. Entre novamente pelo navegador.")
    if not isinstance(data.get("device"), str) or not hmac.compare_digest(data["device"], device_id or ""):
        raise LicenseError("Esta licença pertence a outro computador.")

    current = int(time.time() if now is None else now)
    if data["iat"] > current + CLOCK_SKEW_SECONDS:
        raise LicenseError("O relógio deste computador está atrasado. Acerte a data e a hora do Windows.")
    if data["exp"] <= current:
        raise LicenseError("A licença venceu. Clique em \"Entrar pelo navegador\" para renovar.")
    return data


def remaining_text(data, now=None):
    seconds = max(0, int(data["exp"] - (time.time() if now is None else now)))
    days = seconds // 86400
    if days >= 1:
        return "{} dia{}".format(days, "s" if days > 1 else "")
    hours = max(1, seconds // 3600)
    return "{} hora{}".format(hours, "s" if hours > 1 else "")


def authorize_url(server, device_id, device_name, port, state):
    query = urllib.parse.urlencode(
        {"device": device_id, "name": device_name[:100], "port": str(port), "state": state}
    )
    return server.strip().rstrip("/") + "/desktop/autorizar?" + query


_PAGE = """<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8">
<title>ManutençãoPro · Assistente Android</title>
<style>body{{font-family:Segoe UI,Arial,sans-serif;background:#161616;color:#f5f5f5;display:flex;
min-height:100vh;align-items:center;justify-content:center;margin:0}}main{{max-width:460px;padding:32px;
border-radius:14px;background:#222;text-align:center}}h1{{font-size:22px;color:{color}}}p{{color:#cfcfcf;line-height:1.5}}</style>
</head><body><main><h1>{title}</h1><p>{text}</p></main></body></html>"""


class BrowserAuthorization:
    """Servidor local temporário (só 127.0.0.1) que recebe a licença do navegador."""

    def __init__(self, device_id, timeout=300):
        self.device_id = device_id
        self.timeout = timeout
        self.state = secrets.token_hex(16)
        self.result = None
        self.error = None
        self._done = threading.Event()
        owner = self

        class Handler(http.server.BaseHTTPRequestHandler):
            def log_message(self, *_args):
                pass

            def do_GET(self):
                parsed = urllib.parse.urlparse(self.path)
                if parsed.path != "/retorno":
                    self.send_error(404)
                    return
                params = urllib.parse.parse_qs(parsed.query)
                title, text, color = owner._receive(
                    params.get("state", [""])[0],
                    params.get("license", [""])[0],
                    params.get("error", [""])[0],
                )
                body = _PAGE.format(title=html.escape(title), text=html.escape(text), color=color).encode("utf-8")
                self.send_response(200)
                self.send_header("Content-Type", "text/html; charset=utf-8")
                self.send_header("Content-Length", str(len(body)))
                self.send_header("Cache-Control", "no-store")
                self.end_headers()
                self.wfile.write(body)

        self._server = http.server.HTTPServer(("127.0.0.1", 0), Handler)
        self._server.timeout = 1
        self.port = self._server.server_address[1]

    def _receive(self, state, license_text, error):
        if self._done.is_set():
            return "Pode fechar esta aba", "O app já recebeu a resposta.", "#9ca3af"
        if not STATE_PATTERN.fullmatch(state or "") or not hmac.compare_digest(state, self.state):
            return "Pedido não reconhecido", "Volte ao app e clique de novo em \"Entrar pelo navegador\".", "#f87171"
        if error:
            self.error = error[:300]
            self._done.set()
            return "Não autorizado", self.error, "#f87171"
        try:
            self.result = (license_text, decode_license(license_text, self.device_id))
        except LicenseError as problem:
            self.error = str(problem)
            self._done.set()
            return "Não autorizado", self.error, "#f87171"
        self._done.set()
        return "Pronto!", "O app foi liberado neste computador. Pode fechar esta aba e voltar ao app.", "#4ade80"

    def wait(self, cancelled=None):
        """Espera a resposta do navegador. Devolve (licença, dados) ou levanta LicenseError."""
        deadline = time.monotonic() + self.timeout
        try:
            while not self._done.is_set():
                if time.monotonic() > deadline:
                    raise LicenseError("O tempo para entrar pelo navegador acabou. Tente de novo.")
                if cancelled is not None and cancelled.is_set():
                    raise LicenseError("Entrada pelo navegador cancelada.")
                self._server.handle_request()
        finally:
            self._server.server_close()
        if self.error:
            raise LicenseError(self.error)
        return self.result
