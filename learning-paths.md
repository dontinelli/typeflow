# Creating learning paths

This guide explains how to design and generate keyboard-training content for a
language and keyboard layout. A learning path is a sequence of lessons grouped
into phases. It can introduce keys gradually, provide reviews, and use checks to
unlock later phases.

## Content files

Each path has a specification, a word list, and a sentence list. Generated
content is stored alongside the keyboard layout:

```text
nextcloud/typeflow/
  data/
    layouts/<layout-id>.json
    paths/<path-id>/
      manifest.json
      lessons/<lesson-id>.json
  tools/
    specs/
      <path-id>.spec.json
      <path-id>.words.txt
      <path-id>.sentences.txt
```

Use the target path's `pathId` and `layoutId` in its specification. The keyboard
layout defines physical key codes and the characters produced by each key. A
path introduces keys by their physical codes, so the content generator can
derive characters from the selected layout.

## Planning a path

- Organize lessons into phases that introduce a coherent set of keys or skills.
- Introduce one or two new keys in a lesson where practical. Pair keys by hand
  or position when that makes the movement easier to learn.
- End a phase with a review and a learning check before introducing the next
  phase. A passed check unlocks the following phase; learners can retry a
  failed check.
- Within a lesson, progress from isolated new keys to key sequences, mixed
  practice, words, and sentences. Only include words or sentences when enough
  suitable material is available.
- Use a spiral approach for mixed practice: include the current keys, recently
  introduced keys, and previously learned keys.
- Keep each exercise within the configured line width. Repeated-key and
  sequence groups should be long enough to develop a rhythm; the current linter
  requires at least four characters per group.
- Introduce punctuation and shifted characters only after the learner has
  practised the relevant physical keys and modifiers.
- Choose vocabulary, spelling, and example sentences appropriate to the target
  language and audience. Avoid language-specific assumptions in shared
  authoring rules.

There is no pass threshold on an ordinary lesson or review. Checks define
explicit accuracy and timing thresholds.

## Specification and source material

The path specification (`tools/specs/<path-id>.spec.json`) defines:

- The path and keyboard layout IDs, display title, and content version.
- The ordered phases, their display titles, and default tempos.
- The ordered lessons, their phase, kind, newly introduced keys, titles, and
  optional introductory text or check thresholds.
- Generation defaults such as line width, group lengths, line counts, review
  mix weights, and the number of words or sentences to include.

The word list contains whitespace-separated words; lines beginning with `#`
are comments. The sentence list contains one sentence per line, with the same
comment convention. The generator filters both lists to material that uses
only characters already introduced at that point in the path. Sentence
punctuation is retained only when its characters are available, and sentences
that exceed the configured line width are skipped.

Titles and optional introductory text currently require both `en` and `de`
translations, as enforced by the loader and linter. The learning content can be
for another target language, but supporting additional interface/content
translation keys requires extending that validation.

## Lesson kinds and exercise types

Lessons use one of five `kind` values:

- `lesson`: introduces one or more keys in `newKeys`.
- `review`: revisits keys already introduced in the current phase and earlier
  phases. It has no new keys.
- `check`: evaluates a phase. It has no new keys and contains one `test`
  exercise. A check defines `pass.minAccuracy` and `pass.minOnBeat` as values
  between 0 and 1.
- `practice`: provides standalone practice content without introducing new
  keys.
- `adaptive`: generates a configured number of lines from a pool of words,
  sentences, and/or numbers. Lines containing characters missed earlier in the current
  adaptive session are selected more often; mistakes are not retained between
  sessions.

Exercises contain a `type` and a list of `lines`. Each line is a separate
typing prompt. Supported types are:

| Type | Purpose | Additional fields |
| --- | --- | --- |
| `new` | Practise newly introduced keys in isolation and combination. | `keys`: key codes from the lesson's `newKeys`. |
| `sequence` | Practise finger patterns using new keys (and, where needed, partner keys). | `pattern`: a supported sequence pattern. |
| `mix` | Build fluency by combining new and familiar keys. | None. |
| `words` | Practise language-specific vocabulary. | None. |
| `sentences` | Practise connected text. | None. |
| `ngrams` | Practise character groups such as bigrams or trigrams. | None. |
| `text` | Practise supplied text passages. | None. |
| `test` | Assess a learner in a check. | None. |

