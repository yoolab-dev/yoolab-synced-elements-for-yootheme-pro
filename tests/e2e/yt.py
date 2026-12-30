"""Minimal HTTP clients for the labs: one logged-in session talking to YOOtheme's routes."""

import base64
import html as html_lib
import http.cookiejar
import json
import re
import urllib.error
import urllib.parse
import urllib.request

STYLE = 0  # id of the YOOtheme template style on Joomla, set by the test


class Session:
    BASE = "http://localhost:8940"

    def __init__(self, user: str, password: str = "yootheme-local-123") -> None:
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        self.user, self.password = user, password
        self.login(user, password)
        self.csrf = self.session = ""

    def login(self, user, password):
        self.request("/wp-login.php")
        self.request("/wp-login.php", {"log": user, "pwd": password, "testcookie": "1"})
        if not any(c.name.startswith("wordpress_logged_in") for c in self.jar):
            raise RuntimeError(f"login failed for {user}")

    def request(self, path, data=None, headers=None, method=None):
        body = urllib.parse.urlencode(data).encode() if isinstance(data, dict) else data
        req = urllib.request.Request(self.BASE + path, data=body, headers=headers or {}, method=method)
        try:
            with self.opener.open(req, timeout=60) as res:
                return res.status, res.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as err:
            return err.code, err.read().decode("utf-8", "replace")

    def route(self, route, data=None, method=None, query=None):
        url = self.route_url(route, query or {})
        headers = {"X-XSRF-Token": self.csrf}
        body = None
        if data is not None:
            headers["Content-Type"] = "application/json"
            body = json.dumps(data).encode()
        return self.request(url, body, headers, method)

    def route_url(self, route, query):
        return "/wp-admin/admin-ajax.php?" + urllib.parse.urlencode({"action": "yootheme", "yootheme": route, **query})

    def open_customizer(self):
        status, html = self.request(self.route_url("customizer", {}))
        data = customizer_data(html) if status == 200 else {}
        self.session = data.get("session", "")
        token = re.search(r'"token"\s*:\s*"(\w+)"', html) or re.search(r'"csrf"\s*:\s*"(\w+)"', html)
        self.csrf = token.group(1) if token else ""
        return status, html, data

    def save_config(self, config):
        return self.route("customizer", {"config": config}, "POST")


class JoomlaSession(Session):
    BASE = "http://localhost:8941"
    ADMIN = "/administrator/index.php"

    def login(self, user, password):
        _, html = self.request(self.ADMIN)
        self.request(self.ADMIN, {"username": user, "passwd": password, "option": "com_login", "task": "login", **form_token(html)})
        _, html = self.request(self.ADMIN)
        if 'name="passwd"' in html:
            raise RuntimeError(f"login failed for {user}")

    def route_url(self, route, query):
        kind = "html" if route == "customizer" else "raw"
        return f"{self.ADMIN}?" + urllib.parse.urlencode({"option": "com_ajax", "p": route, "templateStyle": STYLE, "format": kind, **query})

    def form(self, option, view, record, fields, task):
        """One of Joomla's own edit forms: open it (check-out), change fields, submit. A field set to None is left out."""
        address = f"{self.ADMIN}?option={option}"
        _, html = self.request(f"{address}&task={view}.edit&{'extension_id' if view == 'plugin' else 'id'}={record}")
        data = {**form_token(html), "task": task}
        for tag in re.findall(r"<input[^>]+>", html):
            name, value = re.search(r'name="(jform\[[^"]+)"', tag), re.search(r'value="([^"]*)"', tag)
            if name and not (re.search(r'type="(radio|checkbox)"', tag) and "checked" not in tag):
                data[name.group(1)] = html_lib.unescape(value.group(1)) if value else ""
        for name, options in re.findall(r'<select[^>]+name="(jform\[[^"]+)"[^>]*>(.*?)</select>', html, re.S):
            chosen = re.search(r'<option value="([^"]*)"[^>]*selected', options)
            if chosen and not name.endswith("[]"):
                data[name] = html_lib.unescape(chosen.group(1))
        opened = any(name.startswith("jform[") for name in data)
        data = {name: value for name, value in {**data, **fields}.items() if value is not None}
        key = "extension_id" if view == "plugin" else "id"
        return opened, self.request(f"{address}&layout=edit&{key}={record}", data)


class Joomla54Session(JoomlaSession):
    BASE = "http://localhost:8942"


def form_token(html):
    """Joomla's CSRF field: a random name with the value 1."""
    return {name: "1" for name in re.findall(r'<input type="hidden" name="([0-9a-f]{32})" value="1"', html)}


def customizer_data(html):
    found = re.search(r'yootheme\.customizer = JSON\.parse\(atob\("([^"]+)"\)\)', html)
    return json.loads(base64.b64decode(found.group(1))) if found else {}
