#!/usr/bin/env python3
"""Erzeugt Manifest und Lektionsdateien (Schema v2) eines Lernpfads.

Aufruf (aus dem Repo-Root):

    python3 tools/generate_lessons.py --spec tools/specs/de-CH.spec.json --data data

Die Ausgabe ist deterministisch: gleiche Spezifikation, gleiche Wort- und Satzliste
ergeben immer dieselben Dateien. Zufall wird pro Lektion mit einem festen Seed erzeugt.

Aufbau einer Lektion (kind = "lesson"):
    new       einzelne neue Tasten, dann die neuen Tasten im Wechsel
    sequence  Folgen nur aus neuen Tasten (links->rechts, rechts->links, ...)
    mix       neue und alte Tasten gemischt (nur wenn es schon alte Tasten gibt)
    words     Wörter mit mindestens einer neuen Taste (nur wenn genug passende da sind)
    sentences Sätze mit mindestens einer neuen Taste (nur wenn genug passende da sind)

kind = "review": mix, words, sentences über die ganze Phase (ohne neue Tasten).
kind = "check":  Lernkontrolle (type "test") mit "pass"-Kriterien aus der Spezifikation.
"""
from __future__ import annotations

import argparse
import itertools
import json
import random
import sys
from pathlib import Path


# --------------------------------------------------------------------------- IO

def load_json(path: Path) -> dict:
    return json.loads(path.read_text(encoding="utf-8"))


def read_items(path: Path, per_line: bool) -> list[str]:
    items: list[str] = []
    for raw in path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#"):
            continue
        items.extend([line] if per_line else line.split())
    seen: set[str] = set()
    unique = []
    for item in items:
        if item not in seen:
            seen.add(item)
            unique.append(item)
    return unique


def _scalar(o) -> bool:
    return not isinstance(o, (dict, list))


def dumps(o, lvl: int = 0, width: int = 88) -> str:
    """JSON mit kurzen Objekten/Listen in einer Zeile, Übungszeilen je eine Zeile."""
    pad = "  " * lvl
    j = lambda v: json.dumps(v, ensure_ascii=False)
    if isinstance(o, dict):
        if not o:
            return "{}"
        if all(_scalar(v) for v in o.values()):
            inline = "{" + ", ".join(f"{j(k)}: {j(v)}" for k, v in o.items()) + "}"
            if len(inline) + len(pad) <= width:
                return inline
        body = ",\n".join(f"{pad}  {j(k)}: {dumps(v, lvl + 1, width)}" for k, v in o.items())
        return "{\n" + body + "\n" + pad + "}"
    if isinstance(o, list):
        if not o:
            return "[]"
        if all(_scalar(v) for v in o):
            inline = "[" + ", ".join(j(v) for v in o) + "]"
            if len(inline) + len(pad) <= width:
                return inline
        body = ",\n".join(f"{pad}  {dumps(v, lvl + 1, width)}" for v in o)
        return "[\n" + body + "\n" + pad + "]"
    return j(o)


# ------------------------------------------------------------------------ Layout

class Layout:
    def __init__(self, data: dict):
        layout = data["layout"]
        self.keys = {k["code"]: k for k in layout["keys"]}
        self.x: dict[str, float] = {}
        for row in layout["rows"]:
            x = 0.0
            for code in row:
                width = self.keys.get(code, {}).get("width", 1)
                self.x[code] = x + width / 2
                x += width

    def char(self, code: str) -> str:
        key = self.keys.get(code)
        if key is None or "base" not in key:
            raise SystemExit(f"Taste '{code}' hat kein 'base'-Zeichen im Layout")
        return key["base"]

    def hand(self, code: str) -> str | None:
        finger = self.keys[code].get("finger", "")
        if finger.startswith("left"):
            return "left"
        if finger.startswith("right"):
            return "right"
        return None

    def by_position(self, codes: list[str]) -> list[str]:
        return sorted(codes, key=lambda c: self.x[c])


# --------------------------------------------------------------- Zeilen und Gruppen

