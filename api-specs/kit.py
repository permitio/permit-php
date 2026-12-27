"""Checks the pinned API specs, and describes them for the code generators of the SDKs.

Run it with Python 3.11 or later, from any folder: python3 api-specs/kit.py <command>
"""

import argparse
import importlib
import sys
from pathlib import Path

from permit_cases import catalogue, coverage, files, stub, validate
from permit_specs import compare, generate, ir, jsontext, kitdata, pinned, refresh, registry
from permit_specs.jsontext import Json

_HOME = Path(__file__).resolve().parent
_SPECS = _HOME / "specs"
_IR = _HOME / "ir.json"
_CASES = _HOME / "conformance"


def _build() -> tuple[Json, kitdata.KitData, list[str]]:
    data, problems = kitdata.load(_SPECS)
    if problems:
        return {}, data, problems
    described, problems = ir.build(data)
    return described, data, problems


def _fail(problems: list[str]) -> int:
    for problem in problems:
        print(problem, file=sys.stderr)
    print(f"Problems: {len(problems)}", file=sys.stderr)
    return 1


def _check() -> int:
    described, data, problems = _build()
    if not problems:
        text = _IR.read_text(encoding="utf-8") if _IR.exists() else ""
        if text != jsontext.write(described):
            problems = ["ir.json is not current. Write it with the command ir."]
    if problems:
        return _fail(problems)
    print(f"{registry.summary(data.registry)}, {len(described['models'])} models.")
    return 0


def _write_ir() -> int:
    described, _, problems = _build()
    if problems:
        return _fail(problems)
    _IR.write_text(jsontext.write(described), encoding="utf-8", newline="\n")
    print(f"Wrote {_IR.name}: {described['counts']['covered']} operations covered.")
    return 0


def _models(*, check: bool) -> int:
    if not (_HOME / "emitter.py").exists():
        return _fail(["This folder has no emitter.py. See the part Emitter of README.md."])
    emitter = importlib.import_module("emitter")
    root, directories = _HOME.parent, emitter.DIRECTORIES
    texts = emitter.emit(jsontext.read(_IR))
    problems = _generated(root, directories, texts, "models", check=check)
    return _fail(problems) if problems else 0


def _generated(
    root: Path, directories: tuple[str, ...], texts: dict[str, str], command: str, *, check: bool
) -> list[str]:
    outdated = generate.outdated(root, directories, texts)
    problems = [
        f"{name} is not generated any more. Delete it."
        for name in generate.left_over(root, directories, texts)
        if not name.endswith("README.md")
    ]
    if check:
        problems += [f"{name} is not current. Use the command {command}." for name in outdated]
    else:
        generate.write(root, texts, outdated)
        print(f"Wrote {len(outdated)} of {len(texts)} generated files.")
    return problems


def _cases(*, check: bool) -> int:
    described = jsontext.read(_IR)
    texts = {f"{_CASES.name}/{name}": t for name, t in catalogue.build(described).items()}
    problems = _generated(_HOME, (_CASES.name,), texts, "cases", check=check)
    contents = files.read(_CASES)
    problems += validate.Validator(described).problems(contents)
    if problems:
        return _fail(problems)
    covered = coverage.measure(described, contents)
    cases = sum(len(content["cases"]) for content in contents.values())
    print(f"{cases} cases in {len(contents)} files.")
    print("\n".join(covered.lines()))
    missing = covered.problems()
    return _fail(missing) if missing else 0


def _refresh(name: str, image: str | None) -> int:
    print(f"{name}: {refresh.refresh(_SPECS, name, image)}")
    return 0


def _compare() -> int:
    results = compare.compare(_SPECS)
    print(compare.report(results), end="")
    unknown = [result.spec for result in results if result.state == "unknown"]
    return _fail([f"Could not compare {name}." for name in unknown]) if unknown else 0


def _arguments() -> argparse.Namespace:
    parser = argparse.ArgumentParser(prog="kit.py", description=(__doc__ or "").partition("\n")[0])
    commands = parser.add_subparsers(dest="command", required=True)
    commands.add_parser("check", help="check every file in specs/, and that ir.json is current")
    commands.add_parser("ir", help="write ir.json")
    models = commands.add_parser("models", help="write the generated files of this repository")
    models.add_argument("--check", action="store_true", help="write nothing, and fail if needed")
    cases = commands.add_parser("cases", help="write the wire cases, check them, and count them")
    cases.add_argument("--check", action="store_true", help="write nothing, and fail if needed")
    pin = commands.add_parser("refresh", help="pin the published version of one spec")
    pin.add_argument("spec", choices=pinned.NAMES)
    pin.add_argument("image", nargs="?", help="for pdp-container: permitio/pdp-v2:TAG@DIGEST")
    commands.add_parser("compare", help="compare the pinned specs with the published ones")
    play = commands.add_parser("stub", help="play the wire cases on local ports for a runner")
    play.add_argument("--port", type=int, default=0, help="the port for the commands of the runner")
    play.add_argument("--until-eof", action="store_true", help="end when standard input ends")
    return parser.parse_args()


def main() -> int:
    """Runs one command and returns the exit code."""
    arguments = _arguments()
    match arguments.command:
        case "check":
            return _check()
        case "ir":
            return _write_ir()
        case "models":
            return _models(check=arguments.check)
        case "cases":
            return _cases(check=arguments.check)
        case "refresh":
            return _refresh(arguments.spec, arguments.image)
        case "stub":
            stub.serve(_CASES, arguments.port, until_eof=arguments.until_eof)
            return 0
        case _:
            return _compare()


if __name__ == "__main__":
    sys.exit(main())
