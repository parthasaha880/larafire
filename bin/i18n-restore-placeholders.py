#!/usr/bin/env python3
"""Retranslate strings whose placeholders were lost, keeping :tokens intact."""

from __future__ import annotations

import json
import re
from pathlib import Path

import argostranslate.package
import argostranslate.translate

ROOT = Path(__file__).resolve().parents[1]
DIR = ROOT / "lang" / "translations"

# Argos uses ISO codes; Chinese package is typically zh.
ARGOS = {
    "zh-CN": "zh",
    "es": "es",
    "ar": "ar",
    "fr": "fr",
    "pt": "pt",
    "de": "de",
    "ja": "ja",
    "bn": "bn",
    "ru": "ru",
    "hi": "hi",
    "ur": "ur",
    "id": "id",
    "ko": "ko",
    "it": "it",
    "tr": "tr",
    "vi": "vi",
    "th": "th",
    "nl": "nl",
    "pl": "pl",
}

TOKEN = re.compile(r"(:[a-z_]+|</?[a-zA-Z][^>]*>|`[^`]+`)")


def ensure(code: str) -> bool:
    installed = argostranslate.package.get_installed_packages()
    if any(p.from_code == "en" and p.to_code == code for p in installed):
        return True
    argostranslate.package.update_package_index()
    available = argostranslate.package.get_available_packages()
    match = next((p for p in available if p.from_code == "en" and p.to_code == code), None)
    if match is None:
        print(f"no package en -> {code}", flush=True)
        return False
    print(f"installing en -> {code}", flush=True)
    argostranslate.package.install_from_path(match.download())
    return True


def translate_keeping_tokens(text: str, code: str) -> str:
    parts = TOKEN.split(text)
    out: list[str] = []
    for part in parts:
        if not part:
            continue
        if TOKEN.fullmatch(part):
            out.append(part)
            continue
        if part.strip() == "":
            out.append(part)
            continue
        translated = argostranslate.translate.translate(part, "en", code)
        # Preserve surrounding spaces that the splitter kept.
        lead = " " if part[:1].isspace() else ""
        trail = " " if part[-1:].isspace() else ""
        out.append(lead + translated.strip() + trail)
    result = "".join(out)
    result = re.sub(r"[ \t]{2,}", " ", result).strip()
    return result or text


def main() -> None:
    for file_code, argos_code in ARGOS.items():
        path = DIR / f"{file_code}.json"
        data = json.loads(path.read_text(encoding="utf-8"))
        todo = [k for k, v in data.items() if v == k and re.search(r":[a-z_]+", k)]
        print(f"{file_code}: {len(todo)} placeholder strings to restore", flush=True)
        if not todo:
            continue
        if not ensure(argos_code):
            continue
        for i, key in enumerate(todo, 1):
            data[key] = translate_keeping_tokens(key, argos_code)
            if i % 40 == 0:
                print(f"  {file_code} {i}/{len(todo)}", flush=True)
        path.write_text(
            json.dumps(dict(sorted(data.items(), key=lambda kv: kv[0].lower())), ensure_ascii=False, indent=4) + "\n",
            encoding="utf-8",
        )
        print(f"wrote {path.name}", flush=True)


if __name__ == "__main__":
    main()