def fill_lines(tokens, n_lines: int, width: int) -> list[str]:
    """Füllt n_lines Zeilen mit Tokens (Leerzeichen dazwischen), höchstens width Zeichen."""
    lines: list[str] = []
    cur = ""
    for tok in tokens:
        if cur and len(cur) + 1 + len(tok) > width:
            lines.append(cur)
            cur = ""
            if len(lines) == n_lines:
                break
        cur = tok if not cur else cur + " " + tok
    else:
        if cur:
            lines.append(cur)
    return lines


def cycle_shuffled(items: list[str], rng: random.Random):
    items = list(items)
    last = None
    while True:
        rng.shuffle(items)
        if len(items) > 1 and items[0] == last:
            items.append(items.pop(0))
        yield from items
        last = items[-1]


def repeated_tokens(ch: str, lengths: list[int]):
    for n in itertools.cycle(lengths):
        yield ch * n


def alternating_tokens(chars: list[str], lengths: list[int], shift: int = 0):
    ls = itertools.cycle(lengths[shift:] + lengths[:shift])
    for ch in itertools.cycle(chars):
        yield ch * next(ls)


def cyc(order: list[str], length: int) -> str:
    return "".join(order[i % len(order)] for i in range(length))


PATTERN_ORDER = [
    "left-to-right", "right-to-left", "alternating-hands",
    "outside-in", "inside-out", "doubles", "mirror",
]


def pattern_groups(name: str, chars: list[str], hands: dict[str, str | None],
                   lengths: list[int]) -> list[str]:
    """Gruppen (>= 4 Zeichen) für ein Reihenfolgemuster. chars sind von links nach rechts sortiert."""
    n = len(chars)
    if name == "left-to-right":
        return [cyc(chars, L) for L in lengths]
    if name == "right-to-left":
        return [cyc(chars[::-1], L) for L in lengths]
    if name == "alternating-hands":
        left = [c for c in chars if hands[c] == "left"]
        right = [c for c in chars if hands[c] == "right"]
        if not left or not right:
            return []
        order: list[str] = []
        for a, b in itertools.zip_longest(left, right):
            order += [c for c in (a, b) if c is not None]
        return [cyc(order, L) for L in lengths]
    if name in ("outside-in", "inside-out"):
        order = []
        i, j = 0, n - 1
        while i <= j:
            order.append(chars[i])
            if i != j:
                order.append(chars[j])
            i, j = i + 1, j - 1
        if name == "inside-out":
            order = order[::-1]
        return [cyc(order, L) for L in lengths]
    if name == "doubles":
        return ["".join(c * 2 for c in chars), "".join(c * 2 for c in chars[::-1])]
    if name == "mirror":
        fwd = "".join(chars)
        return [fwd + fwd[::-1], fwd[::-1] + fwd]
    raise ValueError(name)


def select_patterns(chars: list[str], hands, lengths, max_patterns: int):
    result, seen = [], []
    for name in PATTERN_ORDER:
        groups = pattern_groups(name, chars, hands, lengths)
        groups = list(dict.fromkeys(g for g in groups if len(g) >= 4))
        if not groups or set(groups) in seen:
            continue
        seen.append(set(groups))
        result.append((name, groups))
        if len(result) == max_patterns:
            break
    return result


def mix_tokens(rng: random.Random, pools: dict[str, list[str]], weights: dict[str, float],
               lengths: list[int]):
    cats = [c for c in weights if pools.get(c)]
    w = [weights[c] for c in cats]
    previous = None
    while True:
        length = rng.choice(lengths)
        group: list[str] = []
        for _ in range(length):
            for _try in range(8):
                ch = rng.choice(pools[rng.choices(cats, w)[0]])
                if len(group) >= 2 and group[-1] == ch and group[-2] == ch:
                    continue
                break
            group.append(ch)
        if not any(ch in pools["new"] for ch in group):
            group[rng.randrange(length)] = rng.choice(pools["new"])
        tok = "".join(group)
        if tok != previous:
            previous = tok
            yield tok


# ------------------------------------------------------------- Wörter und Sätze

def prepare_sentences(sentences: list[str], allowed: set[str], width: int) -> list[str]:
    lower = not any(c.isupper() for c in allowed)
    out: list[str] = []
    for s in sentences:
        t = s.lower() if lower else s
        t = "".join(ch for ch in t if ch.isalpha() or ch == " " or ch in allowed)
        t = " ".join(t.split())
        if t and len(t) <= width and set(t) <= allowed and t not in out:
            out.append(t)
    return out


