"""Triagem de adware: dados lidos pelo ADB e pontuação explicável.

Nada aqui fala com o celular. As funções recebem o texto que o ADB devolveu
e devolvem dados simples, para poderem ser testadas sem aparelho.
"""

import re
from datetime import datetime, timezone

PACKAGE_RE = r"[A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+)+"

# ---------------------------------------------------------------------------
# Apps conhecidos
# ---------------------------------------------------------------------------

# Nome amigável de apps comuns: usado quando o nome real não pôde ser lido do APK
FRIENDLY_NAMES = {
    "com.whatsapp": "WhatsApp",
    "com.whatsapp.w4b": "WhatsApp Business",
    "com.facebook.katana": "Facebook",
    "com.facebook.lite": "Facebook Lite",
    "com.facebook.orca": "Messenger",
    "com.facebook.mlite": "Messenger Lite",
    "com.instagram.android": "Instagram",
    "com.instagram.barcelona": "Threads",
    "com.zhiliaoapp.musically": "TikTok",
    "com.ss.android.ugc.trill": "TikTok",
    "com.zhiliaoapp.musically.go": "TikTok Lite",
    "com.ss.android.ugc.tiktok.lite": "TikTok Lite",
    "com.kwai.video": "Kwai",
    "com.twitter.android": "X (Twitter)",
    "org.telegram.messenger": "Telegram",
    "com.snapchat.android": "Snapchat",
    "com.pinterest": "Pinterest",
    "com.linkedin.android": "LinkedIn",
    "com.discord": "Discord",
    "com.spotify.music": "Spotify",
    "com.netflix.mediaclient": "Netflix",
    "com.amazon.avod.thirdpartyclient": "Prime Video",
    "com.disney.disneyplus": "Disney+",
    "com.hbo.hbonow": "Max",
    "com.wbd.stream": "Max",
    "com.globo.globotv": "Globoplay",
    "com.mercadolibre": "Mercado Livre",
    "com.mercadopago.wallet": "Mercado Pago",
    "com.shopee.br": "Shopee",
    "com.amazon.mShop.android.shopping": "Amazon",
    "com.alibaba.aliexpresshd": "AliExpress",
    "com.zzkko": "SHEIN",
    "com.einnovation.temu": "Temu",
    "br.com.brainweb.ifood": "iFood",
    "com.ubercab": "Uber",
    "com.ubercab.eats": "Uber Eats",
    "com.taxis99": "99",
    "com.waze": "Waze",
    "com.nu.production": "Nubank",
    "com.picpay": "PicPay",
    "br.com.intermedium": "Banco Inter",
    "com.itau": "Itaú",
    "br.com.bb.android": "Banco do Brasil",
    "com.bradesco": "Bradesco",
    "br.gov.caixa.tem": "CAIXA Tem",
    "br.com.gabba.Caixa": "CAIXA",
    "com.santander.app": "Santander",
    "com.c6bank.app": "C6 Bank",
    "br.com.uol.ps.myaccount": "PagBank",
    "br.gov.meugovbr": "gov.br",
    "br.gov.dataprev.meuinss": "Meu INSS",
    "br.gov.caixa.fgts.trabalhador": "FGTS",
    "br.gov.serpro.cnhe": "Carteira Digital de Trânsito",
    "com.google.android.youtube": "YouTube",
    "com.google.android.apps.youtube.music": "YouTube Music",
    "com.google.android.gm": "Gmail",
    "com.google.android.apps.maps": "Google Maps",
    "com.google.android.apps.photos": "Google Fotos",
    "com.google.android.apps.docs": "Google Drive",
    "com.google.android.apps.messaging": "Mensagens",
    "com.android.chrome": "Chrome",
    "com.microsoft.teams": "Microsoft Teams",
    "com.microsoft.office.outlook": "Outlook",
    "com.microsoft.office.officehubrow": "Microsoft 365",
    "com.opera.browser": "Opera",
    "com.opera.mini.native": "Opera Mini",
    "org.mozilla.firefox": "Firefox",
    "com.brave.browser": "Brave",
    "com.duolingo": "Duolingo",
    "com.canva.editor": "Canva",
    "com.capcut.editor": "CapCut",
    "com.lemon.lvoverseas": "CapCut",
    "com.roblox.client": "Roblox",
    "com.dts.freefireth": "Free Fire",
    "com.dts.freefiremax": "Free Fire MAX",
    "com.mojang.minecraftpe": "Minecraft",
    "com.supercell.clashofclans": "Clash of Clans",
    "com.king.candycrushsaga": "Candy Crush",
    "com.truecaller": "Truecaller",
    "com.cpuid.cpu_z": "CPU-Z",
}

