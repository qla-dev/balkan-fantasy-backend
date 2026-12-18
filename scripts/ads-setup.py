"""Interactive Google setup for Balkan Fantasy. Requires google-auth-oauthlib and Tk."""

import json
import logging
import re
from pathlib import Path
from tkinter import Tk, filedialog
from urllib.parse import urlencode

from google.auth.transport.requests import AuthorizedSession
from google_auth_oauthlib.flow import InstalledAppFlow

PUBLISHER = "pub-2999890187609831"
ACCOUNT = "accounts/" + PUBLISHER
SENSE = "https://adsense.googleapis.com/v2/"
MOB = "https://admob.googleapis.com/"
PLACEMENTS = ("300x250", "320x50")


def authorize():
    root = Tk()
    root.withdraw()
    root.attributes("-topmost", True)
    filename = filedialog.askopenfilename(
        parent=root, title="Balkan Fantasy – odaberi Google OAuth Desktop JSON",
        initialdir=Path.home() / "Downloads", filetypes=[("Google OAuth", "*.json")])
    root.destroy()
    if not filename:
        raise SystemExit("Cancelled")
    with open(filename, encoding="utf-8-sig") as src:
        config = json.load(src)
    app = config.get("installed", {})
    if (not app.get("client_id", "").endswith(".apps.googleusercontent.com")
            or app.get("auth_uri") != "https://accounts.google.com/o/oauth2/auth"
            or app.get("token_uri") != "https://oauth2.googleapis.com/token"):
        raise SystemExit("Choose a Google Desktop app OAuth file.")
    scopes = ["https://www.googleapis.com/auth/" + s for s in
              ("adsense", "admob.readonly", "admob.monetization")]
    flow = InstalledAppFlow.from_client_config(config, scopes, autogenerate_code_verifier=True)
    print("Waiting for Google approval in the browser", flush=True)
    credentials = flow.run_local_server(
        host="127.0.0.1", port=0, timeout_seconds=360, access_type="online",
        authorization_prompt_message=None, success_message="Balkan Fantasy - mozes zatvoriti ovu karticu.")
    # A 401 can mean that the Google account has no AdMob registration.
    # Do not discard the API error by trying an offline refresh in an online-only flow.
    return AuthorizedSession(credentials, refresh_status_codes=())


def call(session, url, data=None):
    response = session.request("POST" if data else "GET", url, json=data,
                               timeout=20, allow_redirects=False)
    if not response.ok:
        error = response.json().get("error", {})
        reasons = [d.get("reason") for d in error.get("details", []) + error.get("errors", []) if d.get("reason")]
        message = re.sub(r"[^\s]*@[^\s]*|[A-Za-z0-9_-]{24,}|\d{6,}", "[redacted]", error.get("message", ""))
        print(url.split("/")[2], "POST" if data else "GET", url.split("?")[0].split("/")[-1],
              response.status_code, reasons, message[:230], flush=True)
        response.raise_for_status()
    return response.json()


def listing(session, url, key):
    items = []
    page = url
    while True:
        result = call(session, page)
        items.extend(result.get(key, []))
        token = result.get("nextPageToken")
        if not token:
            return items
        page = url + "?" + urlencode({"pageToken": token})


def setup_web(session):
    if not any(a["name"] == ACCOUNT for a in listing(session, SENSE + "accounts", "accounts")):
        print("AdSense publisher not found")
        return
    clients = listing(session, SENSE + ACCOUNT + "/adclients", "adClients")
    client = next((c for c in clients if c["productCode"] == "AFC"), None)
    if not client:
        print("No AdSense content client")
        return
    sites = listing(session, SENSE + ACCOUNT + "/sites", "sites")
    print("balkanfantasy.com", [s.get("state") for s in sites if s.get("domain", "").lower()
          in ["balkanfantasy.com", "www.balkanfantasy.com"]] or "not listed", flush=True)
    url = SENSE + client["name"] + "/adunits"
    units = listing(session, url, "adUnits")
    print("AdSense unit list accessible", flush=True)
    for size in PLACEMENTS:
        label = "Balkan Fantasy Web " + size
        unit = next((u for u in units if u["displayName"] == label), None)
        if not unit:
            unit = call(session, url, {"displayName": label, "state": "ACTIVE",
                                       "contentAdsSettings": {"type": "DISPLAY", "size": size}})
        slot = unit["name"].split("/")[-1]
        if slot.isdigit():
            print(label, slot, flush=True)


def setup_mobile(session):
    if not any(a["name"] == ACCOUNT for a in listing(session, MOB + "v1/accounts", "account")):
        print("No AdMob account matching the publisher")
        return
    base = MOB + "v1/" + ACCOUNT
    create = MOB + "v1beta/" + ACCOUNT
    apps = listing(session, base + "/apps", "apps")
    units = listing(session, base + "/adUnits", "adUnits")
    for platform in ("ANDROID", "IOS"):
        matches = [a for a in apps if a["platform"] == platform and (
            a.get("linkedAppInfo", {}).get("appStoreId") == "fantasy.qla.dev" or
            a.get("manualAppInfo", {}).get("displayName") == "Balkan Fantasy")]
        if len(matches) > 1:
            print(platform, "multiple matching apps")
            continue
        app = matches[0] if matches else call(session, create + "/apps", {
            "platform": platform, "manualAppInfo": {"displayName": "Balkan Fantasy"}})
        app_id = app["appId"]
        if not re.fullmatch("ca-app-" + PUBLISHER + r"~[0-9]+", app_id):
            continue
        print(platform, app_id, flush=True)
        for size in PLACEMENTS:
            label = "Balkan Fantasy " + platform + " " + size
            unit = next((u for u in units if u["appId"] == app_id and u["displayName"] == label), None)
            if not unit:
                unit = call(session, create + "/adUnits", {"displayName": label, "appId": app_id,
                            "adFormat": "BANNER", "adTypes": ["RICH_MEDIA"]})
            if re.fullmatch("ca-app-" + PUBLISHER + "/[0-9]+", unit["adUnitId"]):
                print(label, unit["adUnitId"], flush=True)


if __name__ == "__main__":
    logging.disable(logging.CRITICAL)
    try:
        with authorize() as session:
            for setup in (setup_web, setup_mobile):
                try:
                    setup(session)
                except Exception as error:
                    print(setup.__name__, type(error).__name__, flush=True)
    except Exception as error:
        print("Authorization failed", type(error).__name__)
        raise SystemExit(1)