def pool_with(items: list[str], focus: set[str]) -> list[str]:
    return [w for w in items if set(w) & focus]


# ------------------------------------------------------------------------ Aufbau

def build_lessons(spec: dict, layout: Layout, words: list[str], sentences: list[str]):
    D = spec["defaults"]
    width = D["lineWidth"]
    phases = {p["id"]: p for p in spec["phases"]}
    lessons = spec["lessons"]
    result = []

    for i, ls in enumerate(lessons):
        kind = ls["kind"]
        new_codes = ls.get("newKeys", [])
        before_codes = [c for l in lessons[:i] for c in l.get("newKeys", [])]
        allowed = {layout.char(c) for c in before_codes + new_codes}
        rng = random.Random(f"{spec['pathId']}:{ls['id']}")
        exercises: list[dict] = []

        phase_codes = [c for l in lessons[:i + 1] if l["phase"] == ls["phase"]
                       for c in l.get("newKeys", [])]
        phase_chars = {layout.char(c) for c in phase_codes}

        if kind == "lesson":
            new_ns = layout.by_position([c for c in new_codes if layout.char(c) != " "])
            new_chars = [layout.char(c) for c in new_ns]
            hands = {layout.char(c): layout.hand(c) for c in new_ns}

            # --- new
            single = len(new_ns) == 1
            n_lines = D["new"]["linesPerKeySingle" if single else "linesPerKey"]
            for code, ch in zip(new_ns, new_chars):
                lines = fill_lines(repeated_tokens(ch, D["newLengths"]), n_lines, width)
                exercises.append({"type": "new", "keys": [code], "lines": lines})
            if len(new_ns) >= 2:
                lines = (fill_lines(alternating_tokens(new_chars, D["newLengths"]), 1, width)
                         + fill_lines(alternating_tokens(new_chars[::-1], D["newLengths"], 1), 1, width))
                lines = lines[: D["new"]["combinedLines"]]
                exercises.append({"type": "new", "keys": new_ns, "lines": lines})

            # --- sequence
            seq_codes = new_ns
            if len(seq_codes) < 2:
                seq_codes = layout.by_position(new_ns + ls.get("partners", []))
            seq_chars = [layout.char(c) for c in seq_codes]
            seq_hands = {layout.char(c): layout.hand(c) for c in seq_codes}
            for name, groups in select_patterns(seq_chars, seq_hands, D["sequenceLengths"],
                                                D["sequence"]["maxPatterns"]):
                lines = fill_lines(cycle_shuffled(groups, rng), D["sequence"]["linesPerPattern"], width)
                exercises.append({"type": "sequence", "pattern": name, "lines": lines})

            # --- mix
            recent_codes = [c for l in lessons[max(0, i - D["mix"]["recentLessons"]):i]
                            for c in l.get("newKeys", [])]
            recent = [ch for ch in dict.fromkeys(layout.char(c) for c in recent_codes) if ch.isalpha()]
            older = [ch for ch in sorted({layout.char(c) for c in before_codes})
                     if ch.isalpha() and ch not in recent]
            if recent or older:
                pools = {"new": new_chars, "recent": recent, "older": older}
                lines = fill_lines(mix_tokens(rng, pools, D["mix"]["weights"], D["mixLengths"]),
                                   D["mix"]["lines"], width)
                exercises.append({"type": "mix", "lines": lines})

            # --- words / sentences
            focus = set(new_chars)
            w_pool = pool_with([w for w in words if set(w) <= allowed], focus)
            if len(w_pool) >= D["words"]["minPool"]:
                lines = fill_lines(cycle_shuffled(w_pool, rng), D["words"]["lines"], width)
                exercises.append({"type": "words", "lines": lines})
            s_pool = pool_with(prepare_sentences(sentences, allowed, width), focus)
            if len(s_pool) >= D["sentences"]["minPool"]:
                lines = fill_lines(cycle_shuffled(s_pool, rng), D["sentences"]["lines"], width)
                exercises.append({"type": "sentences", "lines": lines})

        elif kind in ("review", "check"):
            alpha_phase = [c for c in sorted(phase_chars) if c.isalpha()]
            older = [c for c in sorted(allowed) if c.isalpha() and c not in phase_chars]
            all_words = [w for w in words if set(w) <= allowed]
            w_focus = pool_with(all_words, phase_chars)
            w_pool = w_focus if len(w_focus) >= D["words"]["reviewFocusMinPool"] else all_words
            all_sent = prepare_sentences(sentences, allowed, width)
            s_focus = pool_with(all_sent, phase_chars)
            s_pool = s_focus if len(s_focus) >= D["sentences"]["minPool"] else all_sent
            has_sent = len(s_pool) >= D["sentences"]["minPool"]

            if kind == "review":
                pools = {"new": alpha_phase, "older": older}
                lines = fill_lines(mix_tokens(rng, pools, D["mixReview"]["weights"], D["mixLengths"]),
                                   D["mixReview"]["lines"], width)
                exercises.append({"type": "mix", "lines": lines})
                lines = fill_lines(cycle_shuffled(w_pool, rng), D["words"]["reviewLines"], width)
                exercises.append({"type": "words", "lines": lines})
                if has_sent:
                    lines = fill_lines(cycle_shuffled(s_pool, rng), D["sentences"]["reviewLines"], width)
                    exercises.append({"type": "sentences", "lines": lines})
            else:
                total = D["test"]["lines"]
                s_lines = D["test"]["sentenceLines"] if has_sent else 0
                lines = fill_lines(cycle_shuffled(w_pool, rng), total - s_lines, width)
                if s_lines:
                    lines += fill_lines(cycle_shuffled(s_pool, rng), s_lines, width)
                exercises.append({"type": "test", "lines": lines})
        else:
            raise SystemExit(f"Unbekannte Lektionsart: {kind}")

        lesson = {
            "schemaVersion": 1,
            "id": ls["id"],
            "phase": ls["phase"],
            "kind": kind,
            "defaultTempoBpm": phases[ls["phase"]]["tempoBpm"],
            "title": ls["title"],
        }
        if "intro" in ls:
            lesson["intro"] = ls["intro"]
        lesson["newKeys"] = new_codes
        if "pass" in ls:
            lesson["pass"] = ls["pass"]
        lesson["exercises"] = exercises
        result.append(lesson)
    return result


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--spec", required=True, type=Path)
    ap.add_argument("--data", required=True, type=Path, help="Pfad zum data-Ordner")
    ap.add_argument("--clean", action="store_true", help="Lektionsdateien löschen, die nicht in der Spezifikation stehen")
    args = ap.parse_args()

    spec = load_json(args.spec)
    spec_dir = args.spec.parent
    layout = Layout(load_json(args.data / "layouts" / f"{spec['layoutId']}.json"))
    words = read_items(spec_dir / spec["words"], per_line=False)
    sentences = read_items(spec_dir / spec["sentences"], per_line=True)

    lessons = build_lessons(spec, layout, words, sentences)

    path_dir = args.data / "paths" / spec["pathId"]
    lessons_dir = path_dir / "lessons"
    lessons_dir.mkdir(parents=True, exist_ok=True)

    manifest = {
        "schemaVersion": 1,
        "id": spec["pathId"],
        "version": spec["version"],
        "layoutId": spec["layoutId"],
        "title": spec["title"],
        "phases": [{"id": p["id"], "title": p["title"]} for p in spec["phases"]],
        "lessonOrder": [l["id"] for l in lessons],
    }
    (path_dir / "manifest.json").write_text(dumps(manifest) + "\n", encoding="utf-8")

    for lesson in lessons:
        (lessons_dir / f"{lesson['id']}.json").write_text(dumps(lesson) + "\n", encoding="utf-8")
        counts = ", ".join(f"{e['type']}={len(e['lines'])}" for e in lesson["exercises"])
        chars = sum(len(line) for e in lesson["exercises"] for line in e["lines"])
        print(f"{lesson['id']:<16} {chars:>5} Zeichen  [{counts}]")

    stale = sorted(p for p in lessons_dir.glob("*.json") if p.stem not in {l["id"] for l in lessons})
    for p in stale:
        if args.clean:
            p.unlink()
            print(f"gelöscht: {p}")
        else:
            print(f"WARNUNG: Lektionsdatei nicht in der Spezifikation: {p} (mit --clean löschen)")
    return 0


if __name__ == "__main__":
    sys.exit(main())