# Pacotes confiáveis exatos (além dos nomes acima)
TRUSTED_PACKAGES = set(FRIENDLY_NAMES) | {
    "com.google.android.gms",
    "com.android.vending",
}

# Empresas e órgãos conhecidos (prefixo do pacote)
TRUSTED_PREFIXES = (
    "com.google.", "com.android.", "com.microsoft.", "com.facebook.", "com.instagram.",
    "com.whatsapp", "com.amazon.", "com.netflix.", "com.spotify.", "com.mercadolibre",
    "com.mercadopago.", "br.gov.", "com.itau", "br.com.itau", "com.bradesco", "br.com.bradesco",
    "br.com.bb.", "com.santander", "br.com.santander", "br.com.gabba.", "br.gov.caixa",
    "com.nu.", "br.com.intermedium", "com.picpay", "com.c6bank", "com.globo.",
)

# Fabricantes e operadoras: apps que vêm no aparelho (Samsung, Motorola, Xiaomi...)
OEM_PREFIXES = (
    "com.samsung.", "com.sec.", "com.osp.", "com.motorola.", "com.lenovo.", "com.miui.",
    "com.xiaomi.", "com.mi.", "com.huawei.", "com.hihonor.", "com.honor.", "com.lge.",
    "com.lg.", "com.oppo.", "com.coloros.", "com.heytap.", "com.oplus.", "com.realme.",
    "com.vivo.", "com.bbk.", "com.iqoo.", "com.asus.", "com.hmdglobal.", "com.evenwell.",
    "com.sonymobile.", "com.sony.", "com.tcl.", "com.zte.", "com.transsion.", "com.infinix.",
    "com.positivo.", "br.com.positivo.", "br.com.multilaser.", "com.multilaser.",
    "com.claro.", "br.com.claro.", "br.com.timbrasil.", "br.com.tim.", "com.vivo.meuvivo",
    "br.com.vivo.", "br.com.oi.", "com.qualcomm.", "com.mediatek.",
)

# Lojas: Play Store e lojas dos fabricantes
PLAY_STORE = "com.android.vending"
OEM_STORES = {
    "com.sec.android.app.samsungapps": "Galaxy Store",
    "com.xiaomi.mipicks": "GetApps (Xiaomi)",
    "com.xiaomi.market": "GetApps (Xiaomi)",
    "com.huawei.appmarket": "AppGallery",
    "com.heytap.market": "App Market",
    "com.oppo.market": "App Market",
    "com.bbk.appstore": "V-Appstore",
    "com.amazon.venezia": "Amazon Appstore",
    "com.motorola.ccc.ota": "Motorola",
}

# Quem instala APK baixado (navegador, gerenciador de arquivos, mensageiros)
SIDELOAD_INSTALLERS = (
    "com.google.android.packageinstaller", "com.android.packageinstaller",
    "com.samsung.android.packageinstaller", "com.miui.packageinstaller",
    "com.android.chrome", "com.sec.android.app.sbrowser", "com.opera.", "com.UCMobile",
    "com.uc.browser", "org.mozilla.", "com.brave.browser", "com.mi.android.globalFileexplorer",
    "com.google.android.apps.nbu.files", "com.sec.android.app.myfiles", "com.whatsapp",
    "org.telegram.messenger", "com.android.documentsui", "com.android.shell",
)

# Palavras comuns em apps "utilitários" que viram adware
GENERIC_NAME_WORDS = (
    "clean", "cleaner", "limpador", "limpeza", "booster", "boost", "acelerador", "otimizador",
    "optimizer", "otimizar", "battery saver", "economia de bateria", "bateria", "cooler",
    "resfriador", "junk", "lixo", "speed up", "turbo", "flashlight", "lanterna", "qr code",
    "qr scanner", "leitor de qr", "wallpaper", "papel de parede", "free vpn", "vpn grátis",
    "antivirus", "antivírus", "virus cleaner", "phone master", "file master", "launcher",
)

LEVELS = {
    "alto": "Alto risco",
    "suspeito": "Suspeito",
    "baixo": "Baixo risco",
    "confiavel": "Confiável",
    "fabrica": "De fábrica",
}

# ---------------------------------------------------------------------------
# Nomes
# ---------------------------------------------------------------------------

