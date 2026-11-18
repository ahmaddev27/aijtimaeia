"""Apply a patch file to the backlog: {"issues": {"M4-01": {"body": "...", "srs_refs": [...]}}}.

Only the listed fields of existing issues change; keys, order and GitHub numbers stay as they are. Unknown keys
or fields stop the script before anything is written. Run validate_backlog.py afterwards.

Usage: python apply_backlog_patch.py <backlog.json> <patch.json>
"""
import json
import sys

PATCHABLE_FIELDS = {"title", "labels", "estimate_days", "depends_on", "srs_refs", "body"}


def apply_patch(backlog, patch):
    issues = {issue["key"]: issue for issue in backlog["issues"]}
    problems = [f"unknown key {key}" for key in patch["issues"] if key not in issues]
    problems += [f"{key}: field «{name}» cannot be patched"
                 for key, changes in patch["issues"].items() for name in changes if name not in PATCHABLE_FIELDS]
    if problems:
        raise SystemExit("patch rejected:\n" + "\n".join(problems))
    for key, changes in patch["issues"].items():
        issues[key].update(changes)
        print(f"{key}: {', '.join(sorted(changes))}")


def main(argv):
    if len(argv) != 2:
        raise SystemExit(__doc__)
    backlog_path, patch_path = argv
    with open(backlog_path, encoding="utf-8") as handle:
        backlog = json.load(handle)
    with open(patch_path, encoding="utf-8") as handle:
        patch = json.load(handle)
    apply_patch(backlog, patch)
    with open(backlog_path, "w", encoding="utf-8", newline="\n") as handle:
        json.dump(backlog, handle, ensure_ascii=False, indent=2)
        handle.write("\n")


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    main(sys.argv[1:])
