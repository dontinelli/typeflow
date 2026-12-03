#!/usr/bin/env python3
"""Prüft einen Lernpfad auf Konsistenz (Manifest, Lektionen, Layout).

Aufruf (aus dem Repo-Root):

    python3 tools/lint_lessons.py --data data --path de-CH

Exit-Code 0 = keine Fehler, 1 = mindestens ein Fehler. Warnungen brechen nicht ab.
"""
from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

LINE_WIDTH = 65
MIN_GROUP = 4
KINDS = {"lesson", "review", "check"}
TYPES = {"new", "sequence", "mix", "words", "sentences", "test"}
PATTERNS = {"left-to-right", "right-to-left", "alternating-hands", "outside-in",
            "inside-out", "doubles", "mirror"}


def load(path: Path) -> dict:
    return json.loads(path.read_text(encoding="utf-8"))


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--data", required=True, type=Path)
    ap.add_argument("--path", required=True, help="Pfad-ID, z. B. de-CH")
    ap.add_argument("--line-width", type=int, default=LINE_WIDTH)
    args = ap.parse_args()

    errors: list[str] = []
    warnings: list[str] = []
    err = errors.append

    path_dir = args.data / "paths" / args.path
    manifest = load(path_dir / "manifest.json")
    layout = load(args.data / "layouts" / f"{manifest['layoutId']}.json")["layout"]
    keys = {k["code"]: k for k in layout["keys"]}

    order = manifest["lessonOrder"]
    phases = [p["id"] for p in manifest.get("phases", [])]
    if len(set(order)) != len(order):
        err("lessonOrder enthält doppelte IDs")

    files = {p.stem: p for p in (path_dir / "lessons").glob("*.json")}
    for lid in order:
        if lid not in files:
            err(f"{lid}: Datei fehlt")
    for stem in files:
        if stem not in order:
            warnings.append(f"{stem}: Datei nicht in lessonOrder")

    introduced: set[str] = set()
    allowed: set[str] = set()
    phase_seen: list[str] = []
    ordinary_checked = False

    for lid in order:
        if lid not in files:
            continue
        L = load(files[lid])
        where = lid

        if L.get("id") != lid:
            err(f"{where}: id '{L.get('id')}' passt nicht zum Dateinamen")
        if L.get("kind") not in KINDS:
            err(f"{where}: unbekannte kind '{L.get('kind')}'")
        kind = L.get("kind")

        phase = L.get("phase")
        if phases and phase not in phases:
            err(f"{where}: Phase '{phase}' steht nicht im Manifest")
        if not phase_seen or phase_seen[-1] != phase:
            if phase in phase_seen:
                err(f"{where}: Phase '{phase}' ist nicht zusammenhängend")
            phase_seen.append(phase)

        for lang in ("en", "de"):
            if not L.get("title", {}).get(lang):
                err(f"{where}: title.{lang} fehlt")

        new_codes = L.get("newKeys", [])
        for code in new_codes:
            if code not in keys or "base" not in keys[code]:
                err(f"{where}: newKeys enthält unbekannte oder zeichenlose Taste '{code}'")
                continue
            if code in introduced:
                err(f"{where}: Taste '{code}' wurde schon eingeführt")
            introduced.add(code)
            allowed.add(keys[code]["base"])
        new_chars = {keys[c]["base"] for c in new_codes if c in keys and "base" in keys[c]} - {" "}

        if kind == "lesson" and not new_codes:
            err(f"{where}: Lektion ohne neue Tasten")
        if kind in ("review", "check") and new_codes:
            err(f"{where}: {kind} darf keine neuen Tasten haben")
        if kind == "check":
            p = L.get("pass", {})
            if not (0 < p.get("minAccuracy", 0) <= 1) or not (0 < p.get("minOnBeat", 0) <= 1):
                err(f"{where}: pass.minAccuracy und pass.minOnBeat (jeweils 0..1) nötig")
        elif "pass" in L:
            err(f"{where}: 'pass' ist nur bei Lernkontrollen erlaubt (Erfolg wird nicht pro Lektion gemessen)")

        exercises = L.get("exercises", [])
        if not exercises:
            err(f"{where}: keine Übungen")
        types_seen: list[str] = []
        used_new_in_words = False

        for n, ex in enumerate(exercises):
            ew = f"{where} #{n + 1} ({ex.get('type')})"
            t = ex.get("type")
            types_seen.append(t)
            if t not in TYPES:
                err(f"{ew}: unbekannter Typ")
                continue
            lines = ex.get("lines")
            if not isinstance(lines, list) or not lines:
                err(f"{ew}: lines fehlt oder leer")
                continue
            if t == "sequence" and ex.get("pattern") not in PATTERNS:
                err(f"{ew}: unbekanntes pattern '{ex.get('pattern')}'")

            focus_chars: set[str] | None = None
            if t == "new":
                focus = ex.get("keys", [])
                if not focus or any(k not in new_codes for k in focus):
                    err(f"{ew}: keys muss aus newKeys stammen")
                focus_chars = {keys[k]["base"] for k in focus if k in keys and "base" in keys[k]} | {" "}
            elif t == "sequence":
                # nur neue Tasten (plus Partner bei Einzeltasten)
                focus_chars = None

            for line in lines:
                if not line or line != line.strip() or "  " in line:
                    err(f"{ew}: Zeile mit führenden/doppelten/abschliessenden Leerzeichen: {line!r}")
                if len(line) > args.line_width:
                    err(f"{ew}: Zeile länger als {args.line_width} Zeichen ({len(line)}): {line!r}")
                bad = set(line) - allowed
                if bad:
                    err(f"{ew}: nicht erlaubte Zeichen {sorted(bad)} in {line!r}")
                if focus_chars is not None:
                    bad = set(line) - focus_chars
                    if bad:
                        err(f"{ew}: Zeichen ausserhalb der Fokus-Tasten {sorted(bad)} in {line!r}")
                if t in ("new", "sequence", "mix"):
                    for tok in line.split(" "):
                        if len(tok) < MIN_GROUP:
                            err(f"{ew}: Gruppe kürzer als {MIN_GROUP} Zeichen: {tok!r} in {line!r}")
                if t == "mix" and kind == "lesson":
                    for tok in line.split(" "):
                        if not set(tok) & new_chars:
                            err(f"{ew}: Gruppe ohne neue Taste: {tok!r}")
                if t == "words" and set(line) & new_chars:
                    used_new_in_words = True

            if t == "sequence" and kind == "lesson":
                # Sequenzen dürfen nur neue Tasten (und Partner) enthalten, aber mindestens eine neue
                chars_used = set("".join(lines)) - {" "}
                if not chars_used & new_chars:
                    err(f"{ew}: enthält keine neue Taste")

        if kind == "lesson":
            if types_seen[:1] != ["new"]:
                err(f"{where}: erste Übung muss 'new' sein")
            order_rank = {"new": 0, "sequence": 1, "mix": 2, "words": 3, "sentences": 4}
            ranks = [order_rank[t] for t in types_seen if t in order_rank]
            if ranks != sorted(ranks):
                err(f"{where}: Reihenfolge der Übungstypen falsch: {types_seen}")
            if "words" in types_seen and not used_new_in_words:
                err(f"{where}: Wörter ohne neue Taste")
        if kind == "check":
            if types_seen != ["test"]:
                err(f"{where}: Lernkontrolle muss genau eine 'test'-Übung haben")

    # Jede abgeleitete Taste muss im Layout einen Finger haben
    for code in sorted(introduced):
        if code in keys and keys[code].get("base") != " " and "finger" not in keys[code]:
            warnings.append(f"Layout: Taste '{code}' hat kein 'finger'")

    for w in warnings:
        print(f"WARNUNG  {w}")
    for e in errors:
        print(f"FEHLER   {e}")
    print(f"\n{len(order)} Lektionen geprüft, {len(errors)} Fehler, {len(warnings)} Warnungen.")
    return 1 if errors else 0


if __name__ == "__main__":
    sys.exit(main())