_GENERIC_SEGMENTS = {
    "com", "br", "org", "net", "io", "app", "apps", "android", "mobile", "free", "pro",
    "lite", "global", "main", "client", "release", "prod", "production", "co", "me",
}


def is_trusted_package(package):
    return package in TRUSTED_PACKAGES or package.startswith(TRUSTED_PREFIXES)


def is_oem_package(package):
    return package.startswith(OEM_PREFIXES)


def friendly_name(package):
    """Nome conhecido do app, ou um nome legível montado a partir do pacote."""
    if package in FRIENDLY_NAMES:
        return FRIENDLY_NAMES[package]
    segments = [s for s in package.split(".") if s and s.lower() not in _GENERIC_SEGMENTS]
    if not segments:
        return package
    # O último pedaço costuma ser o app; se for curto demais, junta com o anterior
    chosen = segments[-1]
    if len(chosen) <= 3 and len(segments) > 1:
        chosen = segments[-2] + " " + chosen
    words = re.sub(r"([a-z])([A-Z])", r"\1 \2", chosen.replace("_", " ").replace("-", " "))
    words = re.sub(r"(\D)(\d)", r"\1 \2", words)
    return " ".join(word[:1].upper() + word[1:] for word in words.split() if word)


# ---------------------------------------------------------------------------
# Leitura do que o ADB devolve
# ---------------------------------------------------------------------------

def parse_device_list(output):
    """`adb devices -l` -> [{serial, state, model, product, transport}]"""
    devices = []
    for line in output.splitlines()[1:]:
        fields = line.split()
        if len(fields) < 2:
            continue
        info = {"serial": fields[0], "state": fields[1], "model": "", "product": "", "device": ""}
        # "no permissions (...)" vem como várias palavras
        if fields[1] == "no" and len(fields) > 2 and fields[2].startswith("permissions"):
            info["state"] = "no permissions"
        for field in fields[2:]:
            if ":" in field:
                key, value = field.split(":", 1)
                if key in ("model", "product", "device"):
                    info[key] = value.replace("_", " ")
        devices.append(info)
    return devices


def device_state_help(state):
    """O que fazer em cada situação do aparelho no ADB."""
    return {
        "device": "Celular autorizado. Clique em Analisar apps.",
        "unauthorized": (
            "Falta autorizar este computador: desbloqueie o celular e toque em 'Permitir' no aviso "
            "'Permitir depuração USB?'. Se o aviso não aparecer, desconecte e conecte o cabo de novo; "
            "em Opções do desenvolvedor, use 'Revogar autorizações de depuração USB' e tente outra vez."
        ),
        "offline": (
            "O celular está conectado, mas não respondeu. Desconecte e conecte o cabo, desbloqueie a tela "
            "e clique em Atualizar."
        ),
        "no permissions": (
            "O Windows não liberou o acesso ao celular. Instale o driver USB do fabricante e conecte de novo."
        ),
        "recovery": "O celular está no modo de recuperação. Reinicie-o normalmente.",
        "sideload": "O celular está no modo de recuperação (sideload). Reinicie-o normalmente.",
        "bootloader": "O celular está no modo fastboot/bootloader. Reinicie-o normalmente.",
    }.get(state, "Situação do celular: {}. Desconecte e conecte o cabo de novo.".format(state))


def no_device_help():
    return (
        "O celular não apareceu. Confira: 1) a Depuração USB está ligada (Opções do desenvolvedor); "
        "2) o cabo transfere dados (alguns só carregam); 3) em Samsung com One UI 6 ou mais novo, "
        "desligue o 'Bloqueador automático' (Configurações > Segurança e privacidade), "
        "senão a depuração USB fica bloqueada; 4) o celular está desbloqueado. Depois clique em Atualizar."
    )


def parse_installers(output):
    """`pm list packages -3 -i` -> {pacote: instalador ou ''}"""
    result = {}
    for line in output.splitlines():
        match = re.match(r"\s*package:(" + PACKAGE_RE + r")\s+installer=(\S*)", line)
        if match:
            installer = match.group(2)
            result[match.group(1)] = "" if installer in ("null", "") else installer
    return result


def parse_component_packages(output):
    """Listas de componentes ("pkg/.Classe") -> conjunto de pacotes."""
    packages = set()
    for match in re.finditer(r"(?:^|[\s:{,])(" + PACKAGE_RE + r")/", output or ""):
        packages.add(match.group(1))
    return packages


