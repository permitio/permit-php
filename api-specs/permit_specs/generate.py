"""Writes the files that the emitter of a repository makes from the IR."""

from pathlib import Path, PurePosixPath


def outdated(root: Path, directories: tuple[str, ...], files: dict[str, str]) -> list[str]:
    """Returns the generated files that are missing or have another text.

    Args:
        root: the root of the repository.
        directories: the folders that hold only generated files, from the root.
        files: the text of each generated file, by its path from the root.
    """
    folders = [PurePosixPath(folder) for folder in directories]
    for name in files:
        path = PurePosixPath(name)
        if ".." in path.parts or not any(path.is_relative_to(folder) for folder in folders):
            raise ValueError(f"The emitter made {name}, which is in none of its DIRECTORIES.")
    return [name for name, text in sorted(files.items()) if not _has_text(root / name, text)]


def left_over(root: Path, directories: tuple[str, ...], files: dict[str, str]) -> list[str]:
    """Returns the files in the generated folders that the emitter does not make any more."""
    present = {
        path.relative_to(root).as_posix()
        for folder in directories
        for path in (root / folder).rglob("*")
        if path.is_file()
    }
    return sorted(present - files.keys())


def write(root: Path, files: dict[str, str], names: list[str]) -> None:
    """Writes some of the generated files."""
    for name in names:
        path = root / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(files[name], encoding="utf-8", newline="\n")


def _has_text(path: Path, text: str) -> bool:
    return path.exists() and path.read_bytes() == text.encode("utf-8")
