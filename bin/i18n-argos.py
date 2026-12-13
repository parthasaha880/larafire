#!/usr/bin/env python3
"""Translate LaraFire UI strings offline with Argos Translate."""

from __future__ import annotations

import json
import re
import sys
from pathlib import Path

import argostranslate.package
import argostranslate.translate

ROOT = Path(__file__).resolve().parents[1]
DUMP = ROOT / "lang" / "translations" / "_en_dump.json"
OUT = ROOT / "lang" / "translations"

TARGETS = ["id", "ko", "it", "tr", "vi", "th", "nl", "pl"]

KEEP = {
    "#<\\s*script\\b#i  or  wp-admin*",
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

TOKEN_RE = re.compile(
    r"</?[a-zA-Z][^>]*>|:[a-z_]+|`[^`]+`|FIREWALL_[A-Z0-9_]+|X-Client-Channel|CF-IPCountry"
)


def load_english() -> dict[str, str]:
    raw = DUMP.read_bytes()
    if raw.startswith(b"\xef\xbb\xbf"):
        raw = raw[3:]
    data = json.loads(raw.decode("utf-8"))
    return data


def ensure_package(code: str) -> None:
    installed = argostranslate.package.get_installed_packages()
    if any(p.from_code == "en" and p.to_code == code for p in installed):
        return
    argostranslate.package.update_package_index()
    available = argostranslate.package.get_available_packages()
    match = next((p for p in available if p.from_code == "en" and p.to_code == code), None)
    if match is None:
        raise SystemExit(f"No Argos package en -> {code}")
    print(f"installing en -> {code}", flush=True)
    argostranslate.package.install_from_path(match.download())


def protect(text: str) -> tuple[str, list[str]]:
    tokens: list[str] = []

    def repl(match: re.Match[str]) -> str:
        tokens.append(match.group(0))
        return f" XPH{len(tokens) - 1}X "

    return TOKEN_RE.sub(repl, text), tokens


def restore(text: str, tokens: list[str]) -> str:
    def repl(match: re.Match[str]) -> str:
        idx = int(match.group(1))
        return tokens[idx] if 0 <= idx < len(tokens) else match.group(0)

    text = re.sub(r"XPH\s*(\d+)\s*X", repl, text, flags=re.I)
    text = re.sub(r"\s+([,.;:!?])", r"\1", text)
    return text.strip()


def placeholders_ok(source: str, translated: str) -> bool:
    return sorted(set(re.findall(r":[a-z_]+", source))) == sorted(set(re.findall(r":[a-z_]+", translated)))


def translate_one(text: str, code: str) -> str:
    if text in KEEP:
        return text
    protected, tokens = protect(text)
    translated = argostranslate.translate.translate(protected, "en", code)
    restored = restore(translated, tokens)
    if not placeholders_ok(text, restored):
        # Keep placeholders by translating around them.
        parts = TOKEN_RE.split(text)
        found = TOKEN_RE.findall(text)
        rebuilt = []
        for i, part in enumerate(parts):
            rebuilt.append(argostranslate.translate.translate(part, "en", code) if part.strip() else part)
            if i < len(found):
                rebuilt.append(found[i])
        restored = "".join(rebuilt).strip()
    return restored or text


def main() -> None:
    english = load_english()
    codes = sys.argv[1:] or TARGETS
    for code in codes:
        ensure_package(code)
        path = OUT / f"{code}.json"
        have = json.loads(path.read_text(encoding="utf-8")) if path.exists() else {}
        total = len(english)
        done = 0
        for key in english:
            if key in have and have[key]:
                done += 1
                continue
            have[key] = translate_one(key, code)
            done += 1
            if done % 50 == 0:
                print(f"{code} {done}/{total}", flush=True)
                path.write_text(
                    json.dumps(dict(sorted(have.items(), key=lambda kv: kv[0].lower())), ensure_ascii=False, indent=4) + "\n",
                    encoding="utf-8",
                )
        path.write_text(
            json.dumps(dict(sorted(have.items(), key=lambda kv: kv[0].lower())), ensure_ascii=False, indent=4) + "\n",
            encoding="utf-8",
        )
        print(f"wrote {path}", flush=True)


if __name__ == "__main__":
    main()