def parse_package_lines(output):
    """Uma lista simples de pacotes (um por linha, com ou sem "package:")."""
    packages = set()
    for line in (output or "").splitlines():
        value = line.strip()
        if value.startswith("package:"):
            value = value[len("package:"):]
        value = value.split()[0] if value.split() else ""
        if re.fullmatch(PACKAGE_RE, value):
            packages.add(value)
    return packages


def _parse_time(value):
    value = value.strip()
    if value.isdigit():
        number = int(value)
        if number <= 0:
            return None
        return datetime.fromtimestamp(number / 1000 if number > 10**11 else number, tz=timezone.utc).replace(tzinfo=None)
    for pattern in ("%Y-%m-%d %H:%M:%S", "%Y-%m-%d %H:%M"):
        try:
            return datetime.strptime(value[:19], pattern)
        except ValueError:
            continue
    return None


def parse_install_info(output):
    """Data de instalação e instalador a partir do `dumpsys package` (formato normal ou --checkin).

    -> {pacote: {"first_install": datetime|None, "last_update": datetime|None, "installer": str|None}}
    """
    info = {}
    current = None
    for raw in (output or "").splitlines():
        line = raw.strip()
        if line.startswith("pkg,"):
            parts = line.split(",")
            if len(parts) >= 5 and re.fullmatch(PACKAGE_RE, parts[1]):
                info[parts[1]] = {
                    "first_install": _parse_time(parts[3]),
                    "last_update": _parse_time(parts[4]),
                    "installer": (parts[5] if len(parts) > 5 and parts[5] not in ("", "null") else None),
                }
            continue
        header = re.match(r"Package \[(" + PACKAGE_RE + r")\]", line)
        if header:
            current = header.group(1)
            info.setdefault(current, {"first_install": None, "last_update": None, "installer": None})
            continue
        if not current:
            continue
        if line.startswith("firstInstallTime="):
            info[current]["first_install"] = _parse_time(line.split("=", 1)[1])
        elif line.startswith("lastUpdateTime="):
            info[current]["last_update"] = _parse_time(line.split("=", 1)[1])
        elif line.startswith("installerPackageName=") or line.startswith("installInitiatingPackageName="):
            value = line.split("=", 1)[1].strip()
            if value and value != "null" and not info[current]["installer"]:
                info[current]["installer"] = value
    return info


def factory_install_time(install_info, installers):
    """Momento em que o aparelho foi configurado: a instalação mais antiga de um app sem loja."""
    times = [
        data["first_install"]
        for package, data in install_info.items()
        if data.get("first_install")
        and data["first_install"].year >= 2012
        and not installers.get(package)
    ]
    return min(times) if times else None


# ---------------------------------------------------------------------------
# Pontuação
# ---------------------------------------------------------------------------

def installer_kind(package, installer, preinstalled):
    """-> (tipo, texto). Tipos: play, loja, fabrica, apk, desconhecida"""
    if preinstalled:
        return "fabrica", "De fábrica"
    if installer == PLAY_STORE:
        return "play", "Play Store"
    if installer in OEM_STORES:
        return "loja", OEM_STORES[installer]
    if installer and installer.startswith(SIDELOAD_INSTALLERS):
        return "apk", "APK (fora da loja)"
    if installer:
        return "desconhecida", "Instalado por " + installer
    return "desconhecida", "Origem desconhecida"