Adaptive lessons have an `adaptive` object instead of `exercises`. It contains
`lines`, a positive number of prompts to generate, and a `pool` containing
optional `words`, `sentences`, and `numbers` arrays:

```json
{
  "kind": "adaptive",
  "newKeys": [],
  "adaptive": {
    "lines": 8,
    "pool": {
      "words": ["word", "another"],
      "sentences": ["A sample sentence."],
      "numbers": ["123.45"]
    }
  }
}
```

Supported `sequence.pattern` values are `left-to-right`, `right-to-left`,
`alternating-hands`, `outside-in`, `inside-out`, `doubles`, and `mirror`.
Avoid duplicate patterns that produce the same groups for a given set of keys.

## File format

The current content and manifest format use `schemaVersion: 1`. The path
`version` is an independent content version; keep it at `1` during early
development unless a deliberate progress/content migration is needed.

The manifest contains the path metadata, ordered phase definitions, and the
lesson IDs in the order learners encounter them:

```json
{
  "schemaVersion": 1,
  "id": "<path-id>",
  "version": 1,
  "layoutId": "<layout-id>",
  "title": {"en": "...", "de": "..."},
  "phases": [
    {"id": "home-row", "title": {"en": "Home row", "de": "..."}}
  ],
  "lessonOrder": ["home-keys", "home-review", "home-check"]
}
```

A lesson uses the same schema version and declares its phase, kind, default
tempo, and exercises:

```json
{
  "schemaVersion": 1,
  "id": "home-keys",
  "phase": "home-row",
  "kind": "lesson",
  "defaultTempoBpm": 60,
  "title": {"en": "Home row keys", "de": "..."},
  "intro": {"en": "Optional guidance.", "de": "..."},
  "newKeys": ["KeyF", "KeyJ"],
  "exercises": [
    {"type": "new", "keys": ["KeyF"], "lines": ["ffff fffff ffffff"]},
    {
      "type": "sequence",
      "pattern": "left-to-right",
      "lines": ["fjjf fjjf fjjf"]
    },
    {"type": "words", "lines": ["..."]}
  ]
}
```

For a check, include a `pass` object and one test exercise:

```json
{
  "schemaVersion": 1,
  "id": "home-check",
  "phase": "home-row",
  "kind": "check",
  "defaultTempoBpm": 60,
  "title": {"en": "Home row check", "de": "..."},
  "newKeys": [],
  "pass": {"minAccuracy": 0.95, "minOnBeat": 0.95},
  "exercises": [
    {"type": "test", "lines": ["..."]}
  ]
}
```

Accuracy is the share of correctly entered characters. On-beat is the share
entered no later than 20% of a beat after its expected time. For checks, early
entries count as on beat; typing faster than the metronome is not itself an
error. Ordinary lessons use the existing two-sided timing window.

## Generate, lint, and test

Run these commands from `nextcloud/typeflow`:

```sh
python3 tools/generate_lessons.py \
  --spec tools/specs/<path-id>.spec.json \
  --data data

python3 tools/lint_lessons.py --data data --path <path-id>
```

The generator is deterministic: the same specification and source lists produce
the same lessons. Review generated changes before using `--clean`, which removes
lesson files that are no longer listed in the specification.

The linter checks manifest order and IDs, phase grouping, key introductions,
allowed characters, line width, minimum group length, exercise order, new-key
focus, and check structure and thresholds. Also run the app's learning-content
tests to verify the generated JSON loads with the selected keyboard layout.

```sh
php tests/LearningContentTest.php
```

## Current limitations

- The loader and content linter currently require English and German
  translations for titles and optional introductions.
- The content generator and linter implement the current exercise types and
  checks; adding new lesson behavior may also require application changes.
- The keyboard layout format does not yet describe all modifier layers or
  dead-key behavior. Confirm layout support before authoring content that
  depends on those features.
