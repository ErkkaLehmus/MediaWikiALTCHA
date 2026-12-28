#!/usr/bin/env python3

import argparse
import json
from pathlib import Path


def reject_duplicates(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError(f"Duplicate JSON key: {key}")
        result[key] = value
    return result


def load_json(path, allow_duplicates=False):
    with path.open(encoding="utf-8") as handle:
        hook = None if allow_duplicates else reject_duplicates
        return json.load(handle, object_pairs_hook=hook)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("schema", type=Path)
    args = parser.parse_args()

    try:
        import jsonschema
    except ImportError as error:
        raise SystemExit("Install jsonschema==4.26.0 to run manifest validation") from error

    root = Path(__file__).resolve().parents[1]
    schema = load_json(args.schema, allow_duplicates=True)
    manifest = load_json(root / "extension.json")
    jsonschema.Draft7Validator(schema).validate(manifest)

    requires = manifest["requires"]
    assert requires["MediaWiki"] == ">= 1.46.2"
    assert requires["platform"]["php"] == ">= 8.5"
    assert requires["platform"]["ext-hash"] == "*"
    assert requires["platform"]["ext-json"] == "*"
    assert "ConfirmEdit" in requires["extensions"]
    assert manifest["config"]["ALTCHASecret"]["value"] == ""

    for namespace, directory in manifest["AutoloadNamespaces"].items():
        assert (root / directory).is_dir(), f"Missing autoload directory for {namespace}"

    resource_root = root / manifest["ResourceFileModulePaths"]["localBasePath"]
    for module in manifest["ResourceModules"].values():
        for kind in ("scripts", "styles"):
            files = module.get(kind, [])
            if isinstance(files, str):
                files = [files]
            for file in files:
                assert (resource_root / file).is_file(), f"Missing ResourceLoader file: {file}"

    messages = {}
    for language in ("en", "fi", "qqq"):
        messages[language] = set(load_json(root / "i18n" / f"{language}.json"))
    assert messages["en"] == messages["fi"] == messages["qqq"], "i18n key mismatch"

    load_json(root / "vendor" / "altcha-org" / "altcha" / "composer.json")
    print("Manifest schema, requirements, resources, JSON, and i18n parity valid")


if __name__ == "__main__":
    main()