def assess_app(app, now=None):
    """Pontua um app. `app` é um dict com o que foi possível ler:

    package, label, permissions (lista ou None), installer (str ou None),
    preinstalled (bool), has_launcher (bool ou None), overlay_granted (bool ou None),
    accessibility, device_admin, notification_listener, default_home (bool),
    first_install (datetime ou None), notifications (int ou None), notifications_high (bool)

    -> {"score", "level", "level_text", "reasons" (curtos), "details" (frases), "origin", "origin_kind"}
    """
    now = now or datetime.now()
    package = app["package"]
    label = (app.get("label") or "").casefold()
    permissions = set(app.get("permissions") or [])
    kind, origin = installer_kind(package, app.get("installer"), app.get("preinstalled"))
    trusted = is_trusted_package(package)
    oem = is_oem_package(package)

    score = 0
    reasons = []
    details = []

    def add(points, short, text):
        nonlocal score
        score += points
        reasons.append(short)
        details.append(text)

    # Origem
    if kind == "apk":
        add(35, "fora da loja", "Instalado por um APK baixado (navegador, arquivos ou mensagem), fora da Play Store.")
    elif kind == "desconhecida" and not oem:
        add(20, "origem desconhecida", "Não foi instalado pela Play Store nem pela loja do fabricante.")

    # Comportamento
    if app.get("device_admin"):
        add(30, "administrador", "É administrador do dispositivo (dificulta a desinstalação).")
    if app.get("accessibility"):
        add(30, "acessibilidade", "Tem um serviço de acessibilidade ligado (pode ler e tocar na tela).")
    if app.get("default_home"):
        add(20, "tela inicial", "Está configurado como tela inicial do celular.")
    if app.get("has_launcher") is False:
        add(25, "sem ícone", "Não tem ícone na tela de apps (fica escondido).")
    if app.get("overlay_granted"):
        add(25, "anúncios sobre apps", "Pode mostrar janelas por cima de outros apps (permissão concedida).")
    elif "android.permission.SYSTEM_ALERT_WINDOW" in permissions:
        add(8, "pede sobreposição", "Pede permissão para aparecer sobre outros apps.")
    if app.get("notification_listener"):
        add(10, "lê notificações", "Tem acesso às notificações do celular.")
    if "android.permission.REQUEST_INSTALL_PACKAGES" in permissions:
        add(10, "instala apps", "Pode pedir para instalar outros aplicativos.")
    if "android.permission.RECEIVE_BOOT_COMPLETED" in permissions and score > 0:
        add(5, "inicia sozinho", "Inicia sozinho quando o celular liga.")
    if app.get("notifications_high"):
        add(10, "muitas notificações", "Está entre os apps com mais notificações ativas agora.")

    # Nome
    if any(word in label for word in GENERIC_NAME_WORDS) or any(
        word.replace(" ", "") in package.casefold() for word in ("cleaner", "booster", "junk", "flashlight", "battery")
    ):
        add(15, "nome genérico", "Nome típico de app 'utilitário' (limpador, acelerador, bateria, lanterna...).")

    # Instalado há pouco tempo
    first_install = app.get("first_install")
    if first_install and score > 0:
        days = (now - first_install).days
        if 0 <= days <= 30:
            add(15, "instalado há {} dia(s)".format(days), "Foi instalado nos últimos 30 dias.")
        elif days <= 90:
            add(8, "instalado há {} dias".format(days), "Foi instalado nos últimos 3 meses.")

    # Confiança: app conhecido instalado pela loja, ou do fabricante
    strong = bool(app.get("device_admin") or app.get("accessibility") or app.get("default_home"))
    if trusted and kind in ("play", "loja", "fabrica"):
        level = "confiavel"
        details.insert(0, "App conhecido, instalado pela loja oficial.")
        score = min(score, 10)
    elif trusted and kind in ("apk", "desconhecida"):
        score = max(score, 35)
        reasons.insert(0, "app conhecido fora da loja")
        details.insert(0, "É um app conhecido, mas foi instalado fora da loja: pode ser uma versão modificada.")
        level = "suspeito" if score < 60 else "alto"
    elif (kind == "fabrica" or oem) and not strong:
        level = "fabrica"
        details.insert(0, "Veio instalado no aparelho (fabricante ou operadora).")
        score = min(score, 15)
    elif score >= 60:
        level = "alto"
    elif score >= 30:
        level = "suspeito"
    else:
        level = "baixo"

    if kind == "play" and level in ("alto", "suspeito"):
        details.append("Veio da Play Store: mesmo assim, apps de limpeza e 'otimização' com anúncios são comuns lá.")

    return {
        "score": min(score, 100),
        "level": level,
        "level_text": LEVELS[level],
        "reasons": reasons,
        "details": details,
        "origin": origin,
        "origin_kind": kind,
        "trusted": trusted,
    }


LEVEL_ORDER = {"alto": 0, "suspeito": 1, "baixo": 2, "fabrica": 3, "confiavel": 4}


def sort_assessed(packages, assessments, labels):
    """Mais arriscados primeiro; empate pelo nome."""
    return sorted(
        packages,
        key=lambda package: (
            LEVEL_ORDER.get(assessments[package]["level"], 9),
            -assessments[package]["score"],
            (labels.get(package) or friendly_name(package)).casefold(),
        ),
    )


# ---------------------------------------------------------------------------
# Passo a passo: Modo de segurança e depuração USB, por marca
# ---------------------------------------------------------------------------

