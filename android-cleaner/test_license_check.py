import base64
import json
import threading
import time
import unittest
import urllib.parse
import urllib.request

from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import padding, rsa

import license_check
from license_check import BrowserAuthorization, LicenseError, decode_license

DEVICE = "d" * 64


def b64(data):
    return base64.urlsafe_b64encode(data).decode("ascii").rstrip("=")


class LicenseTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
        numbers = cls.key.public_key().public_numbers()
        cls.keys = [(numbers.n, numbers.e)]

    def make(self, key=None, **changes):
        now = int(time.time())
        data = {"v": 1, "module": "android_cleaner", "store": 2, "store_name": "Loja Teste",
                "device": DEVICE, "iat": now, "exp": now + 7 * 86400}
        data.update(changes)
        payload = b64(json.dumps(data).encode("utf-8"))
        signature = (key or self.key).sign(payload.encode("ascii"), padding.PKCS1v15(), hashes.SHA256())
        return payload + "." + b64(signature)

    def test_valid_license(self):
        data = decode_license(self.make(), DEVICE, public_keys=self.keys)
        self.assertEqual(data["store_name"], "Loja Teste")

    def test_rejects_other_computer_expired_tampered_and_foreign_key(self):
        with self.assertRaisesRegex(LicenseError, "outro computador"):
            decode_license(self.make(device="e" * 64), DEVICE, public_keys=self.keys)
        with self.assertRaisesRegex(LicenseError, "venceu"):
            decode_license(self.make(exp=int(time.time()) - 5), DEVICE, public_keys=self.keys)
        token = self.make()
        payload, signature = token.split(".")
        forged = b64(json.dumps({"v": 1, "module": "android_cleaner", "store": 2, "device": DEVICE,
                                 "iat": 1, "exp": 4102444800}).encode("utf-8"))
        with self.assertRaisesRegex(LicenseError, "não foi emitida"):
            decode_license(forged + "." + signature, DEVICE, public_keys=self.keys)
        other = rsa.generate_private_key(public_exponent=65537, key_size=2048)
        with self.assertRaisesRegex(LicenseError, "não foi emitida"):
            decode_license(self.make(key=other), DEVICE, public_keys=self.keys)
        with self.assertRaises(LicenseError):
            decode_license("lixo", DEVICE, public_keys=self.keys)

    def test_embedded_key_rejects_test_key(self):
        with self.assertRaisesRegex(LicenseError, "não foi emitida"):
            decode_license(self.make(), DEVICE)

    def test_browser_callback_delivers_license(self):
        original = license_check.LICENSE_PUBLIC_KEYS
        license_check.LICENSE_PUBLIC_KEYS = self.keys
        try:
            auth = BrowserAuthorization(DEVICE, timeout=10)
            token = self.make()
            box = {}
            thread = threading.Thread(target=lambda: box.update(result=auth.wait()))
            thread.start()
            bad = "http://127.0.0.1:{}/retorno?{}".format(auth.port, urllib.parse.urlencode({"state": "0" * 32, "license": token}))
            self.assertIn("não reconhecido", urllib.request.urlopen(bad).read().decode("utf-8"))
            good = "http://127.0.0.1:{}/retorno?{}".format(auth.port, urllib.parse.urlencode({"state": auth.state, "license": token}))
            self.assertIn("Pronto", urllib.request.urlopen(good).read().decode("utf-8"))
            thread.join(5)
            self.assertEqual(box["result"][0], token)
        finally:
            license_check.LICENSE_PUBLIC_KEYS = original

    def test_browser_callback_error_and_cancel(self):
        auth = BrowserAuthorization(DEVICE, timeout=10)
        errors = []

        def run():
            try:
                auth.wait()
            except LicenseError as error:
                errors.append(str(error))

        thread = threading.Thread(target=run)
        thread.start()
        url = "http://127.0.0.1:{}/retorno?{}".format(auth.port, urllib.parse.urlencode({"state": auth.state, "error": "Já vinculado a outro PC"}))
        urllib.request.urlopen(url).read()
        thread.join(5)
        self.assertEqual(errors, ["Já vinculado a outro PC"])

        cancel = threading.Event()
        cancel.set()
        with self.assertRaisesRegex(LicenseError, "cancelada"):
            BrowserAuthorization(DEVICE).wait(cancel)


if __name__ == "__main__":
    unittest.main()
