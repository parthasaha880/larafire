#!/usr/bin/env python3
"""Translate leftover English strings that still match the source text."""

from __future__ import annotations

import json
import re
from pathlib import Path

import argostranslate.translate

DIR = Path(__file__).resolve().parents[1] / "lang" / "translations"

KEEP = {
    "#<\\s*script\\b#i  or  wp-admin*",
    "#<\\s*script\\b#i or wp-admin*",
    "admin, pos, kiosk",
    "API",
    "BD, US, GB",
    "CN, RU, KP",
    "HTML + PDF",
    "IP",
    "LaraFire",
    "Larafire WAF",
    "PDF",
    "security@example.com",
    "URL",
    "User-Agent: HTTrack Website Copier",
    "CLI:",
    "disabled | blocklist | allowlist.",
    "Regex (PCRE)",
}

TOKEN = re.compile(r"(:[a-z_]+|</?[a-zA-Z][^>]*>|`[^`]+`)")


def translate_keeping_tokens(text: str, code: str) -> str:
    parts = TOKEN.split(text)
    out: list[str] = []
    for part in parts:
        if not part:
            continue
        if TOKEN.fullmatch(part) or part.strip() == "":
            out.append(part)
            continue
        translated = argostranslate.translate.translate(part, "en", code)
        lead = " " if part[:1].isspace() else ""
        trail = " " if part[-1:].isspace() else ""
        out.append(lead + translated.strip() + trail)
    return re.sub(r"[ \t]{2,}", " ", "".join(out)).strip() or text


def should_translate(key: str) -> bool:
    if key in KEEP:
        return False
    if "artisan" in key or key.startswith("php "):
        return False
    return bool(re.search(r"[A-Za-z]{3,}", key))


def main() -> None:
    path = DIR / "ur.json"
    data = json.loads(path.read_text(encoding="utf-8"))
    changed = 0
    for key, value in list(data.items()):
        if value == key and should_translate(key):
            data[key] = translate_keeping_tokens(key, "ur")
            changed += 1
    path.write_text(
        json.dumps(dict(sorted(data.items(), key=lambda kv: kv[0].lower())), ensure_ascii=False, indent=4) + "\n",
        encoding="utf-8",
    )
    print(f"ur translated {changed}")


if __name__ == "__main__":
    main()