GUIDE_INTRO = (
    "Celular tomado por anúncios? Comece pelo Modo de segurança: nele o Android desliga todos os apps "
    "instalados pelo usuário, os anúncios param e dá para ligar a depuração USB com calma. "
    "O ADB funciona normalmente no Modo de segurança. A Depuração USB não pode ser ativada remotamente: "
    "o Android exige que ela seja ligada e autorizada no próprio celular."
)

GUIDE_STEPS = {
    "Samsung": [
        ("1. Modo de segurança",
         "Segure o botão lateral (ou lateral + Volume -) até aparecer 'Desligar'. Toque e segure 'Desligar' "
         "até aparecer 'Modo de segurança' e toque nele. Se os anúncios não deixarem: desligue o celular, ligue "
         "e, quando aparecer o logotipo Samsung, segure Volume - até terminar de ligar. Aparece 'Modo de segurança' "
         "no canto da tela."),
        ("2. Opções do desenvolvedor",
         "Configurações > Sobre o telefone > Informações do software > toque 7 vezes em 'Número de compilação' "
         "e digite o PIN do celular."),
        ("3. Bloqueador automático (One UI 6 ou mais novo)",
         "Configurações > Segurança e privacidade > Bloqueador automático > Desligar. Ligado, ele bloqueia a "
         "depuração USB e o computador não vê o celular."),
        ("4. Depuração USB",
         "Configurações > Opções do desenvolvedor (no fim da lista) > ligue 'Depuração USB'."),
    ],
    "Motorola": [
        ("1. Modo de segurança",
         "Segure o botão liga/desliga. Toque e segure 'Desligar' até aparecer 'Reiniciar no modo de segurança' e "
         "toque em OK. Se não der: desligue, ligue e segure Volume - quando aparecer o logotipo."),
        ("2. Opções do desenvolvedor",
         "Configurações > Sobre o telefone > toque 7 vezes em 'Número da versão' e digite o PIN."),
        ("3. Depuração USB",
         "Configurações > Sistema > Opções do desenvolvedor > ligue 'Depuração USB'."),
    ],
    "Xiaomi / Redmi / Poco": [
        ("1. Modo de segurança",
         "Desligue o celular. Ligue e, quando aparecer o logotipo, segure Volume - até terminar de ligar. "
         "Em alguns modelos também dá para tocar e segurar 'Desligar' no menu do botão liga/desliga."),
        ("2. Opções do desenvolvedor",
         "Configurações > Sobre o telefone > toque 7 vezes em 'Versão do MIUI' (ou 'Versão do SO' no HyperOS)."),
        ("3. Depuração USB",
         "Configurações > Configurações adicionais > Opções do desenvolvedor > ligue 'Depuração USB' "
         "(espere o aviso de 10 segundos e confirme). A opção 'Depuração USB (configurações de segurança)' "
         "não é necessária para remover apps."),
    ],
    "Outras marcas": [
        ("1. Modo de segurança",
         "Segure o botão liga/desliga, toque e segure 'Desligar' e confirme o Modo de segurança. Se não aparecer: "
         "desligue, ligue e segure Volume - quando surgir o logotipo."),
        ("2. Opções do desenvolvedor",
         "Configurações > Sobre o telefone (ou Sistema > Sobre) > toque 7 vezes em 'Número da versão', "
         "'Número de compilação' ou 'Versão' (Realme/Oppo)."),
        ("3. Depuração USB",
         "Configurações > Sistema > Opções do desenvolvedor > ligue 'Depuração USB'. Em Realme/Oppo fica em "
         "Configurações adicionais > Opções do desenvolvedor."),
    ],
}

GUIDE_FINISH = [
    ("Conectar e autorizar",
     "Use um cabo que transfere dados. Desbloqueie o celular e, no aviso 'Permitir depuração USB?', marque "
     "'Sempre permitir neste computador' e toque em Permitir. Depois clique em Atualizar e em Analisar apps."),
    ("Depois da limpeza",
     "Clique em 'Reiniciar celular' para sair do Modo de segurança. No celular, desligue a chave das Opções do "
     "desenvolvedor (isso desliga a Depuração USB) e, na Samsung, ligue de novo o Bloqueador automático."),
]


def guide_text(brand):
    """Texto completo do passo a passo de uma marca (usado também nos testes)."""
    parts = [GUIDE_INTRO, ""]
    for title, body in GUIDE_STEPS.get(brand, GUIDE_STEPS["Outras marcas"]) + GUIDE_FINISH:
        parts.append(title)
        parts.append(body)
        parts.append("")
    return "\n".join(parts).strip()
