# Mutation testing

The unit tests and the code have one author, so a green suite says little by itself. This check asks the other
question: **when the code is wrong, does a test fail?**

Pest changes one detail of the code at a time (a *mutant*: `>` becomes `>=`, a call is removed, a `return` comes too
early) and runs the tests that execute that line. A mutant no test notices *survived*: the suite would let that wrong
answer through. The **score** is the share of mutants that were noticed. Code that no test runs counts against it.

## Run it

```bash
composer mutate                                                        # everything, about 15 seconds on 8 cores
tests/mutation/run.sh --path=modules/syncel/src/Resolver.php --min=0   # one class, while you write its tests
tests/mutation/run.sh --id=322e0b91cc46d0e0                            # one mutant again, by the id printed with it
```

It needs PHP with a coverage driver (pcov). Where PHP has none, the script starts itself again in a PHP 8.4 container
(`Dockerfile`, built on first use on top of the lab's WordPress image). The container gets a copy of the repo, no
network and no privileges: a mutant is this plugin with a fault put in, and one of them can write or delete files. CI
installs pcov itself (job *Mutation tests*) and needs no container.

Mutated: `modules/syncel/src` (the core: what becomes a synced element and how it is stored, how a reference is
filled, what happens when the synced element is missing, sits inside itself or is nested too deep, detaching, where
one is used) and `modules/syncel-wordpress/src/Updates.php` (the update notice). The adapters are tested against the
CMSs' own code by PHPStan and in browsers (`tests/e2e/`), not here. A new path goes into `paths` in `settings`
**and** into `<source>` in `phpunit.xml`; without the second, every mutant in it counts as not covered.

## The number

`min` in `settings` (beside `run.sh`) is the lowest score a run may have; below it the command fails. It only moves up:
raise it when the score has risen by a whole percent.

| Run | Mutants | Noticed | Survived | Not covered | Score |
|---|---|---|---|---|---|
| 2026-12-31, first | 618 | 535 | 51 | 32 | 86.57 % |
| 2026-12-31, with tests for the ancestors of a reference, detaching, the wrappers a stored node gets, the limits of what can be converted, and the readers of loose data (`Node`, `Typed`) | 618 | 587 | 11 | 20 | 94.98 % |

"Noticed" includes the mutants that made a test run forever and were stopped (2 in both runs).

What the first run showed, each now with its test:

- **Ancestors that are not synced elements could have counted as nesting.** With `||` turned into `&&` in the check
  of a reference's ancestors, a reference five containers deep (section, row, column, a sublayout…) would have been
  refused as "nested too deep", and no test noticed.
- **A stored section could have got a second section around it.** The test of "a section needs only the layout"
  looked at the first child only, which is a section either way.
- **Detaching was tested with one shape of props.** A node whose props are an object, a block that is a row or a
  column, block number 1, and a missing block that still carried an old error: none had a test.
- **What cannot be turned into JSON** (text that is not UTF-8) was refused, and no test said so: with the check
  turned around, the convert route would have ended in a fault instead of an answer.
- `Typed` and most of `Node`, the two classes that read whatever a request or a stored layout holds, had no test of
  their own.

## When the score falls

A change came in without a test that would notice it going wrong.

1. Read the list above the score: every survivor has its file and line, the change that was made, and an id.
2. For each one in the code you changed, write the test that fails with that change. Compare whole results (`toBe`):
   a look at one field lets output through that is wrong beside it.
3. A mutant that no input can tell from the code is *equivalent*. Add it to the list below, with the reason.
4. Never lower `min` to get a push through. If the score fell because code was removed, say so in the commit.

## Survivors that stay

**Not covered, 20.** 19 are on lines PHP does not execute: constants and property defaults (the size limit and the
title length in `Convert`, the nesting depth, the limit of references and of log lines in `Resolver`, the list of
structure types in `Library`, the feed size in `Updates`) and a default in the `BlockStore` interface. Pest reports a
mutant there as not covered whatever the tests do; what they hold is tested through the code that reads them (each
limit at its edge). The last one is the `match (true)` line of `Node::prop()`, which the coverage driver does not count
though all three of its arms run.

**Survived, 11.** Read one by one on 2026-12-31:

| Where | Mutants | Why no input can tell them apart, or whose they are |
|---|---|---|
| `Convert::layout()`, lines 30 and 31 | 2 | The early return for what is neither a list nor an object is a shortcut: such a value fails the check of the decoded JSON a few lines further on, with the same answer |
| `Dependents::of()`, lines 21 and 31 | 2 | `true` becomes `false` in a set that is only asked with `isset()`, which says yes to both |
| `Resolver::warn()`, line 222 | 1 | The same, for the set of lines already logged |
| `Resolver::rows()`, line 140 | 1 | `?: [[]]` becomes `?: []`: `array_merge()` gives an empty list for both |
| `Typed::map()`, line 25 | 1 | The cast of a key to text: PHP turns the key `"5"` of an array back into the integer 5 |
| `UsageIndex::collect()`, line 20 | 1 | The order in which the tree is walked; the result is sorted |
| `Updates`, lines 50, 92 and 157 | 3 | A shared file with a shared test (the same in every Yoolab plugin; they change at the source, not here): two defaults that can never equal what they are compared with, and an `&&` after which `??` gives the same answer |

## Traps

- **Never pass `--processes`.** Pest hands it to the run of every mutant, PHPUnit refuses the unknown option, and a run
  that fails counts as a mutant noticed: 100 % of the covered code, meaning nothing. `--parallel` alone uses the CPUs
  the process may use.
- **Every test file must run alone.** `--parallel` gives each file its own process; a class or function defined in
  another test file is not there. Every file here did at the first try. Helpers shared by test files are in
  `tests/Support/`.
- **`composer mutate` has no time limit** (Composer stops other scripts after 300 seconds).
- Ids change with the path of the repo and with every edit of the file: they are good for one sitting.
