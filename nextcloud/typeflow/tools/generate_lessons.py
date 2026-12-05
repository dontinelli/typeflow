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

Tasten in newKeys: "KeyF" (Grundebene), "Shift+KeyH" (Shift-Ebene), "Caps+Semicolon"
(Feststell-Ebene), "AltGr+KeyE" (AltGr-Ebene) oder eine Modifier-Taste ("ShiftLeft", "CapsLock",
"AltRight"; ohne eigenes Zeichen).
Bei Grossbuchstaben (Shift/Caps) bestehen die Gruppen aus Grossbuchstabe + Kleinbuchstaben
("Hhhh", "Hjkl"), weil man den Grossbuchstaben nur am Wortanfang schreibt.

kind = "review": mix, words, sentences über die ganze Phase (ohne neue Tasten).
kind = "check":  Lernkontrolle (type "test") mit "pass"-Kriterien aus der Spezifikation.
kind = "practice": Übungen ohne neue Tasten, aus "blocks" der Spezifikation (ngrams, words, sentences, text).
kind = "adaptive": kein fester Text; enthält "adaptive.pool" (Wörter, Sätze, Zahlen), aus dem die App
                   Übungen zu den Tasten mit den meisten Fehlern zusammenstellt.
"""
from __future__ import annotations

import argparse
import itertools
import json
import random
import sys
import textwrap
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
    LAYERS = {"shift": "shift", "caps": "caps", "altgr": "altgr"}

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

    def resolve(self, token: str) -> dict:
        """Zerlegt 'KeyH', 'Shift+KeyH' oder 'Caps+Semicolon' in Taste, Ebene und Zeichen."""
        if "+" in token:
            layer_name, code = token.split("+", 1)
            layer = self.LAYERS.get(layer_name.lower())
            if layer is None:
                raise SystemExit(f"Unbekannte Ebene in '{token}'")
        else:
            code, layer = token, "base"
        key = self.keys.get(code)
        if key is None:
            raise SystemExit(f"Unbekannte Taste '{token}'")
        ch = key.get(layer)
        if ch is None and not (layer == "base" and key.get("modifier")):
            raise SystemExit(f"Taste '{token}' hat kein Zeichen auf der Ebene '{layer}'")
        if ch is not None and layer in key.get("dead", []):
            raise SystemExit(f"'{token}' ist eine Tottaste und kann nicht geübt werden")
        finger = key.get("finger", "")
        hand = "left" if finger.startswith("left") else "right" if finger.startswith("right") else None
        return {"token": token, "code": code, "layer": layer, "ch": ch, "hand": hand,
                "x": self.x[code], "base": key.get("base")}


def char_tokens(layout: Layout, tokens: list[str]) -> list[dict]:
    """Tasten mit eigenem Zeichen (ohne Modifier und Leertaste), von links nach rechts."""
    res = [layout.resolve(t) for t in tokens]
    res = [r for r in res if r["ch"] not in (None, " ")]
    return sorted(res, key=lambda r: (r["x"], r["token"]))


def chars_of(layout: Layout, tokens: list[str]) -> set[str]:
    return {r["ch"] for r in (layout.resolve(t) for t in tokens) if r["ch"] is not None}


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


def group_of(key: dict, length: int, cap: bool) -> str:
    """Gruppe zu einer Taste: 'dddd' oder, bei Grossbuchstaben, 'Hhhh'."""
    if cap:
        return key["ch"] + key["base"] * (length - 1)
    return key["ch"] * length


def repeated_tokens(key: dict, lengths: list[int], cap: bool):
    for n in itertools.cycle(lengths):
        yield group_of(key, n, cap)


def alternating_tokens(keys: list[dict], lengths: list[int], cap: bool, shift: int = 0):
    ls = itertools.cycle(lengths[shift:] + lengths[:shift])
    for key in itertools.cycle(keys):
        yield group_of(key, next(ls), cap)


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
               lengths: list[int], mode: str = "free"):
    """Zufallsgruppen. mode: free (neue Zeichen überall), lead (neues Zeichen vorn, z. B. Grossbuchstabe),
    trail (neues Zeichen am Ende, z. B. Satzzeichen)."""
    rest_cats = [c for c in weights if c != "new" and pools.get(c)]
    rest_w = [weights[c] for c in rest_cats]
    cats = [c for c in weights if pools.get(c)]
    w = [weights[c] for c in cats]
    previous = None

    def pick(cs, ws):
        return rng.choice(pools[rng.choices(cs, ws)[0]])

    while True:
        length = rng.choice(lengths)
        if mode in ("lead", "trail"):
            rest = []
            for _ in range(length - 1):
                for _try in range(8):
                    ch = pick(rest_cats, rest_w)
                    if len(rest) >= 2 and rest[-1] == ch and rest[-2] == ch:
                        continue
                    break
                rest.append(ch)
            new = rng.choice(pools["new"])
            tok = new + "".join(rest) if mode == "lead" else "".join(rest) + new
        else:
            group: list[str] = []
            for _ in range(length):
                for _try in range(8):
                    ch = pick(cats, w)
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

def downcase_unavailable(text: str, allowed: set[str]) -> str:
    """Grossbuchstaben, die noch nicht geübt sind, werden klein geschrieben."""
    return "".join(ch.lower() if ch.isupper() and ch not in allowed else ch for ch in text)


def prepare_words(words: list[str], allowed: set[str]) -> list[str]:
    out: list[str] = []
    for w in words:
        t = downcase_unavailable(w, allowed)
        # Zusammensetzungen mit Bindestrich nur ganz gross-/kleingeschrieben, nie "Hals-nasen-Ohren"
        if "-" in w and t != w and any(c.isupper() for c in t):
            continue
        if set(t) <= allowed and t not in out:
            out.append(t)
    return out


# Satzzeichen, die in Sätzen weggelassen werden dürfen, solange ihre Taste noch nicht geübt ist.
# Alles andere (Ziffern, Symbole, Apostroph) ändert den Sinn und führt dazu, dass der Satz entfällt.
DROPPABLE = set('.,;:?!"()')


def prepare_sentences(sentences: list[str], allowed: set[str], width: int) -> list[str]:
    out: list[str] = []
    for s in sentences:
        t = downcase_unavailable(s, allowed)
        t = "".join(ch for ch in t if ch not in DROPPABLE or ch in allowed)
        t = " ".join(t.split())
        if t and len(t) <= width and set(t) <= allowed and t not in out:
            out.append(t)
    return out


def prepare_paragraphs(paragraphs: list[str], allowed: set[str]) -> list[str]:
    return [p for p in paragraphs if set(p) <= allowed]


def wrap_text(paragraph: str, width: int) -> list[str]:
    return textwrap.wrap(paragraph, width, break_long_words=False, break_on_hyphens=False)


def gen_numbers(rng: random.Random, digits: set[str], new_digits: set[str], punct: set[str],
                count: int = 60) -> list[str]:
    """Zahlen, Dezimalzahlen, Tausenderzahlen (25'000), Uhrzeiten und Daten aus erlaubten Ziffern."""
    digits_l = sorted(digits)
    out: list[str] = []

    def rd(n: int, lead_nonzero: bool = True) -> str:
        s = ""
        for i in range(n):
            pool = [d for d in digits_l if not (i == 0 and lead_nonzero and n > 1 and d == "0")] or digits_l
            s += rng.choice(pool)
        return s

    tries = 0
    while len(out) < count and tries < 4000 and digits_l:
        tries += 1
        kind = rng.choice(["int", "int", "int", "dec", "thou", "time", "date"])
        if kind == "int":
            t = rd(rng.choice([2, 3, 4, 5]))
        elif kind == "dec" and "." in punct:
            t = rd(rng.choice([1, 2, 3])) + "." + rd(2, False)
        elif kind == "thou" and "'" in punct:
            t = rd(rng.choice([1, 2])) + "'" + rd(3, False)
            if t.startswith("0"):
                continue
        elif kind == "time" and ":" in punct:
            h, m = rd(2, False), rd(2, False)
            if int(h) > 23 or int(m) > 59:
                continue
            t = h + ":" + m
        elif kind == "date" and "." in punct:
            d, m, y = rd(2, False), rd(2, False), rd(4)
            if not (1 <= int(d) <= 31 and 1 <= int(m) <= 12):
                continue
            t = f"{d}.{m}.{y}"
        else:
            continue
        if t in out or not any(c in new_digits for c in t):
            continue
        out.append(t)
    return out


def pool_with(items: list[str], focus: set[str]) -> list[str]:
    return [w for w in items if set(w) & focus]


# ------------------------------------------------------------------------ Aufbau

def build_lessons(spec: dict, layout: Layout, words: list[str], sentences: list[str],
                  named: dict[str, list[str]]):
    D = spec["defaults"]
    width = D["lineWidth"]
    phases = {p["id"]: p for p in spec["phases"]}
    lessons = spec["lessons"]
    result = []

    for i, ls in enumerate(lessons):
        kind = ls["kind"]
        new_tokens = ls.get("newKeys", [])
        before_tokens = [t for l in lessons[:i] for t in l.get("newKeys", [])]
        allowed = chars_of(layout, before_tokens + new_tokens)
        rng = random.Random(f"{spec['pathId']}:{ls['id']}")
        phase_def = phases[ls["phase"]]
        mix_opts = {**phase_def.get("mix", {}), **ls.get("mix", {})}
        words_mode = ls.get("words", phase_def.get("words"))
        digit_mix = mix_opts.get("chars") == "digits"
        cls = (lambda c: c.isdigit()) if digit_mix else (lambda c: c.islower())

        def word_pool(focus_chars):
            if words_mode == "numbers":
                return gen_numbers(rng, {c for c in allowed if c.isdigit()},
                                   {c for c in focus_chars if c.isdigit()},
                                   {c for c in allowed if c in ".:'"})
            return all_words
        exercises: list[dict] = []
        adaptive = None

        phase_tokens = [t for l in lessons[:i + 1] if l["phase"] == ls["phase"]
                        for t in l.get("newKeys", [])]
        phase_chars = chars_of(layout, phase_tokens) - {" "}

        all_words = prepare_words(words, allowed)
        all_sent = prepare_sentences(sentences, allowed, width)

        if kind == "lesson":
            keys = char_tokens(layout, new_tokens)
            new_chars = [k["ch"] for k in keys]
            cap = bool(keys) and all(ch.isupper() for ch in new_chars)

            # --- new
            single = len(keys) == 1
            n_lines = D["new"]["linesPerKeySingle" if single else "linesPerKey"]
            for k in keys:
                lines = fill_lines(repeated_tokens(k, D["newLengths"], cap), n_lines, width)
                exercises.append({"type": "new", "keys": [k["token"]], "lines": lines})
            if len(keys) >= 2:
                lines = (fill_lines(alternating_tokens(keys, D["newLengths"], cap), 1, width)
                         + fill_lines(alternating_tokens(keys[::-1], D["newLengths"], cap, 1), 1, width))
                lines = lines[: D["new"]["combinedLines"]]
                exercises.append({"type": "new", "keys": [k["token"] for k in keys], "lines": lines})

            # --- sequence
            seq_keys = keys
            if len(seq_keys) < 2:
                partners = [layout.resolve(t) for t in ls.get("partners", [])]
                seq_keys = sorted(keys + partners, key=lambda r: (r["x"], r["token"]))
            if cap:
                seq_chars = [k["base"] for k in seq_keys]
            else:
                seq_chars = [k["ch"] for k in seq_keys]
            seq_hands = {c: k["hand"] for c, k in zip(seq_chars, seq_keys)}
            for name, groups in select_patterns(seq_chars, seq_hands, D["sequenceLengths"],
                                                D["sequence"]["maxPatterns"]):
                if cap:
                    groups = [g[0].upper() + g[1:] for g in groups]
                lines = fill_lines(cycle_shuffled(groups, rng), D["sequence"]["linesPerPattern"], width)
                exercises.append({"type": "sequence", "pattern": name, "lines": lines})

            # --- mix
            before_chars = chars_of(layout, before_tokens) - {" "}
            if cap:
                mode = mix_opts.get("mode", "lead")
                recent = [k["base"] for k in keys]
                older = [c for c in sorted(before_chars | {c.lower() for c in phase_chars})
                         if c.islower() and c not in recent]
                weights = mix_opts.get("weights", D["mixLead"]["weights"])
            else:
                mode = mix_opts.get("mode", "free")
                recent_tokens = [t for l in lessons[max(0, i - D["mix"]["recentLessons"]):i]
                                 for t in l.get("newKeys", [])]
                recent = [c for c in dict.fromkeys(r["ch"] for r in char_tokens(layout, recent_tokens))
                          if cls(c)]
                older = [c for c in sorted(before_chars) if cls(c) and c not in recent]
                weights = mix_opts.get("weights", D["mix"]["weights"])
            if recent or older:
                pools = {"new": new_chars, "recent": recent, "older": older}
                lines = fill_lines(mix_tokens(rng, pools, weights, D["mixLengths"], mode),
                                   D["mix"]["lines"], width)
                exercises.append({"type": "mix", "lines": lines})

            # --- words / sentences
            focus = set(new_chars)
            w_pool = pool_with(word_pool(focus), focus)
            if len(w_pool) >= D["words"]["minPool"]:
                lines = fill_lines(cycle_shuffled(w_pool, rng), D["words"]["lines"], width)
                exercises.append({"type": "words", "lines": lines})
            s_pool = pool_with(all_sent, focus)
            if len(s_pool) >= D["sentences"]["minPool"]:
                lines = fill_lines(cycle_shuffled(s_pool, rng), D["sentences"]["lines"], width)
                exercises.append({"type": "sentences", "lines": lines})

        elif kind in ("review", "check"):
            w_base = word_pool(phase_chars)
            w_focus = pool_with(w_base, phase_chars)
            w_pool = w_focus if len(w_focus) >= D["words"]["reviewFocusMinPool"] else w_base
            s_focus = pool_with(all_sent, phase_chars)
            s_pool = s_focus if len(s_focus) >= D["sentences"]["minPool"] else all_sent
            has_sent = len(s_pool) >= D["sentences"]["minPool"]

            if kind == "review":
                cap = bool(phase_chars) and all(c.isupper() for c in phase_chars)
                include_punct = mix_opts.get("includePunct", False)
                if digit_mix:
                    new_pool = [c for c in sorted(phase_chars) if c.isdigit()]
                else:
                    new_pool = [c for c in sorted(phase_chars) if include_punct or c.isalpha()]
                older = [c for c in sorted(allowed - {" "}) if cls(c) and c not in new_pool]
                mode = mix_opts.get("mode", "lead" if cap else "free")
                weights = mix_opts.get("weights", D["mixLead"]["weights"] if cap
                                       else D["mixReview"]["weights"])
                if cap:
                    pools = {"new": new_pool, "older": older}
                    weights = {"older": 1.0}
                else:
                    pools = {"new": new_pool, "older": older}
                lines = fill_lines(mix_tokens(rng, pools, weights, D["mixLengths"], mode),
                                   D["mixReview"]["lines"], width)
                exercises.append({"type": "mix", "lines": lines})
                lines = fill_lines(cycle_shuffled(w_pool, rng), D["words"]["reviewLines"], width)
                exercises.append({"type": "words", "lines": lines})
                if has_sent:
                    lines = fill_lines(cycle_shuffled(s_pool, rng), D["sentences"]["reviewLines"], width)
                    exercises.append({"type": "sentences", "lines": lines})
            elif "testParagraphs" in ls:
                paras = prepare_paragraphs(named["paragraphs"], allowed)
                rng.shuffle(paras)
                lines = []
                for para in paras[: ls["testParagraphs"]]:
                    lines += wrap_text(para, width)
                exercises.append({"type": "test", "lines": lines})
            else:
                total = D["test"]["lines"]
                s_lines = D["test"]["sentenceLines"] if has_sent else 0
                lines = fill_lines(cycle_shuffled(w_pool, rng), total - s_lines, width)
                if s_lines:
                    lines += fill_lines(cycle_shuffled(s_pool, rng), s_lines, width)
                exercises.append({"type": "test", "lines": lines})
        elif kind == "practice":
            for b in ls["blocks"]:
                t = b["type"]
                if t == "ngrams":
                    items = [x for x in named[b["list"]] if set(x) <= allowed]
                    lines = fill_lines(cycle_shuffled(items, rng), b["lines"], width)
                elif t == "words":
                    base = named[b["list"]] if "list" in b else words
                    if "slice" in b:
                        base = base[b["slice"][0]:b["slice"][1]]
                    pool = prepare_words(base, allowed)
                    if not b.get("technical"):
                        pool = [w for w in pool if all(c.isalpha() or c == "-" for c in w)]
                    if "contains" in b:
                        subs = named[b["contains"]]
                        pool = [w for w in pool if any(sub in w.lower() for sub in subs)]
                    lines = fill_lines(cycle_shuffled(pool, rng), b["lines"], width)
                elif t == "sentences":
                    lines = fill_lines(cycle_shuffled(all_sent, rng), b["lines"], width)
                elif t == "text":
                    paras = prepare_paragraphs(named["paragraphs"], allowed)
                    rng.shuffle(paras)
                    lines = []
                    for para in paras[: b["count"]]:
                        lines += wrap_text(para, width)
                else:
                    raise SystemExit(f"Unbekannter Blocktyp: {t}")
                exercises.append({"type": t, "lines": lines})
        elif kind == "adaptive":
            cfg = ls["adaptive"]
            w = list(all_words)
            rng.shuffle(w)
            sn = list(all_sent)
            rng.shuffle(sn)
            digits = {c for c in allowed if c.isdigit()}
            numbers = gen_numbers(rng, digits, digits, {c for c in allowed if c in ".:'"}, 40)
            adaptive = {"lines": cfg["lines"],
                        "pool": {"words": w[: cfg["words"]], "sentences": sn[: cfg["sentences"]],
                                 "numbers": numbers}}
        else:
            raise SystemExit(f"Unbekannte Lektionsart: {kind}")

        lesson = {
            "schemaVersion": 2,
            "id": ls["id"],
            "phase": ls["phase"],
            "kind": kind,
            "defaultTempoBpm": phases[ls["phase"]]["tempoBpm"],
            "title": ls["title"],
        }
        if "intro" in ls:
            lesson["intro"] = ls["intro"]
        lesson["newKeys"] = new_tokens
        if "pass" in ls:
            lesson["pass"] = ls["pass"]
        if adaptive is not None:
            lesson["adaptive"] = adaptive
        else:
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

    named: dict[str, list[str]] = {}
    for name, val in spec.get("lists", {}).items():
        named[name] = list(val) if isinstance(val, list) else read_items(
            spec_dir / val["file"], per_line=val.get("perLine", False))

    lessons = build_lessons(spec, layout, words, sentences, named)

    path_dir = args.data / "paths" / spec["pathId"]
    lessons_dir = path_dir / "lessons"
    lessons_dir.mkdir(parents=True, exist_ok=True)

    manifest = {
        "schemaVersion": 2,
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
        exs = lesson.get("exercises", [])
        counts = ", ".join(f"{e['type']}={len(e['lines'])}" for e in exs) or "adaptive"
        chars = sum(len(line) for e in exs for line in e["lines"])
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
