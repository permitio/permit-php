"""Puts one schema in place of others with the same fields, so that they share its model.

The rows of models.json with `same` name them.
"""

import copy

from permit_specs import schemas
from permit_specs.jsontext import Json, parse, write
from permit_specs.model_rules import ModelRules
from permit_specs.operations import operations


def share(spec: Json, prefix: str, calls: dict[str, str], rules: ModelRules) -> Json:
    """Returns a spec without the schemas that share the model of another one.

    Args:
        spec: the spec, which does not change.
        prefix: what models.json writes before the name of a schema of this spec.
        calls: the name of the call of each route.
        rules: models.json, which gets the problems.
    """
    result = copy.deepcopy(spec)
    for key, row in rules.shared().items():
        name, target = key.removeprefix(prefix), row["of"].removeprefix(prefix)
        found = schemas.all_schemas(result)
        # The rules report a row that nothing uses.
        if name not in found or target not in found or "#" in name:
            continue
        rules.model(key)
        added = set(row.get("adds", []))
        differs = _differences(found[name], found[target], added)
        if differs != set(row.get("differs", [])):
            rules.problem(
                f"{key} and {row['of']} differ in {sorted(differs)}. Give {key} a name of its own"
                " in models.json, or correct its adds or differs."
            )
            continue
        for field in sorted(added):
            definition = copy.deepcopy(found[name]["properties"][field])
            definition["description"] = _only_returned_by(name, spec, calls)
            # The default would hide that the call does not return the field.
            definition.pop("default", None)
            found[target]["properties"][field] = definition
        result = parse(write(result).replace(_reference(name), _reference(target)))
    return result


def _differences(first: Json, second: Json, added: set[str]) -> set[str]:
    """Returns the fields that are not the same, apart from those that only the first one has."""
    left, right = _fields(first), _fields(second)
    different = set()
    for name in left.keys() | right.keys() | added:
        if name in added:
            same = name in left and name not in right
        else:
            same = name in left and left[name] == right.get(name)
        if not same:
            different.add(name)
    if first.get("enum") != second.get("enum"):
        different.add("enum")
    return different


def _fields(schema: Json) -> Json:
    """Returns what a model depends on: each field with its type, and whether it is required."""
    required = schema.get("required", [])
    return {
        name: {
            **{key: value for key, value in definition.items() if key not in _TEXTS},
            "required": name in required,
        }
        for name, definition in schemas.shown_properties(schema).items()
    }


_TEXTS = {"title", "description"}


def _only_returned_by(schema: str, spec: Json, calls: dict[str, str]) -> str:
    names = sorted(
        f"[[{calls[operation.route]}]]"
        for operation in operations(spec)
        if operation.route in calls
        and schema in schemas.references(operation.definition.get("responses"))
    )
    if len(names) < 2:
        return f"Only {''.join(names)} returns it."
    return f"Only {', '.join(names[:-1])} and {names[-1]} return it."


def _reference(schema: str) -> str:
    return f'"#/components/schemas/{schema}"'
