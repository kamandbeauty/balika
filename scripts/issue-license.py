#!/usr/bin/env python3
"""Issue a Balika license manually after verifying payment."""
import argparse
import base64
import datetime
import json
import subprocess
from urllib.parse import urlsplit


def encode(value):
    return base64.urlsafe_b64encode(value).decode().rstrip("=")


parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("site", help="Exact site URL shown on the customer's license screen")
parser.add_argument("expires", help="Expiry date (YYYY-MM-DD, midnight UTC)")
parser.add_argument("--private-key", required=True, help="Local path to the vendor RSA private key")
args = parser.parse_args()
site = args.site.rstrip("/")
url = urlsplit(site)
if url.scheme not in ("https", "http") or not url.hostname or url.username or url.query or url.fragment:
    parser.error("Provide the site URL from the license screen")
expires = datetime.datetime.strptime(args.expires, "%Y-%m-%d").replace(tzinfo=datetime.timezone.utc)
if expires <= datetime.datetime.now(datetime.timezone.utc):
    parser.error("Expiry must be in the future")
payload = json.dumps({"product": "balika-commercial", "site": site, "expires": int(expires.timestamp())}, separators=(",", ":")).encode()
signature = subprocess.run(
    ["openssl", "dgst", "-sha256", "-sign", args.private_key],
    input=payload, stdout=subprocess.PIPE, check=True,
).stdout
print(f"{encode(payload)}.{encode(signature)}")
